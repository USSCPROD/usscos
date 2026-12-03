<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/** Proof approval links, and what came back through them. See docs/PROOF_APPROVAL.md. */
class ProofLinkRepository
{
    public function create(int $quoteId, string $token, string $sentTo, ?int $sentBy): int
    {
        Database::statement(
            "INSERT INTO proof_links (quote_id, token, sent_to, sent_by) VALUES (?, ?, ?, ?)",
            [$quoteId, $token, $sentTo, $sentBy]
        );

        return (int)Database::connection()->lastInsertId();
    }

    /**
     * The live link for a token.
     *
     * A revoked link is returned rather than hidden, so the page can say "this link has
     * been withdrawn, ring us" instead of showing a stranger a bare 404 and leaving them
     * to guess whether they typed it wrong.
     */
    public function findByToken(string $token): ?array
    {
        $row = Database::selectOne("
            SELECT l.*, q.quote_number, q.customer_id, q.lead_id, q.sales_order_id,
                   q.total_amount, q.subtotal, q.tax_amount, q.discount_amount,
                   q.quote_date, q.expiry_date, q.status AS quote_status,
                   COALESCE(c.company_name, le.company_name) AS company_name,
                   TRIM(CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,''))) AS author_name,
                   u.email AS author_email
            FROM proof_links l
            JOIN quotes q    ON q.id = l.quote_id
            LEFT JOIN customers c ON c.id = q.customer_id
            LEFT JOIN leads le    ON le.id = q.lead_id
            -- Who wrote the quote, not who is credited for it. Chip, 3 Dec 2026: the
            -- approval goes to whoever wrote the quote the file is attached to.
            LEFT JOIN users u     ON u.id = q.created_by
            WHERE l.token = ?
        ", [$token]);

        return $row === false ? null : $row;
    }

    /** The current link for a quote, if one was ever sent. */
    public function forQuote(int $quoteId): ?array
    {
        $row = Database::selectOne("
            SELECT l.*,
                   TRIM(CONCAT(COALESCE(u.first_name,''), ' ', COALESCE(u.last_name,''))) AS sent_by_name
            FROM proof_links l
            LEFT JOIN users u ON u.id = l.sent_by
            WHERE l.quote_id = ?
            ORDER BY l.id DESC
            LIMIT 1
        ", [$quoteId]);

        return $row === false ? null : $row;
    }

    /**
     * Note that somebody opened it.
     *
     * opened_at keeps the FIRST open and opened_count counts them all: "sent Tuesday,
     * opened Tuesday, no answer" is a different conversation from "never opened", which
     * is usually a spam folder.
     */
    public function markOpened(int $linkId, ?string $ip): void
    {
        Database::statement("
            UPDATE proof_links
               SET opened_at      = COALESCE(opened_at, NOW()),
                   opened_count   = opened_count + 1,
                   last_opened_ip = ?
             WHERE id = ?
        ", [$ip, $linkId]);
    }

    public function revoke(int $linkId, ?int $userId): void
    {
        Database::statement(
            "UPDATE proof_links SET revoked_at = NOW(), revoked_by = ? WHERE id = ? AND revoked_at IS NULL",
            [$userId, $linkId]
        );
    }

    public function recordResponse(int $linkId, int $revisionId, string $action, ?string $body, string $name, ?string $ip): int
    {
        Database::statement("
            INSERT INTO proof_responses (proof_link_id, revision_id, action, body, respondent_name, respondent_ip)
            VALUES (?, ?, ?, ?, ?, ?)
        ", [$linkId, $revisionId, $action, $body, $name, $ip]);

        return (int)Database::connection()->lastInsertId();
    }

    /** Everything that came back on a quote's links, newest first. */
    public function responsesForQuote(int $quoteId): array
    {
        return Database::select("
            SELECT r.*, l.sent_to, a.title AS artwork_title, rev.revision_no
            FROM proof_responses r
            JOIN proof_links l            ON l.id = r.proof_link_id
            JOIN job_artwork_revisions rev ON rev.id = r.revision_id
            JOIN job_artwork a             ON a.id = rev.artwork_id
            WHERE l.quote_id = ?
            ORDER BY r.created_at DESC, r.id DESC
        ", [$quoteId]);
    }

    /** What came back about one revision — shown on the artwork panel itself. */
    public function responsesForRevisions(array $revisionIds): array
    {
        if ($revisionIds === []) {
            return [];
        }

        $in   = implode(',', array_fill(0, count($revisionIds), '?'));
        $rows = Database::select("
            SELECT r.*, l.sent_to
            FROM proof_responses r
            JOIN proof_links l ON l.id = r.proof_link_id
            WHERE r.revision_id IN ($in)
            ORDER BY r.created_at, r.id
        ", array_map('intval', $revisionIds));

        $byRevision = [];
        foreach ($rows as $row) {
            $byRevision[(int)$row['revision_id']][] = $row;
        }

        return $byRevision;
    }
}
