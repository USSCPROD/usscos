<?php

declare(strict_types=1);

/**
 * Prove the payment type feature holds, against the real database.
 *
 * php -l cannot see inside an SQL string and a 200 from curl only proves the login
 * redirect worked, so every claim made about this feature is re-asserted here.
 *
 * Run:  php database/check_payment_gate.php
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;
use App\Services\PaymentType;

$fail = 0;
$ok   = static function (string $what) { echo "  ok    {$what}\n"; };
$bad  = static function (string $what) use (&$fail) { $fail++; echo "  FAIL  {$what}\n"; };

echo "\n== Columns exist, with the right values ==\n";

foreach (['sales_orders', 'invoices'] as $table) {
    $col = Database::selectOne("SHOW COLUMNS FROM {$table} LIKE 'payment_type'");
    if ($col === false) {
        $bad("{$table}.payment_type is missing");
        continue;
    }
    // Verified by effect, not by the migration being recorded: migration 034 was marked
    // applied while the column it was meant to extend was unchanged.
    $missing = array_filter(
        array_keys(PaymentType::LABELS),
        static fn (string $v) => !str_contains((string)$col['Type'], "'{$v}'")
    );
    $missing === []
        ? $ok("{$table}.payment_type holds every type the UI offers")
        : $bad("{$table}.payment_type is missing: " . implode(', ', $missing));
}

echo "\n== clean() only lets through what the column can store ==\n";

foreach (array_keys(PaymentType::LABELS) as $value) {
    PaymentType::clean($value) === $value
        ? $ok("clean('{$value}') is kept")
        : $bad("clean('{$value}') was dropped");
}

foreach (['', '  ', 'paypal', 'CREDIT_CARD', 'credit card', '0', 'null'] as $junk) {
    PaymentType::clean($junk) === null
        ? $ok("clean('{$junk}') becomes NULL")
        : $bad("clean('{$junk}') leaked a value the column would reject");
}

echo "\n== The gate blocks the right orders and only those ==\n";

/*
 * Against the live table rather than fixtures. A fixture would prove the arithmetic and
 * nothing about the orders that actually exist, and it is those that stop the warehouse.
 */
$orders = Database::select("
    SELECT so.id, so.so_number, so.payment_type, so.total_amount, so.approved_at,
           (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.sales_order_id = so.id) AS paid
      FROM sales_orders so
");

$blockedExpected = [];

foreach ($orders as $o) {
    $shouldBlock = $o['payment_type'] === PaymentType::CARD
        && (float)$o['paid'] + 0.005 < (float)$o['total_amount'];

    $actual = PaymentType::releaseBlock((int)$o['id']) !== null;

    if ($shouldBlock !== $actual) {
        $bad(sprintf(
            'SO %s: expected %s, got %s (type %s, paid %.2f of %.2f)',
            $o['so_number'],
            $shouldBlock ? 'blocked' : 'free',
            $actual ? 'blocked' : 'free',
            (string)($o['payment_type'] ?? 'none'),
            (float)$o['paid'],
            (float)$o['total_amount']
        ));
    }

    if ($shouldBlock) {
        $blockedExpected[] = (int)$o['id'];
    }
}

$ok(sprintf('%d orders checked one at a time', count($orders)));

/*
 * The list query and the single-order query are two copies of one rule, and two copies
 * drift. This makes them answer the same question about the same orders every run.
 */
$batch = array_keys(PaymentType::blockedForRelease(array_column($orders, 'id')));
sort($batch);
sort($blockedExpected);

$batch === $blockedExpected
    ? $ok(sprintf('the list query agrees with the one-at-a-time check (%d blocked)', count($batch)))
    : $bad('the list query and releaseBlock() disagree: '
        . implode(',', $batch) . ' vs ' . implode(',', $blockedExpected));

echo "\n== Nothing already on the warehouse floor is retrospectively blocked ==\n";

/*
 * The gate is on the act of approving, not on being approved. An order released last
 * week must not start reading as blocked now — the pickers would be looking at work
 * the screens say should not exist.
 */
$alreadyOut = array_filter(
    $orders,
    static fn (array $o) => $o['approved_at'] !== null && in_array((int)$o['id'], $blockedExpected, true)
);

if ($alreadyOut === []) {
    $ok('no approved order is in the blocked list');
} else {
    // Reported, not failed: it is a real state the business can be in if somebody
    // records a card type after the order went out, and the gate correctly leaves it
    // on the floor. Worth seeing, because it is money to chase.
    foreach ($alreadyOut as $o) {
        echo "  note  SO {$o['so_number']} is already approved and unpaid by card — chase, do not recall\n";
    }
}

echo "\n== What is recorded today ==\n";

$counts = Database::select("
    SELECT COALESCE(payment_type, 'not recorded') AS t, COUNT(*) AS n
      FROM sales_orders GROUP BY t ORDER BY n DESC
");
foreach ($counts as $c) {
    printf("  %-14s %d sales orders\n", $c['t'], (int)$c['n']);
}

echo $fail === 0
    ? "\nAll checks passed.\n\n"
    : "\n{$fail} check(s) FAILED.\n\n";

exit($fail === 0 ? 0 : 1);
