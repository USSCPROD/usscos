<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\StockRepository;

/**
 * Taking stock out when goods ship.
 *
 * Receiving puts stock in; without this the count only ever climbs. Shipment is the
 * other half, and it runs off the same `applyMovement()` path so that a shipment and a
 * receipt are the same kind of event with opposite signs, recorded the same way.
 */
class StockService
{
    public function __construct(
        private StockRepository $stock = new StockRepository(),
    ) {
    }

    /**
     * Make the stock match what an invoice says went out.
     *
     * The invoice is the statement of what left the building, so stock follows it rather
     * than being moved separately and hoped to agree. Called on create, on edit, and by
     * shipping, it works out the difference between what has already moved for this
     * invoice and what the invoice now says — so calling it twice does nothing the second
     * time, and correcting a quantity moves only the correction.
     *
     * Without this, editing an invoice down from ten to eight would bill for eight and
     * leave ten deducted, which is the same disagreement in the other direction.
     *
     * @param list<array{product_id:int|string|null, qty:float}> $lines the invoice as it now stands
     */
    public function syncInvoice(int $invoiceId, array $lines, array $meta = []): void
    {
        $this->syncAgainst('invoice', $invoiceId, $lines, $meta);
    }

    /**
     * Make the stock match what is sitting on the pallet.
     *
     * Chip, 3 Dec 2026: "In freight, when he scans what is on the pallet, that should
     * update the inventory." He is right, and it is a change of when rather than of what:
     * the paint leaves the rack when it goes on the pallet, which can be hours or days
     * before anybody raises the invoice. Waiting for the invoice meant the shelf count
     * said the drums were still there while they were wrapped and waiting for a truck.
     *
     * Safe to call after every single scan, because it moves the difference rather than
     * the quantity — the same reasoning as syncInvoice, and the reason a scan corrected
     * downwards puts stock back instead of deducting it twice.
     *
     * @param list<array{product_id:int|string|null, qty:float}> $lines what is on the pallet now
     */
    public function syncOrderLoaded(int $salesOrderId, array $lines, array $meta = []): void
    {
        $this->syncAgainst('sales_order', $salesOrderId, $lines, $meta + ['type' => 'sale']);
    }

    /**
     * Take the stock out for an invoice, net of anything that already went out for the
     * order it came from.
     *
     * A freight order has already had its stock moved, at the pallet. The movements are
     * handed over to the invoice rather than repeated, so the invoice ends up owning them
     * exactly as if it had made them — and anything billed that was never loaded, or
     * loaded and then not billed, moves as the difference.
     */
    public function shipForInvoice(int $invoiceId, ?int $salesOrderId, array $lines, array $meta = []): void
    {
        if ($salesOrderId !== null && $salesOrderId > 0) {
            $this->stock->reassignMovements(
                'sales_order',
                $salesOrderId,
                'invoice',
                $invoiceId,
                $meta['reference_num'] ?? null
            );
        }

        $this->syncInvoice($invoiceId, $lines, $meta);
    }

    /**
     * Put back everything an order took off the shelf but never shipped.
     *
     * A cancelled collection is the case this exists for. On freight and CPU the goods
     * leave the rack at the scan, long before any invoice — so an order that is pulled
     * and then cancelled has real stock deducted against it and nothing left to correct
     * it with. The count would simply be wrong, quietly, until somebody counted.
     *
     * Nothing is "scanned back in": the system knows exactly what it took, because it
     * made the movements itself, and asking a man to scan his way back to a number the
     * system already has is a chance to get it wrong rather than a check.
     *
     * What it cannot know is whether the jugs have physically been carried back to the
     * rack. That is why this returns what it put back — so the screen can say what to go
     * and fetch.
     *
     * @return array<int, float> product id => quantity returned to stock
     */
    public function releaseOrderLoaded(int $salesOrderId, array $meta = []): array
    {
        $out = [];

        foreach ($this->stock->netMovedFor('sales_order', $salesOrderId) as $productId => $net) {
            if ($net < -0.0001) {
                $out[(int)$productId] = -$net;    // net is negative: it went out
            }
        }

        // Syncing against nothing: the same netting path as every other correction,
        // rather than a second way of moving stock that could drift from it.
        $this->syncOrderLoaded($salesOrderId, [], $meta);

        return $out;
    }

    /** The shared body of the two above. One rule, two things it can be referenced to. */
    private function syncAgainst(string $referenceType, int $referenceId, array $lines, array $meta = []): void
    {
        $meta += ['reference_type' => $referenceType, 'reference_id' => $referenceId];

        $wanted = [];
        foreach ($lines as $l) {
            $productId = (int)($l['product_id'] ?? 0);
            $qty       = (float)($l['qty'] ?? 0);

            if ($productId > 0 && $qty > 0) {
                $wanted[$productId] = ($wanted[$productId] ?? 0) + $qty;
            }
        }

        $alreadyNet = $this->stock->netMovedFor($referenceType, $referenceId);
        $stocked    = $this->stock->stockedFlags(
            array_merge(array_keys($wanted), array_keys($alreadyNet))
        );

        foreach (array_keys($wanted + $alreadyNet) as $productId) {
            // Freight, setup charges and discounts sit on invoices but have no physical
            // existence, so invoicing one moves nothing.
            if (($stocked[$productId] ?? false) === false) {
                continue;
            }

            // What the invoice says should have gone out, less what already has.
            $shouldBeOut = $wanted[$productId] ?? 0.0;
            $alreadyOut  = -($alreadyNet[$productId] ?? 0.0);
            $delta       = $shouldBeOut - $alreadyOut;

            if (abs($delta) < 0.0001) {
                continue;
            }

            if ($delta > 0) {
                $this->stock->consume($productId, $delta, $meta);
            } else {
                $this->stock->restore($productId, -$delta, $meta);
            }
        }
    }

    /**
     * Deduct what is shipping on a sales order.
     *
     * Quantities come from the caller rather than being re-derived here, because the
     * caller has already worked out what is going on the invoice and the two must not
     * be able to disagree — billing for ten and deducting eight is exactly the drift
     * this whole exercise exists to stop.
     *
     * @param  list<array{product_id:int|string|null, qty:float}> $lines
     * @return list<array{product_id:int, location_id:int, qty:float, was_short:bool}>
     */
    public function shipLines(array $lines, array $meta = []): array
    {
        $productIds = [];
        foreach ($lines as $l) {
            if (!empty($l['product_id'])) {
                $productIds[] = (int)$l['product_id'];
            }
        }

        $stocked = $this->stock->stockedFlags($productIds);
        $moves   = [];

        foreach ($lines as $l) {
            $productId = (int)($l['product_id'] ?? 0);
            $qty       = (float)($l['qty'] ?? 0);

            // A free-text line, a service, freight or a discount moves no stock.
            if ($productId <= 0 || $qty <= 0 || ($stocked[$productId] ?? false) === false) {
                continue;
            }

            foreach ($this->stock->consume($productId, $qty, $meta) as $a) {
                $moves[] = ['product_id' => $productId] + $a;
            }
        }

        return $moves;
    }
}
