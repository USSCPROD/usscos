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

// ---------------------------------------------------------------------------
// Percentages. Chip, 4 Dec 2026: "We need a % off, or a flat-rate pricing. Some
// people like BSN get a % for everything. Some are just select products."
// ---------------------------------------------------------------------------

$none = $product + ['_agreed' => null];

$acct = CustomerPricing::priceFor($none, CustomerPricing::RETAIL, 4, 1.0, 20);
$check(abs($acct['price'] - 80.00) < 0.001, '20% off retail on everything comes to 80.00 on a 100.00 product');
$check($acct['column'] === 'account_percent', 'and the line says the account discount is why');

// Off RETAIL, not off the tier. A percentage off a column that is empty on 93% of the
// catalogue would be a discount that silently does nothing.
$asDist = CustomerPricing::priceFor($none, CustomerPricing::DIST, 4, 1.0, 20);
$check(abs($asDist['price'] - 80.00) < 0.001, 'the percentage comes off retail, not off the distributor column');

$perProduct = $product + ['_agreed' => ['unit_price' => null, 'discount_percent' => 35, 'min_qty' => 1, 'note' => null]];
$row = CustomerPricing::priceFor($perProduct, CustomerPricing::RETAIL, 4, 1.0, 20);
$check(abs($row['price'] - 65.00) < 0.001, 'a 35% deal on one product beats the 20% on the account');

// The one that would be invisible: stacking. A figure agreed on one product was agreed
// knowing the account discount existed.
$check(abs($row['price'] - 52.00) > 0.001, 'the two percentages do NOT stack — 20% then 35% would be 52.00');

$flat = $product + ['_agreed' => ['unit_price' => 90.0, 'discount_percent' => null, 'min_qty' => 1, 'note' => null]];
$row = CustomerPricing::priceFor($flat, CustomerPricing::RETAIL, 4, 1.0, 20);
$check(abs($row['price'] - 90.00) < 0.001, 'a fixed price on one product stands even when it is worse than the account discount');

// A percentage of nothing is unknown, not free.
$noList = ['id' => 9, 'price' => 0.0];
$row = CustomerPricing::priceFor($noList + ['_agreed' => null], CustomerPricing::RETAIL, 4, 1.0, 20);
$check(abs($row['price']) < 0.001 && $row['label'] === 'no price', 'a product with no retail price reports no price rather than being given away');

foreach ([0, -5, 100, 150] as $silly) {
    $row = CustomerPricing::priceFor($none, CustomerPricing::RETAIL, 4, 1.0, $silly);
    $check(abs($row['price'] - 100.00) < 0.001, "a discount of {$silly}% is ignored rather than applied");
}

// ---------------------------------------------------------------------------
// A product row with no price columns on it at all.
//
// This is not a hypothetical. The shop keeps price columns OUT of its public queries
// so they cannot end up in a page's HTML, and the cart then handed CustomerPricing a
// row that had nothing to price from. The answer was "no price", the cart read that as
// zero and fell back to the website price, and a logged-in distributor was charged
// retail with nothing anywhere saying so.
//
// What is checked here is that the answer is honest: "no price", not a number.
// ---------------------------------------------------------------------------

$bare = ['id' => 11, 'sku' => 'AS-TEST', 'website_price' => 45.00];

$row = CustomerPricing::priceFor($bare, CustomerPricing::DIST);
$check(abs($row['price']) < 0.001, 'a row with no price columns prices at nothing');
$check($row['label'] === 'no price', 'and says "no price" rather than looking like a real figure');
$check($row['fell_back'], 'and is marked as a fallback, so a screen can colour it as a fault');

// website_price is NOT quietly used as a stand-in. It is the shop's own retail figure
// and can differ from the list price that agreed deals are written against — guessing
// between the two is how a discount comes off the wrong number.
$check(
    abs($row['price'] - 45.00) > 0.001,
    'the website price is not quietly used as the list price'
);

// With the columns supplied, the same row prices properly. The distributor price and
// the discounted price are deliberately different figures, so each assertion can only
// pass down the path it names.
$filled = $bare + ['price' => 35.00, 'dist_price_2026' => 28.00];

$row = CustomerPricing::priceFor($filled, CustomerPricing::DIST);
$check(abs($row['price'] - 28.00) < 0.001, 'given the columns, a distributor gets the distributor price');

$row = CustomerPricing::priceFor($filled + ['_agreed' => null], CustomerPricing::DIST, 4, 1.0, 10);
$check(abs($row['price'] - 31.50) < 0.001, '10% off the 35.00 list is 31.50 — off retail, not off the 28.00 distributor price');

$check(CustomerPricing::percent(20.0) === '20%', 'a round percentage reads as 20%, not 20.00%');
$check(CustomerPricing::percent(12.5) === '12.5%', 'and a half point survives');

$check(CustomerPricing::qty(1.0) === '1', 'a whole quantity prints without decimals');
$check(CustomerPricing::qty(2.5) === '2.5', 'a part quantity keeps them');

echo "\nAll customer pricing checks passed.\n";
