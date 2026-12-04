<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Services\ProofApprovalService;
use App\Services\Web\CustomerAccounts;

/**
 * The customer's proof page. Public — no login, by design.
 *
 * See docs/PROOF_APPROVAL.md. The short version: some customers have no way to send a
 * signed proof back, so their approval today is a phone call that leaves nothing behind.
 * A link they can open on a phone makes approving the easiest thing they can do.
 *
 * These routes sit OUTSIDE the staff auth middleware, like the shop and the webhooks.
 * There is no staff session here and so no CSRF token: POSTs are checked for same-origin
 * instead, the same way the customer account pages do it.
 */
class ProofController extends Controller
{
    private ProofApprovalService $proofs;

    public function __construct()
    {
        parent::__construct();
        $this->proofs = new ProofApprovalService();
    }

    public function show(Request $request, Response $response, string $token = ''): Response
    {
        try {
            $state = $this->proofs->open($token, $this->ip($request));
        } catch (\PDOException $e) {
            throw $e;
        } catch (\RuntimeException) {
            // Deliberately vague, and deliberately a real 404. Confirming which tokens
            // exist would make guessing them a game worth playing.
            return $this->view('proof.gone', ['title' => 'Proof not found'], 404);
        }

        return $this->view('proof.show', [
            'title'  => 'Proof for approval — ' . $state['link']['quote_number'],
            'link'   => $state['link'],
            'proofs' => $state['proofs'],
            'error'  => $state['error'],
            'lines'  => $this->quoteLines((int)$state['link']['quote_id']),
            'flash'  => $_GET['done'] ?? null,

            /*
             * Whether this quote could become an order on the customer's say-so. The
             * page shows the second button only when it can, and the figures above it.
             */
            'ordering' => $this->proofs->orderReadiness((int)$state['link']['quote_id']),
            'problem'=> \App\Services\ProofError::words((string)($_GET['problem'] ?? '')),
        ]);
    }

    /** Approve, or ask for a change. One handler: they differ by a word and a rule. */
    public function respond(Request $request, Response $response, string $token = ''): Response
    {
        if (!CustomerAccounts::sameOrigin($request)) {
            return $this->view('proof.gone', ['title' => 'Proof not found'], 400);
        }

        /*
         * Three actions now, and the default is still 'change'. A posted value that is
         * not recognised must never fall through to approving something.
         */
        $action = match ($_POST['action'] ?? '') {
            'approve'       => 'approve',
            'approve_order' => 'approve_order',
            default         => 'change',
        };

        try {
            $result = $this->proofs->respond($token, $action, $_POST, $this->ip($request));
        } catch (\PDOException $e) {
            throw $e;
        } catch (\App\Services\ProofError $e) {
            // No session on a public page, so the reason travels as a code and the page
            // turns it back into words. The customer's own text never goes in the URL.
            return $response->redirect('/proof/' . urlencode($token) . '?problem=' . $e->reason);
        } catch (\RuntimeException) {
            return $response->redirect('/proof/' . urlencode($token) . '?problem=gone');
        }

        (new \App\Services\ProofNotifier())->tell($result);

        return $response->redirect('/proof/' . urlencode($token) . '?done=' . $result['action']);
    }

    /**
     * The quote's own lines and total, shown on the proof page.
     *
     * Chip, 3 Dec 2026: "The proof will be attached to the quote which will have a
     * price, so you can bring that price in, or even show them the quote." They are
     * looking at the drawing they are about to pay for; hiding the number is the odd
     * behaviour.
     */
    private function quoteLines(int $quoteId): array
    {
        return Database::select("
            SELECT description, qty, unit_price, line_total
            FROM quote_line_items
            WHERE quote_id = ?
            ORDER BY sort_order, id
        ", [$quoteId]);
    }

    private function ip(Request $request): ?string
    {
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;

        return is_string($ip) ? substr($ip, 0, 45) : null;
    }
}
