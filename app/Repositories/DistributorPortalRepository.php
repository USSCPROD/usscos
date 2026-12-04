<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * The orders a distributor placed, and the addresses they went to.
 *
 * Every method here takes the customer id as an argument rather than reading it from the
 * session. That is on purpose: a query that fetches its own idea of who is asking is a
 * query nobody can test, and this is the one repository where getting it wrong shows one
 * company another company's orders.
 *
 * There is no customer record behind a ship-to. The people a distributor sells to exist
 * as `sales_orders.ship_name` and the address beside it and nowhere else - so the search
 * here is a search of those columns, not a join to anything.
 */
class DistributorPortalRepository
{
    /**
     * One page of the distributor's orders, newest first.
     *
     * @param string $search matched against the ship-to name, city and the order number
     * @return array{rows:list<array<string,mixed>>, total:int}
     */
    public function orders(int $customerId, string $search = '', int $limit = 50, int $offset = 0): array
    {
        $where  = ['so.customer_id = :customer'];
        $params = [':customer' => $customerId];

        $search = trim($search);

        if ($search !== '') {
            /*
             * Named parameters may appear only once per query in this codebase's PDO
             * setup, so the same term is bound under four names rather than reused.
             */
            $where[] = '(so.ship_name LIKE :q1 OR so.ship_city LIKE :q2'
                     . ' OR so.so_number LIKE :q3 OR so.po_number LIKE :q4)';

            foreach (['q1', 'q2', 'q3', 'q4'] as $key) {
                $params[':' . $key] = '%' . $search . '%';
            }
        }

        $clause = implode(' AND ', $where);

        $total = Database::selectOne(
            "SELECT COUNT(*) AS n FROM sales_orders so WHERE {$clause}",
            $params
        );

        $rows = Database::select(
            "SELECT so.id, so.so_number, so.po_number, so.status, so.order_date,
                    so.shipped_date, so.total_amount,
                    so.ship_name, so.ship_city, so.ship_state,
                    (SELECT COUNT(*) FROM sales_order_line_items li
                      WHERE li.sales_order_id = so.id) AS line_count
               FROM sales_orders so
              WHERE {$clause}
           ORDER BY so.order_date DESC, so.id DESC
              LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        return [
            'rows'  => $rows,
            'total' => $total === false ? 0 : (int)$total['n'],
        ];
    }

    /**
     * One order, but only if it belongs to this distributor.
     *
     * The customer id is part of the WHERE rather than checked afterwards. A check after
     * the fetch is one early `return` away from being skipped, and the failure is
     * silent: the wrong company's order renders perfectly.
     */
    public function order(int $customerId, int $orderId): ?array
    {
        $row = Database::selectOne(
            "SELECT so.*, sv.name AS ship_via_name
               FROM sales_orders so
          LEFT JOIN ship_via sv ON sv.id = so.ship_via_id
              WHERE so.id = :id AND so.customer_id = :customer
              LIMIT 1",
            [':id' => $orderId, ':customer' => $customerId]
        );

        return $row === false ? null : $row;
    }

    /**
     * The lines on an order.
     *
     * Deliberately no cost, no margin and no internal note - this is read by another
     * company. What they are owed is what they ordered, what has shipped and what it
     * cost them.
     *
     * @return list<array<string,mixed>>
     */
    public function lines(int $orderId): array
    {
        return Database::select(
            "SELECT li.description, li.qty_ordered, li.qty_shipped,
                    li.unit_price, li.line_total,
                    p.sku
               FROM sales_order_line_items li
          LEFT JOIN products p ON p.id = li.product_id
              WHERE li.sales_order_id = ?
           ORDER BY li.sort_order, li.id",
            [$orderId]
        );
    }


    /**
     * The invoice raised from an order, if there is one.
     *
     * Most of a distributor's invoices have no order behind them - 266 of TRUMARK's 268
     * came across from QuickBooks, where the order never existed in this system. So this
     * answers the order page, and invoices() answers the question "what have we been
     * billed", which is a different and much longer list.
     */
    public function invoiceForOrder(int $customerId, int $orderId): ?array
    {
        $row = Database::selectOne(
            "SELECT id, invoice_number, status, invoice_date, due_date,
                    total_amount, balance_due
               FROM invoices
              WHERE sales_order_id = :order AND customer_id = :customer
                AND invoice_type = 'invoice'
              LIMIT 1",
            [':order' => $orderId, ':customer' => $customerId]
        );

        return $row === false ? null : $row;
    }

    /**
     * The distributor's invoices, newest first.
     *
     * Credit memos are included - a credit is part of answering "what do we owe you",
     * and leaving them out makes the total look worse than it is.
     *
     * @param string $search matched against the invoice number and their own PO
     * @return array{rows:list<array<string,mixed>>, total:int, owing:float}
     */
    public function invoices(int $customerId, string $search = '', int $limit = 50, int $offset = 0): array
    {
        $where  = ['i.customer_id = :customer'];
        $params = [':customer' => $customerId];

        $search = trim($search);

        if ($search !== '') {
            $where[] = '(i.invoice_number LIKE :q1 OR i.po_number LIKE :q2)';
            $params[':q1'] = '%' . $search . '%';
            $params[':q2'] = '%' . $search . '%';
        }

        $clause = implode(' AND ', $where);

        $totals = Database::selectOne(
            "SELECT COUNT(*) AS n,
                    COALESCE(SUM(CASE WHEN i.status IN ('pending','partial','overdue')
                                      THEN i.balance_due ELSE 0 END), 0) AS owing
               FROM invoices i
              WHERE {$clause}",
            $params
        );

        $rows = Database::select(
            "SELECT i.id, i.invoice_number, i.po_number, i.invoice_type, i.status,
                    i.invoice_date, i.due_date, i.total_amount, i.balance_due,
                    i.sales_order_id, so.so_number
               FROM invoices i
          LEFT JOIN sales_orders so ON so.id = i.sales_order_id
              WHERE {$clause}
           ORDER BY i.invoice_date DESC, i.id DESC
              LIMIT {$limit} OFFSET {$offset}",
            $params
        );

        return [
            'rows'  => $rows,
            'total' => $totals === false ? 0 : (int)$totals['n'],
            'owing' => $totals === false ? 0.0 : (float)$totals['owing'],
        ];
    }

    /**
     * One invoice, but only if it is this distributor's.
     *
     * Customer id in the WHERE, for the same reason as order().
     */
    public function invoice(int $customerId, int $invoiceId): ?array
    {
        $row = Database::selectOne(
            "SELECT i.*, so.so_number
               FROM invoices i
          LEFT JOIN sales_orders so ON so.id = i.sales_order_id
              WHERE i.id = :id AND i.customer_id = :customer
              LIMIT 1",
            [':id' => $invoiceId, ':customer' => $customerId]
        );

        return $row === false ? null : $row;
    }

    /**
     * The lines on an invoice.
     *
     * No `wholesale_price` - that column is what USSC sells it to them for against the
     * list price, and it is not an outside company's business what the other number is.
     *
     * @return list<array<string,mixed>>
     */
    public function invoiceLines(int $invoiceId): array
    {
        return Database::select(
            "SELECT li.description, li.qty, li.unit_price, li.line_total,
                    p.sku
               FROM invoice_line_items li
          LEFT JOIN products p ON p.id = li.product_id
              WHERE li.invoice_id = ?
           ORDER BY li.sort_order, li.id",
            [$invoiceId]
        );
    }

    /**
     * Whether an invoice is settled, and what is left.
     *
     * NOT `amount_paid`, and not `total_amount - amount_paid`. On 32,452 of the 35,050
     * invoices in this database those two disagree with `balance_due`, because the
     * QuickBooks import wrote the balance and left amount_paid at zero - so subtracting
     * would tell a distributor they still owe the full value of everything they have
     * ever paid for. `status` and `balance_due` are the two the import filled in.
     *
     * Three rows are odd the other way: status 'paid' with a balance still on the row.
     * Status wins there, because a paid invoice with a balance is an import artefact and
     * the harmless reading is the one that does not chase somebody for money.
     *
     * @return array{settled:bool, outstanding:float}
     */
    public static function settlement(array $invoice): array
    {
        $status  = (string)($invoice['status'] ?? '');
        $settled = in_array($status, ['paid', 'void'], true);

        return [
            'settled'     => $settled,
            'outstanding' => $settled ? 0.0 : round((float)($invoice['balance_due'] ?? 0), 2),
        ];
    }

    /**
     * Tracking numbers recorded against the order.
     *
     * @return list<array<string,mixed>>
     */
    public function tracking(int $orderId): array
    {
        return Database::select(
            "SELECT carrier_name, tracking_number, tracking_type, created_at
               FROM shipment_tracking
              WHERE sales_order_id = ?
           ORDER BY id",
            [$orderId]
        );
    }
}
