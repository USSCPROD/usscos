<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Services\AccessScope;

/**
 * The figures behind "we are losing this account" (no migration — all derived).
 *
 * SQL only. What counts as declining is a judgement and lives in AccountRiskService.
 */
final class AccountRiskRepository
{
    /** A month counts as real trading at this share of a median month. */
    private const DENSE_MONTH_SHARE = 0.4;

    /**
     * The date everything is measured against.
     *
     * NOT today. The invoice history is a partial import that stops short of the
     * present, so measuring "the last 12 months" against today would show every
     * customer in the book as having stopped buying — which is true of the data and
     * false of the business.
     *
     * Anchoring on the last month of real trading compares the latest full year
     * against the year before it, which is the comparison somebody actually wants.
     * Once the real history is imported this lands on roughly today anyway, so nothing
     * has to change at cutover.
     */
    public function anchorDate(): string
    {
        /*
         * Not MAX(invoice_date) either. The last invoice in the system is a straggler:
         * the import runs to June 2026 at about 1,500 invoices a month, and the months
         * after it hold a dozen each — orders raised in USSCOS itself, plus a few late
         * rows. Anchoring on the newest of those put half a year of near-empty months
         * inside the "last 12 months", so every account in the book read as spending
         * 40% less and going quiet, which is a fact about the import and nothing else.
         *
         * So anchor on the end of the DENSE data: the most recent month holding a
         * respectable share of a normal month's trade. Once real history is imported
         * this is simply the current month and the rule stops mattering.
         */
        $months = Database::select(
            "SELECT DATE_FORMAT(p.dated, '%Y-%m-01') AS m, COUNT(*) AS n
               FROM (" . PurchaseHistoryRepository::EVENTS . ") p
           GROUP BY DATE_FORMAT(p.dated, '%Y-%m-01')
           ORDER BY m"
        );

        if (!$months) {
            return date('Y-m-d');
        }

        /*
         * The yardstick is a typical BUSY month, not a typical month. Taking the median
         * across every month in the file includes the thin early years and the tail,
         * which dragged the median down far enough that a 19-invoice month cleared the
         * bar — and the anchor stayed where it should not have been.
         */
        $counts = array_map(static fn ($r) => (int)$r['n'], $months);
        rsort($counts);
        $busiest = array_slice($counts, 0, 12);
        $median  = $busiest[(int)floor((count($busiest) - 1) / 2)];

        // A month has to carry at least this much of a median month to count as real
        // trading rather than a tail.
        $floor = max(1, (int)round($median * self::DENSE_MONTH_SHARE));

        for ($i = count($months) - 1; $i >= 0; $i--) {
            if ((int)$months[$i]['n'] >= $floor) {
                // The last day of that month.
                return (new \DateTimeImmutable((string)$months[$i]['m']))
                    ->modify('last day of this month')
                    ->format('Y-m-d');
            }
        }

        return (string)$months[count($months) - 1]['m'];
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
        // The purchase rule, and its status filters, live in PurchaseHistoryRepository.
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
         * The same access rule the rest of the app uses. Without it a rep could ask
         * for everyone's accounts by changing `who` in the address bar — and this page
         * carries revenue figures for the whole book.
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

                    COUNT(*)       AS order_count,
                    MIN(i.dated)   AS first_order_date,
                    MAX(i.dated)   AS last_order_date,
                    SUM(i.amount)  AS lifetime_revenue,

                    SUM(CASE WHEN i.dated >  DATE_SUB(:anchor, INTERVAL 365 DAY)
                             THEN i.amount ELSE 0 END) AS revenue_recent,
                    SUM(CASE WHEN i.dated <= DATE_SUB(:anchor2, INTERVAL 365 DAY)
                              AND i.dated >  DATE_SUB(:anchor3, INTERVAL 730 DAY)
                             THEN i.amount ELSE 0 END) AS revenue_prior,

                    SUM(CASE WHEN i.dated >  DATE_SUB(:anchor4, INTERVAL 365 DAY)
                             THEN 1 ELSE 0 END) AS orders_recent
               FROM customers c
               JOIN (" . PurchaseHistoryRepository::EVENTS . ") i ON i.customer_id = c.id
          LEFT JOIN users u ON u.id = c.rep_id
              WHERE ' . implode(' AND ', $where) . '
           GROUP BY c.id, c.company_name, c.rep_id, u.first_name, u.last_name',
            $params
        );
    }
}
