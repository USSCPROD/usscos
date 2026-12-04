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
        /*
         * The product's own sku and name come back with the line.
         *
         * Chip, 2 Dec 2026: the banner said "2 lines cannot be filled" and left
         * somebody to work out WHICH. A shortage is only actionable once it names the
         * paint — you cannot ring the customer about "2 lines". The line's description
         * is deliberately not used: it is free text on the order and may have been
         * typed over, while the sku is what the shelf, the PO and the phone call all
         * use for the same tin.
         */
        $lines = Database::select(
            'SELECT li.id, li.product_id, li.qty_ordered, li.qty_shipped,
                    p.sku, p.name AS product_name
               FROM sales_order_line_items li
               JOIN products p ON p.id = li.product_id
              WHERE li.sales_order_id = ? AND li.product_id IS NOT NULL
           ORDER BY li.sort_order, li.id',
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
            // quantity so the row reads about itself, and carrying the name so every
            // screen can say what is short rather than how many things are.
            /*
             * array_merge, not `+`. The union operator keeps the LEFT side's keys, so
             * the per-line restatement below was silently doing nothing: both 'wanted'
             * and 'short_by' already exist in the product verdict, and a line on an
             * order with two lines of the same item kept the combined figure.
             */
            $out[(int)$line['id']] = array_merge($byProduct[$pid], [
                'wanted'   => $remaining,
                'sku'      => (string)$line['sku'],
                'name'     => (string)$line['product_name'],
                'short_by' => max(0.0, round($remaining - (float)$byProduct[$pid]['on_hand'], 4)),
            ]);
        }

        return $out;
    }

    /**
     * Why this order must not be picked yet, or null when it may be.
     *
     * Chip, 2 Dec 2026: block it. The banner on the order page tells a clerk not to pick
     * an order nobody has asked the customer about, and a page that only asks is a page
     * that gets overruled by whoever is in a hurry.
     *
     * ONE condition blocks: the order cannot be filled AND nobody has recorded what the
     * customer wants. That is work that cannot be finished and a decision somebody still
     * has to make, so doing it now is wasted either way.
     *
     * A recorded HOLD does not block picking. It stops the goods LEAVING, which is a
     * different thing — staging a held order so it can go the moment stock lands is
     * reasonable, and refusing it would be this code deciding how the warehouse works.
     * The pick screen says loudly that it is held.
     *
     * Returns the reason rather than a bool, because every caller has to tell somebody
     * why, and a bool makes each of them invent its own wording.
     */
    public static function pickBlock(int $salesOrderId): ?string
    {
        $short = array_filter(
            self::forOrder($salesOrderId),
            static fn (array $line) => $line['state'] === self::SHORT
        );

        if ($short === []) {
            return null;
        }

        $order = Database::selectOne(
            'SELECT shortage_decision FROM sales_orders WHERE id = ?',
            [$salesOrderId]
        );

        if ($order !== false && $order['shortage_decision'] !== null) {
            return null;
        }

        /*
         * Never block an order that has already been picked.
         *
         * The gate exists to stop work STARTING on something that cannot be finished.
         * Once goods are off the shelf the work exists whatever the gate thinks, and
         * picks get corrected — so refusing the pick screen at that point would lock
         * somebody out of fixing a mistake. Found on SO #10, which was fully picked and
         * then went short because stock moved underneath it.
         */
        $picked = Database::selectOne(
            'SELECT COALESCE(SUM(qty_picked), 0) AS picked
               FROM sales_order_line_items WHERE sales_order_id = ?',
            [$salesOrderId]
        );

        if ($picked !== false && (float)$picked['picked'] > 0) {
            return null;
        }

        $n = count($short);

        return sprintf(
            '%d line%s cannot be filled from stock, and nobody has asked the customer '
            . 'whether to split the shipment or hold the order. Record their answer on '
            . 'the order first.',
            $n,
            $n === 1 ? '' : 's'
        );
    }

    /**
     * Which of these orders must not be picked, keyed by order id.
     *
     * The same rule as pickBlock(), asked for a whole queue in one query instead of two
     * per row. The shipping queue needs it for every row it draws, and offering a Pick
     * button that bounces is the thing this project already decided not to do.
     *
     * The rule is expressed twice — once here in SQL, once in state() in PHP — which is a
     * real risk of the two drifting apart. database/check_stock_alert.php compares them
     * against every open order on every run, so a drift is caught rather than discovered.
     *
     * @param  list<int> $orderIds
     * @return array<int,string> order id => reason
     */
    public static function blockedOrders(array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        /*
         * An INNER join to the stock totals, deliberately. A product with no stock row
         * has never been counted, and dropping out of this query is how UNKNOWN stays
         * silent — exactly as it does in state(). A LEFT JOIN here would block almost
         * every order in the building until the counts arrive at cutover.
         *
         * Quantities are summed per product first, so two lines of the same item are
         * judged against one shelf.
         */
        $rows = Database::select(
            "SELECT w.sales_order_id, COUNT(*) AS short_lines
               FROM (
                     SELECT li.sales_order_id,
                            li.product_id,
                            SUM(li.qty_ordered - li.qty_shipped) AS wanted
                       FROM sales_order_line_items li
                      WHERE li.sales_order_id IN ({$placeholders})
                        AND li.product_id IS NOT NULL
                   GROUP BY li.sales_order_id, li.product_id
                    ) w
               JOIN products p  ON p.id = w.product_id
               JOIN (
                     SELECT product_id, SUM(qty_on_hand) AS on_hand
                       FROM product_stock
                   GROUP BY product_id
                    ) ps ON ps.product_id = w.product_id
               JOIN sales_orders so ON so.id = w.sales_order_id
              WHERE p.item_type IN ('inventory_part', 'inventory_assembly')
                AND so.shortage_decision IS NULL
                AND w.wanted > 0
                AND w.wanted > ps.on_hand
                -- Same exemption as pickBlock(): work already underway is never blocked.
                AND NOT EXISTS (
                      SELECT 1 FROM sales_order_line_items pk
                       WHERE pk.sales_order_id = w.sales_order_id
                         AND pk.qty_picked > 0
                    )
           GROUP BY w.sales_order_id",
            $ids
        );

        $out = [];

        foreach ($rows as $row) {
            $n = (int)$row['short_lines'];

            $out[(int)$row['sales_order_id']] = sprintf(
                '%d line%s cannot be filled from stock, and nobody has asked the customer '
                . 'whether to split the shipment or hold the order.',
                $n,
                $n === 1 ? '' : 's'
            );
        }

        return $out;
    }

    /**
     * What is short on each order, whether or not anything is blocking it.
     *
     * blockedOrders() answers "may this start", and deliberately exempts an order once
     * somebody has begun picking it - work already underway is never stopped. The effect
     * on the queue was that a short order said "Ask the customer first" right up until
     * the moment it was picked, and from then on said nothing at all. Chip, 4 Dec 2026,
     * looking at SO 10 and SO 16: "many have out of stock products that should ask, or at
     * least put a note that out of stock." Both of those were genuinely short; both had
     * gone quiet.
     *
     * So this one never exempts anything. It is a note, not a gate - it stops no work and
     * refuses no button.
     *
     * Same INNER join as blockedOrders(), for the same reason: a product with no stock row
     * has never been counted, and guessing it is at zero would mark almost every order in
     * the building short until the real counts arrive at cutover.
     *
     * @param int[] $orderIds
     * @return array<int,array{lines:int, skus:list<string>, answered:bool}>
     */
    public static function shortages(array $orderIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $orderIds))));

        if ($ids === []) {
            return [];
        }

        $placeholders = implode(',', array_fill(0, count($ids), '?'));

        $rows = Database::select(
            "SELECT w.sales_order_id, p.sku,
                    (so.shortage_decision IS NOT NULL) AS answered
               FROM (
                     SELECT li.sales_order_id,
                            li.product_id,
                            SUM(li.qty_ordered - li.qty_shipped) AS wanted
                       FROM sales_order_line_items li
                      WHERE li.sales_order_id IN ({$placeholders})
                        AND li.product_id IS NOT NULL
                   GROUP BY li.sales_order_id, li.product_id
                    ) w
               JOIN products p ON p.id = w.product_id
               JOIN (
                     SELECT product_id, SUM(qty_on_hand) AS on_hand
                       FROM product_stock
                   GROUP BY product_id
                    ) ps ON ps.product_id = w.product_id
               JOIN sales_orders so ON so.id = w.sales_order_id
              WHERE p.item_type IN ('inventory_part', 'inventory_assembly')
                AND w.wanted > 0
                AND w.wanted > ps.on_hand
           ORDER BY w.sales_order_id, p.sku",
            $ids
        );

        $out = [];

        foreach ($rows as $row) {
            $id = (int)$row['sales_order_id'];

            if (!isset($out[$id])) {
                $out[$id] = ['lines' => 0, 'skus' => [], 'answered' => (bool)$row['answered']];
            }

            $out[$id]['lines']++;
            $out[$id]['skus'][] = (string)$row['sku'];
        }

        return $out;
    }

    /**
     * The note itself, as a sentence.
     *
     * The SKUs are named rather than counted. "2 items short" sends somebody to open the
     * order to find out which; the queue already knows, and saying so costs nothing.
     *
     * @param array{lines:int, skus:list<string>, answered:bool} $short
     */
    public static function shortageNote(array $short): string
    {
        $skus = $short['skus'];
        $list = count($skus) <= 3
            ? implode(', ', $skus)
            : implode(', ', array_slice($skus, 0, 3)) . ' and ' . (count($skus) - 3) . ' more';

        return $short['answered']
            ? 'Short on ' . $list . ' - the customer has been asked and answered.'
            : 'Short on ' . $list . ' by the stock records.';
    }

    /**
     * Why this order must not ship yet, or null when it may.
     *
     * This is the OTHER end of the same situation. pickBlock() stops work starting on an
     * order the stock records say cannot be filled; this stops a partial shipment going
     * out after the warehouse has stood at the shelf and reported what is missing.
     *
     * Only a human short report blocks here, not the stock records. By the time an order
     * is ready to ship it has been picked, and goods in a box beat a product_stock table
     * that has rows for a couple of dozen products — blocking a picked order because an
     * uncounted record disagreed with it would be trusting the weaker evidence. The
     * picker saying "we only have four of the nine" is the strongest evidence in the
     * building, and it is the one that stops the truck.
     *
     * A recorded answer from the customer clears it either way: split means send the
     * partial, hold means it is not going anywhere regardless.
     */
    public static function shipBlock(int $salesOrderId): ?string
    {
        $order = Database::selectOne(
            'SELECT pick_status, pick_note, shortage_decision
               FROM sales_orders WHERE id = ?',
            [$salesOrderId]
        );

        if ($order === false || ($order['pick_status'] ?? '') !== 'short') {
            return null;
        }

        if ($order['shortage_decision'] !== null) {
            return null;
        }

        $note = trim((string)($order['pick_note'] ?? ''));

        return 'The warehouse reported this order short'
            . ($note !== '' ? ' — "' . $note . '"' : '')
            . '. Ask the customer whether to split the shipment or hold it, and record '
            . 'their answer on the order before any of it goes out.';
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
