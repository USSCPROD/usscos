<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Mailer;
use App\Repositories\ArtworkRepository;
use App\Repositories\ProofLinkRepository;

/**
 * Online proof approval. Designed in docs/PROOF_APPROVAL.md, decided 3 December 2026.
 *
 * A customer gets one link per quote, opens it on whatever they have to hand, and either
 * approves the drawing or says what is wrong with it. No login: an account would exclude
 * exactly the customers this exists for — the ones with no way to send a signed proof
 * back, whose approval today is a phone call that leaves nothing behind.
 *
 * WHAT THE LINK PROVES is possession of the address it was sent to, not identity.
 * Everything recorded here is written to be read that way: the address, the name they
 * typed, the time, the IP. Nothing claims a signature. A record that overclaims is worth
 * nothing the first time somebody tests it.
 */
class ProofApprovalService
{
    public function __construct(
        private ProofLinkRepository $links = new ProofLinkRepository(),
        private ArtworkRepository $artwork = new ArtworkRepository(),
        private Mailer $mailer = new Mailer(),
    ) {
    }

    /**
     * Create or reuse the link, and email it to the customer.
     *
     * Returns whether the EMAIL went out. The link exists either way, and the quote page
     * shows it so it can be sent by hand — a mail provider having a bad afternoon should
     * not block a job.
     */
    public function sendTo(int $quoteId, string $email): bool
    {
        $quote = Database::selectOne(
            'SELECT q.id, q.quote_number, q.sales_order_id,
                    COALESCE(c.company_name, l.company_name) AS company_name,
                    TRIM(CONCAT(COALESCE(u.first_name, \'\'), \' \', COALESCE(u.last_name, \'\'))) AS author_name,
                    u.email AS author_email
               FROM quotes q
               LEFT JOIN customers c ON c.id = q.customer_id
               LEFT JOIN leads l     ON l.id = q.lead_id
               LEFT JOIN users u     ON u.id = q.created_by
              WHERE q.id = ?',
            [$quoteId]
        );

        if ($quote === false) {
            throw new \RuntimeException('Quote not found.');
        }

        $owner = $quote['sales_order_id']
            ? BinderOwner::order((int)$quote['sales_order_id'])
            : BinderOwner::quote($quoteId);

        // Sending a proof link with no proof on it wastes the customer's goodwill and
        // ours: they open it, find nothing, and ring up to ask what it was.
        if ($this->artwork->forOwner($owner) === []) {
            throw new \RuntimeException('There is no artwork on this quote yet — upload the proof first.');
        }

        $link = $this->linkFor($quoteId, $email);
        $url  = $this->urlFor((string)$link['token']);

        $sent = $this->mailer->send(
            $email,
            'Please check your proof — quote ' . $quote['quote_number'] . ' · US Specialty Coatings',
            $this->invitation($quote, $url, $email),
            trim((string)($quote['author_name'] ?? '')) ?: 'US Specialty Coatings',
            trim((string)($quote['author_email'] ?? '')) ?: ''
        );

        // Which send this was, so a bounce arriving minutes later can name the proof it
        // belongs to rather than only the address. See docs/EMAIL_EVENTS.md.
        if ($sent) {
            $this->links->setEmailId((int)$link['id'], $this->mailer->getLastMessageId());
        }

        if (!$sent) {
            Logger::error('Proof link email failed', [
                'quote' => $quote['quote_number'],
                'to'    => $email,
                'why'   => $this->mailer->getLastError(),
            ]);
        }

        return $sent;
    }

    public function urlFor(string $token): string
    {
        return rtrim((string)($_ENV['APP_URL'] ?? 'https://os.usscos.com'), '/') . '/proof/' . $token;
    }

    /** The email the customer gets. Short, because the page does the work. */
    private function invitation(array $quote, string $url, string $to): string
    {
        $e = static fn ($v): string => htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');

        return '<p>Hello,</p>'
            . '<p>Your proof for quote <strong>' . $e($quote['quote_number']) . '</strong> is ready to check.</p>'
            . '<p><a href="' . $e($url) . '" style="display:inline-block;padding:12px 20px;'
            . 'background:#0A3D91;color:#fff;border-radius:6px;text-decoration:none;font-weight:600">'
            . 'View and approve your proof</a></p>'
            . '<p>You can look at it on your phone, download or print it, and either approve it '
            . 'or tell us what needs changing. There is nothing to sign and no account to create.</p>'
            . '<p style="color:#6b7280;font-size:.9em">If the button does not work, copy this into '
            . 'your browser:<br>' . $e($url) . '</p>'
            . '<p style="color:#6b7280;font-size:.9em">Sent to ' . $e($to)
            . ' by ' . $e($quote['author_name'] ?: 'US Specialty Coatings') . '.</p>';
    }

    /**
     * Start a link for a quote, or reuse the live one.
     *
     * Reused deliberately: sending a second proof should not strand the link the
     * customer already has in their inbox, and two live links for one quote is two
     * answers waiting to disagree.
     */
    public function linkFor(int $quoteId, string $sentTo, ?int $userId = null): array
    {
        $existing = $this->links->forQuote($quoteId);

        if ($existing !== null && $existing['revoked_at'] === null) {
            return $existing;
        }

        $token = bin2hex(random_bytes(32));
        $this->links->create($quoteId, $token, $sentTo, $userId ?? Auth::id());

        return $this->links->forQuote($quoteId) ?? throw new \RuntimeException('Could not create the link.');
    }

    /**
     * What the customer sees, or the reason they cannot see it.
     *
     * @return array{link:array, proofs:list<array>, error:?string}
     */
    public function open(string $token, ?string $ip): array
    {
        $link = $this->links->findByToken($token);

        if ($link === null) {
            throw new \RuntimeException('not-found');
        }

        if ($link['revoked_at'] !== null) {
            return ['link' => $link, 'proofs' => [], 'error' => 'withdrawn'];
        }

        $this->links->markOpened((int)$link['id'], $ip);

        return ['link' => $link, 'proofs' => $this->proofsFor($link), 'error' => null];
    }

    /**
     * The proofs on a quote, each with the revision that is current RIGHT NOW.
     *
     * The page always shows the latest version of each drawing. Chip, 3 Dec 2026, on
     * going back to an earlier one: "that will have to be something they let us know in
     * writing (in the change box)". A page of Approve buttons, one per revision, is how
     * the wrong one gets approved by a mis-tap — and afterwards a mis-tap is
     * indistinguishable from a decision.
     */
    private function proofsFor(array $link): array
    {
        $owner = $link['sales_order_id']
            ? BinderOwner::order((int)$link['sales_order_id'])
            : BinderOwner::quote((int)$link['quote_id']);

        return $this->artwork->forOwner($owner);
    }

    /**
     * Record an approval, or a request for a change.
     *
     * @param  'approve'|'change' $action
     * @throws \RuntimeException with a message intended for the customer
     */
    public function respond(string $token, string $action, array $input, ?string $ip = null): array
    {
        $link = $this->links->findByToken($token);

        if ($link === null || $link['revoked_at'] !== null) {
            throw new ProofError(ProofError::GONE, ProofError::words(ProofError::GONE));
        }

        $name = trim((string)($input['respondent_name'] ?? ''));

        if ($name === '') {
            throw new ProofError(ProofError::NAME, ProofError::words(ProofError::NAME));
        }

        $revisionId = (int)($input['revision_id'] ?? 0);
        $revision   = $this->artwork->findRevision($revisionId);

        if ($revision === null) {
            throw new ProofError(ProofError::GONE, ProofError::words(ProofError::GONE));
        }

        $this->assertBelongsToLink($revision, $link);

        /*
         * Approving a drawing that has been superseded is the one failure here that
         * produces a wrong stencil with a clean-looking approval on it. The page shows
         * the current revision, but a stale tab or a back button can submit an old one,
         * so it is checked again at the moment it matters rather than trusted from the
         * form.
         */
        $current = $this->artwork->revisionsFor((int)$revision['artwork_id'])[0] ?? null;

        if ($current === null || (int)$current['id'] !== $revisionId) {
            throw new ProofError(ProofError::STALE, ProofError::words(ProofError::STALE));
        }

        if ($action === 'approve') {
            $this->artwork->decide($revisionId, 'approved', [
                'source'  => 'customer_portal',
                'user_id' => null,          // nobody at USSC decided this one
                'name'    => $name,
                'note'    => trim((string)($input['body'] ?? '')) ?: null,
            ]);

            $this->links->recordResponse(
                (int)$link['id'], $revisionId, 'approved',
                trim((string)($input['body'] ?? '')) ?: null, $name, $ip
            );

            return ['action' => 'approved', 'link' => $link, 'revision' => $revision, 'name' => $name];
        }

        $body = trim((string)($input['body'] ?? ''));

        // Chip, 3 Dec 2026: "Request a change, must state a reason." A rejection with no
        // reason turns into a phone call to find out what was wrong, which is the call
        // this whole feature exists to avoid.
        if ($body === '') {
            throw new ProofError(ProofError::REASON, ProofError::words(ProofError::REASON));
        }

        $this->artwork->decide($revisionId, 'rejected', [
            'source'  => 'customer_portal',
            'user_id' => null,
            'name'    => $name,
            'note'    => $body,
        ]);

        $this->links->recordResponse((int)$link['id'], $revisionId, 'change_requested', $body, $name, $ip);

        return ['action' => 'change_requested', 'link' => $link, 'revision' => $revision, 'name' => $name, 'body' => $body];
    }

    /**
     * The revision has to be one of the ones this link is for.
     *
     * Without this, any valid token would approve any revision id typed into the form —
     * the token says which quote you are allowed to answer for, and nothing else should
     * be taken from the request.
     */
    private function assertBelongsToLink(array $revision, array $link): void
    {
        $artwork = $this->artwork->findArtwork((int)$revision['artwork_id']);

        $ownedByQuote = $artwork !== null && (int)($artwork['quote_id'] ?? 0) === (int)$link['quote_id'];
        $ownedByOrder = $artwork !== null && $link['sales_order_id'] !== null
            && (int)($artwork['sales_order_id'] ?? 0) === (int)$link['sales_order_id'];

        if (!$ownedByQuote && !$ownedByOrder) {
            throw new ProofError(ProofError::WRONG, ProofError::words(ProofError::WRONG));
        }
    }

    public function responsesForQuote(int $quoteId): array
    {
        return $this->links->responsesForQuote($quoteId);
    }

    public function linkForQuote(int $quoteId): ?array
    {
        return $this->links->forQuote($quoteId);
    }

    public function revoke(int $linkId): void
    {
        $this->links->revoke($linkId, Auth::id());
    }
}
