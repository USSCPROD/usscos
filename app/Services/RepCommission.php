<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;

/**
 * What a rep earns: the margin between what they sold at and wholesale.
 *
 * Chip, 24 Nov 2026: "Reps get wholesale pricing and whatever they sell it above is their
 * commission." So this is not a percentage of revenue. It is computed per LINE —
 *
 *     (unit price sold − wholesale) × quantity
 *
 * — and a line sold at wholesale earns nothing while a line sold below it earns a negative
 * figure, which is shown rather than floored at zero. A rep who discounted below their own
 * buy price needs to see that, and hiding it would make a loss look like a quiet month.
 *
 * WHOLESALE COMES FROM THE LINE where it was snapshotted at invoicing
 * (invoice_line_items.wholesale_price, migration 133), and only falls back to the current
 * price list for lines written before that column existed. The difference matters: a
 * figure from the snapshot is what was true at the time, and a figure from the price list
 * is what would be true if the sale happened today. Every total below reports how much of
 * it came from each, because a commission statement that mixes the two without saying so
 * is a statement that quietly changes after it has been read.
 *
 * Credit memos carry negative totals and negative line totals, so returns net off without
 * a special case — a returned case removes the commission that was earned on it.
 */
final class RepCommission
{
    /**
     * The wholesale ladder, best entitlement first.
     *
     * Mirrors the distributor rungs in CustomerPricing: dist_price_2026 is the current
     * distributor price, dist_price is what came across from QuickBooks and is a fallback
     * while the 2026 list is filled in. If a rep's buy price turns out NOT to be the
     * distributor price, this is the one place to change it.
     */
    private const WHOLESALE = ['dist_price_2026', 'dist_price'];

    /**
     * SQL for wholesale PER INVOICED UNIT: the snapshot if present, else today's price
     * list divided by how many invoiced units that price covers.
     *
     * The division is the whole point. Bulk liquids are invoiced by the gallon and priced
     * by the container, so costing a gallon at the price of a 5 gallon pail overstated
     * wholesale fivefold and turned Chris Danis's 2026 statement into a $85,244 loss. See
     * migration 146 — products.price_unit_qty is 1 for everything that is sold as one
     * container, which is all but three unit codes.
     *
     * NULLIF guards a zero: a product whose price_unit_qty somehow reached 0 costs out as
     * NULL and drops out of the total, which the statement counts and reports, rather than
     * dividing by zero.
     *
     * The snapshot branch needs no division — wholesaleFor() divides before storing, so
     * invoice_line_items.wholesale_price is already per invoiced unit.
     */
    private static function wholesaleExpr(): string
    {
        $list = implode(', ', array_map(
            static fn (string $c) => "NULLIF(p.{$c}, 0)",
            self::WHOLESALE
        ));

        return "COALESCE(ili.wholesale_price, COALESCE({$list}) / NULLIF(p.price_unit_qty, 0))";
    }

    /**
     * SQL for the commission earned on a line, which is NOT the same as its margin.
     *
     * An account can be credited to a rep and still earn them nothing — SiteOne is the
     * first, brought in by Chris and worked by the office since. The margin is still
     * computed and still shown; it simply does not pay. Returning NULL rather than 0 keeps
     * the line out of SUM() entirely, so a non-commissionable account cannot drag a total
     * down the way a genuine loss would.
     */
    private static function commissionExpr(): string
    {
        $wholesale = self::wholesaleExpr();

        return "CASE WHEN c.pays_commission = 1 AND " . self::NOT_FREE . "
                     THEN ili.line_total - ({$wholesale} * ili.qty) END";
    }

    /**
     * A line that was given away earns nothing and COSTS nothing.
     *
     * Chip, 2 Dec 2026: "$0.00 lines do not cost him commission. Many times these are
     * for samples."
     *
     * This was the last thing keeping Chris Danis's statement negative. A sample was
     * being costed at full wholesale against revenue of zero, so every tin handed out
     * came off the rep's pay — which turns a sample into a thing a rep cannot afford to
     * give, and sampling is how the paint gets sold in the first place.
     *
     * The test is the line total, not the unit price: a line priced normally and
     * discounted 100% is the same giveaway and reads as $0.00 on the invoice, which is
     * what anybody looking at it would call it.
     *
     * Deliberately NOT applied to a negative line. A credit memo line is a return, and a
     * return must still remove the commission that was paid on the sale.
     */
    private const NOT_FREE = 'ili.line_total <> 0';

    /**
     * One rep's commission for a period.
     *
     * @return array{
     *   total:float, revenue:float, wholesale:float,
     *   lines:int, lines_snapshotted:int, lines_estimated:int,
     *   lines_no_wholesale:int, invoices:int
     * }
     */
    public static function summary(int $repId, string $from, string $to): array
    {
        $attributed = RepAttribution::EXPR;
        $wholesale  = self::wholesaleExpr();
        $commission = self::commissionExpr();

        $row = Database::selectOne("
            SELECT
                -- line_count, not `lines`: LINES is a reserved word in MySQL and an
                -- unquoted alias is a syntax error. summary() therefore never ran at
                -- all until this was found on 24 Nov 2026 - the page only rendered
                -- while no rep was selected, which skips this query entirely.
                COUNT(*)                                   AS line_count,
                COUNT(DISTINCT i.id)                       AS invoices,
                COALESCE(SUM(ili.line_total), 0)           AS revenue,
                -- Revenue on the lines that CAN be costed, so the statement's figures
                -- subtract: costed revenue - wholesale = commission. Reporting total
                -- revenue beside a commission computed on a subset gave three numbers
                -- that did not reconcile, and a reader who subtracts them is right to.
                COALESCE(SUM(CASE WHEN {$wholesale} IS NOT NULL THEN ili.line_total END), 0) AS revenue_costed,
                -- The revenue the commission was actually computed on: costed AND
                -- commissionable. Dividing the commission by revenue that includes
                -- credit-only accounts reports a margin on sales that could never pay
                -- one, which is how Chris's 1,853,448 produced -0.3% on 154 real lines.
                COALESCE(SUM(CASE WHEN {$wholesale} IS NOT NULL AND c.pays_commission = 1
                                  THEN ili.line_total END), 0) AS revenue_commissionable,
                -- Samples, counted and named. They earn nothing and cost nothing, and a
                -- rep who gave away forty tins should see that said rather than work it
                -- out from a line count that does not match their commission.
                SUM(ili.line_total = 0)                    AS lines_free,
                -- Wholesale on the lines that are actually costed against the rep.
                -- A sample's wholesale left in here made the statement fail to subtract:
                -- revenue - wholesale no longer equalled the commission.
                COALESCE(SUM(CASE WHEN ili.line_total <> 0 THEN {$wholesale} * ili.qty END), 0) AS wholesale,
                -- The commission, which skips accounts that earn none (see
                -- commissionExpr) rather than counting their margin.
                COALESCE(SUM({$commission}), 0)            AS total,
                -- Said out loud on the statement. A rep whose biggest account pays
                -- nothing should read that as a sentence, not infer it from a total
                -- that is smaller than their revenue implies.
                SUM(c.pays_commission = 0)                 AS lines_no_commission,
                COALESCE(SUM(CASE WHEN c.pays_commission = 0 THEN ili.line_total END), 0)
                                                           AS revenue_no_commission,
                SUM(ili.wholesale_price IS NOT NULL)       AS lines_snapshotted,
                SUM(ili.wholesale_price IS NULL AND {$wholesale} IS NOT NULL) AS lines_estimated,
                SUM({$wholesale} IS NULL)                  AS lines_no_wholesale,
                -- Split, because the two have different fixes: a line with no product link
                -- is an import that never matched the QuickBooks item, while a linked
                -- product with no wholesale price is a gap in the price list.
                SUM(ili.product_id IS NULL)                AS lines_no_product,
                COALESCE(SUM(CASE WHEN {$wholesale} IS NULL THEN ili.line_total END), 0) AS revenue_uncosted
            FROM invoice_line_items ili
            JOIN invoices i   ON i.id = ili.invoice_id
            JOIN customers c  ON c.id = i.customer_id
            LEFT JOIN products p ON p.id = ili.product_id
            WHERE {$attributed} = :rep
              AND i.status <> 'void'
              AND i.invoice_date BETWEEN :from AND :to
        ", [':rep' => $repId, ':from' => $from, ':to' => $to]);

        return [
            'total'              => (float)($row['total'] ?? 0),
            'revenue'            => (float)($row['revenue'] ?? 0),
            'revenue_costed'     => (float)($row['revenue_costed'] ?? 0),
            'revenue_commissionable' => (float)($row['revenue_commissionable'] ?? 0),
            'wholesale'          => (float)($row['wholesale'] ?? 0),
            'lines'              => (int)($row['line_count'] ?? 0),
            'invoices'           => (int)($row['invoices'] ?? 0),
            'lines_snapshotted'  => (int)($row['lines_snapshotted'] ?? 0),
            'lines_estimated'    => (int)($row['lines_estimated'] ?? 0),
            /*
             * A line with no wholesale price is EXCLUDED from the total, not inflated into
             * it: the margin expression is NULL for that line and SUM skips NULLs. So the
             * commission figure is UNDERSTATED by whatever those lines would have earned,
             * and revenue_uncosted says how much was sold through them.
             *
             * Understating is the safer direction - it pays nobody for a line nobody can
             * cost - but it has to be visible, because a rep whose figure silently omits
             * 40% of their lines will believe it and then dispute the pay run.
             */
            'lines_no_wholesale' => (int)($row['lines_no_wholesale'] ?? 0),
            'lines_no_product'   => (int)($row['lines_no_product'] ?? 0),
            'revenue_uncosted'   => (float)($row['revenue_uncosted'] ?? 0),
            'lines_free'            => (int)($row['lines_free'] ?? 0),
            'lines_no_commission'   => (int)($row['lines_no_commission'] ?? 0),
            'revenue_no_commission' => (float)($row['revenue_no_commission'] ?? 0),
        ];
    }

    /** The individual lines behind the figure, so it can be checked against reality. */
    public static function lines(int $repId, string $from, string $to, int $limit = 500): array
    {
        $attributed = RepAttribution::EXPR;
        $wholesale  = self::wholesaleExpr();
        $commission = self::commissionExpr();

        $stmt = Database::connection()->prepare("
            SELECT i.id AS invoice_id, i.invoice_number, i.invoice_date,
                   c.company_name,
                   COALESCE(p.sku, ili.quickbooks_item) AS sku,
                   ili.description, ili.qty, ili.unit_price, ili.line_total,
                   {$wholesale}                         AS wholesale,
                   ili.wholesale_price IS NOT NULL      AS is_snapshot,
                   c.pays_commission,
                   -- Both: the margin is what the line made, the commission is what it
                   -- pays. On a normal account they are the same number.
                   (ili.line_total - ({$wholesale} * ili.qty)) AS margin,
                   {$commission}                        AS commission
            FROM invoice_line_items ili
            JOIN invoices i   ON i.id = ili.invoice_id
            JOIN customers c  ON c.id = i.customer_id
            LEFT JOIN products p ON p.id = ili.product_id
            WHERE {$attributed} = :rep
              AND i.status <> 'void'
              AND i.invoice_date BETWEEN :from AND :to
            ORDER BY i.invoice_date DESC, i.id DESC, ili.sort_order
            LIMIT :limit
        ");
        $stmt->bindValue(':rep',  $repId, \PDO::PARAM_INT);
        $stmt->bindValue(':from', $from);
        $stmt->bindValue(':to',   $to);
        $stmt->bindValue(':limit', $limit, \PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(\PDO::FETCH_ASSOC);
    }

    /** Every selling rep's commission for a period, for the overview. */
    public static function byRep(string $from, string $to): array
    {
        $attributed = RepAttribution::EXPR;
        $wholesale  = self::wholesaleExpr();
        $commission = self::commissionExpr();

        return Database::select("
            SELECT {$attributed} AS sales_rep_id,
                   sr.name       AS rep_name,
                   COUNT(DISTINCT i.id)                     AS invoices,
                   COALESCE(SUM(ili.line_total), 0)         AS revenue,
                   COALESCE(SUM({$commission}), 0)          AS total,
                   SUM({$wholesale} IS NULL)                AS lines_no_wholesale
            FROM invoice_line_items ili
            JOIN invoices i      ON i.id = ili.invoice_id
            JOIN customers c     ON c.id = i.customer_id
            LEFT JOIN products p ON p.id = ili.product_id
            JOIN sales_reps sr   ON sr.id = {$attributed}
            WHERE i.status <> 'void'
              AND i.invoice_date BETWEEN :from AND :to
              AND sr.rep_type IN ('person','employee','owner')
              -- is_active too, matching AdminRepository::activeSellingReps(). Without it
              -- this listed retired reps the goals screen does not, so the two screens
              -- disagreed about who the team is.
              AND sr.is_active = 1
            -- GROUP BY the ALIAS, not the expression again. MySQL runs with
            -- only_full_group_by and would not accept the repeated COALESCE/CASE as
            -- matching the one in the SELECT list, so this query threw 1055 every time
            -- it ran. It only renders for an unrestricted user, which is why the error
            -- sat here unnoticed from the day it was written.
            GROUP BY sales_rep_id, sr.name
            ORDER BY total DESC
        ", [':from' => $from, ':to' => $to]);
    }

    /**
     * The wholesale price for a product right now, PER INVOICED UNIT, for snapshotting at
     * invoice time.
     *
     * Divided here, once, so the stored snapshot is already in the same unit as the line
     * it sits on and nothing downstream has to remember to divide it again. A missing or
     * zero price_unit_qty is treated as 1 rather than as an error: the column is NOT NULL
     * DEFAULT 1 and the only way to see something else is a caller that forgot to select
     * it, in which case 1 is what it would have been anyway for all but three unit codes.
     */
    public static function wholesaleFor(array $product): ?float
    {
        $per = (float)($product['price_unit_qty'] ?? 1);
        if ($per <= 0) {
            $per = 1.0;
        }

        foreach (self::WHOLESALE as $column) {
            $value = $product[$column] ?? null;
            if ($value !== null && (float)$value > 0) {
                return round((float)$value / $per, 4);
            }
        }
        return null;
    }
}
