<?php

declare(strict_types=1);

/**
 * Where does the old spelling still live in the DATA?
 *
 * The code was swept on 2 Dec 2026, but stored text is not code — page copy, email
 * templates, customer messages and the questions on a saved lead submission all carry
 * words somebody will read. Run this after any spelling sweep.
 *
 * Read only. Prints where, and nothing else.
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;

$db = App\Core\Config::get('database.database');

$cols = Database::select(
    "SELECT TABLE_NAME AS t, COLUMN_NAME AS c
       FROM information_schema.COLUMNS
      WHERE TABLE_SCHEMA = ?
        AND DATA_TYPE IN ('varchar', 'text', 'mediumtext', 'longtext')",
    [$db]
);

$hits = 0;

foreach ($cols as $col) {
    $row = Database::selectOne(
        sprintf('SELECT COUNT(*) AS n FROM `%s` WHERE `%s` LIKE ?', $col['t'], $col['c']),
        ['%enquir%']
    );

    if ((int)($row['n'] ?? 0) > 0) {
        $hits++;
        printf("  %s.%s — %d row(s)\n", $col['t'], $col['c'], (int)$row['n']);
    }
}

echo $hits === 0
    ? "  Nothing in the database uses the old spelling.\n"
    : "\n  {$hits} column(s) above. Fix the copy, not the column.\n";
