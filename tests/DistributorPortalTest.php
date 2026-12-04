<?php

declare(strict_types=1);

/**
 * A distributor sees their own orders and nothing else.
 *
 * This is the only login in the system that belongs to somebody outside the company, so
 * the two things asserted here are the two that matter: the scope is part of the query
 * rather than a check somebody can skip, and the allow-list genuinely refuses the rest
 * of the application.
 *
 * The scoping was wrong until 4 Dec 2026 - `distributor` sat in
 * AccessScope::RESTRICTED_ROLES and was scoped like a rep, through
 * customers.sales_rep_id. A distributor owns no accounts, so that matched nothing. It
 * failed closed rather than leaking, which is why nobody would ever have noticed it from
 * a screen: the portal would simply have been empty.
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }

    $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        echo "FAIL: $message\n";
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};

// ---------------------------------------------------------------------------
// The allow-list
// ---------------------------------------------------------------------------

$allowed = static fn (string $uri): bool => App\Services\DistributorScope::isAllowed($uri);

$check($allowed('/portal'), 'the portal itself is open');
$check($allowed('/portal/orders/42'), 'an order beneath the portal is open');
$check($allowed('/portal?q=acme+paving'), 'a query string does not close the portal');
$check($allowed('/logout'), 'they can sign out');
$check($allowed('/settings/two-factor'), 'they can turn on two-step sign-in');

$check(!$allowed('/customers'), 'the customer list is closed');
$check(!$allowed('/invoices'), 'invoices are closed');
$check(!$allowed('/dashboard'), 'the dashboard is closed');
$check(!$allowed('/products'), 'the price list is closed');
$check(!$allowed('/settings'), 'settings as a whole is closed, not just its pages');

/*
 * Prefix matching done carelessly would open anything merely STARTING with an allowed
 * path. '/portalling' is nonsense, but '/settings/profile-export' is the shape that
 * actually turns up, and it is the same mistake.
 */
/*
 * CompanyMiddleware runs before DistributorOnlyMiddleware and redirects anybody whose
 * active company is not 'ussc' to /companies. If that path were refused back to /portal,
 * the two would bounce the request between them until the browser gave up - and nothing
 * in the log would look like a fault.
 */
$check($allowed('/companies'), '/companies is open, or the two middlewares loop forever');

$check(!$allowed('/portalling'), 'a path that merely starts with an allowed one is closed');
$check(!$allowed('/settings/profiles'), 'the allow-list matches a segment, not a string');

// ---------------------------------------------------------------------------
// A distributor is no longer scoped like a rep
// ---------------------------------------------------------------------------

$restricted = (new ReflectionClassConstant(App\Services\AccessScope::class, 'RESTRICTED_ROLES'))
    ->getValue();

$check(
    !in_array('distributor', $restricted, true),
    'distributor is out of the rep scope, which never matched anything for them'
);
$check(in_array('rep', $restricted, true), 'a rep is still scoped to their own customers');

// ---------------------------------------------------------------------------
// The portal queries
// ---------------------------------------------------------------------------

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->exec("
CREATE TABLE sales_orders(id INTEGER, so_number TEXT, customer_id INTEGER, po_number TEXT,
    status TEXT, order_date TEXT, shipped_date TEXT, total_amount NUMERIC,
    ship_name TEXT, ship_address_1 TEXT, ship_address_2 TEXT, ship_city TEXT,
    ship_state TEXT, ship_zip TEXT, ship_via_id INTEGER);
CREATE TABLE sales_order_line_items(id INTEGER, sales_order_id INTEGER, product_id INTEGER,
    description TEXT, qty_ordered NUMERIC, qty_shipped NUMERIC, unit_price NUMERIC,
    line_total NUMERIC, sort_order INTEGER);
CREATE TABLE products(id INTEGER, sku TEXT);
CREATE TABLE ship_via(id INTEGER, name TEXT);
CREATE TABLE shipment_tracking(id INTEGER, sales_order_id INTEGER, carrier_name TEXT,
    tracking_number TEXT, tracking_type TEXT, created_at TEXT);

INSERT INTO ship_via VALUES(1,'FedEx Ground');
INSERT INTO products VALUES(1,'DSW');

-- Customer 7 is the distributor. Customer 8 is somebody else entirely.
INSERT INTO sales_orders VALUES
 (1,'SO-1',7,'PO-100','shipped','2026-11-01','2026-11-03',500,'Acme Paving','1 Main','','Dayton','OH','45402',1),
 (2,'SO-2',7,'PO-200','confirmed','2026-11-20',NULL,250,'Bright Line Striping','2 Oak','','Columbus','OH','43004',1),
 (3,'SO-3',8,'PO-300','shipped','2026-11-05','2026-11-06',999,'Acme Paving','1 Main','','Dayton','OH','45402',1);

INSERT INTO sales_order_line_items VALUES(1,1,1,'DuraStripe White',10,10,57,570,1);
");

$repo = new App\Repositories\DistributorPortalRepository();

$mine = $repo->orders(7);
$check($mine['total'] === 2, 'the distributor sees their two orders');
$check(
    array_column($mine['rows'], 'so_number') === ['SO-2', 'SO-1'],
    'newest first, which is the order somebody is usually asking about'
);

/*
 * The one that matters. SO-3 went to the SAME ship-to name as SO-1 - two distributors
 * selling to the same paving contractor is ordinary - so a search that forgot the
 * customer would hand one competitor the other's order.
 */
$search = $repo->orders(7, 'Acme');
$check($search['total'] === 1, 'a ship-to search stays inside the distributor\'s own orders');
$check($search['rows'][0]['so_number'] === 'SO-1', 'and returns their order, not the other one');

$check($repo->orders(7, 'Columbus')['total'] === 1, 'the town is searchable - often all they are told');
$check($repo->orders(7, 'PO-200')['total'] === 1, 'their own PO number finds the order');
$check($repo->orders(7, 'nobody')['total'] === 0, 'a search for nothing finds nothing');

/*
 * The customer id is in the WHERE, not checked after the fetch. A check after the fetch
 * is one early return away from being skipped, and the failure is silent - the wrong
 * company's order renders perfectly.
 */
$check($repo->order(7, 1) !== null, 'their own order opens');
$check($repo->order(7, 3) === null, 'another distributor\'s order does not');
$check($repo->order(8, 1) === null, 'and it is not symmetrical by accident');

$lines = $repo->lines(1);
$check(count($lines) === 1 && $lines[0]['sku'] === 'DSW', 'the lines come back with their SKU');

/*
 * Nothing internal reaches an outside company. Asserted on the keys rather than by
 * reading the SQL, so adding a column to the SELECT later trips this rather than
 * quietly publishing cost.
 */
foreach (['cost', 'margin', 'internal_notes', 'qty_picked', 'qty_packed', 'pick_note'] as $internal) {
    $check(!array_key_exists($internal, $lines[0]), "the lines do not carry $internal");
}

// ---------------------------------------------------------------------------
// Invoices
// ---------------------------------------------------------------------------

$pdo->exec("
CREATE TABLE invoices(id INTEGER, customer_id INTEGER, sales_order_id INTEGER,
    invoice_number TEXT, po_number TEXT, invoice_type TEXT, status TEXT,
    invoice_date TEXT, due_date TEXT, subtotal NUMERIC, tax_amount NUMERIC,
    total_amount NUMERIC, amount_paid NUMERIC, balance_due NUMERIC,
    ship_address_1 TEXT, ship_address_2 TEXT, ship_city TEXT, ship_state TEXT,
    ship_zip TEXT, ship_via TEXT, tracking_number TEXT, memo TEXT, internal_notes TEXT);
CREATE TABLE invoice_line_items(id INTEGER, invoice_id INTEGER, product_id INTEGER,
    description TEXT, qty NUMERIC, unit_price NUMERIC, wholesale_price NUMERIC,
    line_total NUMERIC, sort_order INTEGER);

INSERT INTO invoices VALUES
 -- Raised from SO-1, still owed.
 (100,7,1,'INV-100','PO-100','invoice','pending','2026-11-03','2026-12-03',500,0,500,0,500,'1 Main','','Dayton','OH','45402','FedEx','1Z1',NULL,'do not chase, they always pay'),
 -- The QuickBooks shape: paid, amount_paid left at zero, balance written as zero.
 (101,7,NULL,'INV-101','PO-050','invoice','paid','2026-06-03','2026-07-03',815.20,0,815.20,0,0,'','','','','','','',NULL,NULL),
 -- The three odd rows in the real database: status paid, balance still on the row.
 (102,7,NULL,'INV-102',NULL,'invoice','paid','2026-06-08','2026-07-08',1044.29,0,1044.29,1044.29,1044.29,'','','','','','','',NULL,NULL),
 -- A credit, which counts towards what is owed.
 (103,7,NULL,'CM-1',NULL,'credit_memo','paid','2026-07-01',NULL,-50,0,-50,0,0,'','','','','','','',NULL,NULL),
 -- Another distributor's.
 (104,8,NULL,'INV-999',NULL,'invoice','pending','2026-11-01','2026-12-01',999,0,999,0,999,'','','','','','','',NULL,NULL);

INSERT INTO invoice_line_items VALUES(1,100,1,'DuraStripe White',10,57,38,570,1);
");

$settle = static fn (array $i): array => App\Repositories\DistributorPortalRepository::settlement($i);

$list = $repo->invoices(7);
$check($list['total'] === 4, 'the distributor sees their four invoices and not the fifth');
$check(
    !in_array('INV-999', array_column($list['rows'], 'invoice_number'), true),
    'another distributor\'s invoice is not in the list'
);
$check($list['rows'][0]['invoice_number'] === 'INV-100', 'newest first');
$check((float)$list['owing'] === 500.0, 'only the unpaid invoice counts towards what is owed');

/*
 * The trap this exists to avoid. On 32,452 of the 35,050 invoices in the real database
 * total_amount - amount_paid disagrees with balance_due, because the QuickBooks import
 * wrote the balance and left amount_paid at zero. Subtracting would tell a distributor
 * they still owe the full value of everything they have ever paid for.
 */
$paid = $repo->invoice(7, 101);
$check((float)$paid['total_amount'] - (float)$paid['amount_paid'] === 815.20, 'the naive subtraction says 815.20 is owed');
$check($settle($paid)['settled'] === true, 'and it is settled anyway, because status says so');
$check($settle($paid)['outstanding'] === 0.0, 'nothing outstanding on a paid invoice');

/*
 * Three rows in the real database are paid WITH a balance still on them. Status wins:
 * the harmless reading of an import artefact is the one that does not chase somebody for
 * money they have already handed over.
 */
$odd = $repo->invoice(7, 102);
$check((float)$odd['balance_due'] === 1044.29, 'the odd row really does carry a balance');
$check($settle($odd)['outstanding'] === 0.0, 'a paid invoice is not chased over an import artefact');

$owed = $repo->invoice(7, 100);
$check($settle($owed)['settled'] === false, 'an unpaid invoice is not settled');
$check($settle($owed)['outstanding'] === 500.0, 'and says what is left');

$check($repo->invoice(7, 104) === null, 'another distributor\'s invoice does not open');
$check($repo->invoiceForOrder(7, 1)['invoice_number'] === 'INV-100', 'the order carries its invoice');
$check($repo->invoiceForOrder(7, 2) === null, 'an order with no invoice says so rather than guessing');
$check($repo->invoiceForOrder(8, 1) === null, 'and the order lookup is scoped too');

$check($repo->invoices(7, 'INV-100')['total'] === 1, 'an invoice number is searchable');
$check($repo->invoices(7, 'PO-050')['total'] === 1, 'so is their own PO');

$invLines = $repo->invoiceLines(100);
$check(count($invLines) === 1, 'the invoice lines come back');

/*
 * wholesale_price is what USSC buys or sells it at against list. It is on the table and
 * must not be on the page - asserted on the keys so adding a column to the SELECT later
 * trips this rather than quietly publishing it.
 */
foreach (['wholesale_price', 'internal_notes'] as $internal) {
    $check(!array_key_exists($internal, $invLines[0]), "the invoice lines do not carry $internal");
}

echo "\nDistributorPortalTest: all good.\n";
