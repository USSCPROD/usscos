<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\AccessScope;

/**
 * The raw material for reorder reminders (migration 142).
 *
 * SQL only. Deciding what the numbers mean — whether there is enough history to guess
 * from, what the expected date is, whether it is due — is in ReorderService, because
 * those are business rules and this is a repository.
 */
final class ReorderRepository
{
    /**
     * Order history per customer, plus any override row.
     *
     * One query rather than one per customer: this feeds a queue over the whole book.
     * Voided invoices are excluded; an order that was cancelled never established a
     * rhythm.
     */
    public function historyForAll(?int $repId = null, string $search = ''): array
    {
        $params = [];
        // The purchase rule lives in PurchaseHistoryRepository; the status filters it
        // used to need are inside that fragment now.
        $where  = ['c.is_active = 1'];

        /*
         * "My accounts" filters on the SAME column the access rule uses. It used to
         * filter on customers.rep_id, which carries 11 rows against sales_rep_id's 280
         * — so a rep's own view was nearly empty while the "everyone" button beside it
         * showed all 4,000. $repId here is a sales_reps.id, not a user id.
         */
        if ($repId !== null) {
            $where[]          = 'c.sales_rep_id = :rep_id';
            $params['rep_id'] = $repId;
        }

            /*
             * The same access rule the rest of the app uses, applied here too.
             *
             * This screen used to filter on an unchecked `who` parameter, so a rep
             * could ask for everyone's accounts by changing the address bar — and it
             * filtered on customers.rep_id, which is the OLD column; ownership lives on
             * sales_rep_id. Both are fixed by asking AccessScope rather than
             * re-implementing the rule.
             */
        [$scopeSql, $scopeParams] = AccessScope::customerConditionNamed('c');
        if ($scopeSql !== '') {
            $where[] = $scopeSql;
            $params += $scopeParams;
        }

        if (trim($search) !== '') {
            $where[]          = 'c.company_name LIKE :search';
            $params['search'] = '%' . trim($search) . '%';
        }

        return Database::select(
            'SELECT c.id              AS customer_id,
                    c.company_name,
                    c.rep_id,
                    u.first_name      AS rep_first,
                    u.last_name       AS rep_last,
                    COUNT(*)          AS order_count,
                    MIN(i.dated)      AS first_order_date,
                    MAX(i.dated)      AS last_order_date,
                    AVG(i.amount)     AS avg_order_value,
                    r.expected_date, r.source, r.interval_days,
                    r.confirmed_with, r.confirmed_at,
                    r.snoozed_until, r.is_muted, r.notes
               FROM customers c
               JOIN (' . PurchaseHistoryRepository::EVENTS . ') i ON i.customer_id = c.id
          LEFT JOIN customer_reorders r ON r.customer_id = c.id
          LEFT JOIN users u ON u.id = c.rep_id
              WHERE ' . implode(' AND ', $where) . '
           GROUP BY c.id, c.company_name, c.rep_id, u.first_name, u.last_name,
                    r.expected_date, r.source, r.interval_days,
                    r.confirmed_with, r.confirmed_at, r.snoozed_until, r.is_muted, r.notes',
            $params
        );
    }


    /**
     * Which months each customer buys in, and on roughly which day.
     *
     * A mean gap describes a contractor who buys every six weeks. It cannot describe a
     * school that buys in March and August: the gaps alternate 153 and 212 days, and
     * their average lands in February, when the school never buys at all. This is the
     * raw material for saying "March and August" instead.
     *
     * One query for the whole book; the judgement about what counts as seasonal is in
     * ReorderService, because that is a business rule.
     */
    public function monthHistogram(?int $repId = null, string $search = ''): array
    {
        $params = [];
        // The purchase rule lives in PurchaseHistoryRepository; the status filters it
        // used to need are inside that fragment now.
        $where  = ['c.is_active = 1'];

        /*
         * "My accounts" filters on the SAME column the access rule uses. It used to
         * filter on customers.rep_id, which carries 11 rows against sales_rep_id's 280
         * — so a rep's own view was nearly empty while the "everyone" button beside it
         * showed all 4,000. $repId here is a sales_reps.id, not a user id.
         */
        if ($repId !== null) {
            $where[]          = 'c.sales_rep_id = :rep_id';
            $params['rep_id'] = $repId;
        }

        // Scoped like everything else: see historyForAll().
        [$scopeSql, $scopeParams] = AccessScope::customerConditionNamed('c');
        if ($scopeSql !== '') {
            $where[] = $scopeSql;
            $params += $scopeParams;
        }

        if (trim($search) !== '') {
            $where[]          = 'c.company_name LIKE :search';
            $params['search'] = '%' . trim($search) . '%';
        }

        $rows = Database::select(
            'SELECT c.id                        AS customer_id,
                    MONTH(i.dated)              AS month,
                    COUNT(*)                    AS orders,
                    ROUND(AVG(DAY(i.dated)))    AS typical_day,
                    COUNT(DISTINCT YEAR(i.dated)) AS years
               FROM customers c
               JOIN (' . PurchaseHistoryRepository::EVENTS . ') i ON i.customer_id = c.id
              WHERE ' . implode(' AND ', $where) . '
           GROUP BY c.id, MONTH(i.dated)',
            $params
        );

        // Keyed by customer so the service can read one account at a time.
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['customer_id']][(int)$row['month']] = [
                'orders'      => (int)$row['orders'],
                'typical_day' => max(1, min(28, (int)$row['typical_day'])),
                'years'       => (int)$row['years'],
            ];
        }

        return $out;
    }

    /** The same figures for one customer, for the panel on their page. */
    public function historyFor(int $customerId): ?array
    {
        // A rep must not read another rep's account by its number.
        if (!AccessScope::canSeeCustomer($customerId)) {
            return null;
        }

        $row = Database::selectOne(
            'SELECT c.id AS customer_id, c.company_name,
                    COUNT(i.dated) AS order_count,
                    MIN(i.dated)   AS first_order_date,
                    MAX(i.dated)   AS last_order_date,
                    AVG(i.amount)  AS avg_order_value,
                    r.expected_date, r.source, r.interval_days,
                    r.confirmed_with, r.confirmed_at,
                    r.snoozed_until, r.is_muted, r.notes
               FROM customers c
          LEFT JOIN (' . PurchaseHistoryRepository::EVENTS . ') i ON i.customer_id = c.id
          LEFT JOIN customer_reorders r ON r.customer_id = c.id
              WHERE c.id = ?
           GROUP BY c.id, c.company_name, r.expected_date, r.source, r.interval_days,
                    r.confirmed_with, r.confirmed_at, r.snoozed_until, r.is_muted, r.notes',
            [$customerId]
        );

        return $row === false ? null : $row;
    }

    /** Create or replace the override row for one customer. */
    public function save(int $customerId, array $d, ?int $userId): void
    {
        Database::update(
            'INSERT INTO customer_reorders
                (customer_id, expected_date, source, interval_days, confirmed_with,
                 confirmed_at, snoozed_until, is_muted, notes, updated_by, created_at, updated_at)
             VALUES
                (:customer_id, :expected_date, :source, :interval_days, :confirmed_with,
                 :confirmed_at, :snoozed_until, :is_muted, :notes, :updated_by, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                expected_date  = VALUES(expected_date),
                source         = VALUES(source),
                interval_days  = VALUES(interval_days),
                confirmed_with = VALUES(confirmed_with),
                confirmed_at   = VALUES(confirmed_at),
                snoozed_until  = VALUES(snoozed_until),
                is_muted       = VALUES(is_muted),
                notes          = VALUES(notes),
                updated_by     = VALUES(updated_by),
                updated_at     = NOW()',
            $d + ['customer_id' => $customerId, 'updated_by' => $userId]
        );
    }

    /** Snooze, mute or unmute without touching the date somebody set. */
    public function setFlag(int $customerId, ?string $snoozedUntil, ?bool $muted, ?int $userId): void
    {
        Database::update(
            'INSERT INTO customer_reorders
                (customer_id, snoozed_until, is_muted, updated_by, created_at, updated_at)
             VALUES (:customer_id, :snoozed_until, :is_muted, :updated_by, NOW(), NOW())
             ON DUPLICATE KEY UPDATE
                snoozed_until = COALESCE(:snoozed_until2, snoozed_until),
                is_muted      = COALESCE(:is_muted2, is_muted),
                updated_by    = VALUES(updated_by),
                updated_at    = NOW()',
            [
                'customer_id'    => $customerId,
                // Each value twice under two names: a named parameter may appear only
                // once per query.
                'snoozed_until'  => $snoozedUntil,
                'snoozed_until2' => $snoozedUntil,
                'is_muted'       => $muted === null ? 0 : ($muted ? 1 : 0),
                'is_muted2'      => $muted === null ? null : ($muted ? 1 : 0),
                'updated_by'     => $userId,
            ]
        );
    }
}
