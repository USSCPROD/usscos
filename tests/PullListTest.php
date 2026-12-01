<?php

declare(strict_types=1);

/*
 * An autoloader rather than two requires.
 *
 * Database::query() logs before rethrowing, and Logger was never loaded — so any SQL
 * failure in here surfaced as "Class App\Core\Logger not found" and the real error
 * was never printed. The handler failing is a worse bug than the thing it was handling.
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

$pdo = new PDO('sqlite::memory:', null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

// SQLite has neither, and the goods-or-charge rule uses both. See the same note in
// FulfillmentWorkflowTest.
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
$pdo->exec("CREATE TABLE customers(id INTEGER, company_name TEXT);
CREATE TABLE products(id INTEGER,sku TEXT,name TEXT,units_per_case INTEGER,uom_code TEXT,qty_on_hand NUMERIC,item_type TEXT);
CREATE TABLE sales_orders(id INTEGER,customer_id INTEGER,so_number TEXT,priority TEXT,ship_by TEXT,picked_change_note TEXT,status TEXT,ship_via_id INTEGER,approved_at TEXT);
CREATE TABLE ship_via(id INTEGER,name TEXT,ship_mode TEXT);
CREATE TABLE sales_order_line_items(id INTEGER,sales_order_id INTEGER,product_id INTEGER,quickbooks_item TEXT,description TEXT,qty_ordered NUMERIC,qty_picked NUMERIC,qty_shipped NUMERIC,pick_note TEXT);
INSERT INTO customers VALUES(1,'Test');
INSERT INTO products VALUES(1,'PAINT','Paint',1,'CASE',100,'inventory_part');
INSERT INTO ship_via VALUES(1,'Our truck','delivery');
INSERT INTO sales_orders VALUES(1,1,'TEST1','normal',NULL,NULL,'confirmed',1,'2026-01-01 09:00:00'),(2,1,'TEST2','normal',NULL,NULL,'confirmed',1,'2026-01-01 09:00:00');
INSERT INTO sales_order_line_items VALUES(1,1,1,'PAINT','Paint',10,0,0,NULL),(2,2,1,'PAINT','Paint',5,0,0,NULL);");
$repo = new App\Repositories\SalesOrderRepository();
$check = static function (bool $ok, string $message): void {
    if (!$ok) throw new RuntimeException($message);
    echo "PASS: $message\n";
};
$repo->setPicked(1, 6);
$list = $repo->pullList();
$check($list[0]['orders'][0]['qty'] === 4.0 && $list[0]['total_needed'] === 9.0, 'Partial pick leaves only remaining quantity');
$repo->setPicked(1, 10);
$list = $repo->pullList();
$check(count($list[0]['orders']) === 1 && $list[0]['orders'][0]['sales_order_id'] === 2, 'Completed order leaves pull list without hiding another order');
$repo->setPicked(2, 5);
$check($repo->pullList() === [], 'Fully picked product leaves active pull list');
$check((float)$pdo->query('SELECT SUM(qty_picked) FROM sales_order_line_items')->fetchColumn() === 15.0, 'Picking history retained');
$check((float)$pdo->query('SELECT SUM(qty_shipped) FROM sales_order_line_items')->fetchColumn() === 0.0, 'Picking does not ship stock');
$repo->setPicked(1, 8);
$check($repo->pullList()[0]['total_needed'] === 2.0, 'Corrected pick returns remaining work');
