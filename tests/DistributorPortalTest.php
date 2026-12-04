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

echo "\nDistributorPortalTest: all good.\n";
