<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * What counts as a purchase, in one place.
 *
 * THE RULE, decided 1 Dec 2026: a sales order IS a purchase — the customer has bought.
 * An invoice without a sales order behind it is also a purchase: counter sales, manual
 * corrections, and everything imported from QuickBooks, which is most of the history.
 * An invoice that DOES have a sales order behind it is the same purchase billed, and
 * counting it again would double every figure on the page.
 *
 *     purchase = sales order (not cancelled)
 *              + invoice with no sales order (not void)
 *
 * WHY THIS FILE EXISTS
 * --------------------
 * There were two definitions on one screen. The KPI strip counted orders plus
 * standalone invoices; the buying-pattern card, the top-products card, the revenue
 * chart and the at-risk banner counted invoices only. So a customer page could say
 * "7 orders, last activity 15 Nov" directly above "No order in 491 days", and a
 * customer who ordered last week read as lapsed. Nobody saw it until the first customer
 * had a sales order at all.
 *
 * One fragment, used by everything that asks when they last bought, how often, or what.
 */
final class PurchaseHistoryRepository
{
    /**
     * One row per purchase: customer_id, dated, amount, source, ref_id.
     *
     * Used as a subquery — `FROM (` . self::EVENTS . `) p`.
     */
    public const EVENTS = "
        SELECT so.customer_id, so.order_date AS dated, so.total_amount AS amount,
               'order' AS source, so.id AS ref_id
          FROM sales_orders so
         WHERE so.status <> 'cancelled'
        UNION ALL
        SELECT i.customer_id, i.invoice_date AS dated, i.total_amount AS amount,
               'invoice' AS source, i.id AS ref_id
          FROM invoices i
         WHERE i.status <> 'void'
           AND i.sales_order_id IS NULL";

    /**
     * The same, as line items — for what a customer actually buys.
     *
     * Quantities come from the order line where there is an order, and from the invoice
     * line only where no order exists, by the same rule.
     */
    public const EVENT_LINES = "
        SELECT so.customer_id, so.order_date AS dated, sol.product_id,
               sol.qty_ordered AS qty, sol.line_total
          FROM sales_order_line_items sol
          JOIN sales_orders so ON so.id = sol.sales_order_id
         WHERE so.status <> 'cancelled' AND sol.product_id IS NOT NULL
        UNION ALL
        SELECT i.customer_id, i.invoice_date AS dated, ili.product_id,
               ili.qty, ili.line_total
          FROM invoice_line_items ili
          JOIN invoices i ON i.id = ili.invoice_id
         WHERE i.status <> 'void' AND i.sales_order_id IS NULL AND ili.product_id IS NOT NULL";

    /** When they last bought, how often, and how much — for one customer. */
    public function summary(int $customerId): array
    {
        $row = Database::selectOne(
            'SELECT COUNT(*)       AS order_count,
                    MIN(p.dated)   AS first_order_date,
                    MAX(p.dated)   AS last_order_date,
                    SUM(p.amount)  AS lifetime_revenue,
                    AVG(p.amount)  AS avg_order_value
               FROM (' . self::EVENTS . ') p
              WHERE p.customer_id = ?',
            [$customerId]
        );

        return $row === false ? [] : $row;
    }

    /** What they buy most, by value. */
    public function topProducts(int $customerId, int $limit = 5): array
    {
        return Database::select(
            'SELECT p.id, p.sku, p.name, p.color,
                    SUM(l.qty)        AS total_qty,
                    SUM(l.line_total) AS total_revenue,
                    COUNT(*)          AS times_ordered,
                    MAX(l.dated)      AS last_ordered
               FROM (' . self::EVENT_LINES . ') l
               JOIN products p ON p.id = l.product_id
              WHERE l.customer_id = ?
           GROUP BY p.id, p.sku, p.name, p.color
           ORDER BY total_revenue DESC
              LIMIT ' . max(1, min(20, $limit)),
            [$customerId]
        );
    }

    /** Month by month for the last year. */
    public function revenueByMonth(int $customerId, int $months = 12): array
    {
        return Database::select(
            "SELECT DATE_FORMAT(p.dated, '%Y-%m') AS month,
                    SUM(p.amount) AS revenue,
                    COUNT(*)      AS orders
               FROM (" . self::EVENTS . ") p
              WHERE p.customer_id = ?
                AND p.dated >= DATE_SUB(CURDATE(), INTERVAL " . max(1, min(36, $months)) . " MONTH)
           GROUP BY DATE_FORMAT(p.dated, '%Y-%m')
           ORDER BY month",
            [$customerId]
        );
    }
}
