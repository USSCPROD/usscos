<?php

declare(strict_types=1);

/**
 * Rebuild product_affinity: which products are bought by the same customers.
 *
 * Done in PHP rather than one clever SQL statement on purpose. The SQL version was a
 * stack of CTEs that ran for 75 seconds and returned a lift of 457 for a product with
 * 288 buyers — wrong, and hard to see why, because nothing in it could be inspected
 * halfway. This loads under 10,000 pairs, counts them in plain loops, and every
 * intermediate number can be printed.
 *
 *   php database/build_product_affinity.php            dry run — reports, writes nothing
 *   php database/build_product_affinity.php --commit   rebuilds the table
 *
 * Safe to re-run. The table is replaced inside a transaction, so a failure leaves the
 * previous version in place rather than an empty table.
 *
 * Worth re-running after a bulk import, and otherwise occasionally — buying habits do
 * not change by the hour.
 */

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

(Dotenv\Dotenv::createImmutable(BASE_PATH))->load();
App\Core\Config::load(BASE_PATH . '/config');

use App\Core\Database;

/** Fewest customers who must buy both before a pair is worth storing. */
const MIN_TOGETHER = 10;

/**
 * Fewest customers who must buy the anchor product at all.
 *
 * Without this the ranking is owned by tiny cliques. Seven customers buy the iGo
 * machine paints, and all seven buy every colour — so every pair among them scores a
 * lift of 483 and crowds out everything a rep could actually use. A ratio computed
 * from seven people is not a pattern, it is seven people.
 */
const MIN_ANCHOR_BUYERS = 20;

/**
 * How much better than chance a pair has to be.
 *
 * At 1.0 a suggestion is no better than naming the most popular product in the
 * catalogue, which is the failure everybody recognises: "customers who bought this also
 * bought our best-seller". 1.3 means a third more likely than the base rate.
 */
const MIN_LIFT = 1.3;

$commit = in_array('--commit', $argv, true);

echo "Loading customer/product pairs…\n";

$pairs = Database::select(
    "SELECT DISTINCT i.customer_id, li.product_id
       FROM invoice_line_items li
       JOIN invoices i ON i.id = li.invoice_id
      WHERE i.status <> 'void'
        AND li.product_id IS NOT NULL"
);

/** @var array<int,int[]> customer => product ids */
$byCustomer = [];
/** @var array<int,int> product => how many customers bought it */
$buyers = [];

foreach ($pairs as $row) {
    $c = (int)$row['customer_id'];
    $p = (int)$row['product_id'];

    $byCustomer[$c][] = $p;
    $buyers[$p]       = ($buyers[$p] ?? 0) + 1;
}

$totalCustomers = count($byCustomer);

printf(
    "  %d customers, %d products, %d pairs.\n\n",
    $totalCustomers,
    count($buyers),
    count($pairs)
);

if ($totalCustomers === 0) {
    echo "No history to work from.\n";
    exit(0);
}

echo "Counting co-purchases…\n";

/** @var array<string,int> "a:b" => customers who bought both */
$together = [];

foreach ($byCustomer as $products) {
    $products = array_values(array_unique($products));
    $n        = count($products);

    // Every unordered pair once; both directions are written out later, because
    // "they buy A, suggest B" and "they buy B, suggest A" are different questions
    // with different lifts.
    for ($i = 0; $i < $n; $i++) {
        for ($j = $i + 1; $j < $n; $j++) {
            $a   = $products[$i];
            $b   = $products[$j];
            $key = $a < $b ? "$a:$b" : "$b:$a";

            $together[$key] = ($together[$key] ?? 0) + 1;
        }
    }
}

printf("  %d distinct product pairs seen.\n\n", count($together));

echo "Scoring…\n";

$rows    = [];
$skipped = ['thin' => 0, 'weak' => 0, 'narrow' => 0];

foreach ($together as $key => $count) {
    [$a, $b] = array_map('intval', explode(':', $key));

    if ($count < MIN_TOGETHER) {
        $skipped['thin']++;
        continue;
    }

    // Both directions, each with its own lift: P(buys B | buys A) / P(buys B).
    foreach ([[$a, $b], [$b, $a]] as [$anchor, $related]) {
        $anchorBuyers  = $buyers[$anchor]  ?? 0;
        $relatedBuyers = $buyers[$related] ?? 0;

        if ($anchorBuyers < MIN_ANCHOR_BUYERS || $relatedBuyers === 0) {
            $skipped['narrow']++;
            continue;
        }

        $confidence = $count / $anchorBuyers;          // P(B | A)
        $baseRate   = $relatedBuyers / $totalCustomers; // P(B)
        $lift       = $baseRate > 0 ? $confidence / $baseRate : 0.0;

        if ($lift < MIN_LIFT) {
            $skipped['weak']++;
            continue;
        }

        $rows[] = [$anchor, $related, $count, $anchorBuyers, round($lift, 2)];
    }
}

printf(
    "  %d pairs stored. Dropped %d as too thin (under %d customers bought both), %d as too narrow (anchor bought by under %d), %d as no better than chance (lift under %s).\n\n",
    count($rows),
    $skipped['thin'],
    MIN_TOGETHER,
    $skipped['narrow'],
    MIN_ANCHOR_BUYERS,
    $skipped['weak'],
    MIN_LIFT
);

// A look at the strongest, so a dry run can be sanity-checked by eye rather than
// trusted.
/*
 * Ranked by CONFIDENCE — what share of the people who buy the anchor also buy the
 * related product — rather than by lift. Confidence is the sentence a rep can say out
 * loud: "eight in ten customers who buy this also buy that". Lift stays as the gate
 * that keeps the best-seller out; it is a poor thing to sort by, because the rarer the
 * product the higher it scores.
 */
usort($rows, static fn ($x, $y) => ($y[2] / $y[3]) <=> ($x[2] / $x[3]));

$names = [];
foreach (Database::select('SELECT id, sku, name FROM products') as $p) {
    $names[(int)$p['id']] = $p['sku'] . ' — ' . $p['name'];
}

echo "Strongest pairs:\n";
foreach (array_slice($rows, 0, 8) as [$anchor, $related, $count, $anchorBuyers, $lift]) {
    printf(
        "  %-40s → %-40s  %d of %d buyers (%d%%), lift %.1f\n",
        substr($names[$anchor] ?? (string)$anchor, 0, 40),
        substr($names[$related] ?? (string)$related, 0, 40),
        $count,
        $anchorBuyers,
        (int)round(($count / $anchorBuyers) * 100),
        $lift
    );
}

if (!$commit) {
    echo "\nDry run. Nothing written. Add --commit to rebuild the table.\n";
    exit(0);
}

echo "\nWriting…\n";

Database::beginTransaction();

try {
    Database::delete('DELETE FROM product_affinity');

    foreach (array_chunk($rows, 500) as $chunk) {
        $values = [];
        $params = [];

        foreach ($chunk as $i => [$anchor, $related, $count, $anchorBuyers, $lift]) {
            $values[] = "(:a$i, :r$i, :t$i, :b$i, :l$i, NOW())";

            $params["a$i"] = $anchor;
            $params["r$i"] = $related;
            $params["t$i"] = $count;
            $params["b$i"] = $anchorBuyers;
            $params["l$i"] = $lift;
        }

        Database::insert(
            'INSERT INTO product_affinity
                (product_id, related_product_id, customers_together, customers_anchor, lift, computed_at)
             VALUES ' . implode(', ', $values),
            $params
        );
    }

    Database::commit();
    printf("Done. %d rows.\n", count($rows));
} catch (Throwable $e) {
    Database::rollback();
    echo 'Failed, the previous table is untouched: ' . $e->getMessage() . "\n";
    exit(1);
}
