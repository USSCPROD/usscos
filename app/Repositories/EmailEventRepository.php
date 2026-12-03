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

    /**
     * Every address that has failed, worst first.
     *
     * Grouped by address rather than listed by message, because one address failing
     * eleven times is one problem to fix and not eleven things to read. hpi@usscproducts
     * .com — the owner of the company — was exactly this shape: a single wrong setting on
     * one mailbox, showing up as a steady trickle of individually unremarkable failures.
     */
    public function failingAddresses(int $limit = 200): array
    {
        $kinds = implode(',', array_fill(0, count(self::FAILURES), '?'));

        return Database::select("
            SELECT recipient,
                   COUNT(*)      AS failures,
                   MAX(created_at) AS last_at,
                   MIN(created_at) AS first_at,
                   SUM(event = 'bounce' AND bounce_type = 'hard') AS hard_bounces,
                   SUM(event = 'spam')   AS complaints,
                   SUM(event = 'reject') AS rejects,
                   -- Ordered by created_at and THEN id, to match MAX(created_at) above.
                   -- Ordering by id alone is right only while events arrive in the order
                   -- they happened, and a provider retrying a webhook for 48 hours is a
                   -- standing reason they will not. The row would then show one event's
                   -- time beside another event's reason, and nothing on screen would say so.
                   SUBSTRING_INDEX(GROUP_CONCAT(reason ORDER BY created_at DESC, id DESC SEPARATOR '||'), '||', 1) AS last_reason,
                   SUBSTRING_INDEX(GROUP_CONCAT(event  ORDER BY created_at DESC, id DESC SEPARATOR '||'), '||', 1) AS last_event,
                   SUBSTRING_INDEX(GROUP_CONCAT(COALESCE(bounce_type,'') ORDER BY created_at DESC, id DESC SEPARATOR '||'), '||', 1) AS last_bounce_type
              FROM email_events
             WHERE event IN ($kinds) AND recipient IS NOT NULL AND recipient <> ''
             GROUP BY recipient
             ORDER BY last_at DESC
             LIMIT " . max(1, min(500, $limit)),
            self::FAILURES
        );
    }

    /**
     * Who these addresses belong to, so a failure names a person rather than a string.
     *
     * An address nobody here recognises is still worth showing — it is usually a customer
     * contact typed into a form — so a miss is a miss and not a reason to hide the row.
     */
    public function whoseAddresses(array $emails): array
    {
        $list = array_values(array_unique(array_filter(array_map('strval', $emails))));

        if ($list === []) {
            return [];
        }

        $in  = implode(',', array_fill(0, count($list), '?'));
        $out = [];

        $sources = [
            'user'     => "SELECT email, TRIM(CONCAT(COALESCE(first_name,''), ' ', COALESCE(last_name,''))) AS name,
                                  CONCAT('/admin/users/', id) AS link, role AS detail
                             FROM users WHERE email IN ($in)",
            'customer' => "SELECT email, company_name AS name, CONCAT('/customers/', id) AS link, '' AS detail
                             FROM customers WHERE email IN ($in)",
            'lead'     => "SELECT email, company_name AS name, CONCAT('/leads/', id) AS link, status AS detail
                             FROM leads WHERE email IN ($in)",
        ];

        foreach ($sources as $kind => $sql) {
            foreach (Database::select($sql, $list) as $row) {
                $key = strtolower((string)$row['email']);

                // First match wins, and users are asked first: when an address is both a
                // login and a customer contact, the login is the one somebody can fix.
                if (!isset($out[$key])) {
                    $out[$key] = $row + ['kind' => $kind];
                }
            }
        }

        return $out;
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
