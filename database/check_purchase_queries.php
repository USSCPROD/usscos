<?php

declare(strict_types=1);

/**
 * Run every query that was switched to the shared purchase rule, and say what came back.
 *
 * WHY THIS EXISTS: `php -l` cannot see inside a SQL string. A concatenation written with
 * the wrong quote style parses perfectly and then fails at the database — which is how
 * the at-risk page went to a 500 while every syntax check passed. And a curl against a
 * signed-in page only ever reaches the login redirect, so it returns 200 whatever is
 * broken behind it.
 *
 *   php database/check_purchase_queries.php
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Repositories\AccountRiskRepository;
use App\Repositories\CustomerRepository;
use App\Repositories\PurchaseHistoryRepository;
use App\Repositories\ReorderRepository;

$customerId = (int)($argv[1] ?? 2514);
$failed     = 0;

$checks = [
    'PurchaseHistory::summary'       => fn () => (new PurchaseHistoryRepository())->summary($customerId),
    'PurchaseHistory::topProducts'   => fn () => (new PurchaseHistoryRepository())->topProducts($customerId),
    'PurchaseHistory::revenueByMonth'=> fn () => (new PurchaseHistoryRepository())->revenueByMonth($customerId),
    'Customer::getProfileStats'      => fn () => (new CustomerRepository())->getProfileStats($customerId),
    'Customer::getStats'             => fn () => (new CustomerRepository())->getStats($customerId),
    'Reorder::historyForAll'         => fn () => (new ReorderRepository())->historyForAll(),
    'Reorder::historyFor'            => fn () => (new ReorderRepository())->historyFor($customerId),
    'Reorder::monthHistogram'        => fn () => (new ReorderRepository())->monthHistogram(),
    'AccountRisk::anchorDate'        => fn () => (new AccountRiskRepository())->anchorDate(),
    'AccountRisk::trends'            => function () {
        $repo = new AccountRiskRepository();
        return $repo->trends($repo->anchorDate());
    },
];

foreach ($checks as $label => $run) {
    try {
        $result = $run();

        $size = is_array($result)
            ? (array_is_list($result) ? count($result) . ' row(s)' : count($result) . ' field(s)')
            : (string)$result;

        printf("  %-34s ok — %s\n", $label, $size);
    } catch (Throwable $e) {
        $failed++;
        printf("  %-34s FAILED — %s\n", $label, substr($e->getMessage(), 0, 120));
    }
}

echo $failed === 0 ? "\nAll queries ran.\n" : "\n{$failed} failed.\n";
exit($failed === 0 ? 0 : 1);
