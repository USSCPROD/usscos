<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;

/**
 * Reads the precomputed product_affinity table (migration 143).
 *
 * The arithmetic is not here — it runs in database/build_product_affinity.php. This is
 * the lookup, and it has to be fast enough to sit on a page somebody opens all day.
 */
final class ProductAffinityRepository
{
    /**
     * Products this customer does not buy, that customers like them do.
     *
     * Returns one row per (their product → suggestion) pair, strongest first. Reducing
     * that to one row per suggestion is the service's job, because choosing which
     * reason to show is a judgement.
     */
    public function candidatesFor(int $customerId, int $limit = 40): array
    {
        return Database::select(
            "WITH mine AS (
                SELECT DISTINCT li.product_id
                  FROM invoice_line_items li
                  JOIN invoices i ON i.id = li.invoice_id
                 WHERE i.customer_id = :customer_id
                   AND i.status <> 'void'
                   AND li.product_id IS NOT NULL
             )
             SELECT a.product_id          AS because_product_id,
                    bp.sku                AS because_sku,
                    bp.name               AS because_name,
                    a.related_product_id  AS product_id,
                    p.sku,
                    p.name,
                    p.price,
                    a.customers_together,
                    a.customers_anchor,
                    a.lift
               FROM product_affinity a
               JOIN mine        ON mine.product_id = a.product_id
               JOIN products p  ON p.id  = a.related_product_id
               JOIN products bp ON bp.id = a.product_id
              WHERE p.is_active = 1
                -- Not things they already buy: the whole point is what is missing.
                AND a.related_product_id NOT IN (SELECT product_id FROM mine)
           ORDER BY (a.customers_together / a.customers_anchor) DESC, a.lift DESC
              LIMIT " . max(1, min(200, $limit)),
            ['customer_id' => $customerId]
        );
    }

    /** When the table was last rebuilt, so the page can say how old it is. */
    public function computedAt(): ?string
    {
        $row = Database::selectOne('SELECT MAX(computed_at) AS d FROM product_affinity');

        return $row === false ? null : ($row['d'] ?? null);
    }
}
