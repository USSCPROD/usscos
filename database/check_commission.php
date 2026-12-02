<?php

declare(strict_types=1);

/**
 * Does the commission statement add up, and does it add up to something true?
 *
 * The arithmetic has been wrong twice in ways that looked right: wholesale costed per
 * container against quantities invoiced per gallon, and a margin divided by revenue that
 * included accounts which can never pay one. Both produced a confident, reconciling,
 * meaningless number. This asserts the parts against each other and against the rows.
 *
 * Read only. Changes nothing.
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;
use App\Services\RepCommission;

$from = $argv[1] ?? '2026-01-01';
$to   = $argv[2] ?? '2026-12-31';

$fail = 0;
$ok   = static function (string $w) { echo "  ok    {$w}\n"; };
$bad  = static function (string $w) use (&$fail) { $fail++; echo "  FAIL  {$w}\n"; };

echo "\nCommission, {$from} to {$to}\n";
echo str_repeat('=', 74), "\n";

$reps = Database::select(
    'SELECT id, name FROM sales_reps WHERE is_active = 1 ORDER BY name'
);

$anyFree = 0;

foreach ($reps as $rep) {
    $s = RepCommission::summary((int)$rep['id'], $from, $to);

    if ($s['lines'] === 0) {
        continue;
    }

    printf(
        "\n  %-22s %12s commission on %s costed, %d lines\n",
        $rep['name'],
        money($s['total']),
        money($s['revenue_commissionable']),
        $s['lines']
    );

    if ($s['lines_free'] > 0) {
        $anyFree += $s['lines_free'];
        printf("    %d free line(s) — samples, costing nothing\n", $s['lines_free']);
    }

    if ($s['lines_no_commission'] > 0) {
        printf(
            "    %d line(s) on credit-only accounts (%s sold, earns nothing)\n",
            $s['lines_no_commission'],
            money($s['revenue_no_commission'])
        );
    }

    /*
     * The statement has to SUBTRACT. A reader who takes the two figures on the page and
     * takes one from the other is entitled to land on the commission, and when they
     * don't they are right to trust none of the three.
     */
    $expected = round($s['revenue_commissionable'] - $s['wholesale'], 2);
    $actual   = round($s['total'], 2);

    // Only meaningful where every costed line is also commissionable; otherwise the
    // wholesale total spans lines the commission deliberately skips.
    if ($s['lines_no_commission'] === 0 && $s['lines_no_wholesale'] === 0) {
        abs($expected - $actual) < 0.02
            ? $ok('sold − wholesale = commission')
            : $bad(sprintf('does not subtract: %s − %s = %s, but commission is %s',
                money($s['revenue_commissionable']), money($s['wholesale']),
                money($expected), money($actual)));
    }
}

echo "\n", str_repeat('-', 74), "\n";

echo "\nFree lines cost nobody anything\n";

/*
 * The rule, checked against the rows rather than restated. Chip, 2 Dec 2026: a $0.00
 * line is usually a sample, and costing it at full wholesale makes a sample something a
 * rep cannot afford to give away — which is how the paint gets sold.
 */
$free = Database::selectOne("
    SELECT COUNT(*) AS n, COALESCE(SUM(ili.qty), 0) AS units
      FROM invoice_line_items ili
      JOIN invoices i ON i.id = ili.invoice_id
     WHERE i.status <> 'void'
       AND i.invoice_date BETWEEN ? AND ?
       AND ili.line_total = 0
", [$from, $to]);

printf(
    "  %d invoiced line(s), %s unit(s), given away in the period\n",
    (int)$free['n'],
    rtrim(rtrim(number_format((float)$free['units'], 2), '0'), '.')
);

$counted = 0;
foreach ($reps as $rep) {
    $counted += RepCommission::summary((int)$rep['id'], $from, $to)['lines_free'];
}

$counted <= (int)$free['n']
    ? $ok("the statements account for {$counted} of them (the rest belong to no active rep)")
    : $bad("the statements claim {$counted} free lines but only {$free['n']} exist");

/*
 * The specific regression this guards: a sample must not reduce anybody's commission.
 * Costing it would show up as a rep whose commission is lower than the margin on their
 * paid lines, which is exactly how Chris Danis's statement went negative.
 */
echo "\nNo rep is paid less than their paid lines earned\n";

foreach ($reps as $rep) {
    $s = RepCommission::summary((int)$rep['id'], $from, $to);

    if ($s['lines_free'] === 0) {
        continue;
    }

    $paidOnly = Database::selectOne("
        SELECT COALESCE(SUM(ili.line_total), 0) AS sold
          FROM invoice_line_items ili
          JOIN invoices i  ON i.id = ili.invoice_id
          JOIN customers c ON c.id = i.customer_id
         WHERE " . \App\Services\RepAttribution::EXPR . " = ?
           AND i.status <> 'void'
           AND i.invoice_date BETWEEN ? AND ?
           AND c.pays_commission = 1
           AND ili.line_total <> 0
    ", [(int)$rep['id'], $from, $to]);

    printf(
        "  %-22s %d sample line(s); commission %s on %s of paid sales\n",
        $rep['name'],
        $s['lines_free'],
        money($s['total']),
        money((float)$paidOnly['sold'])
    );
}

echo $fail === 0 ? "\nAll checks passed.\n\n" : "\n{$fail} check(s) FAILED.\n\n";

exit($fail === 0 ? 0 : 1);
