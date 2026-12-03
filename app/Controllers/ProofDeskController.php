<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Repositories\EmailEventRepository;
use App\Repositories\ProofLinkRepository;
use App\Services\AccessScope;

/**
 * The staff side of proof approval: the chase list, and the printable approval.
 *
 * Phase 2 of docs/PROOF_APPROVAL.md. Phase 1 can answer "where is this proof" one quote
 * at a time, which works right up until nobody thinks to ask — and the proof that goes
 * quiet is precisely the one nobody thinks to ask about. These two screens are the
 * difference between a feature that records approvals and one that chases them.
 */
class ProofDeskController extends Controller
{
    private ProofLinkRepository $links;

    public function __construct()
    {
        parent::__construct();
        $this->links = new ProofLinkRepository();
    }

    /**
     * Everything out for approval, sorted by what needs a phone call first.
     *
     * Three buckets, and the order matters: never opened is the one with a deadline
     * behind it (an email that did not arrive looks exactly like a customer thinking it
     * over, and you find out when the job is late), opened-but-silent is a nudge, and
     * answered is just the record.
     */
    public function index(Request $request, Response $response): Response
    {
        // "Whose work is this", not "whose accounts are these" — a proof belongs to
        // whoever wrote the quote, which is also who hears back about it.
        $mine = AccessScope::seesOnlyAssignedWork() ? Auth::id() : null;
        $rows = $this->links->queue($mine);

        /*
         * What the mail provider said about each invitation. Without this, a proof whose
         * email bounced is indistinguishable from one the customer has not opened yet —
         * two situations that need opposite responses and look identical from here.
         */
        $failures = (new EmailEventRepository())->failuresByEmailId(
            array_map(static fn (array $r): string => (string)($r['email_id'] ?? ''), $rows)
        );

        $buckets = self::sort($rows, $failures);

        return $this->view('proofs.index', [
            'title'   => 'Proofs out for approval',
            'bounced' => $buckets['bounced'],
            'unseen'  => $buckets['unseen'],
            'silent'  => $buckets['silent'],
            'done'    => $buckets['done'],
            'mine'    => $mine !== null,
        ]);
    }

    /**
     * Which bucket each link belongs in, and in what order.
     *
     * Static and pure so it can be tested on its own: this is the judgement on the
     * screen, and getting it wrong means somebody chases the wrong customer or does not
     * chase the right one.
     *
     * @param  array<string, array> $failures keyed by the provider's email_id
     * @return array{bounced: list<array>, unseen: list<array>, silent: list<array>, done: list<array>}
     */
    public static function sort(array $rows, array $failures = []): array
    {
        $out = ['bounced' => [], 'unseen' => [], 'silent' => [], 'done' => []];

        foreach ($rows as $row) {
            $row['failure'] = $failures[(string)($row['email_id'] ?? '')] ?? null;

            if ($row['failure'] !== null && (int)$row['response_count'] === 0) {
                // A bounce that was answered anyway is history, not a problem: they got
                // it some other way. Only an unanswered one needs somebody to act.
                $out['bounced'][] = $row;
            } elseif ((int)$row['response_count'] > 0) {
                $out['done'][] = $row;
            } elseif ($row['opened_at'] === null) {
                $out['unseen'][] = $row;
            } else {
                $out['silent'][] = $row;
            }
        }

        // Waiting longest first in the three waiting buckets: that is the chase order.
        // The answered list stays newest first, because there it is a record, not a queue.
        $oldestFirst = static fn (array $a, array $b): int => strcmp((string)$a['sent_at'], (string)$b['sent_at']);
        usort($out['bounced'], $oldestFirst);
        usort($out['unseen'], $oldestFirst);
        usort($out['silent'], $oldestFirst);

        return $out;
    }

    /**
     * One answer, on a page built to be printed and filed.
     *
     * The live link always shows the CURRENT drawing, so it can never serve as the
     * record of what was agreed — a later revision silently changes what it shows. This
     * sheet is frozen: it names the exact revision, and says in plain words what the
     * approval does and does not prove.
     */
    public function sheet(Request $request, Response $response, string $id = ''): Response
    {
        $row = $this->links->findResponse((int)$id);

        if ($row === null) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (AccessScope::seesOnlyAssignedWork()) {
            $queue = $this->links->queue(Auth::id());
            $own   = false;

            foreach ($queue as $q) {
                if ((int)$q['quote_id'] === (int)$row['quote_id']) {
                    $own = true;
                    break;
                }
            }

            if (!$own) {
                return $this->view('errors.404', ['title' => 'Not Found'], 404);
            }
        }

        return $this->view('proofs.sheet', [
            'title' => 'Approval — ' . $row['quote_number'],
            'r'     => $row,
        ]);
    }
}
