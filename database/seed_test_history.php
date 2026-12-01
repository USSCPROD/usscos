<?php

declare(strict_types=1);

/**
 * Synthetic buying history, for testing the features that need years of it.
 *
 * WHY THIS EXISTS
 * ---------------
 * Reorder reminders, seasonal planning, declining-account detection and forecast
 * accuracy are all claims about a pattern over time. The loaded extract holds a few
 * orders per customer ending in mid-2026, so those features can be asserted but not
 * demonstrated — and a feature that has only ever been asserted is a feature nobody has
 * actually seen work.
 *
 * WHAT IT DOES NOT DO
 * -------------------
 * It does not touch a single real customer. Every row it writes belongs to a customer
 * it creates, named "ZZ TEST — …", so removing it is exact rather than a best effort.
 * Attaching fake invoices to a real account would mean every later question about that
 * account — what they buy, what they are worth, when they last ordered — had a wrong
 * answer baked into it, and the error would outlive whoever remembered putting it there.
 *
 * Invoices are written as PAID, with no balance. An unpaid synthetic invoice would show
 * up in A/R aging and in the overdue figures on the dashboard, which are numbers people
 * read and believe.
 *
 * USAGE
 *   php database/seed_test_history.php              dry run — says what it would write
 *   php database/seed_test_history.php --commit     writes it
 *   php database/seed_test_history.php --remove     dry run of the teardown
 *   php database/seed_test_history.php --remove --commit    removes it
 *
 * The teardown deletes the test customers, and the invoices and lines go with them by
 * foreign key. Nothing else is touched.
 */

define('BASE_PATH', dirname(__DIR__));

/*
 * The minimum to reach the database the way the application does. Deliberately NOT
 * bootstrap/app.php: that one also loads the routes and starts a session, neither of
 * which a command-line script has any business doing.
 */
require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;

const TEST_PREFIX = 'ZZ TEST — ';

$commit = in_array('--commit', $argv, true);
$remove = in_array('--remove', $argv, true);

/**
 * The accounts, each shaped to exercise one thing.
 *
 * `pattern` is read by buildDates() below. Every date is relative to today, so the
 * fixture stays meaningful whenever it is run rather than drifting into the past.
 */
$accounts = [
    [
        'name'    => 'Steady Contractor',
        'why'     => 'Clean 42-day cadence for 4 years — a reorder date that should be right',
        'pattern' => ['type' => 'regular', 'interval' => 42, 'years' => 4, 'next_due_in' => -3],
        'value'   => [1800, 2600],
    ],
    [
        'name'    => 'Seasonal School',
        'why'     => 'March and August every year for 5 years — seasonal, not an average',
        'pattern' => ['type' => 'seasonal', 'months' => [3, 8], 'years' => 5],
        'value'   => [2200, 4800],
    ],
    [
        'name'    => 'Declining Account',
        'why'     => 'Was monthly and large, now quarterly and small — should read as declining',
        'pattern' => ['type' => 'declining', 'years' => 3],
        'value'   => [400, 5200],
    ],
    [
        'name'    => 'Lapsed Account',
        'why'     => 'Regular for 3 years, then nothing for 14 months — lapsed, NOT due',
        'pattern' => ['type' => 'regular', 'interval' => 60, 'years' => 3, 'stopped_months_ago' => 14],
        'value'   => [900, 1600],
    ],
    [
        'name'    => 'Growing Account',
        'why'     => 'Quarterly, each order bigger — the opposite trend to spot',
        'pattern' => ['type' => 'regular', 'interval' => 91, 'years' => 4, 'growth' => 1.18],
        'value'   => [600, 900],
    ],
    [
        'name'    => 'Due This Week',
        'why'     => 'Last order exactly one cadence ago — should appear as due now',
        'pattern' => ['type' => 'regular', 'interval' => 30, 'years' => 2, 'next_due_in' => 2],
        'value'   => [700, 1100],
    ],
    [
        'name'    => 'Continuous Buyer',
        'why'     => 'Every 4 days for 2 years — must be EXCLUDED from reorder reminders',
        'pattern' => ['type' => 'regular', 'interval' => 4, 'years' => 2],
        'value'   => [150, 400],
    ],
    [
        'name'    => 'Two Orders Only',
        'why'     => 'Two orders ever — not enough to call a rhythm, must be excluded',
        'pattern' => ['type' => 'sparse', 'count' => 2],
        'value'   => [1200, 1900],
    ],
];

/**
 * The order dates for one account, newest last.
 *
 * @return array<int,string> Y-m-d
 */
function buildDates(array $p): array
{
    $today = new DateTimeImmutable('today');
    $dates = [];

    switch ($p['type']) {
        case 'regular':
            $interval = (int)$p['interval'];
            $count    = (int)floor(((int)$p['years'] * 365) / $interval);

            // Where the most recent order sits. next_due_in is how many days until the
            // NEXT one is expected, so a negative number means already overdue.
            $endOffset = isset($p['stopped_months_ago'])
                ? (int)$p['stopped_months_ago'] * 30
                : $interval - (int)($p['next_due_in'] ?? $interval);

            for ($i = $count - 1; $i >= 0; $i--) {
                $dates[] = $today->modify('-' . ($endOffset + ($i * $interval)) . ' days')->format('Y-m-d');
            }
            break;

        case 'seasonal':
            $year = (int)$today->format('Y');
            for ($y = $year - (int)$p['years']; $y <= $year; $y++) {
                foreach ($p['months'] as $m) {
                    $d = new DateTimeImmutable(sprintf('%04d-%02d-12', $y, $m));
                    if ($d < $today) {
                        $dates[] = $d->format('Y-m-d');
                    }
                }
            }
            break;

        case 'declining':
            // Monthly three years ago, stretching out to quarterly now.
            $cursor = $today->modify('-' . ((int)$p['years'] * 365) . ' days');
            $gap    = 30;
            while ($cursor < $today->modify('-45 days')) {
                $dates[] = $cursor->format('Y-m-d');
                $cursor  = $cursor->modify('+' . (int)round($gap) . ' days');
                $gap     = min(95, $gap * 1.07);
            }
            break;

        case 'sparse':
            $dates[] = $today->modify('-400 days')->format('Y-m-d');
            $dates[] = $today->modify('-120 days')->format('Y-m-d');
            break;
    }

    sort($dates);

    return $dates;
}

/** Deterministic pseudo-random, so two dry runs report the same plan. */
function amountFor(array $account, int $index, int $total): float
{
    [$low, $high] = $account['value'];
    $p            = $account['pattern'];

    // A stable wobble, not rand(): a dry run that reports different numbers each time
    // cannot be checked against what actually got written.
    $wobble = (sin($index * 2.3) + 1) / 2;
    $base   = $low + ($high - $low) * $wobble;

    if (($p['type'] ?? '') === 'declining') {
        // Oldest orders large, newest small.
        $base *= 1.0 - (0.75 * ($index / max(1, $total - 1)));
    }

    if (!empty($p['growth'])) {
        $base *= $p['growth'] ** ($index / max(1, $total - 1) * 3);
    }

    return round($base, 2);
}

// ── Teardown ────────────────────────────────────────────────────────────────

if ($remove) {
    $rows = Database::select(
        'SELECT c.id, c.company_name, COUNT(i.id) AS invoices
           FROM customers c
      LEFT JOIN invoices i ON i.customer_id = c.id
          WHERE c.company_name LIKE ?
       GROUP BY c.id, c.company_name',
        [TEST_PREFIX . '%']
    );

    if (!$rows) {
        echo "Nothing to remove — no test customers found.\n";
        exit(0);
    }

    foreach ($rows as $r) {
        printf("  %-42s %4d invoice(s)\n", $r['company_name'], (int)$r['invoices']);
    }

    if (!$commit) {
        echo "\nDry run. Nothing deleted. Add --commit to remove these.\n";
        exit(0);
    }

    Database::beginTransaction();

    try {
        foreach ($rows as $r) {
            // Lines first, then invoices, then the customer: explicit rather than
            // trusting every one of these to cascade.
            Database::delete(
                'DELETE li FROM invoice_line_items li
                   JOIN invoices i ON i.id = li.invoice_id
                  WHERE i.customer_id = ?',
                [(int)$r['id']]
            );
            Database::delete('DELETE FROM invoices WHERE customer_id = ?', [(int)$r['id']]);
            Database::delete('DELETE FROM customers WHERE id = ?', [(int)$r['id']]);
        }

        Database::commit();
        echo "\nRemoved " . count($rows) . " test customer(s) and their history.\n";
    } catch (Throwable $e) {
        Database::rollback();
        echo "\nFailed, nothing removed: " . $e->getMessage() . "\n";
        exit(1);
    }

    exit(0);
}

// ── Seed ────────────────────────────────────────────────────────────────────

$existing = Database::selectOne(
    'SELECT COUNT(*) AS n FROM customers WHERE company_name LIKE ?',
    [TEST_PREFIX . '%']
);

if ((int)($existing['n'] ?? 0) > 0) {
    echo "Test customers already exist. Run with --remove --commit first.\n";
    exit(1);
}

$products = Database::select(
    'SELECT id, sku, name, price FROM products WHERE is_active = 1 AND price > 0 ORDER BY id LIMIT 8'
);

if (count($products) < 3) {
    echo "Not enough priced products to build line items from.\n";
    exit(1);
}

$repRow  = Database::selectOne("SELECT id FROM users WHERE is_active = 1 AND role = 'rep' ORDER BY id LIMIT 1");
$repId   = $repRow ? (int)$repRow['id'] : null;

$numRow  = Database::selectOne('SELECT MAX(CAST(invoice_number AS UNSIGNED)) AS n FROM invoices');
$nextNum = max(900000, (int)($numRow['n'] ?? 0) + 1000);

$plan       = [];
$totalRows  = 0;
$totalValue = 0.0;

foreach ($accounts as $account) {
    $dates = buildDates($account['pattern']);
    $sum   = 0.0;

    foreach ($dates as $i => $d) {
        $sum += amountFor($account, $i, count($dates));
    }

    $plan[] = [
        'account' => $account,
        'dates'   => $dates,
        'value'   => $sum,
    ];

    $totalRows  += count($dates);
    $totalValue += $sum;
}

echo "Test customers to create (all named \"" . TEST_PREFIX . "…\"):\n\n";

foreach ($plan as $p) {
    printf(
        "  %-26s %3d invoices  %10s  %s → %s\n",
        $p['account']['name'],
        count($p['dates']),
        '$' . number_format($p['value'], 0),
        $p['dates'] ? $p['dates'][0] : '—',
        $p['dates'] ? end($p['dates']) : '—'
    );
    printf("  %-26s %s\n\n", '', $p['account']['why']);
}

printf("  %d customers, %d invoices, %s of synthetic revenue.\n", count($plan), $totalRows, '$' . number_format($totalValue, 0));

if (!$commit) {
    echo "\nDry run. Nothing written. Add --commit to write it.\n";
    exit(0);
}

Database::beginTransaction();

try {
    foreach ($plan as $p) {
        $account = $p['account'];
        $name    = TEST_PREFIX . $account['name'];

        $customerId = (int)Database::insert(
            'INSERT INTO customers
                (company_name, quickbooks_name, first_name, last_name, email, phone, customer_type,
                 bill_address_1, bill_city, bill_state, bill_zip,
                 rep_id, is_active, notes, created_at, updated_at)
             VALUES
                (:company_name, :company_name2, :first_name, :last_name, :email, :phone, :customer_type,
                 :addr, :city, :state, :zip,
                 :rep_id, 1, :notes, NOW(), NOW())',
            [
                'company_name'  => $name,
                // NOT NULL with no default. The same value under a second name,
                // because a named parameter may appear only once per query.
                'company_name2' => $name,
                'first_name'    => 'Test',
                'last_name'     => 'Account',
                'email'         => 'test+' . strtolower(str_replace(' ', '', $account['name'])) . '@example.invalid',
                'phone'         => '555-0100',
                'customer_type' => 'Commercial',
                'addr'          => '1 Test Way',
                'city'          => 'Alpharetta',
                'state'         => 'GA',
                'zip'           => '30004',
                'rep_id'        => $repId,
                // Written where anybody who opens the record will see it immediately.
                'notes'         => "SYNTHETIC TEST DATA — not a real customer.\n"
                                 . $account['why'] . "\n"
                                 . 'Remove with: php database/seed_test_history.php --remove --commit',
            ]
        );

        foreach ($p['dates'] as $i => $date) {
            $total   = amountFor($account, $i, count($p['dates']));
            $product = $products[$i % count($products)];
            $price   = (float)$product['price'];
            $qty     = max(1, (int)round($total / max(1, $price)));
            $line    = round($qty * $price, 2);

            $invoiceId = (int)Database::insert(
                'INSERT INTO invoices
                    (customer_id, invoice_number, status, invoice_date, due_date,
                     subtotal, tax_amount, discount_amount, total_amount,
                     amount_paid, balance_due, memo, rep_id, created_at, updated_at)
                 VALUES
                    (:customer_id, :invoice_number, :status, :invoice_date, :due_date,
                     :subtotal, 0, 0, :total,
                     :paid, 0, :memo, :rep_id, :created_at, :updated_at)',
                [
                    'customer_id'    => $customerId,
                    'invoice_number' => (string)$nextNum++,
                    // Paid, always. An unpaid synthetic invoice would land in A/R
                    // aging and in the overdue figure on the dashboard.
                    'status'         => 'paid',
                    'invoice_date'   => $date,
                    'due_date'       => (new DateTimeImmutable($date))->modify('+30 days')->format('Y-m-d'),
                    'subtotal'       => $line,
                    'total'          => $line,
                    'paid'           => $line,
                    'memo'           => 'SYNTHETIC TEST DATA',
                    'rep_id'         => $repId,
                    // Twice under two names: a named parameter may appear only once
                    // per query, which is why this is not :created_at used twice.
                    'created_at'     => $date . ' 10:00:00',
                    'updated_at'     => $date . ' 10:00:00',
                ]
            );

            Database::insert(
                'INSERT INTO invoice_line_items
                    (invoice_id, product_id, sort_order, description, qty, unit_price,
                     discount_pct, is_taxable, line_total, created_at, updated_at)
                 VALUES (:invoice_id, :product_id, 1, :description, :qty, :unit_price,
                         0, 0, :line_total, NOW(), NOW())',
                [
                    'invoice_id'  => $invoiceId,
                    'product_id'  => (int)$product['id'],
                    'description' => (string)$product['name'],
                    'qty'         => $qty,
                    'unit_price'  => $price,
                    'line_total'  => $line,
                ]
            );
        }
    }

    Database::commit();
    echo "\nWritten. Remove it with: php database/seed_test_history.php --remove --commit\n";
} catch (Throwable $e) {
    Database::rollback();
    echo "\nFailed, nothing written: " . $e->getMessage() . "\n";
    exit(1);
}
