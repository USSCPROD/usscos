<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * What the mail provider told us happened after we pressed send.
 *
 * See docs/EMAIL_EVENTS.md. Kept for all outbound mail, not only proofs: the webhook
 * receives everything whether or not it is stored, and "did that invoice ever arrive" is
 * the same question asked about a different document.
 */
class EmailEventRepository
{
    /** Events that mean the message did not reach the person. */
    public const FAILURES = ['bounce', 'spam', 'reject'];

    public function record(array $e): int
    {
        Database::statement('
            INSERT INTO email_events
                (email_id, event, bounce_type, recipient, subject, reason, remote_host, occurred_at, payload)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ', [
            $e['email_id'] ?: null,
            $e['event'],
            $e['bounce_type'] ?: null,
            $e['recipient'] ?: null,
            $e['subject'] ?: null,
            $e['reason'] ?: null,
            $e['remote_host'] ?: null,
            $e['occurred_at'] ?: null,
            $e['payload'] ?: null,
        ]);

        return (int)Database::connection()->lastInsertId();
    }

    /**
     * The latest failure for each of these sends, keyed by email_id.
     *
     * Only failures: a delivered or opened event is interesting in a log and noise on a
     * screen whose job is to show what needs chasing.
     */
    public function failuresByEmailId(array $emailIds): array
    {
        $ids = array_values(array_filter(array_map('strval', $emailIds), static fn ($v): bool => $v !== ''));

        if ($ids === []) {
            return [];
        }

        $in    = implode(',', array_fill(0, count($ids), '?'));
        $kinds = implode(',', array_fill(0, count(self::FAILURES), '?'));

        $rows = Database::select("
            SELECT * FROM email_events
             WHERE email_id IN ($in) AND event IN ($kinds)
             ORDER BY id
        ", array_merge($ids, self::FAILURES));

        // Last one wins: a soft bounce that later hard-bounces should read as the worse
        // of the two, and the later event is the one that is still true.
        $byId = [];
        foreach ($rows as $row) {
            $byId[(string)$row['email_id']] = $row;
        }

        return $byId;
    }

    /** Recent failures, whatever they were about — the whole-account view. */
    public function recentFailures(int $limit = 100): array
    {
        $kinds = implode(',', array_fill(0, count(self::FAILURES), '?'));

        return Database::select("
            SELECT * FROM email_events
             WHERE event IN ($kinds)
             ORDER BY id DESC
             LIMIT " . max(1, min(500, $limit)),
            self::FAILURES
        );
    }
}
