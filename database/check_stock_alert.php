<?php

declare(strict_types=1);

/**
 * Does the shortage alert say anything true?
 *
 * The order pages are behind a login, so a curl reaches the login redirect and proves
 * nothing, and `php -l` cannot see inside a SQL string. This runs StockAvailability over
 * real orders and reports what each screen would show.
 *
 * The specific thing it exists to catch: an alert that cries "OUT OF STOCK" on every line
 * because almost nothing has been counted yet. product_stock currently holds rows for a
 * couple of dozen products against 2,127 inventory parts, so an alert that treated "no
 * count" as "none in stock" would fire on nearly every line of every order — and would be
 * trained away long before the real counts arrive at cutover.
 *
 * Read only. Changes nothing.
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;
use App\Services\StockAvailability;

/** Above this share of lines saying SHORT, the alert is noise rather than a signal. */
const NOISE_SHARE = 0.5;

$problems = 0;

echo "What the shortage alert would say\n";
echo str_repeat('=', 74), "\n\n";

$counts = array_fill_keys(
    [StockAvailability::OK, StockAvailability::LAST, StockAvailability::SHORT,
     StockAvailability::UNKNOWN, StockAvailability::NOT_STOCKED],
    0
);

$orders = Database::select(
    'SELECT id, so_number, status, shortage_decision
       FROM sales_orders
      WHERE status <> \'cancelled\'
   ORDER BY id DESC
      LIMIT 200'
);

$shortOrders = 0;
$undecided   = 0;

foreach ($orders as $order) {
    $lines = StockAvailability::forOrder((int)$order['id']);

    $short = 0;
    foreach ($lines as $line) {
        $counts[$line['state']]++;
        if ($line['state'] === StockAvailability::SHORT) {
            $short++;
        }
    }

    if ($short === 0) {
        continue;
    }

    $shortOrders++;

    /*
     * The state the whole feature exists to make visible: an order that cannot be filled
     * and nobody has asked the customer what to do about it.
     */
    if ($order['shortage_decision'] === null) {
        $undecided++;
    }

    if ($shortOrders <= 10) {
        printf(
            "  SO %-10s %-18s %d short line(s)  %s\n",
            (string)$order['so_number'],
            (string)$order['status'],
            $short,
            $order['shortage_decision'] === null
                ? 'customer NOT asked'
                : 'customer said ' . strtoupper((string)$order['shortage_decision'])
        );
    }
}

$total = array_sum($counts);

echo "\n", str_repeat('-', 74), "\n";
printf("  %d order(s) read, %d line(s)\n\n", count($orders), $total);

foreach ($counts as $state => $n) {
    printf(
        "  %-14s %6d  %5s%%   %s\n",
        $state,
        $n,
        $total > 0 ? number_format(($n / $total) * 100, 1) : '0.0',
        match ($state) {
            StockAvailability::UNKNOWN     => 'never counted - says nothing, by design',
            StockAvailability::NOT_STOCKED => 'freight, labour, drop-ship - cannot be short',
            StockAvailability::SHORT       => 'the alert fires',
            default                        => '',
        }
    );
}

printf("\n  %d order(s) short, of which %d have no answer from the customer.\n", $shortOrders, $undecided);

/*
 * An alert that fires on most lines is not an alert. If this trips, the cause is almost
 * certainly that uncounted products have started being treated as empty rather than as
 * unknown — which is the one way this feature can quietly become useless.
 */
if ($total > 0 && ($counts[StockAvailability::SHORT] / $total) > NOISE_SHARE) {
    printf(
        "\n  <-- CHECK: %s%% of all lines read as short. That is noise, not a warning.\n",
        number_format(($counts[StockAvailability::SHORT] / $total) * 100, 1)
    );
    $problems++;
}

/*
 * The two copies of the rule must agree.
 *
 * pickBlock() decides one order at a time in PHP; blockedOrders() decides a whole queue
 * in SQL, because the shipping list needs it for every row it draws. They are the same
 * rule written twice, which is exactly the arrangement that drifts apart quietly — so it
 * is checked against every order above rather than trusted.
 */
echo "\nPick gate\n";
echo str_repeat('=', 74), "\n";

$ids  = array_map(static fn (array $o) => (int)$o['id'], $orders);
$bulk = StockAvailability::blockedOrders($ids);
$drift = 0;

foreach ($ids as $orderId) {
    $one = StockAvailability::pickBlock($orderId) !== null;
    $many = isset($bulk[$orderId]);

    if ($one !== $many) {
        $drift++;
        printf(
            "  SO id %-8d one-at-a-time says %-7s bulk says %-7s  <-- THE TWO RULES DISAGREE\n",
            $orderId,
            $one ? 'BLOCK' : 'allow',
            $many ? 'BLOCK' : 'allow'
        );
    }
}

printf("  %d order(s) blocked from picking.\n", count($bulk));

if ($drift > 0) {
    $problems += $drift;
} else {
    echo "  Both copies of the rule agree on all " . count($ids) . " orders.\n";
}

/*
 * The ship gate: the other half of the same situation.
 *
 * A warehouse short report has to stop a partial shipment going out until somebody has
 * asked the customer. Run through packGate() rather than shipBlock() directly, because
 * packGate is what the three ship actions actually consult — testing the service alone
 * would prove the rule exists without proving anything enforces it.
 */
echo "\nShip gate\n";
echo str_repeat('=', 74), "\n";

$repo    = new App\Repositories\SalesOrderRepository();
$benched = Database::select(
    "SELECT id, so_number, pick_note, shortage_decision
       FROM sales_orders WHERE pick_status = 'short'"
);

$notStopped = 0;

foreach ($benched as $row) {
    $gate     = $repo->packGate((int)$row['id']);
    $decided  = $row['shortage_decision'] !== null;
    $stopped  = $gate !== null && str_contains($gate, 'reported this order short');

    if (!$decided && !$stopped) {
        $notStopped++;
        printf(
            "  SO %-10s reported short, no answer from the customer, and NOT STOPPED\n",
            (string)$row['so_number']
        );
    }
}

printf(
    "  %d order(s) reported short by the warehouse, %d of them still awaiting an answer.\n",
    count($benched),
    count(array_filter($benched, static fn (array $r) => $r['shortage_decision'] === null))
);

if ($notStopped > 0) {
    $problems += $notStopped;
} elseif ($benched !== []) {
    echo "  Every one of them is stopped from shipping.\n";
} else {
    echo "  None to check - nothing has been reported short yet.\n";
}

// And the endpoint's own path, which builds its SQL by concatenation like everything else.
$sample = Database::select(
    "SELECT id FROM products WHERE item_type = 'inventory_part' ORDER BY id LIMIT 5"
);
StockAvailability::forLines(array_fill_keys(array_column($sample, 'id'), 10.0));
echo "\n  forLines() ran.\n";

echo "\n", str_repeat('=', 74), "\n";
echo $problems === 0 ? "No problems found.\n" : "{$problems} thing(s) to look at.\n";

exit($problems === 0 ? 0 : 1);
