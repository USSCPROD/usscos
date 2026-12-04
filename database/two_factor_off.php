<?php

declare(strict_types=1);

/**
 * Take two-step sign-in off an account, from the server.
 *
 * This exists for one situation: somebody's phone is gone, their recovery codes are gone
 * too, and they cannot get into their own account. Without this the only way back in is
 * editing the users table by hand at the mysql prompt, which is the kind of thing that
 * gets done quickly, under pressure, against the wrong row.
 *
 * It is deliberately not a screen in the application. Anything that can turn somebody
 * else's second factor off is a way around that second factor, so it lives where only
 * someone with a shell on the server can reach it, and it leaves a trail in the shell
 * history of whoever ran it.
 *
 *   php database/two_factor_off.php chip@usscproducts.com            # says what it would do
 *   php database/two_factor_off.php chip@usscproducts.com --commit   # does it
 *
 * Dry run by default, like every other script here that changes data.
 */

require __DIR__ . '/../vendor/autoload.php';

define('BASE_PATH', dirname(__DIR__));

Dotenv\Dotenv::createImmutable(BASE_PATH)->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;

$args       = array_slice($argv, 1);
$commit     = in_array('--commit', $args, true);
$identifier = '';

foreach ($args as $arg) {
    if (!str_starts_with($arg, '--')) {
        $identifier = $arg;
        break;
    }
}

if ($identifier === '') {
    fwrite(STDERR, "Usage: php database/two_factor_off.php <email-or-username> [--commit]\n");
    exit(1);
}

$given = strtolower(trim($identifier));

$user = Database::selectOne(
    'SELECT id, email, username, first_name, last_name, totp_secret, totp_confirmed_at
       FROM users
      WHERE (email = ? OR (username IS NOT NULL AND LOWER(username) = ?))
        AND deleted_at IS NULL
      LIMIT 1',
    [$given, $given]
);

if ($user === false) {
    fwrite(STDERR, "No user matches '{$identifier}'.\n");
    exit(1);
}

$name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: (string)$user['email'];

echo "User:      {$name} (#{$user['id']}, {$user['email']})\n";

if (empty($user['totp_confirmed_at'])) {
    echo "Two-step:  not on. Nothing to do.\n";

    // An unconfirmed secret is a set-up somebody started and walked away from. It is not
    // protecting anything, and clearing it is not the emergency this script is for.
    if (!empty($user['totp_secret'])) {
        echo "           (there is an unfinished set-up on this account - they can just start again)\n";
    }

    exit(0);
}

$left = Database::selectOne(
    'SELECT COUNT(*) AS n FROM two_factor_recovery_codes WHERE user_id = ? AND used_at IS NULL',
    [$user['id']]
);

echo "Two-step:  ON since {$user['totp_confirmed_at']}\n";
echo "Codes:     " . (int)($left['n'] ?? 0) . " unused recovery codes\n\n";

if ((int)($left['n'] ?? 0) > 0) {
    echo "NOTE: they still have unused recovery codes. If they can find them, one of those\n";
    echo "      gets them in without weakening the account. Ask before running --commit.\n\n";
}

if (!$commit) {
    echo "Dry run. Would clear the secret and delete the recovery codes, leaving the\n";
    echo "password as the only protection on this account.\n";
    echo "Re-run with --commit to do it.\n";
    exit(0);
}

$pdo = Database::connection();
$pdo->beginTransaction();

try {
    Database::statement(
        'UPDATE users SET totp_secret = NULL, totp_confirmed_at = NULL WHERE id = ?',
        [$user['id']]
    );
    Database::statement('DELETE FROM two_factor_recovery_codes WHERE user_id = ?', [$user['id']]);

    $pdo->commit();
} catch (\Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, "Rolled back: {$e->getMessage()}\n");
    exit(1);
}

echo "Done. Two-step sign-in is off for {$name}.\n";
echo "Tell them to set it up again from /settings/two-factor as soon as they are back in.\n";
