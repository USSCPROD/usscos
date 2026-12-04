<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/** All SQL for customer_product_prices. */
class CustomerPriceRepository
{
    /**
     * The agreed price for this customer, product and quantity.
     *
     * Highest qualifying break wins: with rows at 1, 25 and 100, ordering 50 takes the 25
     * row. ORDER BY min_qty DESC LIMIT 1 rather than fetching all and choosing in PHP,
     * because this runs on every line of every quote.
     */
    public function priceFor(int $customerId, int $productId, float $qty): ?array
    {
        return Database::selectOne(
            'SELECT id, min_qty, unit_price, discount_percent, note
               FROM customer_product_prices
              WHERE customer_id = :customer_id
                AND product_id  = :product_id
                AND min_qty    <= :qty
              ORDER BY min_qty DESC
              LIMIT 1',
            [':customer_id' => $customerId, ':product_id' => $productId, ':qty' => $qty]
        ) ?: null;
    }

    /**
     * Agreed prices for many products at once, keyed by product id.
     *
     * The product autocomplete returns fifteen rows on every keystroke. Calling priceFor()
     * per row would be fifteen queries per character typed; this is one.
     *
     * The highest qualifying break per product is picked in SQL, so the caller gets one row
     * per product and does not have to know the rule.
     *
     * @param int[] $productIds
     * @return array<int,array{min_qty:float,unit_price:?float,discount_percent:?float,note:?string}>
     */
    public function priceForMany(int $customerId, array $productIds, float $qty): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $productIds))));
        if ($ids === []) {
            return [];
        }

        $in = implode(',', array_fill(0, count($ids), '?'));

        $rows = Database::select(
            "SELECT cpp.product_id, cpp.min_qty, cpp.unit_price, cpp.discount_percent, cpp.note
               FROM customer_product_prices cpp
               JOIN (
                   SELECT product_id, MAX(min_qty) AS best
                     FROM customer_product_prices
                    WHERE customer_id = ? AND product_id IN ({$in}) AND min_qty <= ?
                    GROUP BY product_id
               ) pick ON pick.product_id = cpp.product_id AND pick.best = cpp.min_qty
              WHERE cpp.customer_id = ?",
            array_merge([$customerId], $ids, [$qty, $customerId])
        );

        $out = [];
        foreach ($rows as $r) {
            $out[(int)$r['product_id']] = [
                'min_qty'    => (float)$r['min_qty'],
                'unit_price' => (float)$r['unit_price'],
                'note'       => $r['note'],
            ];
        }
        return $out;
    }

    /**
     * Every agreed price for a customer, for the pricing screen.
     *
     * Joins the product so the screen can show what the list price is beside what was
     * agreed - an agreed price that is now ABOVE list is the thing nobody notices, and it
     * happens whenever a list price is cut and the deals underneath it are not revisited.
     */
    public function forCustomer(int $customerId): array
    {
        return Database::select(
            'SELECT cpp.*, p.sku, p.name AS product_name, p.price AS list_price,
                    TRIM(CONCAT(COALESCE(u.first_name,\'\'), \' \', COALESCE(u.last_name,\'\'))) AS agreed_by
               FROM customer_product_prices cpp
               JOIN products p  ON p.id = cpp.product_id
               LEFT JOIN users u ON u.id = cpp.created_by
              WHERE cpp.customer_id = ?
              ORDER BY p.sku, cpp.min_qty',
            [$customerId]
        );
    }

    public function find(int $id): ?array
    {
        return Database::selectOne(
            'SELECT cpp.*, p.sku, p.name AS product_name
               FROM customer_product_prices cpp
               JOIN products p ON p.id = cpp.product_id
              WHERE cpp.id = ?',
            [$id]
        ) ?: null;
    }

    /**
     * Add or re-agree a price.
     *
     * ON DUPLICATE KEY so re-agreeing a figure updates the row the unique key already
     * covers, instead of inserting a second one for the same break that would win or lose
     * on row order.
     */
    public function upsert(
        int $customerId,
        int $productId,
        float $minQty,
        ?float $price,
        ?string $note,
        ?int $userId,
        ?float $discountPercent = null
    ): void {
        /*
         * One or the other, never both. A row carrying a flat price AND a percentage has
         * no single right answer, so whichever the code preferred would be wrong half the
         * time and say nothing about it. The database has a CHECK as well - this is here
         * so the failure is a clear message rather than a constraint violation.
         */
        $hasPrice   = $price !== null && $price > 0;
        $hasPercent = $discountPercent !== null && $discountPercent > 0;

        if ($hasPrice === $hasPercent) {
            throw new \InvalidArgumentException(
                'Give either a fixed price or a percentage off, not both and not neither.'
            );
        }

        if ($hasPercent && $discountPercent >= 100) {
            throw new \InvalidArgumentException('A discount of 100% or more would price it at nothing.');
        }

        Database::statement(
            'INSERT INTO customer_product_prices
                 (customer_id, product_id, min_qty, unit_price, discount_percent, note, created_by)
             VALUES (:customer_id, :product_id, :min_qty, :price, :percent, :note, :user_id)
             ON DUPLICATE KEY UPDATE
                 unit_price       = VALUES(unit_price),
                 discount_percent = VALUES(discount_percent),
                 note             = VALUES(note),
                 created_by       = VALUES(created_by)',
            [
                ':customer_id' => $customerId,
                ':product_id'  => $productId,
                ':min_qty'     => $minQty,
                ':price'       => $hasPrice ? $price : null,
                ':percent'     => $hasPercent ? $discountPercent : null,
                ':note'        => $note,
                ':user_id'     => $userId,
            ]
        );
    }

    /**
     * The percentage off everything agreed with an account, or null.
     *
     * Its own tiny query rather than being carried on the customer row everywhere,
     * because the price lookup is reached from places that have a customer id and no
     * customer row — and a discount that applies only where somebody remembered to load
     * the right columns is a discount that works on some screens and not others.
     */
    public function accountPercent(int $customerId): ?float
    {
        if ($customerId <= 0) {
            return null;
        }

        $row = Database::selectOne(
            'SELECT discount_percent FROM customers WHERE id = ?',
            [$customerId]
        );

        if ($row === false || $row['discount_percent'] === null) {
            return null;
        }

        $percent = (float)$row['discount_percent'];

        return $percent > 0 && $percent < 100 ? $percent : null;
    }

    /** Set or clear the account-wide percentage. */
    public function setAccountPercent(int $customerId, ?float $percent, ?string $note): void
    {
        if ($percent !== null && ($percent <= 0 || $percent >= 100)) {
            throw new \InvalidArgumentException('A percentage off has to be above 0 and below 100.');
        }

        Database::statement(
            'UPDATE customers SET discount_percent = ?, discount_note = ? WHERE id = ?',
            [$percent, $percent === null ? null : $note, $customerId]
        );
    }

    public function delete(int $id): void
    {
        Database::delete('DELETE FROM customer_product_prices WHERE id = ?', [$id]);
    }

    /** How many customers have an agreed price on this product, for the product page. */
    public function countForProduct(int $productId): int
    {
        $row = Database::selectOne(
            'SELECT COUNT(DISTINCT customer_id) AS n FROM customer_product_prices WHERE product_id = ?',
            [$productId]
        );
        return (int) ($row['n'] ?? 0);
    }
}
