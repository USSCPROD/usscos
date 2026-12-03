<?php

declare(strict_types=1);

/**
 * The pallet moves the stock, and the invoice does not move it again.
 *
 * Chip, 3 Dec 2026: "In freight, when he scans what is on the pallet, that should update
 * the inventory." The drums leave the rack at the scan, hours or days before anybody
 * raises the invoice — so the deduction moves to the scan, and the one thing that must
 * not happen is both of them deducting.
 *
 * That failure is invisible from every screen. Nothing errors, nothing looks wrong, and
 * the shelf count is simply half of what is really on the shelf until somebody counts it.
 * So the netting is asserted here, against a stock repository that records what it was
 * asked to do rather than a database that would make this a schema exercise.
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

/**
 * A stock repository that keeps its ledger in an array.
 *
 * It answers netMovedFor() from what it has actually been asked to move, which is the
 * part that matters: the netting is only honest if "what already went out" is read back
 * the same way it was written.
 */
final class LedgerStub extends App\Repositories\StockRepository
{
    /** @var list<array{ref:string, id:int, product:int, qty:float}> */
    public array $moves = [];

    /** @var list<string> */
    public array $log = [];

    public function __construct()
    {
        // Deliberately not calling the parent: there is no database here.
    }

    public function stockedFlags(array $productIds): array
    {
        // Product 99 is a service — freight, setup, a discount. It moves nothing.
        $flags = [];

        foreach ($productIds as $id) {
            $flags[(int)$id] = (int)$id !== 99;
        }

        return $flags;
    }

    public function netMovedFor(string $referenceType, int $referenceId): array
    {
        $net = [];

        foreach ($this->moves as $m) {
            if ($m['ref'] === $referenceType && $m['id'] === $referenceId) {
                $net[$m['product']] = ($net[$m['product']] ?? 0.0) + $m['qty'];
            }
        }

        return $net;
    }

    public function netMovedForInvoice(int $invoiceId): array
    {
        return $this->netMovedFor('invoice', $invoiceId);
    }

    public function consume(int $productId, float $qty, array $m = []): array
    {
        $this->log[]   = sprintf('consume %d x%s against %s %d', $productId, $qty, $m['reference_type'], $m['reference_id']);
        $this->moves[] = ['ref' => $m['reference_type'], 'id' => (int)$m['reference_id'], 'product' => $productId, 'qty' => -$qty];

        return [];
    }

    public function restore(int $productId, float $qty, array $m = []): array
    {
        $this->log[]   = sprintf('restore %d x%s against %s %d', $productId, $qty, $m['reference_type'], $m['reference_id']);
        $this->moves[] = ['ref' => $m['reference_type'], 'id' => (int)$m['reference_id'], 'product' => $productId, 'qty' => $qty];

        return [];
    }

    public function reassignMovements(string $fromType, int $fromId, string $toType, int $toId, ?string $referenceNum = null): int
    {
        $n = 0;

        foreach ($this->moves as $i => $m) {
            if ($m['ref'] === $fromType && $m['id'] === $fromId) {
                $this->moves[$i]['ref'] = $toType;
                $this->moves[$i]['id']  = $toId;
                $n++;
            }
        }

        $this->log[] = "reassign {$fromType} {$fromId} -> {$toType} {$toId} ({$n})";

        return $n;
    }

    /** Net out across every reference: what the shelf has actually lost. */
    public function offShelf(int $productId): float
    {
        $net = 0.0;

        foreach ($this->moves as $m) {
            if ($m['product'] === $productId) {
                $net += $m['qty'];
            }
        }

        return -$net;
    }
}

$stub  = new LedgerStub();
$stock = new App\Services\StockService($stub);

$pallet = static fn (float $qty): array => [
    ['product_id' => 1, 'qty' => $qty],
    ['product_id' => 99, 'qty' => 1],   // a freight charge riding along on the order
];

// ---------------------------------------------------------------------------
// Loading the pallet
// ---------------------------------------------------------------------------

$stock->syncOrderLoaded(55, $pallet(4), ['reference_num' => 'SO55']);
$check($stub->offShelf(1) === 4.0, 'scanning four drums onto the pallet takes four off the shelf');
$check($stub->offShelf(99) === 0.0, 'a freight charge is not a thing that can leave a shelf');

$stock->syncOrderLoaded(55, $pallet(10), ['reference_num' => 'SO55']);
$check($stub->offShelf(1) === 10.0, 'loading the rest takes only the rest');

/*
 * Called again with nothing changed. This happens on every scan of a line that is
 * already complete, and on a page the man reloads — it must be a no-op.
 */
$before = count($stub->log);
$stock->syncOrderLoaded(55, $pallet(10), ['reference_num' => 'SO55']);
$check(count($stub->log) === $before, 'syncing an unchanged pallet moves nothing at all');

// Taken back off the pallet — it goes back on the shelf, not out of the building.
$stock->syncOrderLoaded(55, $pallet(7), ['reference_num' => 'SO55']);
$check($stub->offShelf(1) === 7.0, 'three drums taken back off the pallet go back on the shelf');
$check(
    str_starts_with(end($stub->log), 'restore 1 x3'),
    'and they go back as a restore, not as a negative sale'
);

$stock->syncOrderLoaded(55, $pallet(10), ['reference_num' => 'SO55']);

// ---------------------------------------------------------------------------
// Invoicing what was loaded
// ---------------------------------------------------------------------------

$stock->shipForInvoice(900, 55, $pallet(10), ['reference_num' => 'SO55']);

$check($stub->offShelf(1) === 10.0, 'invoicing a loaded pallet does NOT deduct the drums twice');
$check(
    $stub->netMovedFor('sales_order', 55) === [],
    'the order no longer owns the movements'
);
$check(
    ($stub->netMovedFor('invoice', 900)[1] ?? 0.0) === -10.0,
    'the invoice does, exactly as if it had made them — so correcting it still works'
);

// Correcting that invoice down puts the difference back, through the normal path.
$stock->syncInvoice(900, [['product_id' => 1, 'qty' => 8]], ['reference_num' => 'SO55']);
$check($stub->offShelf(1) === 8.0, 'correcting the invoice down to eight returns two drums');

// ---------------------------------------------------------------------------
// A parcel order, which has loaded nothing
// ---------------------------------------------------------------------------

$fresh = new LedgerStub();
$box   = new App\Services\StockService($fresh);

$box->shipForInvoice(901, 56, [['product_id' => 1, 'qty' => 5]], ['reference_num' => 'SO56']);
$check($fresh->offShelf(1) === 5.0, 'a parcel order with nothing on a pallet still deducts the lot');

// And an invoice with no order behind it at all — a counter sale.
$counter = new LedgerStub();
(new App\Services\StockService($counter))->shipForInvoice(902, null, [['product_id' => 1, 'qty' => 2]], []);
$check($counter->offShelf(1) === 2.0, 'a counter sale with no sales order deducts normally');

// ---------------------------------------------------------------------------
// A collection nobody came for
// ---------------------------------------------------------------------------

/*
 * Chip, 3 Dec 2026: "what happens if a CPU order gets cancelled. How do they scan
 * products back in stock?" They do not: the goods left the rack because this service
 * moved them, so this service knows exactly what to put back. The failure it guards
 * against is the quiet one — a cancelled order leaving stock deducted for ever, with
 * every screen looking right.
 */
$cpu  = new LedgerStub();
$desk = new App\Services\StockService($cpu);

$desk->syncOrderLoaded(70, $pallet(6), ['reference_num' => 'SO70']);
$check($cpu->offShelf(1) === 6.0, 'pulling six to the collection area takes six off the shelf');

$returned = $desk->releaseOrderLoaded(70, ['reference_num' => 'SO70']);

$check($cpu->offShelf(1) === 0.0, 'cancelling the collection puts all six back');
$check(($returned[1] ?? 0.0) === 6.0, 'and says what it put back, so somebody can carry it');
$check(!isset($returned[99]), 'a freight charge is not something to carry back to the rack');
$check(
    str_starts_with(end($cpu->log), 'restore 1 x6'),
    'it goes back as a restore against the order, not as a fresh receipt from nowhere'
);

// Called twice — a double-click, or a cancel saved again. It must not invent stock.
$again = $desk->releaseOrderLoaded(70, ['reference_num' => 'SO70']);
$check($cpu->offShelf(1) === 0.0, 'cancelling it twice does not put the goods back twice');
$check($again === [], 'and the second time there is nothing to carry back');

/*
 * Part-shipped, then cancelled. Four went out last week and two are still here: only
 * the two are ours to put back, and the four are a credit memo's business.
 */
$part = new LedgerStub();
$mix  = new App\Services\StockService($part);

$mix->syncOrderLoaded(71, $pallet(6), ['reference_num' => 'SO71']);
$mix->shipForInvoice(910, 71, $pallet(4), ['reference_num' => 'SO71']);
$check($part->offShelf(1) === 4.0, 'invoicing four of the six leaves four gone');

$mix->syncOrderLoaded(71, $pallet(2), ['reference_num' => 'SO71']);  // the rest, pulled again
$check($part->offShelf(1) === 6.0, 'pulling the other two takes them too');

$left = $mix->releaseOrderLoaded(71, ['reference_num' => 'SO71']);
$check($part->offShelf(1) === 4.0, 'cancelling the rest returns only the two still here');
$check(($left[1] ?? 0.0) === 2.0, 'the four already with the customer are not touched');

echo "\nPalletStockTest: all good.\n";
