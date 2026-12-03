<?php

declare(strict_types=1);

/**
 * Prove the payment type feature holds, against the real database.
 *
 * php -l cannot see inside an SQL string and a 200 from curl only proves the login
 * redirect worked, so every claim made about this feature is re-asserted here.
 *
 * Rewritten 3 Dec 2026, when Terms and Payment type became one field. The list is now
 * the payment_terms table and the ship gate hangs off its is_credit_card flag, so these
 * checks are about rows an admin can change rather than about an enum definition.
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

echo "\n== The orders table can hold a payment type ==\n";

/*
 * Verified by effect, not by migration 152 being recorded as applied: migration 034 was
 * marked applied while the column it was meant to change was untouched. This one matters
 * more than most — sales_orders has never had this column, so the Terms dropdown on an
 * order was posting a value the repository silently dropped.
 */
$col = Database::selectOne("SHOW COLUMNS FROM sales_orders LIKE 'payment_term_id'");
$col === false
    ? $bad('sales_orders.payment_term_id is missing — the order form has nowhere to save to')
    : $ok('sales_orders.payment_term_id exists');

echo "\n== Chip's list is there to choose from ==\n";

$wanted = [
    'ACH', 'Check', 'Net 30', 'Net 60', 'Net 90',
    '50% Down 50% Due on Completion', 'Samples', 'Prepaid', 'Cash', 'Credit Card',
];

$rows   = Database::select('SELECT id, name, days_due, is_credit_card, is_active FROM payment_terms');
$byName = [];
foreach ($rows as $r) {
    $byName[strtolower((string)$r['name'])] = $r;
}

foreach ($wanted as $name) {
    $row = $byName[strtolower($name)] ?? null;

    if ($row === null) {
        $bad("'{$name}' is not in the list");
    } elseif ((int)$row['is_active'] !== 1) {
        $bad("'{$name}' exists but is inactive, so nobody can pick it");
    } else {
        $ok("'{$name}' is on the menu");
    }
}

/*
 * And nothing else. Chip, 3 Dec 2026: "we don't need all of those." The QuickBooks
 * import left 32 of them and the whole point of the list is that somebody taking an
 * order can read it in one glance — so an extra one creeping back in is a regression,
 * not an inconvenience, and it is asserted here rather than noticed in six months.
 */
$extra = array_values(array_filter(
    $rows,
    static fn (array $r) => (int)$r['is_active'] === 1
        && !in_array(strtolower((string)$r['name']), array_map('strtolower', $wanted), true)
));

$extra === []
    ? $ok('nothing else is active — the dropdown is exactly the list')
    : $bad('also active, and nobody asked for: ' . implode(', ', array_column($extra, 'name')));

/*
 * Exactly one type drives the gate, and it has to be the card. A second one flagged by
 * accident would stop orders nobody meant to stop, and none flagged would mean the rule
 * silently does nothing — the failure that looks like everything working.
 */
$cards = array_values(array_filter($rows, static fn (array $r) => (int)$r['is_credit_card'] === 1));

count($cards) === 1 && strtolower((string)$cards[0]['name']) === 'credit card'
    ? $ok('"Credit Card" is the one type that holds a shipment')
    : $bad(sprintf(
        'flagged as "must be paid before shipping": %s — expected Credit Card and nothing else',
        $cards === [] ? 'nothing, so the ship gate can never fire' : implode(', ', array_column($cards, 'name'))
    ));

echo "\n== require_() takes a real type and refuses anything else ==\n";

foreach (array_slice($rows, 0, 3) as $r) {
    try {
        PaymentType::require_((string)$r['id']) === (int)$r['id']
            ? $ok("require_({$r['id']}) accepts '{$r['name']}'")
            : $bad("require_({$r['id']}) returned the wrong id");
    } catch (\RuntimeException $e) {
        $bad("require_({$r['id']}) refused '{$r['name']}', which is a real type");
    }
}

foreach (['', '  ', '0', 'terms', 'credit_card', '999999', 'null'] as $junk) {
    try {
        PaymentType::require_($junk);
        $bad("require_('{$junk}') let through something that is not a payment type");
    } catch (\RuntimeException $e) {
        $ok("require_('{$junk}') is refused");
    }
}

echo "\n== The gate blocks the right orders and only those ==\n";

/*
 * Against the live table rather than fixtures. A fixture would prove the arithmetic and
 * nothing about the orders that actually exist, and it is those that stop the warehouse.
 */
$orders = Database::select("
    SELECT so.id, so.so_number, so.total_amount, so.approved_at,
           pt.name AS term_name,
           COALESCE(pt.is_credit_card, 0) AS is_card,
           (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.sales_order_id = so.id) AS paid
      FROM sales_orders so
 LEFT JOIN payment_terms pt ON pt.id = so.payment_term_id
");

$blockedExpected = [];

foreach ($orders as $o) {
    $shouldBlock = (int)$o['is_card'] === 1
        && (float)$o['paid'] + 0.005 < (float)$o['total_amount'];

    $actual = PaymentType::releaseBlock((int)$o['id']) !== null;

    if ($shouldBlock !== $actual) {
        $bad(sprintf(
            'SO %s: expected %s, got %s (type %s, paid %.2f of %.2f)',
            $o['so_number'],
            $shouldBlock ? 'blocked' : 'free',
            $actual ? 'blocked' : 'free',
            (string)($o['term_name'] ?? 'none'),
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
    SELECT COALESCE(pt.name, 'not recorded') AS t, COUNT(*) AS n
      FROM sales_orders so
 LEFT JOIN payment_terms pt ON pt.id = so.payment_term_id
  GROUP BY t ORDER BY n DESC
");
foreach ($counts as $c) {
    printf("  %-32s %d sales orders\n", $c['t'], (int)$c['n']);
}

echo $fail === 0
    ? "\nAll checks passed.\n\n"
    : "\n{$fail} check(s) FAILED.\n\n";

exit($fail === 0 ? 0 : 1);
