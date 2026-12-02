<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * Can we fill this line, and do we actually know?
 *
 * Written 2 Dec 2026 so a sales person taking an order finds out about a shortage while
 * the customer is still on the phone, instead of shipping finding out three days later.
 *
 * THREE states, not two. "Out of stock" and "we have never counted this" look identical
 * in the data and mean opposite things to the person reading them, and right now they are
 * overwhelmingly the second: product_stock holds rows for 28 products against 2,127
 * inventory parts, because the real counts do not arrive until cutover. An alert that
 * cried "OUT OF STOCK" on every line would be trained away in a week and would still be
 * firing on the day it first mattered.
 *
 * So an uncounted product says UNKNOWN and nothing else. When the counts land, the same
 * code starts answering properly on its own, with nothing to change.
 */
final class StockAvailability
{
    /** Can fill the line and has a reasonable amount left afterwards. */
    public const OK = 'ok';

    /** Can fill THIS line, but it empties the shelf. The next order will not be filled. */
    public const LAST = 'last';

    /** Cannot fill the line from what is on hand. */
    public const SHORT = 'short';

    /** No count exists for this product. Says nothing, because nothing is known. */
    public const UNKNOWN = 'unknown';

    /** Not stocked at all — freight, labour, a drop-ship. Never short. */
    public const NOT_STOCKED = 'not_stocked';

    /**
     * What counts as "that was the last of it".
     *
     * No product carries a reorder point — all 2,127 are null — so there is no threshold
     * to read, and inventing a per-product one would mean 2,127 pieces of data entry
     * before the alert said anything. This needs none: the question is asked about the
     * line in front of you. Filling this order and leaving under a quarter of it behind
     * is worth a word; leaving plenty is not.
     *
     * When reorder points are eventually set, this is the one place to change.
     */
    private const LAST_MARGIN = 0.25;

    /** Item types that are physically counted. Everything else cannot be short. */
    private const STOCKED_TYPES = ['inventory_part', 'inventory_assembly'];

    /**
     * On-hand and state for a set of products, keyed by product id.
     *
     * One query for the whole order rather than one per line: this runs on every keystroke
     * in the quantity box.
     *
     * @param  array<int,float> $wanted product id => quantity being ordered
     * @return array<int,array{state:string,on_hand:float,wanted:float,short_by:float,tracked:bool}>
     */
    public static function forLines(array $wanted): array
    {
        $ids = array_values(array_filter(array_map('intval', array_keys($wanted))));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        /*
         * product_stock, NOT products.qty_on_hand.
         *
         * Both exist and they disagree: qty_on_hand came across in the spreadsheet import
         * and does not move when anything ships, while product_stock is the ledger the
         * movements maintain. Reading the stale one would be worse than reading nothing,
         * because it looks authoritative and quietly goes further out of date every day.
         *
         * Summed across locations: a shortage is a shortage wherever the goods are.
         * COUNT tells UNKNOWN from zero — a product with no stock row anywhere has never
         * been counted, which is not the same as having none.
         */
        $rows = Database::select(
            "SELECT p.id,
                    p.item_type,
                    COUNT(ps.product_id)              AS counted_at,
                    COALESCE(SUM(ps.qty_on_hand), 0)  AS on_hand
               FROM products p
          LEFT JOIN product_stock ps ON ps.product_id = p.id
              WHERE p.id IN ({$placeholders})
           GROUP BY p.id, p.item_type",
            $ids
        );

        $out = [];

        foreach ($rows as $row) {
            $id      = (int)$row['id'];
            $want    = (float)($wanted[$id] ?? 0);
            $onHand  = (float)$row['on_hand'];
            $tracked = in_array((string)$row['item_type'], self::STOCKED_TYPES, true);

            $out[$id] = [
                'state'    => self::state($tracked, (int)$row['counted_at'], $onHand, $want),
                'on_hand'  => $onHand,
                'wanted'   => $want,
                'short_by' => max(0.0, round($want - $onHand, 4)),
                'tracked'  => $tracked,
            ];
        }

        return $out;
    }

    /** The judgement, in one place so the screen and the server cannot disagree. */
    private static function state(bool $tracked, int $countedAt, float $onHand, float $wanted): string
    {
        if (!$tracked) {
            return self::NOT_STOCKED;
        }

        if ($countedAt === 0) {
            return self::UNKNOWN;
        }

        if ($wanted <= 0) {
            return self::OK;
        }

        if ($onHand < $wanted) {
            return self::SHORT;
        }

        return ($onHand - $wanted) < ($wanted * self::LAST_MARGIN)
            ? self::LAST
            : self::OK;
    }

    /**
     * Is this order short of anything?
     *
     * Asked fresh every time rather than stored on the order, because stock moves after an
     * order is taken: an order that was fillable on Monday is not on Wednesday, and a
     * stored flag would still say Monday.
     */
    public static function orderIsShort(int $salesOrderId): bool
    {
        foreach (self::forOrder($salesOrderId) as $line) {
            if ($line['state'] === self::SHORT) {
                return true;
            }
        }

        return false;
    }

    /**
     * The per-line picture for a saved order, keyed by LINE id.
     *
     * Keyed by line rather than product because an order may list the same product twice,
     * and the two lines are filled from one shelf.
     *
     * @return array<int,array{state:string,on_hand:float,wanted:float,short_by:float,tracked:bool}>
     */
    public static function forOrder(int $salesOrderId): array
    {
        $lines = Database::select(
            'SELECT id, product_id, qty_ordered, qty_shipped
               FROM sales_order_line_items
              WHERE sales_order_id = ? AND product_id IS NOT NULL
           ORDER BY sort_order, id',
            [$salesOrderId]
        );

        if ($lines === []) {
            return [];
        }

        /*
         * What is still OUTSTANDING, not what was ordered. A line already shipped is not
         * short of anything, and on a part-shipped order the only question is whether the
         * remainder can go.
         *
         * Summed per product first, so two lines of the same item are judged against one
         * shelf instead of each being told there is plenty.
         */
        $wanted = [];
        foreach ($lines as $line) {
            $remaining = max(0.0, (float)$line['qty_ordered'] - (float)$line['qty_shipped']);
            $pid       = (int)$line['product_id'];
            $wanted[$pid] = ($wanted[$pid] ?? 0) + $remaining;
        }

        $byProduct = self::forLines($wanted);
        $out       = [];

        foreach ($lines as $line) {
            $pid       = (int)$line['product_id'];
            $remaining = max(0.0, (float)$line['qty_ordered'] - (float)$line['qty_shipped']);

            if (!isset($byProduct[$pid])) {
                continue;
            }

            // The shared product verdict, restated against this line's own outstanding
            // quantity so the row reads about itself.
            $out[(int)$line['id']] = $byProduct[$pid] + ['wanted' => $remaining];
        }

        return $out;
    }

    /** Wording for the badge, so every screen says the same thing. */
    public static function label(string $state): string
    {
        return match ($state) {
            self::SHORT       => 'Not enough in stock',
            self::LAST        => 'Last of it',
            self::UNKNOWN     => 'Not counted yet',
            self::NOT_STOCKED => '',
            default           => 'In stock',
        };
    }

    /** Colour for the badge. Grey for UNKNOWN: it is not a warning, it is a silence. */
    public static function colour(string $state): string
    {
        return match ($state) {
            self::SHORT   => '#b91c1c',
            self::LAST    => '#b45309',
            self::UNKNOWN => '#6b7280',
            default       => '#16a34a',
        };
    }
}
