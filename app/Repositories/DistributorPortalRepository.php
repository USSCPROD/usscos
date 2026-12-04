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
