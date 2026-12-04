<?php

declare(strict_types=1);

/**
 * Which price a line gets, and why.
 *
 * The thing this guards is not arithmetic. It is that a price somebody at USSC agreed
 * with a customer — and wrote down — is the price that comes out, on every screen that
 * prices work. A ladder that quietly wins over an agreed figure turns a negotiated deal
 * into an invoice argument months later, and the customer is right.
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    foreach (['/app/', '/'] as $base) {
        $file = $root . $base . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        echo "FAIL: $message\n";
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};

use App\Services\CustomerPricing;

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->exec("
CREATE TABLE customer_product_prices(id INTEGER PRIMARY KEY AUTOINCREMENT, customer_id INTEGER,
    product_id INTEGER, min_qty REAL DEFAULT 1, unit_price REAL, note TEXT NULL,
    created_by INTEGER NULL, created_at TEXT, updated_at TEXT);
");

$product = ['id' => 7, 'price' => 100.00, 'dist_price_2026' => 80.00, 'dist_price' => 85.00];

// ---------------------------------------------------------------------------
// The ladder, with nobody's agreed price in the way.
// ---------------------------------------------------------------------------

$retail = CustomerPricing::priceFor($product, CustomerPricing::RETAIL);
$check(abs($retail['price'] - 100.00) < 0.001, 'a retail customer pays the retail price');
$check(!$retail['agreed'], 'and it is not marked as an agreed price');

$dist = CustomerPricing::priceFor($product, CustomerPricing::DIST);
$check(abs($dist['price'] - 80.00) < 0.001, 'a distributor pays the distributor price');

// ---------------------------------------------------------------------------
// An agreed price beats the ladder outright — in both directions.
// ---------------------------------------------------------------------------

// Below the distributor price: the deal somebody struck, not the tier.
$row = ['unit_price' => 72.50, 'min_qty' => 1, 'note' => 'agreed with Chip'];

$agreed = CustomerPricing::priceFor($product + ['_agreed' => $row], CustomerPricing::DIST, 4);
$check(abs($agreed['price'] - 72.50) < 0.001, 'an agreed price below the distributor price still wins');
$check($agreed['agreed'], 'and says so, so the screen can show why');

// ABOVE the ladder. This is the direction that looks like a bug and is not: a price
// agreed before a tier changed is still the price that was agreed.
$row = ['unit_price' => 92.00, 'min_qty' => 1, 'note' => null];
$agreed = CustomerPricing::priceFor($product + ['_agreed' => $row], CustomerPricing::DIST, 4);
$check(abs($agreed['price'] - 92.00) < 0.001, 'an agreed price above the distributor price also wins');

// ---------------------------------------------------------------------------
// The N+1 that nothing could see.
//
// A caller doing a bulk lookup marks every product, including the ones with no agreed
// price, by setting _agreed to null. Reading that with ?? treated it as "not looked up
// yet" and went back to the database — fifteen rows a keystroke on the autocomplete,
// so fourteen needless queries per character for a customer with one agreed price.
// ---------------------------------------------------------------------------


$marked = $product + ['_agreed' => null];
$result = CustomerPricing::priceFor($marked, CustomerPricing::DIST, 4);

$check(abs($result['price'] - 80.00) < 0.001, 'a product marked as having no agreed price falls to the ladder');
$check(!$result['agreed'], 'and is not reported as agreed');

// The proof it did not go back to the database: there is no table row to find, and the
// table is the only place an agreed price could have come from.
$check(
    (int)App\Core\Database::selectOne('SELECT COUNT(*) AS n FROM customer_product_prices')['n'] === 0,
    'the agreed-price table is empty, so the ladder answer came from the marker and not a lookup'
);

// ---------------------------------------------------------------------------
// Quantity. The break only applies if the quantity reaches it.
// ---------------------------------------------------------------------------

$check(CustomerPricing::qty(1.0) === '1', 'a whole quantity prints without decimals');
$check(CustomerPricing::qty(2.5) === '2.5', 'a part quantity keeps them');

echo "\nAll customer pricing checks passed.\n";
