<?php

declare(strict_types=1);

/**
 * "Approve and place the order" — proof approval phase 3.
 *
 * The button lets somebody outside the company create a confirmed sales order, so what
 * is asserted here is mostly the refusals. An order that should not have been placed
 * costs more to unpick than one that was never offered.
 *
 * The condition was written in docs/PROOF_APPROVAL.md before any of it was built: a
 * complete quote, the figures shown above the button, and obviously a second thing
 * rather than the default.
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

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->exec("
CREATE TABLE customers(id INTEGER, company_name TEXT);
CREATE TABLE leads(id INTEGER, company_name TEXT);
CREATE TABLE payment_terms(id INTEGER, name TEXT);
CREATE TABLE quote_line_items(id INTEGER, quote_id INTEGER, description TEXT);
CREATE TABLE quotes(id INTEGER, quote_number TEXT, customer_id INTEGER, lead_id INTEGER,
    created_by INTEGER, status TEXT, sales_order_id INTEGER, total_amount NUMERIC,
    po_number TEXT, payment_term_id INTEGER,
    ship_name TEXT, ship_address_1 TEXT, ship_address_2 TEXT, ship_city TEXT,
    ship_state TEXT, ship_zip TEXT);

INSERT INTO customers VALUES(10,'Acme Paving');
INSERT INTO leads VALUES(90,'Someone Who Enquired');
INSERT INTO payment_terms VALUES(1,'Net 30');

INSERT INTO quotes VALUES
 -- 1: complete. The only one that may be ordered.
 (1,'Q-1',10,NULL,1,'sent',NULL,480.00,'PO-7',1,'Acme Paving','1 Main','','Dayton','OH','45402'),
 -- 2: a lead, not a customer. Quoting a lead is the normal way round, not a fault.
 (2,'Q-2',NULL,90,1,'sent',NULL,480.00,NULL,1,NULL,NULL,NULL,NULL,NULL,NULL),
 -- 3: no payment terms. The one refusal that costs money rather than time.
 (3,'Q-3',10,NULL,1,'sent',NULL,480.00,NULL,NULL,NULL,NULL,NULL,NULL,NULL,NULL),
 -- 4: not priced.
 (4,'Q-4',10,NULL,1,'sent',NULL,0.00,NULL,1,NULL,NULL,NULL,NULL,NULL,NULL),
 -- 5: already converted.
 (5,'Q-5',10,NULL,1,'accepted',77,480.00,NULL,1,NULL,NULL,NULL,NULL,NULL,NULL),
 -- 6: declined.
 (6,'Q-6',10,NULL,1,'declined',NULL,480.00,NULL,1,NULL,NULL,NULL,NULL,NULL,NULL),
 -- 7: no lines, though it carries a total.
 (7,'Q-7',10,NULL,1,'sent',NULL,480.00,NULL,1,NULL,NULL,NULL,NULL,NULL,NULL);

INSERT INTO quote_line_items VALUES
 (1,1,'DuraStripe White'),(2,2,'x'),(3,3,'x'),(4,4,'x'),(5,5,'x'),(6,6,'x');
");

$service = new App\Services\ProofApprovalService();
$ready   = static fn (int $id): array => $service->orderReadiness($id);

$ok = $ready(1);
$check($ok['ready'] === true, 'a complete quote may be ordered from the proof page');
$check($ok['reasons'] === [], 'and has nothing to explain');
$check($ok['quote']['terms_name'] === 'Net 30', 'the terms come back, to be shown above the button');
$check($ok['quote']['company_name'] === 'Acme Paving', 'and who it is for');

/*
 * Each refusal names itself. These reasons are shown to STAFF on the quote page: a
 * missing button with no explanation is how somebody concludes the feature is broken,
 * when the truth is usually ten seconds of typing.
 */
$lead = $ready(2);
$check($lead['ready'] === false, 'a quote for a lead cannot become an order');
$check(str_contains($lead['reasons'][0], 'lead'), 'and says so in those words');

$terms = $ready(3);
$check($terms['ready'] === false, 'a quote with no payment terms cannot be ordered');
$check(str_contains(implode(' ', $terms['reasons']), 'payment terms'), 'and names the terms');

$check($ready(4)['ready'] === false, 'an unpriced quote cannot be ordered');
$check($ready(5)['ready'] === false, 'a quote already converted cannot be ordered twice');
$check(str_contains(implode(' ', $ready(5)['reasons']), 'already'), 'and says an order exists');
$check($ready(6)['ready'] === false, 'a declined quote cannot be ordered');
$check($ready(7)['ready'] === false, 'a quote with no lines cannot be ordered');
$check($ready(999)['ready'] === false, 'a quote that does not exist is refused, not fatal');

/*
 * The gate is re-read, never cached. A quote can be edited, declined or converted
 * between the proof page rendering and the button being pressed - a stale tab is the
 * ordinary way that happens, not an attack. placeOrder() calls this again at the moment
 * it matters, so the answer has to change when the data does.
 */
$pdo->exec("UPDATE quotes SET payment_term_id = NULL WHERE id = 1");
$check($ready(1)['ready'] === false, 'pulling the terms off the quote closes the button again');

$pdo->exec("UPDATE quotes SET payment_term_id = 1 WHERE id = 1");
$check($ready(1)['ready'] === true, 'and putting them back opens it');

echo "\nProofOrderingTest: all good.\n";
