<?php

declare(strict_types=1);

/**
 * Two-step sign-in: the maths, and the rules around it that keep it from locking people out.
 *
 * The maths half is not opinion — RFC 6238 publishes test vectors, and an implementation
 * that disagrees with them produces codes no authenticator app on earth will match. Those
 * are checked first because everything else is pointless if they fail.
 *
 * The rules half is about the two ways this feature hurts the business rather than helps:
 * an enrolment that takes effect before anyone has proved the app works, and a lost phone
 * with no way back in. Both are guarded here.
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

use App\Services\Totp;
use App\Services\TwoFactor;

// ---------------------------------------------------------------------------
// RFC 6238, Appendix B. The secret there is the ASCII "12345678901234567890".
// ---------------------------------------------------------------------------

$rfcSecret = Totp::base32encode('12345678901234567890');

foreach ([
    59          => '287082',
    1111111109  => '081804',
    1111111111  => '050471',
    1234567890  => '005924',
    2000000000  => '279037',
] as $time => $expected) {
    $check(Totp::current($rfcSecret, $time) === $expected, "RFC 6238 vector at t=$time is $expected");
}

$check(Totp::base32decode($rfcSecret) === '12345678901234567890', 'base32 survives a round trip');
$check(strlen(Totp::secret()) === 32, 'a generated secret is 32 base32 characters (160 bits)');
$check(Totp::secret() !== Totp::secret(), 'two generated secrets differ');

// ---------------------------------------------------------------------------
// The drift window. One step either side and no further.
// ---------------------------------------------------------------------------

$now = 1700000000;

$check(Totp::verify($rfcSecret, Totp::current($rfcSecret, $now), $now), 'the current code is accepted');
$check(Totp::verify($rfcSecret, Totp::current($rfcSecret, $now - 30), $now), 'the previous code is still accepted');
$check(Totp::verify($rfcSecret, Totp::current($rfcSecret, $now + 30), $now), 'the next code is accepted — a phone running fast');
$check(!Totp::verify($rfcSecret, Totp::current($rfcSecret, $now - 90), $now), 'a code three steps old is refused');
$check(!Totp::verify($rfcSecret, '000000', $now) || Totp::current($rfcSecret, $now) === '000000', 'a made-up code is refused');
$check(!Totp::verify($rfcSecret, '', $now), 'an empty code is refused');
$check(!Totp::verify($rfcSecret, '12345', $now), 'a five-digit code is refused rather than padded');

// Typed with a space in the middle, the way the app shows it.
$code = Totp::current($rfcSecret, $now);
$check(
    Totp::verify($rfcSecret, substr($code, 0, 3) . ' ' . substr($code, 3), $now),
    'a code typed with the space the app shows is accepted'
);

// ---------------------------------------------------------------------------
// Enrolment and recovery, against a database.
// ---------------------------------------------------------------------------

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->exec("
CREATE TABLE users(id INTEGER PRIMARY KEY, email TEXT, password TEXT,
    totp_secret TEXT NULL, totp_confirmed_at TEXT NULL);
CREATE TABLE two_factor_recovery_codes(id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER,
    code_hash TEXT, used_at TEXT NULL, used_ip TEXT NULL, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
INSERT INTO users (id, email, password) VALUES (1, 'office.user@example.test', 'x');
");
$pdo->sqliteCreateFunction('now', static fn (): string => gmdate('Y-m-d H:i:s'), 0);

$twoFactor = new TwoFactor();
$user      = static fn (): array => App\Core\Database::selectOne('SELECT * FROM users WHERE id = 1');

$check(!$twoFactor->isOn($user()), 'a fresh account has no second factor');

$secret = $twoFactor->begin(1);

$check($user()['totp_secret'] === $secret, 'begin() stores the secret so the page can show it again');
$check(
    !$twoFactor->isOn($user()),
    'a secret that has not been confirmed is NOT in force — a failed scan must not lock anyone out'
);
$check(!$twoFactor->check($user(), Totp::current($secret), null), 'an unconfirmed account refuses even a correct code');

// A half-finished enrolment has to survive a page refresh. It is read back from the
// user row rather than a flash, because the flash version silently issued a NEW secret
// on the next attempt while the phone still held the old one — every code the app
// produced was then correct for a key the server had thrown away, and the only symptom
// was "the code doesn't work".
$check(
    $user()['totp_secret'] === $secret,
    'an unconfirmed secret is still readable afterwards, so a refresh resumes the same enrolment'
);

$second = $twoFactor->begin(1);
$check($second !== $secret, 'starting again deliberately replaces the secret');
$check(
    !Totp::verify($second, Totp::current($secret)),
    'after starting again, a code from the old key is refused — which is why it cannot happen by accident'
);
$secret = $second;

try {
    $twoFactor->confirm(1, '000000');
    $failed = false;
} catch (RuntimeException) {
    $failed = true;
}
$check($failed, 'confirm() refuses a wrong code');
$check(!$twoFactor->isOn($user()), 'a refused confirmation leaves it off');

$codes = $twoFactor->confirm(1, Totp::current($secret));

$check($twoFactor->isOn($user()), 'confirm() with a real code turns it on');
$check(count($codes) === TwoFactor::RECOVERY_CODES, 'confirming issues ten recovery codes');
$check(count(array_unique($codes)) === count($codes), 'the recovery codes are all different');
$check($twoFactor->recoveryCodesLeft(1) === TwoFactor::RECOVERY_CODES, 'all ten start unused');

$stored = App\Core\Database::select('SELECT code_hash FROM two_factor_recovery_codes WHERE user_id = 1');
$check(
    !in_array($codes[0], array_column($stored, 'code_hash'), true),
    'the codes are stored hashed, not in readable form'
);

$check($twoFactor->check($user(), Totp::current($secret), null), 'a code from the app signs in');

// ---------------------------------------------------------------------------
// The lost phone.
// ---------------------------------------------------------------------------

$check($twoFactor->check($user(), $codes[3], '203.0.113.9'), 'a recovery code signs in');
$check(!$twoFactor->check($user(), $codes[3], '203.0.113.9'), 'the same recovery code does not work twice');
$check($twoFactor->recoveryCodesLeft(1) === TwoFactor::RECOVERY_CODES - 1, 'spending one leaves nine');

$used = App\Core\Database::selectOne(
    'SELECT used_at, used_ip FROM two_factor_recovery_codes WHERE used_at IS NOT NULL'
);
$check($used !== false && $used['used_ip'] === '203.0.113.9', 'which code was used, when and from where is kept');

$check($twoFactor->check($user(), strtolower($codes[4]), null), 'a recovery code typed in lower case still works');
$check(!$twoFactor->check($user(), 'NOTA-CODE1', null), 'a made-up recovery code is refused');

$fresh = $twoFactor->issueRecoveryCodes(1);
$check(count($fresh) === TwoFactor::RECOVERY_CODES, 'a new set is ten again');
$check($twoFactor->recoveryCodesLeft(1) === TwoFactor::RECOVERY_CODES, 'the new set is all unused');
$check(!$twoFactor->check($user(), $codes[5], null), 'an old code stops working once a new set is issued');

// ---------------------------------------------------------------------------
// Off again.
// ---------------------------------------------------------------------------

$twoFactor->disable(1);

$check(!$twoFactor->isOn($user()), 'disable() turns it off');
$check($user()['totp_secret'] === null, 'disable() clears the secret rather than leaving it readable');
$check($twoFactor->recoveryCodesLeft(1) === 0, 'disable() takes the recovery codes with it');
$check(!$twoFactor->check($user(), $fresh[0], null), 'a recovery code from before does not work afterwards');

// ---------------------------------------------------------------------------
// Who is made to enrol, and what they can still reach while they do.
// ---------------------------------------------------------------------------

$required = ['owner', 'admin', 'bookkeeper'];
$off      = static fn (string $role): array => ['role' => $role, 'totp_secret' => null, 'totp_confirmed_at' => null];
$on       = static fn (string $role): array => ['role' => $role, 'totp_secret' => 'ABCD', 'totp_confirmed_at' => '2026-12-04 10:00:00'];

use App\Middleware\TwoFactorMiddleware as Gate;

$check(Gate::requires($off('owner'), $required), 'an owner without it is sent to set it up');
$check(Gate::requires($off('bookkeeper'), $required), 'so is the bookkeeper');
$check(!Gate::requires($on('owner'), $required), 'an owner who has it is left alone');

// The warehouse is the whole reason this is a list and not every role: a shared station
// gated by one person's phone stops a shift the first morning that person is off.
$check(!Gate::requires($off('warehouse'), $required), 'warehouse staff are not made to enrol');
$check(!Gate::requires($off('shipping'), $required), 'nor is the shipping station');
$check(!Gate::requires($off('rep'), $required), 'nor are reps');

$check(!Gate::requires($off('owner'), []), 'an empty role list switches enforcement off entirely');

$check(Gate::isOpen('/settings/two-factor'), 'the enrolment page itself stays reachable');
$check(Gate::isOpen('/settings/two-factor/confirm'), 'and the form it posts to');
$check(Gate::isOpen('/logout'), 'signing out stays open — otherwise they cannot even leave');
$check(!Gate::isOpen('/dashboard'), 'the dashboard does not');
$check(!Gate::isOpen('/settings/two-factory'), 'a path that merely starts the same way does not');
$check(Gate::isOpen('/settings/two-factor/'), 'a trailing slash makes no difference');

// ---------------------------------------------------------------------------
// The QR code. Drawn by a library, so what is checked here is the wrapping:
// that it produces embeddable markup and that it never takes the page down.
// ---------------------------------------------------------------------------

if (is_file($root . '/vendor/autoload.php')) {
    require_once $root . '/vendor/autoload.php';

    $uri = Totp::uri($rfcSecret, 'office.user@example.test');
    $svg = App\Services\QrSvg::render($uri);

    $check($svg !== '', 'a QR code is produced for an otpauth URI');
    $check(str_starts_with($svg, '<svg'), 'it starts at the <svg tag, ready to drop into a page');
    $check(!str_contains($svg, '<?xml'), 'the XML declaration is stripped — one mid-page is a parse error in every browser');
    $check(App\Services\QrSvg::render('   ') === '', 'nothing to encode produces nothing, not an exception');
} else {
    echo "SKIP: QR checks need composer install\n";
}

echo "\nAll two-factor checks passed.\n";
