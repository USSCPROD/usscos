<?php

declare(strict_types=1);

/**
 * Freight: the scan is the pick.
 *
 * Chip, 3 Dec 2026 — "For Freight, we don't need a pick area because he just loads the
 * pallet, wraps it and puts the BOL info on it." The rule that follows from that is small
 * and easy to get backwards, so it is asserted here rather than trusted: a pallet order is
 * counted against the ORDER, a parcel box is counted against the PICK, and confirming a
 * pallet without a scan has to leave the order invoiceable rather than picked-but-empty.
 *
 * The failure this is really guarding against is silent. Get the baseline wrong and every
 * scan onto a pallet reads "more in the box than was picked", which people would learn to
 * ignore; get confirmPalletAsOrdered() wrong and the order ships and bills nothing.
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

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE         => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

// SQLite has neither, and the goods-or-charge rule uses both.
$pdo->sqliteCreateFunction('regexp', static fn ($pattern, $subject): int
    => (int)(bool)preg_match('/' . $pattern . '/i', (string)$subject), 2);

$pdo->sqliteCreateFunction('concat', static function (...$parts): ?string {
    foreach ($parts as $part) {
        if ($part === null) {
            return null;
        }
    }

    return implode('', array_map(static fn ($p) => (string)$p, $parts));
});

// SQLite has no NOW(). The status writers stamp picked_at/packed_at with it, and those
// stamps are part of what is being asserted — who loaded the pallet and when.
$pdo->sqliteCreateFunction('now', static fn (): string => date('Y-m-d H:i:s'), 0);

$pdo->exec("
CREATE TABLE customers(id INTEGER, company_name TEXT, email TEXT, phone TEXT,
    bill_address_1 TEXT, bill_city TEXT, bill_state TEXT, bill_zip TEXT);
CREATE TABLE products(id INTEGER,sku TEXT,name TEXT,gtin12 TEXT,gtin14 TEXT,units_per_case INTEGER,uom_code TEXT,qty_on_hand NUMERIC,item_type TEXT);
CREATE TABLE ship_via(id INTEGER,name TEXT,ship_mode TEXT);
CREATE TABLE sales_orders(id INTEGER,customer_id INTEGER,so_number TEXT,ship_via_id INTEGER,
    payment_term_id INTEGER,freight_carrier_id INTEGER,tax_rate_id INTEGER,
    customer_message_id INTEGER,rep_id INTEGER,created_by INTEGER,total_amount NUMERIC,
    pick_status TEXT,picked_by INTEGER,picked_at TEXT,
    pack_status TEXT,packed_by INTEGER,packed_at TEXT,pack_note TEXT,
    collected_by_name TEXT,collected_at TEXT,collected_served_by INTEGER);
CREATE TABLE sales_order_line_items(id INTEGER,sales_order_id INTEGER,product_id INTEGER,
    quickbooks_item TEXT,description TEXT,sort_order INTEGER,
    qty_ordered NUMERIC,qty_picked NUMERIC,qty_shipped NUMERIC,pick_note TEXT,
    qty_packed NUMERIC,pack_note TEXT);

-- Enough of the rest of the schema for the order service to run: findWithDetails
-- joins all of these, and deleting an order is a service-level rule worth asserting
-- where it actually lives rather than one layer below it.
CREATE TABLE payment_terms(id INTEGER,name TEXT,days_due INTEGER,is_credit_card INTEGER,is_active INTEGER);
CREATE TABLE freight_carriers(id INTEGER,name TEXT);
CREATE TABLE tax_rates(id INTEGER,name TEXT,rate NUMERIC);
CREATE TABLE customer_messages(id INTEGER,message TEXT);
CREATE TABLE users(id INTEGER,first_name TEXT,last_name TEXT);
CREATE TABLE inventory_transactions(id INTEGER PRIMARY KEY AUTOINCREMENT,product_id INTEGER,
    transaction_type TEXT,qty NUMERIC,reference_type TEXT,reference_id INTEGER,reference_num TEXT,
    notes TEXT,user_id INTEGER,created_at TEXT);

INSERT INTO users VALUES(7,'Pat','Loader'),(9,'Sam','Clerk');
INSERT INTO customers (id, company_name) VALUES(1,'Test');
INSERT INTO products VALUES(1,'DRUM','Drum of white',NULL,NULL,1,'DRUM',100,'inventory_part');
INSERT INTO ship_via VALUES(1,'Old Dominion','freight'),(2,'FedEx Ground','parcel'),(3,'Customer Pick Up','pickup');

-- One pallet order, one parcel order, one line each.
INSERT INTO sales_orders
    (id,customer_id,so_number,ship_via_id,total_amount,pick_status,pack_status) VALUES
    (1,1,'FRT1',1,100,'not_started','not_started'),
    (2,1,'PCL1',2,100,'not_started','not_started'),
    (3,1,'CPU1',3,100,'not_started','not_started');

INSERT INTO sales_order_line_items
    (id,sales_order_id,product_id,quickbooks_item,description,sort_order,
     qty_ordered,qty_picked,qty_shipped,pick_note,qty_packed,pack_note) VALUES
    (1,1,1,'DRUM','Drum of white',1,10,0,0,NULL,0,NULL),
    (2,2,1,'DRUM','Drum of white',1,10,0,0,NULL,0,NULL),
    -- A freight CHARGE on the pallet order. Nobody loads a freight charge onto a
    -- pallet, and confirming the order must not claim somebody did.
    (3,1,NULL,'FREIGHT','Freight charge',2,1,0,0,NULL,0,NULL),
    (4,3,1,'DRUM','Drum of white',1,6,0,0,NULL,0,NULL);
");

$repo  = new App\Repositories\SalesOrderRepository();
$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        echo "FAIL: $message\n";
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};

use App\Services\ShipMode;

// ---------------------------------------------------------------------------
// Which bench
// ---------------------------------------------------------------------------

$check(ShipMode::isPallet('freight'), 'freight is a pallet');
$check(ShipMode::isPickup('pickup'), 'pickup is a collection');
$check(!ShipMode::isPallet('pickup'), 'a collection is never called a pallet — the words are the point');

/*
 * The behaviour both benches share. Freight and CPU are one job done by one person, so
 * what is scanned is what was picked; parcel is two jobs and keeps its second check.
 */
$check(ShipMode::scanIsPick('freight'), 'on freight the scan is the pick');
$check(ShipMode::scanIsPick('pickup'), 'on CPU the scan is the pick too');
$check(!ShipMode::scanIsPick('parcel'), 'a parcel box is still checked against the pick');
$check(!ShipMode::scanIsPick(null), 'an order with no carrier keeps the two-step bench');
$check(!ShipMode::isPallet('parcel'), 'parcel is not a pallet');
$check(!ShipMode::isPallet(null), 'an order with no carrier is not treated as a pallet');

// ---------------------------------------------------------------------------
// What the scan counts towards
// ---------------------------------------------------------------------------

$line = ['qty_ordered' => 10, 'qty_picked' => 4, 'qty_shipped' => 0];

$check(ShipMode::baseline($line, true) === 10.0, 'a pallet counts towards the order');
$check(ShipMode::baseline($line, false) === 4.0, 'a parcel box counts towards the pick');

/*
 * The part-shipped case, which is where this went wrong on the packing screen before:
 * an earlier shipment is not in front of anybody, and counting it made a half-sent
 * order read as complete.
 */
$partly = ['qty_ordered' => 10, 'qty_picked' => 10, 'qty_shipped' => 6];

$check(ShipMode::baseline($partly, true) === 4.0, 'a pallet ignores what already went out');
$check(ShipMode::baseline($partly, false) === 4.0, 'a parcel box ignores what already went out');

$done = ['qty_ordered' => 10, 'qty_picked' => 10, 'qty_shipped' => 10];
$check(ShipMode::baseline($done, true) === 0.0, 'a finished line has nothing left to load');

// ---------------------------------------------------------------------------
// Loading a pallet by scan, the way packScan() does it
// ---------------------------------------------------------------------------

$loadScan = static function (int $lineId, int $orderId, float $step) use ($repo, $pdo): void {
    $l      = $pdo->query("SELECT * FROM sales_order_line_items WHERE id = {$lineId}")->fetch();
    $packed = (float)$l['qty_packed'] + $step;

    $repo->setPacked($lineId, $packed, $l['pack_note']);
    $repo->setPicked($lineId, $packed, null);       // the scan IS the pick
    $repo->refreshPickStatus($orderId, 7);
    $repo->refreshPackStatus($orderId, 7);
};

$loadScan(1, 1, 4);

$row = $pdo->query('SELECT qty_picked, qty_packed FROM sales_order_line_items WHERE id = 1')->fetch();
$check(
    (float)$row['qty_picked'] === 4.0 && (float)$row['qty_packed'] === 4.0,
    'scanning onto the pallet records the goods as picked and packed together'
);

$so = $pdo->query('SELECT pick_status, pack_status FROM sales_orders WHERE id = 1')->fetch();
$check($so['pick_status'] === 'in_progress', 'a part-loaded pallet is not finished picking');
$check($so['pack_status'] === 'in_progress', 'a part-loaded pallet is not verified');

$loadScan(1, 1, 6);

$so = $pdo->query('SELECT pick_status, pack_status, packed_by FROM sales_orders WHERE id = 1')->fetch();
$check($so['pick_status'] === 'ready', 'loading the full order finishes the pick');
$check($so['pack_status'] === 'verified', 'a fully scanned pallet is verified, not merely confirmed');
$check((int)$so['packed_by'] === 7, 'the man who scanned it is recorded');

/*
 * Correcting downwards. The pull list may have pre-picked ten; if three went on the
 * pallet then three is what left the building, and keeping the ten would invoice the
 * customer for seven drums still on the rack.
 */
$pdo->exec('UPDATE sales_order_line_items SET qty_picked = 10, qty_packed = 3 WHERE id = 1');
$repo->setPicked(1, 3, null);

$row = $pdo->query('SELECT qty_picked FROM sales_order_line_items WHERE id = 1')->fetch();
$check((float)$row['qty_picked'] === 3.0, 'what is on the pallet overrides what was pre-picked, downwards');

// ---------------------------------------------------------------------------
// Confirming a pallet without a scan
// ---------------------------------------------------------------------------

$pdo->exec("UPDATE sales_order_line_items SET qty_picked = 0, qty_packed = 0 WHERE sales_order_id = 1");
$pdo->exec("UPDATE sales_orders SET pick_status='not_started', pack_status='not_started', packed_by=NULL WHERE id = 1");

$repo->confirmPalletAsOrdered(1, 9);

$goods = $pdo->query('SELECT qty_picked, qty_packed FROM sales_order_line_items WHERE id = 1')->fetch();
$check(
    (float)$goods['qty_picked'] === 10.0 && (float)$goods['qty_packed'] === 10.0,
    'confirming a pallet records the whole order as loaded'
);

$charge = $pdo->query('SELECT qty_picked, qty_packed FROM sales_order_line_items WHERE id = 3')->fetch();
$check(
    (float)$charge['qty_picked'] === 0.0 && (float)$charge['qty_packed'] === 0.0,
    'a freight charge is not loaded onto the pallet'
);

$so = $pdo->query('SELECT pick_status, pack_status, picked_by, packed_by FROM sales_orders WHERE id = 1')->fetch();
$check($so['pick_status'] === 'ready', 'a confirmed pallet is picked, so there is something to invoice');
$check(
    $so['pack_status'] === 'confirmed',
    'a confirmed pallet is confirmed, never verified — a man saying so is not a scanner reading it'
);
$check((int)$so['picked_by'] === 9 && (int)$so['packed_by'] === 9, 'who confirmed it is recorded on both');

/*
 * And it leaves the parcel order alone. These two benches share one screen and one
 * endpoint, and the thing that would hurt is a change meant for freight quietly
 * rewriting somebody else's order.
 */
$other = $pdo->query('SELECT qty_picked, qty_packed FROM sales_order_line_items WHERE id = 2')->fetch();
$check(
    (float)$other['qty_picked'] === 0.0 && (float)$other['qty_packed'] === 0.0,
    'the parcel order is untouched by any of it'
);

// Nothing here ships stock: loading a pallet is not a shipment until it is invoiced.
$check(
    (float)$pdo->query('SELECT SUM(COALESCE(qty_shipped,0)) FROM sales_order_line_items')->fetchColumn() === 0.0,
    'loading a pallet does not ship anything on its own'
);

// ---------------------------------------------------------------------------
// CPU: pulled to the collection area, then handed over at the counter
// ---------------------------------------------------------------------------

$repo->setPacked(4, 4, null);
$repo->setPicked(4, 4, null);
$repo->refreshPackStatus(3, 7);

$cpu = $pdo->query('SELECT pack_status FROM sales_orders WHERE id = 3')->fetch();
$check(
    $cpu['pack_status'] === 'in_progress',
    'four of six in the collection area is not a finished pull'
);

/*
 * The bug this guards against is the one that bit freight first: packed and picked are
 * written together here, so comparing them to each other says "verified" on a half
 * pulled order. It has to be compared to the ORDER.
 */
$repo->setPacked(4, 6, null);
$repo->setPicked(4, 6, null);
$repo->refreshPackStatus(3, 7);

$cpu = $pdo->query('SELECT pack_status FROM sales_orders WHERE id = 3')->fetch();
$check($cpu['pack_status'] === 'verified', 'the whole order in the collection area is verified');

$repo->recordCollection(3, 'Dale (driver)', 7);

$coll = $pdo->query('SELECT collected_by_name, collected_at, collected_served_by FROM sales_orders WHERE id = 3')->fetch();
$check($coll['collected_by_name'] === 'Dale (driver)', 'whoever the customer sent is recorded by name');
$check(!empty($coll['collected_at']), 'and when they took it');
$check((int)$coll['collected_served_by'] === 7, 'and which of ours handed it over');

// ---------------------------------------------------------------------------
// Cancelled, or simply never collected: undoing the pull
// ---------------------------------------------------------------------------

// Line 4 is the CPU order: six ordered, six pulled, nothing shipped.
$cleared = $repo->clearPull(3);

$check(count($cleared) === 1, 'one line had goods standing in the collection area');
$check((float)$cleared[0]['qty'] === 6.0, 'and it says all six, so somebody knows what to carry back');

$row = $pdo->query('SELECT qty_picked, qty_packed FROM sales_order_line_items WHERE id = 4')->fetch();
$check(
    (float)$row['qty_picked'] === 0.0 && (float)$row['qty_packed'] === 0.0,
    'the order stops claiming goods it is not going to send'
);

$so = $pdo->query('SELECT pick_status, pack_status, packed_at FROM sales_orders WHERE id = 3')->fetch();
$check($so['pick_status'] === 'not_started' && $so['pack_status'] === 'not_started', 'and it is back on the bench, unpulled');
$check($so['packed_at'] === null, 'with the waiting clock cleared, so the queue stops chasing it');

$check($repo->clearPull(3) === [], 'clearing a pull twice gives up nothing the second time');

/*
 * Part-shipped. Four are with the customer and two were pulled for the rest: undoing
 * the pull must come back to four, not to zero — the four are a credit memo's business
 * and zeroing them here would erase an invoice's reason to exist.
 */
$pdo->exec('UPDATE sales_order_line_items SET qty_ordered = 6, qty_shipped = 4, qty_picked = 6, qty_packed = 6 WHERE id = 4');

$part = $repo->clearPull(3);
$check((float)$part[0]['qty'] === 2.0, 'only the two still here are put back');

$row = $pdo->query('SELECT qty_picked, qty_packed FROM sales_order_line_items WHERE id = 4')->fetch();
$check(
    (float)$row['qty_picked'] === 4.0 && (float)$row['qty_packed'] === 4.0,
    'and the line falls back to what shipped, never below it'
);

// ---------------------------------------------------------------------------
// Deleting an order that is holding stock
// ---------------------------------------------------------------------------

/*
 * Delete used to be a plain DELETE. On freight and CPU the goods leave the rack at the
 * scan, so an order can be holding real stock with no invoice anywhere — and deleting it
 * stranded those movements against an order id that no longer existed. Unreadable,
 * uncorrectable, and short on the shelf for ever.
 */
/**
 * A stock service that writes nothing and remembers what it was asked to release.
 *
 * What these assertions are about is the order rule, not the movement arithmetic —
 * that has its own test, against a ledger of its own.
 */
final class ReleaseSpy extends App\Services\StockService
{
    /** @var list<int> */
    public array $released = [];

    public function __construct()
    {
        // No stock repository: nothing here reaches a warehouse.
    }

    public function releaseOrderLoaded(int $salesOrderId, array $meta = []): array
    {
        $this->released[] = $salesOrderId;

        return [];
    }
}

$spy = new ReleaseSpy();
$svc = new App\Services\SalesOrderService($spy);

// Order 3 is the CPU one. Put it back to six pulled, nothing shipped, and give the
// ledger the movements the scan would have made.
$pdo->exec("UPDATE sales_order_line_items SET qty_ordered=6, qty_shipped=0, qty_picked=6, qty_packed=6 WHERE id = 4");
$gaveBack = $svc->delete(3);

$check($spy->released === [3], 'deleting an order that was pulled releases its stock first');
$check(count($gaveBack) === 1 && (float)$gaveBack[0]['qty'] === 6.0, 'and says what to carry back to the rack');
$check(
    (int)$pdo->query('SELECT COUNT(*) FROM sales_orders WHERE id = 3')->fetchColumn() === 0,
    'and the order really is deleted'
);

/*
 * An order that has already sent goods is a different matter: the customer has them and
 * an invoice bills them. Deleting it would leave revenue booked and stock gone with
 * nothing recording why, which is a credit memo's job.
 */
$pdo->exec("UPDATE sales_order_line_items SET qty_shipped = 4 WHERE id = 2");

$refused = null;

try {
    $svc->delete(2);
} catch (\RuntimeException $e) {
    $refused = $e->getMessage();
}

$check($refused !== null, 'an order that has shipped goods refuses to be deleted');
$check($spy->released === [3], 'and nothing was released for it — the goods are with the customer');
$check(
    str_contains((string)$refused, 'credit memo'),
    'and says what to do instead, rather than just refusing'
);
$check(
    (int)$pdo->query('SELECT COUNT(*) FROM sales_orders WHERE id = 2')->fetchColumn() === 1,
    'and it is still there afterwards'
);

echo "\nPalletLoadTest: all good.\n";
