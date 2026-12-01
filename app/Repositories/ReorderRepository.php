<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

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
        $where  = ['c.is_active = 1', "i.status <> 'void'"];

        if ($repId !== null) {
            $where[]         = 'c.rep_id = :rep_id';
            $params['rep_id'] = $repId;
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
                    COUNT(i.id)       AS order_count,
                    MIN(i.invoice_date) AS first_order_date,
                    MAX(i.invoice_date) AS last_order_date,
                    AVG(i.total_amount) AS avg_order_value,
                    r.expected_date, r.source, r.interval_days,
                    r.confirmed_with, r.confirmed_at,
                    r.snoozed_until, r.is_muted, r.notes
               FROM customers c
               JOIN invoices i ON i.customer_id = c.id
          LEFT JOIN customer_reorders r ON r.customer_id = c.id
          LEFT JOIN users u ON u.id = c.rep_id
              WHERE ' . implode(' AND ', $where) . '
           GROUP BY c.id, c.company_name, c.rep_id, u.first_name, u.last_name,
                    r.expected_date, r.source, r.interval_days,
                    r.confirmed_with, r.confirmed_at, r.snoozed_until, r.is_muted, r.notes',
            $params
        );
    }

    /** The same figures for one customer, for the panel on their page. */
    public function historyFor(int $customerId): ?array
    {
        $row = Database::selectOne(
            'SELECT c.id AS customer_id, c.company_name,
                    COUNT(i.id) AS order_count,
                    MIN(i.invoice_date) AS first_order_date,
                    MAX(i.invoice_date) AS last_order_date,
                    AVG(i.total_amount) AS avg_order_value,
                    r.expected_date, r.source, r.interval_days,
                    r.confirmed_with, r.confirmed_at,
                    r.snoozed_until, r.is_muted, r.notes
               FROM customers c
          LEFT JOIN invoices i ON i.customer_id = c.id AND i.status <> \'void\'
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
