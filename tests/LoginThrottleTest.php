<?php

declare(strict_types=1);

/**
 * Making a guessed password cost something — without locking out the people who work here.
 *
 * The two failure modes this has to avoid are opposite, and both are worse than the
 * attack being prevented:
 *
 *   - counting by IP alone shuts the whole warehouse crew out of the shipping station,
 *     mid-shift, because one of them fumbled a password;
 *   - counting by identifier alone hands anybody who knows a username a denial of
 *     service that needs no password at all.
 *
 * So the pair is the unit, and every assertion below exists to keep it that way.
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

use App\Services\LoginThrottle;

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->exec("
CREATE TABLE login_attempts(id INTEGER PRIMARY KEY AUTOINCREMENT, identifier TEXT, ip TEXT,
    user_agent TEXT, succeeded INTEGER DEFAULT 0, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
");
$pdo->sqliteCreateFunction('now', static fn (): string => gmdate('Y-m-d H:i:s'), 0);

/** Nobody real: these are shapes of identifier, not people. */
$office    = 'office.user@example.test';
$picker    = 'warehouseuser';
$station   = '203.0.113.1';     // the shared shipping-station computer
$elsewhere = '198.51.100.7';

$fail = static function (string $who, ?string $ip, int $times) use ($pdo): void {
    $stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, ip, succeeded, created_at) VALUES (?, ?, 0, ?)');
    for ($i = 0; $i < $times; $i++) {
        $stmt->execute([strtolower($who), $ip, gmdate('Y-m-d H:i:s')]);
    }
};

$throttle = new LoginThrottle(5, 15);

// ---------------------------------------------------------------- the pair is the unit

$check($throttle->retryAfter($office, $station) === 0,
    'somebody who has not got it wrong is not held up');

$fail($office, $station, 4);
$check($throttle->retryAfter($office, $station) === 0,
    'four wrong passwords is a bad morning, not an attack');

$fail($office, $station, 1);
$check($throttle->retryAfter($office, $station) > 0, 'the fifth closes the door');

// The shipping station: one computer, the whole crew. This is the assertion that keeps a
// security feature from stopping work.
$check($throttle->retryAfter($picker, $station) === 0,
    'and the next person at the same shared computer signs in untouched');

// A denial of service needing no password: lock somebody out from somewhere else.
$check($throttle->retryAfter($office, $elsewhere) === 0,
    'while one person is not locked out of another machine by somebody else\'s failures');

// ---------------------------------------------------------------- getting it right

$throttle->clear($office, $station);
$check($throttle->retryAfter($office, $station) === 0,
    'signing in successfully puts the counter back to nothing');
$check($throttle->retryAfter(strtoupper($office) . ' ', $station) === 0,
    'and the identifier is matched however it was typed');

// Without that, five fumbles then the right password would leave somebody one slip from a
// lockout for the rest of the window — punished for having got it right.
$fail($office, $station, 4);
$throttle->record($office, $station, true);
$throttle->clear($office, $station);
$fail($office, $station, 1);
$check($throttle->retryAfter($office, $station) === 0,
    'so a slip after a good sign-in starts from one, not from five');

// ---------------------------------------------------------------- spraying one address

$pdo->exec('DELETE FROM login_attempts');
for ($i = 0; $i < 20; $i++) {
    $fail('target' . $i . '@example.test', '198.51.100.99', 1);
}
$check($throttle->retryAfter('someone-else@example.test', '198.51.100.99') > 0,
    'one password tried against twenty accounts from one address is noticed, which counting by pair alone would miss');
$check($throttle->retryAfter('someone-else@example.test', '203.0.113.50') === 0,
    'and that ceiling is about the address, not about everybody');

// ---------------------------------------------------------------- the window

$pdo->exec('DELETE FROM login_attempts');
$old  = gmdate('Y-m-d H:i:s', time() - 3600);
$stmt = $pdo->prepare('INSERT INTO login_attempts (identifier, ip, succeeded, created_at) VALUES (?, ?, 0, ?)');
for ($i = 0; $i < 6; $i++) {
    $stmt->execute([$office, $station, $old]);
}
$check($throttle->retryAfter($office, $station) === 0,
    'yesterday\'s failures do not count against today');

// Measured from the LAST failure, so hammering the box keeps it shut rather than running
// the clock down.
$fail($office, $station, 5);
$first = $throttle->retryAfter($office, $station);
$check($first > 60 * 14 && $first <= 60 * 15,
    'the wait is the full window from the last attempt, not from the first');

// ---------------------------------------------------------------- what it says

$check(str_contains(LoginThrottle::words(60), 'a minute')
    && str_contains(LoginThrottle::words(600), '10 minutes'),
    'the message says when to come back, rather than "try later"');
$check(!str_contains(strtolower(LoginThrottle::words(600)), 'account')
    && !str_contains(strtolower(LoginThrottle::words(600)), 'password'),
    'and says nothing about whether the account exists — a throttle that only bites on real ones is a way of finding them');

// ---------------------------------------------------------------- settings that are real

// config/auth.php has carried these two numbers since the beginning with nothing reading
// them. The point of this work is that they now mean what they say.
$strict = new LoginThrottle(2, 30);
$pdo->exec('DELETE FROM login_attempts');
$fail('someone@example.test', '203.0.113.2', 2);
$check($strict->retryAfter('someone@example.test', '203.0.113.2') > 60 * 29,
    'max_attempts and decay_minutes are read rather than hard-coded');

echo "\nAll login throttle assertions passed.\n";
