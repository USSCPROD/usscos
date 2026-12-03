<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Repositories\SalesOrderRepository;
use App\Repositories\CustomerRepository;

class SalesOrderService
{
    private SalesOrderRepository $repo;
    private CustomerRepository   $customers;

    /**
     * The ledger is passed in so the order rules can be tested without a warehouse.
     *
     * Deleting and cancelling both have to put stock back, and what is worth asserting
     * about them is the ORDER rule — that a pulled order gives its goods up, and a
     * shipped one refuses to be deleted at all. The movement arithmetic has its own
     * tests against its own repository; standing a full stock schema up here to reach
     * these two rules would mean a test that breaks whenever a location column moves.
     */
    public function __construct(private StockService $stock = new StockService())
    {
        $this->repo      = new SalesOrderRepository();
        $this->customers = new CustomerRepository();
    }

    public function list(int $page, int $perPage, string $search, string $status, string $sort): array
    {
        $pagination = $this->repo->paginate($page, $perPage, $search, $status, $sort);
        $stats      = $this->repo->getSummaryStats();

        return [
            'pagination' => $pagination,
            'stats'      => $stats,
            'search'     => $search,
            'status'     => $status,
            'sort'       => $sort,
        ];
    }

    public function show(int $id): array
    {
        $so = $this->repo->findWithDetails($id);
        if (!$so) throw new \RuntimeException("Sales order not found");

        return [
            'so'                  => $so,
            'line_items'          => $this->repo->getLineItems($id),
            'ship_via_options'    => $this->repo->getShipViaOptions(),
            // The LTL carriers from Admin, for the freight field on the order.
            'freight_carriers'    => (new \App\Repositories\AdminRepository())->activeFreightCarriers(),
            'tax_rates'           => $this->repo->getTaxRates(),
            'customer_messages'   => $this->repo->getCustomerMessages(),
            'reps'                => $this->repo->getReps(),
            'payment_terms'       => $this->customers->getAllPaymentTerms(),
            'users'               => $this->repo->getActiveUsers(),
        ];
    }

    public function create(): array
    {
        $company = Database::selectOne('SELECT default_tax_rate_id, default_payment_term_id, default_ship_via_id FROM companies WHERE id = 1');
        return [
            'ship_via_options'  => $this->repo->getShipViaOptions(),
            'freight_carriers'  => (new \App\Repositories\AdminRepository())->activeFreightCarriers(),
            'tax_rates'         => $this->repo->getTaxRates(),
            'customer_messages' => $this->repo->getCustomerMessages(),
            'reps'              => $this->repo->getReps(),
            'next_so_number'    => $this->repo->nextSoNumber(),
            'payment_terms'     => $this->customers->getAllPaymentTerms(),
            'users'             => $this->repo->getActiveUsers(),
            'company_defaults'  => $company ?: [],
        ];
    }


    /**
     * Where the order came from, and what the marketplace already did about tax.
     *
     * The channel is not cosmetic. TaxService refuses to charge tax on a marketplace
     * order because Amazon has already collected and remitted it - so an Amazon order
     * saved as 'direct' is charged Georgia tax a second time, overcharging a customer
     * and booking a liability that was never ours. It also drives which records the
     * QuickBooks bridge is allowed to take.
     *
     * Unknown values fall back to 'direct' rather than being written through, because
     * channel is an enum and MySQL would otherwise coerce a bad value to an empty
     * string under some modes.
     */
    private function channelFields(array $post): array
    {
        $allowed = ['direct', 'amazon', 'website', 'pickup', 'edi', 'other'];
        $channel = strtolower(trim((string)($post['channel'] ?? 'direct')));

        if (!in_array($channel, $allowed, true)) {
            $channel = 'direct';
        }

        // Only a marketplace order can carry marketplace tax or a marketplace fee.
        // Keeping either on a direct order would quietly misstate what USSC owes and
        // what it earned.
        $isMarketplace = $channel === 'amazon';
        $collected = $isMarketplace ? round((float)($post['marketplace_tax_collected'] ?? 0), 2) : 0.0;
        $fee       = $isMarketplace ? round((float)($post['marketplace_fee'] ?? 0), 2) : 0.0;

        return [
            ':channel'                   => $channel,
            ':channel_reference'         => trim((string)($post['channel_reference'] ?? '')) ?: null,
            ':marketplace_tax_collected' => $collected,
            ':marketplace_fee'           => $fee,
            // Typed by a person here. The settlement importer will overwrite with the
            // authoritative figure and stamp 'settlement', which is how you tell an
            // estimate from a fact later.
            ':marketplace_fee_source'    => $fee > 0 ? 'manual' : 'none',
        ];
    }

    /** The so_number for an id, for messages that name the order people will look for. */
    public function soNumber(int $id): string
    {
        return $this->repo->soNumber($id);
    }


    /**
     * What the customer said to do about a short item, ready for the repository.
     *
     * The timestamp and the name are stamped only when the ANSWER CHANGES. Re-saving an
     * order for an unrelated edit must not re-date a promise somebody made last Tuesday,
     * because shipping reads that date to decide how stale the answer is.
     *
     * An empty choice clears the lot. That is deliberate: if the shortage is gone, or
     * somebody deleted the short line, a stale "hold the whole order" would silently stop
     * a shippable order and nobody would be looking at the panel any more.
     *
     * @return array<string,mixed>
     */
    private function shortageFields(array $post, ?int $userId, ?string $existing = null): array
    {
        $choice = (string)($post['shortage_decision'] ?? '');
        $choice = in_array($choice, ['split', 'hold'], true) ? $choice : null;

        if ($choice === null) {
            return [
                ':shortage_decision'   => null,
                ':shortage_decided_by' => null,
                ':shortage_decided_at' => null,
                ':shortage_note'       => null,
            ];
        }

        $changed = $choice !== $existing;

        return [
            ':shortage_decision'   => $choice,
            ':shortage_decided_by' => $changed ? $userId : null,
            ':shortage_decided_at' => $changed ? date('Y-m-d H:i:s') : null,
            ':shortage_note'       => trim((string)($post['shortage_note'] ?? '')) ?: null,
        ];
    }

    public function store(int $userId, array $post): int
    {
        $lines    = $this->parseLines($post);
        $totals   = $this->calcTotals($lines, (float)($post['tax_rate_pct'] ?? 0));

        $soId = $this->repo->create([
            ':so_number'          => $this->repo->nextSoNumber(),
            ':customer_id'        => (int)$post['customer_id'],
            ':created_by'         => $userId,
            ':rep_id'             => ($post['rep_id'] ?? '') !== '' ? (int)$post['rep_id'] : null,
            // Draft unless the person said to send it. Two plain actions beat a
            // seven-value status list: a draft is work in progress, submitted means
            // the warehouse may be told about it, and nothing else on that list is a
            // thing somebody entering an order decides.
            ':status'             => ($post['so_action'] ?? '') === 'submit' ? 'confirmed' : 'draft',
            ':order_date'         => $post['order_date'],
            ':requested_ship_date'=> ($post['requested_ship_date'] ?? '') ?: null,
            ':po_number'          => ($post['po_number'] ?? '') ?: null,
            // What was asked for. The repository has the last word, because an Amazon
            // order is always urgent and it is the only layer that knows the channel
            // on an existing order.
            ':priority'           => (string)($post['priority'] ?? 'normal'),
            ':ship_via_id'        => ($post['ship_via_id'] ?? '') !== '' ? (int)$post['ship_via_id'] : null,
            // Who is taking the pallet, when somebody has already rung round for a
            // price. Ship Via stops at 'Freight'; this is the carrier's name.
            ':freight_carrier_id' => ($post['freight_carrier_id'] ?? '') !== '' ? (int)$post['freight_carrier_id'] : null,
            ':tax_rate_id'        => ($post['tax_rate_id'] ?? '') !== '' ? (int)$post['tax_rate_id'] : null,
            ':customer_message_id'=> ($post['customer_message_id'] ?? '') !== '' ? (int)$post['customer_message_id'] : null,
            ':ship_name'          => ($post['ship_name'] ?? '') ?: null,
            ':ship_address_1'     => ($post['ship_address_1'] ?? '') ?: null,
            ':ship_address_2'     => ($post['ship_address_2'] ?? '') ?: null,
            ':ship_city'          => ($post['ship_city'] ?? '') ?: null,
            ':ship_state'         => ($post['ship_state'] ?? '') ?: null,
            ':ship_zip'           => ($post['ship_zip'] ?? '') ?: null,
            ':ship_phone'         => ($post['ship_phone'] ?? '') ?: null,
            ':subtotal'           => $totals['subtotal'],
            ':discount_amount'    => $totals['discount'],
            ':tax_amount'         => $totals['tax'],
            ':total_amount'       => $totals['total'],
            ':memo'               => ($post['memo'] ?? '') ?: null,
            ':internal_notes'     => ($post['internal_notes'] ?? '') ?: null,
            // What was agreed, not what has arrived. payment_method is the other one and
            // is written only when money is taken.
            //
            // One field since 3 Dec 2026: the Terms dropdown and the Payment type
            // dropdown are the same question and are now the same list, the one an
            // admin can edit at Admin > Payment Type.
            ':payment_term_id'    => \App\Services\PaymentType::require_($post['payment_term_id'] ?? null),
            ...$this->shortageFields($post, $userId),
            ...$this->channelFields($post),
        ]);

        $this->repo->replaceLineItems($soId, $lines);

        return $soId;
    }

    public function edit(int $id): array
    {
        $so = $this->repo->findWithDetails($id);
        if (!$so) throw new \RuntimeException("Sales order not found");

        return [
            'so'                  => $so,
            'line_items'          => $this->repo->getLineItems($id),
            'ship_via_options'    => $this->repo->getShipViaOptions(),
            // The LTL carriers from Admin, for the freight field on the order.
            'freight_carriers'    => (new \App\Repositories\AdminRepository())->activeFreightCarriers(),
            'tax_rates'           => $this->repo->getTaxRates(),
            'customer_messages'   => $this->repo->getCustomerMessages(),
            'reps'                => $this->repo->getReps(),
            'payment_terms'       => $this->customers->getAllPaymentTerms(),
            'users'               => $this->repo->getActiveUsers(),
        ];
    }

    /**
     * @return list<array{product_id:int|null, name:string, qty:float}> goods a cancel
     *         just handed back to stock, for the screen to say out loud. Empty on an
     *         ordinary edit.
     */
    public function update(int $id, array $post): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            if (\App\Repositories\FulfillmentRepository::installed()) {
                (new \App\Repositories\FulfillmentRepository())->order($id,true);
            }
            $returned = $this->updateWithin($id, $post);
            $pdo->commit();

            return $returned;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    private function updateWithin(int $id, array $post): array
    {
        if (\App\Repositories\FulfillmentRepository::orderIsManaged($id)) {
            throw new \RuntimeException('This order has fulfillment allocations. Do not replace or delete its lines; reconcile its fulfillments first.');
        }
        $so = $this->repo->findWithDetails($id);
        if (!$so) throw new \RuntimeException("Sales order not found");

        $lines  = $this->parseLines($post);
        $totals = $this->calcTotals($lines, (float)($post['tax_rate_pct'] ?? 0));

        /*
         * Cancelling an order that has already been pulled.
         *
         * On freight and CPU the goods leave the rack when they are scanned, not when
         * they are invoiced — so a collection pulled on Monday and cancelled on Friday
         * has real stock deducted against it. Flipping the status alone would leave the
         * count short by whatever is standing outside Hannah's office, with nothing on
         * any screen saying so.
         *
         * Done before the lines are replaced, because the pulled quantities are what
         * says how much to put back.
         */
        $newStatus = match ($post['so_action'] ?? '') {
            'submit' => 'confirmed',
            'draft'  => 'draft',
            default  => (string)($post['status'] ?? $so['status']),
        };

        $returned = [];

        if ($newStatus === 'cancelled' && ($so['status'] ?? '') !== 'cancelled') {
            $returned = $this->repo->clearPull($id);

            // The ledger, not the line quantities, is what the shelf count reads.
            $this->stock->releaseOrderLoaded($id, [
                'reference_num' => 'SO' . ($so['so_number'] ?? $id),
                'notes'         => 'Order cancelled — returned to stock',
                'user_id'       => \App\Core\Auth::id(),
            ]);
        }

        $this->repo->update($id, [
            // The buttons win when they were used; the status list is still there for
            // the corrections it is actually for — cancelling, or putting a shipped
            // order back.
            // Worked out once, above, because the cancel handling has to act on the
            // same answer this is written from. Two readings of one dropdown is how a
            // status gets saved that nothing else believed in.
            ':status'             => $newStatus,
            ':created_by'         => ($post['processed_by_id'] ?? '') !== '' ? (int)$post['processed_by_id'] : ($so['created_by'] ?? null),
            ':order_date'         => $post['order_date'],
            ':requested_ship_date'=> ($post['requested_ship_date'] ?? '') ?: null,
            ':po_number'          => ($post['po_number'] ?? '') ?: null,
            ':rep_id'             => ($post['rep_id'] ?? '') !== '' ? (int)$post['rep_id'] : null,
            // What was asked for. The repository has the last word, because an Amazon
            // order is always urgent and it is the only layer that knows the channel
            // on an existing order.
            ':priority'           => (string)($post['priority'] ?? 'normal'),
            ':ship_via_id'        => ($post['ship_via_id'] ?? '') !== '' ? (int)$post['ship_via_id'] : null,
            // Who is taking the pallet, when somebody has already rung round for a
            // price. Ship Via stops at 'Freight'; this is the carrier's name.
            ':freight_carrier_id' => ($post['freight_carrier_id'] ?? '') !== '' ? (int)$post['freight_carrier_id'] : null,
            ':tax_rate_id'        => ($post['tax_rate_id'] ?? '') !== '' ? (int)$post['tax_rate_id'] : null,
            ':customer_message_id'=> ($post['customer_message_id'] ?? '') !== '' ? (int)$post['customer_message_id'] : null,
            ':ship_name'          => ($post['ship_name'] ?? '') ?: null,
            ':ship_address_1'     => ($post['ship_address_1'] ?? '') ?: null,
            ':ship_address_2'     => ($post['ship_address_2'] ?? '') ?: null,
            ':ship_city'          => ($post['ship_city'] ?? '') ?: null,
            ':ship_state'         => ($post['ship_state'] ?? '') ?: null,
            ':ship_zip'           => ($post['ship_zip'] ?? '') ?: null,
            ':ship_phone'         => ($post['ship_phone'] ?? '') ?: null,
            ':subtotal'           => $totals['subtotal'],
            ':discount_amount'    => $totals['discount'],
            ':tax_amount'         => $totals['tax'],
            ':total_amount'       => $totals['total'],
            ':memo'               => ($post['memo'] ?? '') ?: null,
            ':internal_notes'     => ($post['internal_notes'] ?? '') ?: null,
            ':payment_term_id'    => \App\Services\PaymentType::require_($post['payment_term_id'] ?? null),
            // The existing answer is passed in so an unrelated edit does not re-date a
            // promise that has not changed.
            ...$this->shortageFields(
                $post,
                \App\Core\Auth::id(),
                $so['shortage_decision'] ?? null
            ),
            ...$this->channelFields($post),
        ]);

        $this->repo->replaceLineItems($id, $lines);

        return $returned;
    }

    /**
     * @return list<array{product_id:int|null, name:string, qty:float}> goods the delete
     *         put back on the shelf, for the screen to say out loud
     */
    public function delete(int $id): array
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();
        try {
            if (\App\Repositories\FulfillmentRepository::installed()) {
                (new \App\Repositories\FulfillmentRepository())->order($id,true);
            }
            $returned = $this->deleteWithin($id);
            $pdo->commit();

            return $returned;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) { $pdo->rollBack(); }
            throw $e;
        }
    }

    /**
     * @return list<array{product_id:int|null, name:string, qty:float}> goods the delete
     *         handed back to stock
     */
    private function deleteWithin(int $id): array
    {
        if (\App\Repositories\FulfillmentRepository::orderIsManaged($id)) {
            throw new \RuntimeException('This order has fulfillment allocations. Do not replace or delete its lines; reconcile its fulfillments first.');
        }
        $so = $this->repo->findWithDetails($id);
        if (!$so) throw new \RuntimeException("Sales order not found");

        /*
         * An order that has sent goods is not deletable.
         *
         * The customer has them and an invoice bills them. Deleting the order sets the
         * invoice's sales_order_id to NULL and takes the line items with it, leaving
         * revenue booked, stock deducted and nothing at all recording why. That is a
         * credit memo, which USSCOS has. The same rule replaceLineItems already applies
         * to a single shipped line, said here for the whole order.
         */
        $shipped = (float)(\App\Core\Database::selectOne(
            "SELECT COALESCE(SUM(qty_shipped), 0) AS n FROM sales_order_line_items WHERE sales_order_id = ?",
            [$id]
        )['n'] ?? 0);

        if ($shipped > 0.0001) {
            throw new \RuntimeException(
                'This order has already sent goods, so it cannot be deleted — the customer '
                . 'has them and an invoice bills them. Cancel it, or raise a credit memo.'
            );
        }

        /*
         * Pulled but not sent: put it back before the order disappears.
         *
         * On freight and CPU the goods leave the rack at the scan, so an order can be
         * holding real stock with no invoice anywhere. Deleting it would strand those
         * movements against an order id that no longer exists — unreadable, uncorrectable
         * and short on the shelf for ever.
         */
        $returned = $this->repo->clearPull($id);

        $this->stock->releaseOrderLoaded($id, [
            'reference_num' => 'SO' . ($so['so_number'] ?? $id),
            'notes'         => 'Order deleted — returned to stock',
            'user_id'       => \App\Core\Auth::id(),
        ]);

        $this->repo->delete($id);

        return $returned;
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /**
     * The shipping charge, as a line of its own.
     *
     * A line rather than a column on the order: it has to appear on the invoice the
     * customer reads, and every total in the application already works by summing
     * lines. A separate column would mean finding and fixing each of those sums, and
     * missing one.
     *
     * It is deliberately NOT a product. The pick and pack screens drop charge lines by
     * their wording, so nobody is sent to find a box of handling.
     */
    private function shippingLine(array $post): ?array
    {
        $raw = $post['shipping_amount'] ?? '';

        if ($raw === '' || $raw === null) {
            return null;
        }

        $amount = round((float)str_replace([',', '$'], '', (string)$raw), 2);

        if ($amount <= 0) {
            return null;
        }

        return [
            'product_id'      => null,
            'quickbooks_item' => 'SH',
            'description'     => 'Shipping and Handling',
            'qty_ordered'     => 1.0,
            'uom_id'          => null,
            'unit_price'      => $amount,
            'discount_pct'    => 0.0,
            'taxable'         => 0,
            'line_total'      => $amount,
        ];
    }

    /**
     * Turn a typed SKU into the product it names.
     *
     * The line grid sets `line_product_id` when somebody picks from the autocomplete.
     * Type the code and tab away and it stays empty, and the line saves as free text:
     * it still prints and still bills, but it moves no stock, and on the pull list it
     * is something a person has to go and find rather than something the system knows
     * the weight, the pack size and the shelf of.
     *
     * So an exact SKU match fills it in. Exact only, and only when nothing was picked —
     * guessing at a near-match would be worse than leaving it free text, because a line
     * silently pointed at the wrong product ships the wrong paint.
     */
    private function resolveProductId(?string $productId, ?string $item): ?int
    {
        if (($productId ?? '') !== '') {
            return (int)$productId;
        }

        $sku = trim((string)$item);

        if ($sku === '') {
            return null;
        }

        $row = \App\Core\Database::selectOne(
            'SELECT id FROM products WHERE sku = ? AND is_active = 1 LIMIT 1',
            [$sku]
        );

        return $row === false ? null : (int)$row['id'];
    }

    private function parseLines(array $post): array
    {
        $items      = $post['line_item']     ?? [];
        $descs      = $post['line_desc']     ?? [];
        $qtys       = $post['line_qty']      ?? [];
        $prices     = $post['line_price']    ?? [];
        $discounts  = $post['line_discount'] ?? [];
        $taxables   = $post['line_taxable']  ?? [];
        $productIds = $post['line_product_id'] ?? [];

        $lines = [];
        foreach ($qtys as $i => $qty) {
            $qty   = (float)str_replace(',', '', $qty);
            $price = (float)str_replace(',', '', $prices[$i] ?? '0');
            $disc  = (float)($discounts[$i] ?? 0);

            // A line is real when it NAMES something. The blank rows the form draws
            // carry a default quantity of 1, so testing the quantity kept every one of
            // them: a three-line form saved one product and two empty lines, which then
            // appeared on the pick screen as items to find and on the packing slip as
            // rows with nothing in them.
            $named = ($productIds[$i] ?? '') !== ''
                  || trim((string)($items[$i] ?? '')) !== ''
                  || trim((string)($descs[$i] ?? '')) !== '';

            if (!$named && $price == 0) continue;

            $lineTotal = round($qty * $price * (1 - $disc / 100), 2);

            $lines[] = [
                'product_id'     => $this->resolveProductId($productIds[$i] ?? null, $items[$i] ?? null),
                'quickbooks_item'=> ($items[$i] ?? '') ?: null,
                'description'    => ($descs[$i] ?? '') ?: null,
                'qty_ordered'    => $qty,
                'uom_id'         => null,
                'unit_price'     => $price,
                'discount_pct'   => $disc,
                'taxable'        => isset($taxables[$i]) ? 1 : 0,
                'line_total'     => $lineTotal,
            ];
        }
        // Any shipping line the form previously wrote is replaced rather than added to,
        // so editing an order twice does not bill the freight twice.
        $lines = array_values(array_filter(
            $lines,
            fn (array $l) => !(
                ($l['product_id'] ?? null) === null
                && preg_match('~^\s*(shipping|handling|freight)~i', (string)($l['description'] ?? ''))
            )
        ));

        $shipping = $this->shippingLine($post);

        if ($shipping !== null) {
            $lines[] = $shipping;
        }

        return $lines;
    }

    private function calcTotals(array $lines, float $taxRatePct): array
    {
        $subtotal = 0.0;
        $discount = 0.0;
        $taxable  = 0.0;

        foreach ($lines as $line) {
            $gross     = (float)$line['qty_ordered'] * (float)$line['unit_price'];
            $discAmt   = $gross * ((float)$line['discount_pct'] / 100);
            $net       = $gross - $discAmt;
            $subtotal += $gross;
            $discount += $discAmt;
            if ($line['taxable']) $taxable += $net;
        }

        $tax   = round($taxable * ($taxRatePct / 100), 2);
        $total = round($subtotal - $discount + $tax, 2);

        return [
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'tax'      => $tax,
            'total'    => $total,
        ];
    }
}
