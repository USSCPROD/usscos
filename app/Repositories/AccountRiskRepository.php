<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * The figures behind "we are losing this account" (no migration — all derived).
 *
 * SQL only. What counts as declining is a judgement and lives in AccountRiskService.
 */
final class AccountRiskRepository
{
    /**
     * The date everything is measured against.
     *
     * NOT today. The invoice history is a partial import that stops short of the
     * present, so measuring "the last 12 months" against today would show every
     * customer in the book as having stopped buying — which is true of the data and
     * false of the business.
     *
     * Anchoring on the most recent invoice we hold compares the latest year of real
     * trading against the year before it, which is the comparison somebody actually
     * wants. Once the real history is imported this lands on roughly today anyway, so
     * nothing has to change at cutover.
     */
    public function anchorDate(): string
    {
        $row = Database::selectOne(
            "SELECT MAX(invoice_date) AS d FROM invoices WHERE status <> 'void'"
        );

        return (string)($row['d'] ?? date('Y-m-d')) ?: date('Y-m-d');
    }

    /**
     * Two years either side of the anchor, per customer.
     *
     * One query for the whole book. Voided invoices are excluded throughout — an
     * order that was cancelled never counted as trade.
     */
    public function trends(string $anchor, ?int $repId = null, string $search = ''): array
    {
        $params = ['anchor' => $anchor, 'anchor2' => $anchor, 'anchor3' => $anchor, 'anchor4' => $anchor];
        $where  = ['c.is_active = 1', "i.status <> 'void'"];

        if ($repId !== null) {
            $where[]          = 'c.rep_id = :rep_id';
            $params['rep_id'] = $repId;
        }

        if (trim($search) !== '') {
            $where[]          = 'c.company_name LIKE :search';
            $params['search'] = '%' . trim($search) . '%';
        }

        /*
         * The anchor appears four times, so it is bound four times under four names:
         * a named parameter may appear only once per query.
         */
        return Database::select(
            'SELECT c.id   AS customer_id,
                    c.company_name,
                    c.rep_id,
                    u.first_name AS rep_first,
                    u.last_name  AS rep_last,

                    COUNT(i.id)         AS order_count,
                    MIN(i.invoice_date) AS first_order_date,
                    MAX(i.invoice_date) AS last_order_date,
                    SUM(i.total_amount) AS lifetime_revenue,

                    SUM(CASE WHEN i.invoice_date >  DATE_SUB(:anchor, INTERVAL 365 DAY)
                             THEN i.total_amount ELSE 0 END) AS revenue_recent,
                    SUM(CASE WHEN i.invoice_date <= DATE_SUB(:anchor2, INTERVAL 365 DAY)
                              AND i.invoice_date >  DATE_SUB(:anchor3, INTERVAL 730 DAY)
                             THEN i.total_amount ELSE 0 END) AS revenue_prior,

                    SUM(CASE WHEN i.invoice_date >  DATE_SUB(:anchor4, INTERVAL 365 DAY)
                             THEN 1 ELSE 0 END) AS orders_recent
               FROM customers c
               JOIN invoices i ON i.customer_id = c.id
          LEFT JOIN users u ON u.id = c.rep_id
              WHERE ' . implode(' AND ', $where) . '
           GROUP BY c.id, c.company_name, c.rep_id, u.first_name, u.last_name',
            $params
        );
    }
}
