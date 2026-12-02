<?php

declare(strict_types=1);

/**
 * Does the price list agree with the invoices about what a unit is?
 *
 * Written 2 Dec 2026 after Chris Danis's commission statement read -$85,244. Nothing was
 * wrong with the arithmetic: invoices count gallons and the price list quotes pails, so
 * every gallon of bulk liquid was costed as five. `php -l` cannot see inside a SQL string
 * and a curl only reaches the login redirect, so the only way to know these queries run
 * and return sane numbers is to run them.
 *
 * Reports, per unit of measure, what a line sold for against what it is costed at. A unit
 * priced in the same terms it is invoiced in lands near 1. Anything far from 1 is either a
 * products.price_unit_qty that is wrong or a unit nobody has looked at yet.
 *
 * Read only. Changes nothing.
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;
use App\Services\RepCommission;

/** Far enough from 1 to be a unit mismatch rather than a thin margin. */
const SUSPECT_LOW  = 0.5;
const SUSPECT_HIGH = 1.6;

/** Below this, one odd invoice swings the average and the ratio means nothing. */
const MIN_LINES = 10;

$problems = 0;

echo "Costed price vs sold price, by unit of measure\n";
echo str_repeat('=', 78), "\n\n";

$rows = Database::select(
    "SELECT COALESCE(p.uom_code, '(none)') AS uom,
            MAX(p.price_unit_qty)          AS price_unit_qty,
            COUNT(*)                       AS line_count,
            SUM(ili.line_total)            AS sold,
            SUM(COALESCE(NULLIF(p.dist_price_2026, 0), NULLIF(p.dist_price, 0))
                / NULLIF(p.price_unit_qty, 0) * ili.qty) AS costed
       FROM invoice_line_items ili
       JOIN invoices i  ON i.id = ili.invoice_id
       JOIN products p  ON p.id = ili.product_id
      WHERE i.status <> 'void'
        AND ili.unit_price > 0
   GROUP BY p.uom_code
   ORDER BY line_count DESC"
);

printf("%-16s %7s %8s %14s %14s %7s\n", 'Unit', 'covers', 'lines', 'sold', 'costed', 'ratio');
echo str_repeat('-', 78), "\n";

foreach ($rows as $row) {
    $sold   = (float)$row['sold'];
    $costed = (float)$row['costed'];
    $lines  = (int)$row['line_count'];
    $ratio  = $sold > 0 ? $costed / $sold : 0.0;

    /*
     * A thin sample is reported but never called a problem. Three lines of a unit nobody
     * sells is not evidence of anything, and a check that cries wolf on it gets ignored
     * when it finds the real thing.
     */
    $thin    = $lines < MIN_LINES;
    $suspect = !$thin && ($ratio < SUSPECT_LOW || $ratio > SUSPECT_HIGH);

    printf(
        "%-16s %7s %8d %14s %14s %7s %s\n",
        substr((string)$row['uom'], 0, 16),
        rtrim(rtrim(number_format((float)$row['price_unit_qty'], 4), '0'), '.'),
        $lines,
        number_format($sold),
        number_format($costed),
        number_format($ratio, 2),
        $suspect ? '  <-- CHECK' : ($thin ? '  (thin)' : '')
    );

    if ($suspect) {
        $problems++;
    }
}

echo "\n";

/*
 * Products that have never been invoiced have no ratio to read, so a wrong price_unit_qty
 * on them is invisible above. Listing the units involved is the only warning available
 * until somebody sells one.
 */
$unsold = Database::select(
    "SELECT COALESCE(p.uom_code, '(none)') AS uom,
            COUNT(*)               AS products,
            MAX(p.price_unit_qty)  AS price_unit_qty
       FROM products p
      WHERE p.is_active = 1
        AND NOT EXISTS (SELECT 1 FROM invoice_line_items ili WHERE ili.product_id = p.id)
   GROUP BY p.uom_code
     HAVING MAX(p.price_unit_qty) <> 1
   ORDER BY products DESC"
);

if ($unsold) {
    echo "Units set to something other than 1 with no invoice history to confirm it:\n";
    foreach ($unsold as $row) {
        printf(
            "  %-16s %4d product(s), price covers %s — unverified\n",
            (string)$row['uom'],
            (int)$row['products'],
            rtrim(rtrim(number_format((float)$row['price_unit_qty'], 4), '0'), '.')
        );
    }
    echo "\n";
}

/*
 * And run the real commission queries. Half the point of this script is that the SQL in
 * RepCommission is built by string concatenation, so a mistake in it is invisible to the
 * linter and shows up as a 500 on somebody's pay statement.
 */
echo "Commission queries\n";
echo str_repeat('=', 78), "\n";

$from = date('Y-01-01');
$to   = date('Y-m-d');

foreach (Database::select(
    "SELECT id, name FROM sales_reps
      WHERE is_active = 1 AND rep_type IN ('person','employee','owner')
   ORDER BY name"
) as $rep) {
    $summary = RepCommission::summary((int)$rep['id'], $from, $to);
    $lines   = RepCommission::lines((int)$rep['id'], $from, $to, 5);

    $margin = $summary['revenue_commissionable'] > 0
        ? ($summary['total'] / $summary['revenue_commissionable']) * 100
        : 0.0;

    printf(
        "  %-22s %12s on %12s  %6s%%  %d line(s), %d credit only\n",
        substr((string)$rep['name'], 0, 22),
        number_format($summary['total']),
        number_format($summary['revenue_commissionable']),
        number_format($margin, 1),
        $summary['lines'],
        $summary['lines_no_commission']
    );

    /*
     * A negative commission across a whole year is the symptom this script exists to
     * catch. One invoice can legitimately lose money; twelve months of selling below your
     * own buy price is a costing fault, not a sales record.
     */
    if ($summary['total'] < 0) {
        echo "      ^ NEGATIVE for the year — costing is wrong, not the selling\n";
        $problems++;
    }
    if ($lines === []) {
        continue;
    }
}

RepCommission::byRep($from, $to);
echo "\n  byRep() ran.\n";

echo "\n", str_repeat('=', 78), "\n";
echo $problems === 0
    ? "No problems found.\n"
    : "{$problems} thing(s) to look at.\n";

exit($problems === 0 ? 0 : 1);
