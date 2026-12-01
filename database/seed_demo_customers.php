<?php

declare(strict_types=1);

/**
 * Fill the first ten customers with believable data, so the screens can be looked at.
 *
 * WHY
 * ---
 * Most screens in USSCOS only show their character when a customer has history on them:
 * contacts with roles, a second delivery address with instructions, orders at different
 * stages, a quote that was revised, a complaint somebody promised to fix. The imported
 * extract gives invoices and little else, so the demonstration keeps being an empty
 * table with a sentence under it.
 *
 * THIS WRITES TO REAL CUSTOMER RECORDS
 * ------------------------------------
 * Deliberately, because that is what was asked for, and because everything in this
 * database is deleted before the real import. It is still fake data on real names, so:
 *
 *   - every row it writes is marked DEMO DATA in a field a person will see;
 *   - it only ever touches the ten customers listed below, by id;
 *   - --remove takes all of it out again, matching on both the mark and those ids.
 *
 * It does NOT touch the invoices that came from the import. Those are the real history
 * and this script has no business editing them.
 *
 * USAGE
 *   php database/seed_demo_customers.php             dry run — says what it would write
 *   php database/seed_demo_customers.php --commit    writes it
 *   php database/seed_demo_customers.php --remove             dry run of the teardown
 *   php database/seed_demo_customers.php --remove --commit    takes it out
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;

/** The mark that makes every row removable. Shown on screen, not hidden in a comment. */
const MARK = 'DEMO DATA';

$commit = in_array('--commit', $argv, true);
$remove = in_array('--remove', $argv, true);

// ── Which customers ─────────────────────────────────────────────────────────

$customers = Database::select(
    'SELECT id, company_name, email, phone FROM customers ORDER BY company_name ASC LIMIT 10'
);

if (count($customers) < 1) {
    echo "No customers found.\n";
    exit(1);
}

$ids = array_map(static fn ($c) => (int)$c['id'], $customers);
$in  = implode(',', $ids);

// ── Teardown ────────────────────────────────────────────────────────────────

if ($remove) {
    $counts = [
        'issues'    => "SELECT COUNT(*) n FROM customer_issues   WHERE customer_id IN ($in) AND detail LIKE '%" . MARK . "%'",
        'quotes'    => "SELECT COUNT(*) n FROM quotes            WHERE customer_id IN ($in) AND internal_notes LIKE '%" . MARK . "%'",
        'orders'    => "SELECT COUNT(*) n FROM sales_orders      WHERE customer_id IN ($in) AND internal_notes LIKE '%" . MARK . "%'",
        'contacts'  => "SELECT COUNT(*) n FROM customer_contacts WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'",
        'locations' => "SELECT COUNT(*) n FROM customer_locations WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'",
        'profiles'  => "SELECT COUNT(*) n FROM customer_profiles WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'",
        'tasks'     => "SELECT COUNT(*) n FROM tasks             WHERE customer_id IN ($in) AND description LIKE '%" . MARK . "%'",
        'notes'     => "SELECT COUNT(*) n FROM customer_notes    WHERE customer_id IN ($in) AND body LIKE '%" . MARK . "%'",
        'reorders'  => "SELECT COUNT(*) n FROM customer_reorders WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'",
    ];

    echo "Demo rows on the first ten customers:\n\n";
    $total = 0;

    foreach ($counts as $label => $sql) {
        $n = (int)(Database::selectOne($sql)['n'] ?? 0);
        $total += $n;
        printf("  %-10s %d\n", $label, $n);
    }

    if ($total === 0) {
        echo "\nNothing to remove.\n";
        exit(0);
    }

    if (!$commit) {
        echo "\nDry run. Nothing deleted. Add --commit to remove them.\n";
        exit(0);
    }

    Database::beginTransaction();

    try {
        // Children first where the foreign key does not cascade for us.
        Database::delete("DELETE li FROM sales_order_line_items li JOIN sales_orders so ON so.id = li.sales_order_id
                           WHERE so.customer_id IN ($in) AND so.internal_notes LIKE '%" . MARK . "%'");
        Database::delete("DELETE li FROM quote_line_items li JOIN quotes q ON q.id = li.quote_id
                           WHERE q.customer_id IN ($in) AND q.internal_notes LIKE '%" . MARK . "%'");

        Database::delete("DELETE FROM customer_issues    WHERE customer_id IN ($in) AND detail LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM quotes             WHERE customer_id IN ($in) AND internal_notes LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM sales_orders       WHERE customer_id IN ($in) AND internal_notes LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM customer_contacts  WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM customer_locations WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM customer_profiles  WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM tasks              WHERE customer_id IN ($in) AND description LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM customer_notes     WHERE customer_id IN ($in) AND body LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM customer_reorders  WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'");
        Database::delete("DELETE FROM activity_log       WHERE customer_id IN ($in) AND description LIKE '%" . MARK . "%'");

        Database::commit();
        echo "\nRemoved.\n";
    } catch (Throwable $e) {
        Database::rollback();
        echo "\nFailed, nothing removed: " . $e->getMessage() . "\n";
        exit(1);
    }

    exit(0);
}

// ── What to write ───────────────────────────────────────────────────────────

$already = (int)(Database::selectOne(
    "SELECT COUNT(*) n FROM customer_contacts WHERE customer_id IN ($in) AND notes LIKE '%" . MARK . "%'"
)['n'] ?? 0);

if ($already > 0) {
    echo "Demo data is already on these customers. Run with --remove --commit first.\n";
    exit(1);
}

$products = Database::select(
    'SELECT id, sku, name, price, quickbooks_item FROM products
      WHERE is_active = 1 AND price > 0 ORDER BY id LIMIT 12'
);

if (count($products) < 4) {
    echo "Not enough priced products to build lines from.\n";
    exit(1);
}

$userRow = Database::selectOne("SELECT id FROM users WHERE is_active = 1 ORDER BY id LIMIT 1");
$userId  = (int)($userRow['id'] ?? 1);

$repRow  = Database::selectOne("SELECT id FROM sales_reps WHERE is_active = 1 ORDER BY id LIMIT 1");
$repId   = $repRow ? (int)$repRow['id'] : null;

/* Names and shapes that read like a paint and stencil customer, not like Lorem Ipsum —
   the point is to look at the screens, and placeholder noise makes them unreadable. */
$people = [
    ['Dale',    'Hutchins',  'Grounds Supervisor',  'purchasing'],
    ['Marie',   'Okafor',    'Athletic Director',   'decision_maker'],
    ['Russ',    'Villanueva','Accounts Payable',    'accounts_payable'],
    ['Tanya',   'Breckin',   'Crew Lead',           'operations'],
    ['Pete',    'Sandoval',  'Receiving',           'shipping'],
];

$places = [
    ['Main yard',        '1400 Industrial Blvd', 'Box truck only — no semi. Gate code 4417.'],
    ['North campus',     '88 Scholars Way',      'Deliveries before 2pm; use the service road.'],
    ['Practice fields',  '3 Lakeview Rd',        'Call ahead, nobody on site Mondays.'],
];

$issueSets = [
    [
        ['shipping_damage', 'Two pails crushed on the pallet', 'high', 'open',
         'Driver noted it on the BOL. Photographs sent by the groundsman.',
         'Replacing both pails, no charge.', '-6 days'],
        ['shortage', 'One case short on the last delivery', 'normal', 'resolved',
         'Counted 11 cases against 12 on the packing slip.', null, null],
    ],
    [
        ['wrong_item', 'Handicap blue came instead of white', 'high', 'investigating',
         'Right SKU on the paperwork, wrong product in the box.',
         'Collecting the blue and shipping white Thursday.', '+3 days'],
        ['quality', 'Paint not covering on synthetic', 'normal', 'waiting_customer',
         'Two coats and still shadowing. Asked them for the batch number.', null, null],
    ],
    [
        ['late', 'Missed the Friday before the season', 'urgent', 'open',
         'Needed it for the first home game. Arrived the following Tuesday.',
         'Freight refunded, and they are on the priority list next season.', '-2 days'],
    ],
];

$plan = [];

foreach ($customers as $index => $c) {
    $orderCount = 3 + ($index % 4);              // 3–6 orders each
    $plan[] = [
        'customer'  => $c,
        'contacts'  => 2 + ($index % 2),         // 2 or 3
        'locations' => 1 + ($index % 2),         // 1 or 2
        'orders'    => $orderCount,
        'quotes'    => 1 + ($index % 2),
        'issues'    => count($issueSets[$index % count($issueSets)]),
        'tasks'     => 1 + ($index % 2),
    ];
}

echo "The first ten customers, by the order the Customers page lists them:\n\n";

foreach ($plan as $p) {
    printf(
        "  %-34s %d contacts, %d location(s), %d orders, %d quote(s), %d issue(s), %d task(s)\n",
        substr((string)$p['customer']['company_name'], 0, 34),
        $p['contacts'], $p['locations'], $p['orders'], $p['quotes'], $p['issues'], $p['tasks']
    );
}

printf(
    "\n  Every row is marked \"%s\" where a person can see it, and only these %d customers are touched.\n",
    MARK,
    count($plan)
);
echo "  The imported invoices are NOT modified — that history is real.\n";

if (!$commit) {
    echo "\nDry run. Nothing written. Add --commit to write it.\n";
    exit(0);
}

// ── Write ───────────────────────────────────────────────────────────────────

$soRow  = Database::selectOne("SELECT MAX(CAST(so_number AS UNSIGNED)) n FROM sales_orders");
$soNext = max(90000, (int)($soRow['n'] ?? 0) + 100);

$qRow   = Database::selectOne("SELECT MAX(CAST(SUBSTRING(quote_number, 3) AS UNSIGNED)) n FROM quotes WHERE quote_number LIKE 'Q-%'");
$qNext  = max(9000, (int)($qRow['n'] ?? 0) + 100);

$made = ['orders' => 0, 'quotes' => 0, 'issues' => 0, 'contacts' => 0, 'locations' => 0, 'tasks' => 0];

Database::beginTransaction();

try {
    foreach ($plan as $index => $p) {
        $customerId = (int)$p['customer']['id'];
        $company    = (string)$p['customer']['company_name'];

        // ── People ──
        for ($i = 0; $i < $p['contacts']; $i++) {
            [$first, $last, $title, $role] = $people[($index + $i) % count($people)];

            Database::insert(
                'INSERT INTO customer_contacts
                    (customer_id, first_name, last_name, job_title, contact_role, email, phone,
                     is_primary, notes, is_active, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), NOW())',
                [
                    $customerId, $first, $last, $title, $role,
                    strtolower($first . '.' . $last) . '@example.invalid',
                    '770-555-0' . str_pad((string)(100 + $index * 5 + $i), 3, '0', STR_PAD_LEFT),
                    $i === 0 ? 1 : 0,
                    MARK . ' — sample contact',
                    $userId,
                ]
            );
            $made['contacts']++;
        }

        // ── Places ──
        for ($i = 0; $i < $p['locations']; $i++) {
            [$label, $line1, $note] = $places[($index + $i) % count($places)];

            Database::insert(
                'INSERT INTO customer_locations
                    (customer_id, label, attn, address_1, city, state, postal_code, phone,
                     notes, is_default, is_active, created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?, NOW(), NOW())',
                [
                    $customerId, $label, 'Deliveries', $line1, 'Alpharetta', 'GA', '30004',
                    '770-555-0199', $note . ' (' . MARK . ')', $i === 0 ? 1 : 0, $userId,
                ]
            );
            $made['locations']++;
        }

        // ── Profile ──
        Database::update(
            'INSERT INTO customer_profiles
                (customer_id, surfaces, uses, equipment, products, pack_sizes, buying_season,
                 colors, equipment_detail, competitor_brand, buying_pattern, field_count,
                 notes, updated_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE notes = VALUES(notes)',
            [
                $customerId,
                json_encode($index % 2 ? ['natural_grass', 'synthetic_turf'] : ['asphalt', 'concrete']),
                json_encode($index % 2 ? ['football', 'soccer'] : ['parking', 'warehouse']),
                json_encode($index % 3 ? ['walk_behind', 'stencils'] : ['robot', 'airless']),
                json_encode(['bulk_field', 'aerosol']),
                json_encode(['gal_5', 'aerosol_18']),
                json_encode($index % 2 ? ['spring', 'fall'] : ['summer']),
                $index % 2 ? 'White, and Carolina blue for the away end' : 'White and safety yellow',
                $index % 3 ? 'Two walk-behind stripers' : 'TinyLineMarker Pro',
                $index % 4 === 0 ? 'Pioneer' : null,
                $index % 2 ? 'Every March, before the season' : 'Roughly every six weeks',
                (string)(4 + $index) . ' fields',
                MARK . ' — sample profile',
                $userId,
            ]
        );

        // ── Orders, and an invoice for the shipped ones ──
        $statuses = ['confirmed', 'processing', 'shipped', 'invoiced', 'draft', 'partially_shipped'];

        for ($i = 0; $i < $p['orders']; $i++) {
            $when   = date('Y-m-d', strtotime('-' . (7 + $i * 23 + $index * 3) . ' days'));
            $status = $statuses[($index + $i) % count($statuses)];

            $lines = [];
            $sub   = 0.0;

            for ($l = 0; $l < 1 + (($index + $i) % 3); $l++) {
                $product = $products[($index * 3 + $i + $l) % count($products)];
                $qty     = 2 + (($index + $i + $l) % 9);
                $price   = (float)$product['price'];
                $total   = round($qty * $price, 2);
                $sub    += $total;

                $lines[] = [$product, $qty, $price, $total];
            }

            $orderId = (int)Database::insert(
                'INSERT INTO sales_orders
                    (so_number, customer_id, created_by, order_date, status, subtotal, tax_amount,
                     discount_amount, total_amount, internal_notes, rep_id, ship_name, ship_city,
                     ship_state, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    (string)$soNext++, $customerId, $userId, $when, $status, $sub, $sub,
                    MARK . ' — sample order so the screens have something on them',
                    $repId, $company, 'Alpharetta', 'GA', $when . ' 10:00:00', $when . ' 10:00:00',
                ]
            );

            foreach ($lines as $sort => [$product, $qty, $price, $total]) {
                Database::insert(
                    // qty_ordered and taxable, not qty and is_taxable — the order line
                    // table does not spell them the way the quote line table does.
                    'INSERT INTO sales_order_line_items
                        (sales_order_id, product_id, quickbooks_item, description, qty_ordered,
                         unit_price, discount_pct, taxable, line_total, sort_order)
                     VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, ?)',
                    [
                        $orderId, (int)$product['id'], $product['quickbooks_item'] ?? null,
                        (string)$product['name'], $qty, $price, $total, $sort + 1,
                    ]
                );
            }

            $made['orders']++;
        }

        // ── Quotes, one of them revised ──
        for ($i = 0; $i < $p['quotes']; $i++) {
            $when    = date('Y-m-d', strtotime('-' . (3 + $i * 11) . ' days'));
            $product = $products[($index + $i) % count($products)];
            $qty     = 6 + $index;
            $price   = (float)$product['price'];
            $total   = round($qty * $price, 2);

            $quoteId = (int)Database::insert(
                'INSERT INTO quotes
                    (quote_number, customer_id, created_by, rep_id, status, quote_date, expiry_date,
                     subtotal, discount_amount, tax_amount, total_amount, memo, internal_notes,
                     revision_number, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, ?, ?, ?)',
                [
                    'Q-' . str_pad((string)$qNext++, 5, '0', STR_PAD_LEFT),
                    $customerId, $userId, $repId,
                    $i === 0 ? 'sent' : 'draft',
                    $when, date('Y-m-d', strtotime($when . ' +30 days')),
                    $total, $total,
                    'Pricing held for 30 days.',
                    MARK . ' — sample quote',
                    $i === 0 ? 2 : 1,
                    $when . ' 09:00:00', $when . ' 09:00:00',
                ]
            );

            Database::insert(
                // No timestamps on this table either.
                'INSERT INTO quote_line_items
                    (quote_id, product_id, quickbooks_item, description, qty, unit_price,
                     discount_pct, is_taxable, line_total, sort_order)
                 VALUES (?, ?, ?, ?, ?, ?, 0, 0, ?, 1)',
                [
                    $quoteId, (int)$product['id'], $product['quickbooks_item'] ?? null,
                    (string)$product['name'], $qty, $price, $total,
                ]
            );

            /* The first quote carries a superseded version, so the revision panel has
               something in it — a quote that was cheaper, and was sent. */
            if ($i === 0) {
                $oldTotal = round($total * 1.18, 2);

                Database::insert(
                    'INSERT INTO quote_revisions
                        (quote_id, revision_number, snapshot, total_amount, line_count,
                         emailed_at, superseded_by, created_at)
                     VALUES (?, 1, ?, ?, 1, ?, ?, ?)',
                    [
                        $quoteId,
                        json_encode([
                            'quote' => [
                                'id' => $quoteId, 'quote_number' => 'Q-' . ($qNext - 1),
                                'company_name' => $company, 'quote_date' => $when,
                                'status' => 'sent', 'subtotal' => $oldTotal,
                                'total_amount' => $oldTotal, 'tax_amount' => 0,
                                'memo' => 'Original pricing.',
                            ],
                            'line_items' => [[
                                'quickbooks_item' => $product['quickbooks_item'] ?? '',
                                'description' => (string)$product['name'],
                                'qty' => $qty, 'unit_price' => round($price * 1.18, 2),
                                'line_total' => $oldTotal,
                            ]],
                            'frozen_at' => date('c'),
                        ], JSON_UNESCAPED_SLASHES),
                        $oldTotal,
                        date('Y-m-d H:i:s', strtotime($when . ' -2 days')),
                        $userId,
                        date('Y-m-d H:i:s', strtotime($when . ' -1 day')),
                    ]
                );
            }

            $made['quotes']++;
        }

        // ── Issues ──
        foreach ($issueSets[$index % count($issueSets)] as $issue) {
            [$type, $summary, $priority, $status, $detail, $promise, $promiseDue] = $issue;

            Database::insert(
                'INSERT INTO customer_issues
                    (customer_id, issue_type, status, source, priority, summary, detail,
                     promised_action, promised_by_date, assigned_to, reported_by, reported_at,
                     resolution, resolved_at, created_at, updated_at)
                 VALUES (?, ?, ?, \'staff\', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [
                    $customerId, $type, $status, $priority, $summary,
                    $detail . ' (' . MARK . ')',
                    $promise,
                    $promiseDue !== null ? date('Y-m-d', strtotime($promiseDue)) : null,
                    $userId, $userId,
                    date('Y-m-d H:i:s', strtotime('-' . (2 + $index) . ' days')),
                    $status === 'resolved' ? 'Credit issued and the replacement shipped.' : null,
                    $status === 'resolved' ? date('Y-m-d H:i:s', strtotime('-1 day')) : null,
                ]
            );
            $made['issues']++;
        }

        // ── Tasks and a note ──
        for ($i = 0; $i < $p['tasks']; $i++) {
            Database::insert(
                'INSERT INTO tasks
                    (title, description, customer_id, assigned_to, priority, status, due_date,
                     created_by, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
                [
                    $i === 0 ? 'Call about the spring order' : 'Send the updated price list',
                    MARK . ' — sample task.',
                    $customerId, $userId,
                    // tasks.priority is low|medium|high|urgent — there is no 'normal'
                    // here, though customer_issues does use that word.
                    $i === 0 ? 'high' : 'medium',
                    'open',
                    date('Y-m-d', strtotime('+' . (1 + $i * 6) . ' days')),
                    $userId,
                ]
            );
            $made['tasks']++;
        }

        Database::insert(
            'INSERT INTO customer_notes (customer_id, user_id, note_type, body, created_at)
             VALUES (?, ?, ?, ?, NOW())',
            [
                $customerId, $userId, 'call',
                MARK . ' — spoke to the grounds crew. They mark in March and again in August, '
                . 'and want quoting before the season rather than after it.',
            ]
        );

        // A confirmed reorder date on a couple of them, so the reorder queue shows the
        // difference between a date we worked out and one the customer gave us.
        if ($index % 4 === 0) {
            Database::update(
                'INSERT INTO customer_reorders
                    (customer_id, expected_date, source, confirmed_with, confirmed_at, notes,
                     updated_by, created_at, updated_at)
                 VALUES (?, ?, \'customer\', ?, NOW(), ?, ?, NOW(), NOW())
                 ON DUPLICATE KEY UPDATE notes = VALUES(notes)',
                [
                    $customerId,
                    date('Y-m-d', strtotime('+' . (9 + $index) . ' days')),
                    'Dale in purchasing',
                    MARK . ' — they said they order before the season.',
                    $userId,
                ]
            );
        }
    }

    Database::commit();

    echo "\nWritten:\n";
    foreach ($made as $what => $n) {
        printf("  %-10s %d\n", $what, $n);
    }
    echo "\nRemove it with: php database/seed_demo_customers.php --remove --commit\n";
} catch (Throwable $e) {
    Database::rollback();
    echo "\nFailed, nothing written: " . $e->getMessage() . "\n";
    exit(1);
}
