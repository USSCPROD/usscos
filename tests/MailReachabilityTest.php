<?php

declare(strict_types=1);

/**
 * Where a staff email goes when the address it is addressed to is dead.
 *
 * Built for hpi@usscproducts.com — the owner of the company, whose mailbox refuses mail
 * from USSCOS, with the fix deferred to the Microsoft 365 work. The rule being tested is
 * the one that matters: **nothing is ever dropped.** Skipping a message would swap a
 * silent loss for a quieter one, so every path below either sends it somewhere a person
 * reads or sends it to the dead address and lets it bounce, leaving evidence.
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

use App\Repositories\UnreachableAddressRepository;
use App\Services\MailReachability;

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);
$pdo->sqliteCreateFunction('concat', static fn (...$p): string => implode('', array_map('strval', $p)));
$pdo->sqliteCreateFunction('now', static fn (): string => date('Y-m-d H:i:s'), 0);

$pdo->exec("
CREATE TABLE users(id INTEGER, first_name TEXT, last_name TEXT);
CREATE TABLE settings(setting_key TEXT, setting_value TEXT);
CREATE TABLE unreachable_addresses(id INTEGER PRIMARY KEY AUTOINCREMENT, email TEXT UNIQUE,
    reason TEXT, source TEXT DEFAULT 'manual', redirect_to TEXT,
    noted_by INTEGER, noted_at TEXT DEFAULT '2026-12-04 09:00:00',
    resolved_at TEXT, resolved_by INTEGER);
INSERT INTO users(id, first_name, last_name) VALUES (1, 'Chip', 'Curle');
INSERT INTO settings(setting_key, setting_value) VALUES ('lead_routing_general_email', 'sales@usscproducts.com');
INSERT INTO unreachable_addresses(email, reason, source) VALUES
    ('hpi@usscproducts.com', '550 5.4.1 Access denied', 'smtp2go suppression list');
");

$repo = new UnreachableAddressRepository();
$mail = new MailReachability($repo);

// ---------------------------------------------------------------- the redirect

$route = $mail->route('hpi@usscproducts.com');
$check($route['redirected'] === true, 'mail for a known-dead address is redirected');
$check($route['to'] === 'sales@usscproducts.com',
    'to the general inbox — the one address already defined as somewhere a person looks');
$check($route['intended'] === 'hpi@usscproducts.com',
    'and it still knows who it was meant for');

$check($mail->route('HPI@UssCproducts.COM')['redirected'] === true,
    'the address is matched whatever case it was typed in');

$good = $mail->route('chip@usscproducts.com');
$check($good['redirected'] === false && $good['to'] === 'chip@usscproducts.com',
    'everybody else is left alone');

// ---------------------------------------------------------------- never dropped

// Better it goes to the dead address and bounces, leaving evidence, than vanishes here.
$pdo->exec("UPDATE unreachable_addresses SET redirect_to = 'hpi@usscproducts.com'");
$circular = $mail->route('hpi@usscproducts.com');
$check($circular['redirected'] === false && $circular['to'] === 'hpi@usscproducts.com',
    'an entry pointing at itself sends anyway rather than dropping the message');

$pdo->exec("UPDATE unreachable_addresses SET redirect_to = NULL");
$pdo->exec("DELETE FROM settings");
$check($mail->route('hpi@usscproducts.com')['to'] === 'sales@usscproducts.com',
    'with no setting to read, there is still a fallback rather than a lost message');

$pdo->exec("INSERT INTO settings(setting_key, setting_value) VALUES ('lead_routing_general_email', 'sales@usscproducts.com')");

$check($mail->route('')['to'] === '', 'an empty address is left exactly as it was');

// A half-rewritten recipient list is harder to reason about than one left alone, and the
// bounce still gets recorded either way.
$many = $mail->route('hpi@usscproducts.com, chip@usscproducts.com');
$check($many['redirected'] === false, 'a list of recipients is not half-redirected');

// ---------------------------------------------------------------- saying why

$notice = $mail->notice($mail->route('hpi@usscproducts.com'));
$check(str_contains($notice, 'hpi@usscproducts.com'),
    'the forwarded message names who it was meant for');
$check(str_contains($notice, '550 5.4.1 Access denied'),
    'and gives the reason in the provider\'s words, so it can be quoted to whoever fixes it');
$check($mail->notice($good) === '',
    'and an ordinary message gets no banner at all');

// ---------------------------------------------------------------- when it is fixed

$repo->resolve('hpi@usscproducts.com', 1);
$check($repo->find('hpi@usscproducts.com') === null, 'a resolved address stops being redirected');
$check($mail->route('hpi@usscproducts.com')['redirected'] === false,
    'and its mail goes where it was addressed again');
$check((int)$pdo->query("SELECT COUNT(*) c FROM unreachable_addresses")->fetch()['c'] === 1,
    'the row is kept, not deleted — "we knew, and this is what we did" is worth keeping');
$check($repo->open() === [], 'while the screen only lists what is still open');

// Re-noting an address that was fixed and broke again reopens the same row.
$repo->add('hpi@usscproducts.com', 'broke again', 'manual', 1);
$check($repo->find('hpi@usscproducts.com') !== null && count($repo->open()) === 1,
    'and noting it again reopens that row rather than making a second one');

echo "\nAll mail reachability assertions passed.\n";
