<?php

declare(strict_types=1);

/**
 * What the "My day" screen would show each person, without needing a browser session.
 *
 * The page is behind a login, so a curl only ever reaches the login redirect — which
 * is how a 500 hid behind a 200 yesterday. This runs the same service directly.
 *
 *   php database/check_today.php
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;
use App\Services\AttentionService;

$users = Database::select(
    "SELECT u.id, u.first_name, u.last_name, u.role,
            (SELECT sr.id FROM sales_reps sr WHERE sr.user_id = u.id AND sr.is_active = 1 LIMIT 1) AS sales_rep_id
       FROM users u
      WHERE u.is_active = 1 AND u.role IN ('rep','owner','admin','manager')
   ORDER BY u.role, u.last_name"
);

$service = new AttentionService();
$failed  = 0;

foreach ($users as $u) {
    $who = trim($u['first_name'] . ' ' . $u['last_name']) . ' (' . $u['role'] . ')';

    try {
        $data = $service->forUser((int)$u['id'], $u['sales_rep_id'] !== null ? (int)$u['sales_rep_id'] : null);

        $byKind = [];
        foreach ($data['items'] as $item) {
            $byKind[$item['kind']] = ($byKind[$item['kind']] ?? 0) + 1;
        }

        printf(
            "  %-28s %3d item(s)  overdue %-3d today %-3d soon %-3d  %s\n",
            $who,
            count($data['items']),
            $data['counts']['overdue'],
            $data['counts']['today'],
            $data['counts']['soon'],
            $byKind === [] ? '—' : implode(', ', array_map(
                static fn ($k, $n) => $k . ' ' . $n,
                array_keys($byKind),
                $byKind
            ))
        );
    } catch (Throwable $e) {
        $failed++;
        printf("  %-28s FAILED — %s\n", $who, substr($e->getMessage(), 0, 110));
    }
}

echo $failed === 0 ? "\nEvery list built.\n" : "\n{$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
