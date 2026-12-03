<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Service;
use App\Repositories\InvoiceRepository;
use App\Repositories\CustomerRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\SalesOrderRepository;

class InvoiceService extends Service
{
    private InvoiceRepository $invoices;
    private CustomerRepository $customers;
    private SalesOrderRepository $soRepo;
    private PaymentRepository $paymentRepo;
    private StockService $stock;
    private TaxService $tax;

    public function __construct()
    {
        $this->invoices     = new InvoiceRepository();
        $this->customers    = new CustomerRepository();
        $this->soRepo       = new SalesOrderRepository();
        $this->paymentRepo  = new PaymentRepository();
        $this->stock        = new StockService();
        $this->tax          = new TaxService();
    }

    /**
     * The payment type this invoice inherits, and how many days that allows.
     *
     * The order's own answer wins over the customer's default. Before 3 Dec 2026 the
     * order had nowhere to keep one — the Terms dropdown on a sales order posted a value
     * the repository never wrote — so every invoice fell back to whatever the customer
     * record said, and an order deliberately taken on different terms was billed on the
     * customer's. Now the field is asked for and required at order entry, so it is the
     * one the person taking the order actually agreed.
     *
     * @param  array|null $fallback the customer's term, used when the order has none
     * @return array{id:?int,days_due:int}
     */
    private function termForOrder(array $so, ?array $fallback): array
    {
        $onOrder = \App\Services\PaymentType::find(
            isset($so['payment_term_id']) ? (int)$so['payment_term_id'] : null
        );

        $row = $onOrder ?? $fallback;

        return [
            'id'       => !empty($row['id']) ? (int)$row['id'] : null,
            'days_due' => (int)($row['days_due'] ?? 0),
        ];
    }

    /** Called inside the fulfillment transaction. Billing never moves physical stock. */
    public function createFulfillmentInvoice(array $so, array $term, array $lines, int $userId): int
    {
        if (!Database::connection()->inTransaction()) {
            throw new \LogicException('Fulfillment billing requires a transaction.');
        }
        $date = date('Y-m-d');
        $term = $this->termForOrder($so, $term);
        $invoiceId = $this->invoices->insert([
            ':customer_id'=>(int)$so['customer_id'], ':sales_order_id'=>(int)$so['id'],
            ':invoice_number'=>$this->invoices->nextInvoiceNumber(), ':po_number'=>$so['po_number'] ?: null,
            ':invoice_date'=>$date, ':due_date'=>date('Y-m-d',strtotime($date.' +'.(int)$term['days_due'].' days')),
            ':payment_term_id'=>$term['id'], ':ship_date'=>$so['fulfillment_ship_date'], ':tracking_number'=>null,
            ':ship_via'=>$so['fulfillment_methods'], ':ship_address_1'=>$so['ship_address_1'] ?: null,
            ':ship_address_2'=>$so['ship_address_2'] ?: null, ':ship_city'=>$so['ship_city'] ?: null,
            ':ship_state'=>$so['ship_state'] ?: null, ':ship_zip'=>$so['ship_zip'] ?: null,
            ':subtotal'=>0, ':discount_amount'=>0, ':tax_amount'=>0, ':total_amount'=>0, ':balance_due'=>0,
            ':memo'=>$so['memo'] ?: null, ':internal_notes'=>$so['internal_notes'] ?: null,
            ':created_by'=>$userId, ':rep_id'=>$so['rep_id'] ?: null,
        ]);
        $this->invoices->replaceLineItems($invoiceId,$lines);
        $this->applyTax($invoiceId,$lines,[
            'customer_id'=>(int)$so['customer_id'],'ship_state'=>$so['ship_state'],
            'ship_zip'=>$so['ship_zip'],'invoice_date'=>$date,
            'marketplace_tax_collected'=>(float)($so['marketplace_tax_collected'] ?? 0),
        ],$so['channel'] ?? null);
        $this->invoices->markAwaitingReview($invoiceId);
        return $invoiceId;
    }

    public function create(?int $fromSoId = null): array
    {
        $result = [
            'ship_via_options'    => $this->invoices->getShipViaOptions(),
            'tax_rates'           => $this->invoices->getTaxRates(),
            'customer_messages'   => $this->invoices->getCustomerMessages(),
            'reps'                => $this->invoices->getReps(),
            'next_invoice_number' => $this->invoices->nextInvoiceNumber(),
            'payment_terms'       => $this->customers->getAllPaymentTerms(),
            'users'               => $this->invoices->getActiveUsers(),
            'prefill_so'          => null,
            'prefill_lines'       => [],
        ];

        $company = Database::selectOne('SELECT default_tax_rate_id, default_payment_term_id, default_ship_via_id FROM companies WHERE id = 1');
        $result['company_defaults'] = $company ?: [];

        if ($fromSoId) {
            $so = $this->soRepo->findWithDetails($fromSoId);
            if ($so) {
                $result['prefill_so']    = $so;
                $result['prefill_lines'] = $this->soRepo->getLineItems($fromSoId);
            }
        }

        return $result;
    }

    public function store(int $userId, array $post): int
    {
        // Invoice, lines and the stock they move are one event — see the note on
        // shipAndInvoice().
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $invoiceId = $this->storeWithin($userId, $post);
            $pdo->commit();

            return $invoiceId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** The body of store(), which always runs inside its transaction. */
    private function storeWithin(int $userId, array $post): int
    {
        $lines  = $this->parseLines($post);
        $totals = $this->calcTotals($lines, (float)($post['tax_rate_pct'] ?? 0));
        $soId   = ($post['sales_order_id'] ?? '') !== '' ? (int)$post['sales_order_id'] : null;

        if ($soId && \App\Repositories\FulfillmentRepository::installed()) {
            (new \App\Repositories\FulfillmentRepository())->order($soId,true);
        }
        if ($soId && \App\Repositories\FulfillmentRepository::orderIsManaged($soId)) {
            throw new \RuntimeException('Create this invoice from Shipping & Fulfillment to avoid duplicate billing.');
        }

        $invoiceId = $this->invoices->insert([
            ':customer_id'      => (int)$post['customer_id'],
            ':sales_order_id'   => $soId,
            ':invoice_number'   => $this->invoices->nextInvoiceNumber(),
            ':po_number'        => ($post['po_number'] ?? '') ?: null,
            ':invoice_date'     => $post['invoice_date'],
            ':due_date'         => $post['due_date'],
            ':payment_term_id'  => ($post['payment_term_id'] ?? '') !== '' ? (int)$post['payment_term_id'] : null,
            ':ship_date'        => ($post['ship_date'] ?? '') ?: null,
            ':tracking_number'  => ($post['tracking_number'] ?? '') ?: null,
            ':ship_via'         => ($post['ship_via'] ?? '') ?: null,
            ':ship_address_1'   => ($post['ship_address_1'] ?? '') ?: null,
            ':ship_address_2'   => ($post['ship_address_2'] ?? '') ?: null,
            ':ship_city'        => ($post['ship_city'] ?? '') ?: null,
            ':ship_state'       => ($post['ship_state'] ?? '') ?: null,
            ':ship_zip'         => ($post['ship_zip'] ?? '') ?: null,
            ':subtotal'         => $totals['subtotal'],
            ':discount_amount'  => $totals['discount'],
            ':tax_amount'       => $totals['tax'],
            ':total_amount'     => $totals['total'],
            ':balance_due'      => $totals['total'],
            ':memo'             => ($post['memo'] ?? '') ?: null,
            ':internal_notes'   => ($post['internal_notes'] ?? '') ?: null,
            ':created_by'       => $userId,
            ':rep_id'           => ($post['rep_id'] ?? '') !== '' ? (int)$post['rep_id'] : null,
        ]);

        $this->invoices->replaceLineItems($invoiceId, $lines);

        // Tax comes from the delivery address, not from whatever was typed on the form.
        $this->applyTax($invoiceId, $lines, [
            'customer_id'  => (int)$post['customer_id'],
            'ship_state'   => $post['ship_state'] ?? null,
            'ship_zip'     => $post['ship_zip']   ?? null,
            'invoice_date' => $post['invoice_date'] ?? null,
            'marketplace_tax_collected' => (float)($post['marketplace_tax_collected'] ?? 0),
        ], $post['channel'] ?? null);

        // An invoice written directly — a counter sale, a correction — is still goods
        // leaving the building, so it moves stock exactly as a shipment does.
        //
        // Through shipForInvoice rather than syncInvoice because this form can be raised
        // against a sales order, and that order may be a pallet whose stock already went
        // out at the scan. Where there is no order, or nothing moved against it, the two
        // do exactly the same thing.
        $this->stock->shipForInvoice($invoiceId, $soId, $lines, [
            'type'          => 'sale',
            'reference_num' => $post['invoice_number'] ?? null,
            'user_id'       => $userId,
            'date'          => $post['invoice_date'] ?? null,
        ]);

        if ($soId) {
            // Check if pre-paid before flipping status
            $so = $this->soRepo->findWithDetails($soId);
            $isPrepaid = ($so['status'] ?? '') === 'paid' && !empty($so['payment_amount']);

            $this->soRepo->setStatus($soId, 'invoiced');

            // Auto-apply the existing payment to this invoice
            if ($isPrepaid) {
                $payment = $this->paymentRepo->findBySalesOrder($soId);
                if ($payment) {
                    $this->paymentRepo->insertApplication(
                        (int)$payment['id'],
                        $invoiceId,
                        (float)$so['payment_amount']
                    );
                    $this->paymentRepo->recalcInvoice($invoiceId);
                }
            }
        }

        return $invoiceId;
    }

    /**
     * Ship a sales order: create the invoice directly from the SO
     * (line items, totals, addresses), record tracking + ship date,
     * apply any prepayment, and close the SO.
     */
    public function shipAndInvoice(int $soId, int $userId, array $post): int
    {
        // One transaction for the whole shipment. Creating the invoice, taking the stock
        // out and recording what has gone are three writes that only make sense together:
        // a failure between them would bill a customer for paint the system still thinks
        // is on the shelf, or take stock out for an invoice that does not exist.
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $invoiceId = $this->shipAndInvoiceWithin($soId, $userId, $post);
            $pdo->commit();

            return $invoiceId;
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** The body of shipAndInvoice(), which always runs inside its transaction. */
    private function shipAndInvoiceWithin(int $soId, int $userId, array $post): int
    {
        if (\App\Repositories\FulfillmentRepository::installed()) {
            (new \App\Repositories\FulfillmentRepository())->order($soId,true);
        }
        if (\App\Repositories\FulfillmentRepository::orderIsManaged($soId)) {
            throw new \RuntimeException('Use this order\'s Shipping & Fulfillment page.');
        }
        $so = $this->soRepo->findWithDetails($soId);
        if (!$so) throw new \RuntimeException('Sales order not found.');
        if (in_array($so['status'], ['invoiced', 'cancelled'])) {
            throw new \RuntimeException('This sales order is already closed.');
        }

        $shipDate    = ($post['ship_date'] ?? '') ?: date('Y-m-d');
        $invoiceDate = $shipDate;

        // Due date from the customer's payment terms (0 days = due on receipt)
        $term = Database::selectOne(
            'SELECT pt.id, pt.days_due FROM customers c
             LEFT JOIN payment_terms pt ON pt.id = c.payment_term_id
             WHERE c.id = ?',
            [(int)$so['customer_id']]
        );
        $term    = $this->termForOrder($so, $term ?: null);
        $daysDue = $term['days_due'];
        $dueDate = date('Y-m-d', strtotime($invoiceDate . ' +' . $daysDue . ' days'));

        $invoiceId = $this->invoices->insert([
            ':customer_id'      => (int)$so['customer_id'],
            ':sales_order_id'   => $soId,
            ':invoice_number'   => $this->invoices->nextInvoiceNumber(),
            ':po_number'        => $so['po_number'] ?: null,
            ':invoice_date'     => $invoiceDate,
            ':due_date'         => $dueDate,
            ':payment_term_id'  => $term['id'],
            ':ship_date'        => $shipDate,
            ':tracking_number'  => ($post['tracking_number'] ?? '') ?: null,
            ':ship_via'         => ($post['ship_via'] ?? '') ?: ($so['ship_via_name'] ?? null),
            ':ship_address_1'   => $so['ship_address_1'] ?: null,
            ':ship_address_2'   => $so['ship_address_2'] ?: null,
            ':ship_city'        => $so['ship_city'] ?: null,
            ':ship_state'       => $so['ship_state'] ?: null,
            ':ship_zip'         => $so['ship_zip'] ?: null,
            ':subtotal'         => $so['subtotal'],
            ':discount_amount'  => $so['discount_amount'],
            ':tax_amount'       => $so['tax_amount'],
            ':total_amount'     => $so['total_amount'],
            ':balance_due'      => $so['total_amount'],
            ':memo'             => $so['memo'] ?: null,
            ':internal_notes'   => $so['internal_notes'] ?: null,
            ':created_by'       => $userId,
            ':rep_id'           => !empty($so['rep_id']) ? (int)$so['rep_id'] : null,
        ]);

        // Copy SO line items onto the invoice.
        //
        // Invoice what was PICKED, not what was ordered — otherwise a picker who finds
        // only 4 of 10 cases still bills the customer for 10, and the scan-to-verify step
        // catches the error while the invoice repeats it.
        //
        // Orders that never went through picking keep the old behavior and invoice the
        // ordered quantity, so nothing that bypasses the shipping station changes.
        $soLines  = $this->soRepo->getLineItems($soId);
        $wasPicked = in_array($so['pick_status'] ?? 'not_started', ['in_progress', 'ready', 'short'], true);

        $lines     = [];
        $shortfall = false;
        $shipped   = [];

        foreach ($soLines as $li) {
            $ordered     = (float)($li['qty_ordered'] ?? $li['qty'] ?? 1);
            $picked      = (float)($li['qty_picked'] ?? 0);
            $alreadyGone = (float)($li['qty_shipped'] ?? 0);

            /*
             * A charge is never picked, so it must not be billed from the pick.
             *
             * Shipping and handling sits on the order as a line nobody can pick — that
             * is the whole point, so the bench is not sent to find a box of handling.
             * But the quantity to invoice was taken from what was picked, which for a
             * charge is always zero, so the `continue` below dropped it and the
             * customer was never billed for it.
             *
             * SO #37 went out at $2,149.80 and invoiced at $1,730.00: $419.80 of
             * shipping, charged on the order, quietly absent from the invoice. Found
             * 13 Nov 2026 the first time an order carrying quoted freight was walked
             * through to an invoice.
             *
             * So a charge bills against what was ordered, less whatever has already
             * been billed — which also means it goes on the first invoice of a split
             * shipment and not on the second.
             */
            $isCharge = \App\Repositories\SalesOrderRepository::isChargeLine($li);

            // Only what has not gone yet. Shipping the remainder of a partially shipped
            // order used to re-invoice the whole picked quantity, because qty_shipped was
            // never written — so the customer was billed twice for the first shipment,
            // and stock would now be deducted twice as well.
            $qty = ($wasPicked && !$isCharge)
                ? max(0.0, $picked - $alreadyGone)
                : max(0.0, $ordered - $alreadyGone);

            // A charge is not goods and cannot be short. Shipping and handling is a
            // line on the order that nobody picks, so counting it here left every
            // order carrying freight marked partially shipped for ever — sitting in
            // the shipping queue after it had already gone out with a label on it.
            if ($alreadyGone + $qty < $ordered && !$isCharge) {
                $shortfall = true;
            }

            // Nothing going out on this line means it does not belong on the invoice at
            // all — whether it was never picked, or already shipped in full on an earlier
            // partial shipment. The line stays open on the sales order.
            if ($qty <= 0) {
                continue;
            }

            $shipped[] = ['line_id' => (int)$li['id'], 'product_id' => $li['product_id'], 'qty' => $qty];

            $unitPrice = (float)$li['unit_price'];
            $discount  = (float)($li['discount_pct'] ?? 0);

            $lines[] = [
                'product_id'      => $li['product_id'],
                'quickbooks_item' => $li['quickbooks_item'] ?? null,
                'description'     => $li['description'],
                'qty'             => $qty,
                'uom_id'          => $li['uom_id'],
                'unit_price'      => $unitPrice,
                'discount_pct'    => $discount,
                'is_taxable'      => $li['taxable'] ?? $li['is_taxable'] ?? 0,
                // Recalculated from the shipped quantity — the stored line_total is for
                // the ordered quantity and would be wrong on a short ship.
                'line_total'      => round($qty * $unitPrice * (1 - $discount / 100), 2),
            ];
        }

        $this->invoices->replaceLineItems($invoiceId, $lines);

        // Take the stock out, and record what has now gone.
        //
        // Deducting the same quantities that were just invoiced is the point: the invoice
        // and the stock movement cannot disagree, because they are the same numbers. A
        // product recorded at no location, or at less than went out, is still deducted and
        // goes negative — the paint left the building either way, and a visible negative
        // is the signal that something needs counting.
        /*
         * Net of the pallet. A freight order has already had its stock moved, drum by
         * drum, as it was scanned on — so the invoice takes those movements over rather
         * than making its own. Deducting again would halve the shelf count.
         *
         * Parcel orders have moved nothing yet and are unaffected: there is nothing to
         * inherit, so this deducts the lot exactly as it always did.
         */
        $this->stock->shipForInvoice($invoiceId, $soId, $shipped, [
            'type'           => 'sale',
            'reference_num'  => $so['so_number'] ?? null,
            'user_id'        => $userId,
            'date'           => $shipDate,
        ]);

        foreach ($shipped as $s) {
            $this->soRepo->addShippedQty($s['line_id'], $s['qty']);
        }

        // Totals and tax both follow the lines actually invoiced, and the tax follows the
        // delivery address rather than the rate the order happened to be priced at. On a
        // short pick or the remainder of a part shipment the stored order totals are for
        // everything ordered and would overstate what is being billed.
        $this->applyTax($invoiceId, $lines, [
            'customer_id'  => (int)$so['customer_id'],
            'ship_state'   => $so['ship_state'] ?? null,
            'ship_zip'     => $so['ship_zip']   ?? null,
            'invoice_date' => $invoiceDate,
            'marketplace_tax_collected' => (float)($so['marketplace_tax_collected'] ?? 0),
        ], $so['channel'] ?? null);

        // Apply prepayment if the SO was already paid
        $isPrepaid = ($so['status'] ?? '') === 'paid' && !empty($so['payment_amount']);
        if ($isPrepaid) {
            $payment = $this->paymentRepo->findBySalesOrder($soId);
            if ($payment) {
                $this->paymentRepo->insertApplication(
                    (int)$payment['id'],
                    $invoiceId,
                    (float)$so['payment_amount']
                );
                $this->paymentRepo->recalcInvoice($invoiceId);
            }
        }

        // A shipped invoice waits for the bookkeeper before the customer hears anything.
        // Handling and freight are added after the box is on the truck, and emailing a
        // figure the customer is then billed differently for costs an afternoon on the
        // phone. Approving it in the review queue is what sends the tracking.
        //
        // Set here rather than in the controller so that anything which ships an order
        // queues it — a rule that lives in one caller is a rule with a hole in it.
        $this->invoices->markAwaitingReview($invoiceId);

        // Close the sales order — but only if everything went out. A short ship leaves it
        // `partially_shipped` so the remainder can be shipped later, rather than
        // disappearing from the open list with product still owed.
        $this->soRepo->setStatus($soId, $shortfall ? 'partially_shipped' : 'invoiced');

        return $invoiceId;
    }

    /**
     * Work out the tax on an invoice from its delivery address, and freeze it.
     *
     * Called wherever an invoice's lines change, because the tax follows the lines. The
     * rate, the base and the reason are all stored: the Georgia return is filed by
     * jurisdiction, and "how did we arrive at this figure" has to be answerable a year
     * later without recalculating against rates that have since moved.
     *
     * @param  list<array<string,mixed>> $lines
     * @return array{subtotal:float, discount:float, tax:float, total:float}
     */
    private function applyTax(int $invoiceId, array $lines, array $invoice, ?string $channel = null): array
    {
        $customer = Database::selectOne(
            'SELECT tax_exempt, resale_number FROM customers WHERE id = ?',
            [(int)$invoice['customer_id']]
        ) ?: [];

        $decision = $this->tax->resolve(
            ['state' => $invoice['ship_state'] ?? null, 'zip' => $invoice['ship_zip'] ?? null],
            $customer,
            $channel,
            $invoice['invoice_date'] ?? null
        );

        $base = $this->tax->taxableBase($lines);
        $tax  = $decision['source'] === 'usscos' ? $this->tax->taxOn($base, $decision['rate']) : 0.0;

        $subtotal = 0.0;
        $discount = 0.0;
        foreach ($lines as $l) {
            $gross     = (float)$l['qty'] * (float)$l['unit_price'];
            $subtotal += $gross;
            $discount += $gross * ((float)($l['discount_pct'] ?? 0) / 100);
        }

        $totals = [
            'subtotal' => round($subtotal, 2),
            'discount' => round($discount, 2),
            'tax'      => $tax,
            'total'    => round($subtotal - $discount + $tax, 2),
        ];

        $this->invoices->updateTotals($invoiceId, $totals);
        $this->invoices->setTaxDetail($invoiceId, [
            'tax_rate_id'     => $decision['tax_rate_id'],
            'rate'            => $decision['rate'],
            'base'            => $decision['source'] === 'usscos' ? $base : 0,
            'source'          => $decision['source'],
            'reason'          => $decision['reason'],
            // Amazon's money passing through, recorded so the deposit reconciles and the
            // return can report and deduct it. Never added to tax_amount.
            'marketplace_tax' => (float)($invoice['marketplace_tax_collected'] ?? 0),
        ]);

        return $totals;
    }

    public function edit(int|string $id): array
    {
        // Redirect to show — the show page IS the edit page now
        return $this->show((int)$id);
    }

    public function update(int|string $id, array $post, string $userRole = 'user'): void
    {
        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $this->updateWithin($id, $post, $userRole);
            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /** The body of update(), which always runs inside its transaction. */
    private function updateWithin(int|string $id, array $post, string $userRole = 'user'): void
    {
        $invoice = $this->invoices->findWithDetails((int)$id);
        if (!$invoice) {
            throw new \RuntimeException('Invoice not found.');
        }

        $managed = \App\Repositories\FulfillmentRepository::invoiceIsManaged((int)$id);
        if ($managed) {
            $invoice = (new \App\Repositories\FulfillmentRepository())->invoice((int)$id);
        }
        if ($managed && !in_array($userRole,['owner','bookkeeper'],true)) {
            throw new \RuntimeException('An owner or bookkeeper must edit a fulfillment invoice.');
        }
        $isPaid      = in_array($invoice['status'], ['paid', 'void']);
        $isPrivileged = in_array($userRole, ['owner', 'bookkeeper']);

        // Header fields — editable for unpaid, or paid+privileged
        if (!$isPaid || $isPrivileged) {
            $sameAsBilling = !empty($post['ship_same_as_billing']);
            $this->invoices->update((int)$id, [
                'po_number'       => trim($post['po_number']       ?? ''),
                'invoice_date'    => $post['invoice_date']         ?? $invoice['invoice_date'],
                'due_date'        => $post['due_date']             ?? $invoice['due_date'],
                'payment_term_id' => ($post['payment_term_id'] ?? '') !== '' ? (int)$post['payment_term_id'] : null,
                'rep_id'          => ($post['rep_id'] ?? '') !== '' ? (int)$post['rep_id'] : null,
                'ship_date'       => ($post['ship_date'] ?? '') ?: ($invoice['ship_date'] ?? null),
                'tracking_number' => trim($post['tracking_number'] ?? '') ?: ($invoice['tracking_number'] ?? null),
                'ship_via'        => trim($post['ship_via']        ?? ''),
                'ship_address_1'  => $sameAsBilling ? null : trim($post['ship_address_1'] ?? ''),
                'ship_address_2'  => $sameAsBilling ? null : trim($post['ship_address_2'] ?? ''),
                'ship_city'       => $sameAsBilling ? null : trim($post['ship_city']      ?? ''),
                'ship_state'      => $sameAsBilling ? null : strtoupper(trim($post['ship_state'] ?? '')),
                'ship_zip'        => $sameAsBilling ? null : trim($post['ship_zip']       ?? ''),
                'memo'            => trim($post['memo']            ?? ''),
                'internal_notes'  => trim($post['internal_notes']  ?? ''),
            ]);
        }

        // Line items — only for unpaid invoices
        if (!$isPaid) {
            $lines = $this->parseLines($post);
            if ($managed) {
                $original = $this->invoices->getLineItems((int)$id);
                foreach ($original as $index=>$old) {
                    $new = $lines[$index] ?? [];
                    if ((string)($new['product_id'] ?? '') !== (string)($old['product_id'] ?? '')
                        || (string)($new['quickbooks_item'] ?? '') !== (string)($old['quickbooks_item'] ?? '')
                        || (float)($new['qty'] ?? -1) !== (float)$old['qty']) {
                        throw new \RuntimeException('Keep fulfillment item quantities and identities unchanged. Use a credit for billed corrections.');
                    }
                }
                foreach (array_slice($lines,count($original)) as $extra) {
                    if ($extra['product_id'] || $extra['quickbooks_item'] || $extra['qty'] <= 0 || $extra['unit_price'] < 0) {
                        throw new \RuntimeException('Only positive, unlinked handling or freight charge lines can be added here.');
                    }
                }
            }
            $this->invoices->replaceLineItems((int)$id, $lines);

            // Re-resolved rather than kept: the delivery address may have been corrected
            // on this very save, and the tax has to follow it.
            $fresh = $this->invoices->findWithDetails((int)$id);
            $this->applyTax((int)$id, $lines, $fresh ?? $invoice);

            // Keep stock in step with the corrected invoice. Only the difference moves:
            // ten down to eight puts two back, and a line added takes it out.
            if (!$managed) {
                $this->stock->syncInvoice((int)$id, $lines, [
                    'type'=>'sale','reference_num'=>$invoice['invoice_number'] ?? null,
                    'notes'=>'Invoice edited, stock brought back in line',
                ]);
            } else {
                (new \App\Repositories\FulfillmentRepository())->resetInvoiceReview((int)$id);
            }
        }
    }

    private function parseLines(array $post): array
    {
        $items      = $post['line_item']       ?? [];
        $descs      = $post['line_desc']       ?? [];
        $qtys       = $post['line_qty']        ?? [];
        $prices     = $post['line_price']      ?? [];
        $discounts  = $post['line_discount']   ?? [];
        $taxables   = $post['line_taxable']    ?? [];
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

            $lines[] = [
                'product_id'      => ($productIds[$i] ?? '') !== '' ? (int)$productIds[$i] : null,
                'quickbooks_item' => ($items[$i] ?? '') ?: null,
                'description'     => ($descs[$i] ?? '') ?: null,
                'qty'             => $qty,
                'uom_id'          => null,
                'unit_price'      => $price,
                'discount_pct'    => $disc,
                'is_taxable'      => isset($taxables[$i]) ? 1 : 0,
                'line_total'      => round($qty * $price * (1 - $disc / 100), 2),
            ];
        }
        return $lines;
    }

    private function calcTotals(array $lines, float $taxRatePct): array
    {
        $subtotal = 0.0;
        $discount = 0.0;
        $taxable  = 0.0;

        foreach ($lines as $line) {
            $gross     = (float)$line['qty'] * (float)$line['unit_price'];
            $discAmt   = $gross * ((float)$line['discount_pct'] / 100);
            $net       = $gross - $discAmt;
            $subtotal += $gross;
            $discount += $discAmt;
            if ($line['is_taxable']) $taxable += $net;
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

    public function list(int $page, int $perPage, string $search, string $status, string $sort): array
    {
        $paginated = $this->invoices->paginate($page, $perPage, $search, $status, $sort);
        $stats     = $this->invoices->getSummaryStats();
        $aging     = $this->invoices->getAgingBuckets();

        return [
            'paginated' => $paginated,
            'stats'     => $stats,
            'aging'     => $aging,
            'search'    => $search,
            'status'    => $status,
            'sort'      => $sort,
        ];
    }

    public function show(int|string $id): array
    {
        $invoice = $this->invoices->findWithDetails((int)$id);
        if (!$invoice) {
            throw new \RuntimeException('Invoice not found.');
        }

        $lineItems = $this->invoices->getLineItems((int)$id);

        // The customer's PO, filed on the job binder. An invoice already links back to its
        // sales order, but the PO is the document people actually go looking for years
        // later, so it is worth one click rather than two.
        $customerPo = null;

        if (!empty($invoice['sales_order_id'])) {
            foreach ((new JobDocumentService())->forSalesOrder((int)$invoice['sales_order_id']) as $doc) {
                if ($doc['doc_type'] === 'customer_po') {
                    $customerPo = $doc;
                    break;
                }
            }
        }

        return [
            'invoice'          => $invoice,
            'customer_po'      => $customerPo,
            'tracking'         => (new ShipmentNotificationService())->forInvoice((int)$id),
            'line_items'       => $lineItems,
            'payments'         => $this->paymentRepo->getByInvoice((int)$id),
            'ship_via_options' => $this->invoices->getShipViaOptions(),
            // How many are still waiting, so the page can say so and decide whether
            // Approve & next has anywhere to go.
            'awaiting_review_count' => $this->invoices->countAwaitingReview(),
            // Ship Via says how it went - FedEx, Freight. On an LTL shipment that is
            // not the carrier: the carrier is Old Dominion or TForce, and when somebody
            // books a pallet by phone this is the only place that name gets recorded.
            'freight_carriers' => (new \App\Repositories\AdminRepository())->activeFreightCarriers(),
            'tax_rates'        => $this->invoices->getTaxRates(),
            'reps'             => $this->invoices->getReps(),
            'payment_terms'    => $this->customers->getAllPaymentTerms(),
        ];
    }

    /** Shipped invoices waiting on the bookkeeper. */
    public function awaitingReview(): array
    {
        return $this->invoices->awaitingReview();
    }

    public function countAwaitingReview(): int
    {
        return $this->invoices->countAwaitingReview();
    }

    /**
     * Approve a shipped invoice and tell the customer.
     *
     * The send is the consequence of approving rather than a separate step, so there is
     * only one thing to remember.
     */
    public function approve(int $id, ?int $userId): array
    {
        if (\App\Repositories\FulfillmentRepository::invoiceIsManaged($id)) {
            if (!in_array(\App\Core\Auth::user()['role'] ?? '', ['owner','bookkeeper'], true)) {
                throw new \RuntimeException('Invoice approval requires an owner or bookkeeper.');
            }
            $invoice = $this->invoices->findWithDetails($id);
            if (!$invoice || $invoice['status']==='void') { throw new \RuntimeException('Invoice is unavailable.'); }
            $this->invoices->markReviewed($id,$userId);
            $this->logInvoiceApproval($id, $userId);
            return ['status'=>'suppressed','message'=>'Invoice approved. Send the invoice from its Email action. No tracking email was sent.'];
        }
        $this->invoices->markReviewed($id, $userId);
        $this->logInvoiceApproval($id, $userId);

        return (new ShipmentNotificationService())->notify($id, true);
    }

    /**
     * Approval is the moment an invoice becomes real to the customer, so it is the one
     * invoice event that always belongs on their timeline.
     */
    private function logInvoiceApproval(int $id, ?int $userId): void
    {
        $invoice = $this->invoices->findWithDetails($id);
        if (!$invoice) {
            return;
        }

        Activity::log(
            'invoice.approved',
            'Invoice ' . ($invoice['invoice_number'] ?? ('#' . $id)) . ' approved for '
                . money((float)($invoice['total_amount'] ?? 0)) . '.',
            [
                'subject_type' => 'Invoice',
                'subject_id'   => $id,
                'customer_id'  => $invoice['customer_id'] ?? null,
                'user_id'      => $userId,
            ]
        );
    }

    /**
     * Raise a credit memo for a booked-in return.
     *
     * Stored with NEGATIVE line totals and negative header totals. That is what makes the
     * fifteen existing money queries correct without being touched — and the ones written
     * next year by somebody who has never heard of this decision. Special-casing the type
     * in each query fixes today and leaves a trap for tomorrow.
     *
     * Quantities and unit prices stay positive: a credit for two pails is two pails at
     * their price, which is how it reads on paper. Only the totals carry the sign.
     *
     * @throws \RuntimeException with a message intended for the bookkeeper
     */
    public function createCreditFromReturn(int $returnId, ?int $userId): int
    {
        $returns = new \App\Repositories\ReturnRepository();
        $return  = $returns->find($returnId);

        if ($return === null) {
            throw new \RuntimeException('That return no longer exists.');
        }
        if ($return['status'] !== 'received') {
            throw new \RuntimeException('Book the return in before crediting it.');
        }
        if (!empty($return['credit_invoice_id'])) {
            throw new \RuntimeException('A credit has already been raised for this return.');
        }

        $lines = array_values(array_filter(
            $returns->lines($returnId),
            fn($l) => (float)$l['unit_price'] > 0 && (float)$l['qty'] > 0
        ));

        if ($lines === []) {
            throw new \RuntimeException('Nothing on this return has a price — there is nothing to credit.');
        }

        $pdo = Database::connection();
        $pdo->beginTransaction();

        try {
            $original = !empty($return['invoice_id'])
                ? $this->invoices->findWithDetails((int)$return['invoice_id'])
                : null;

            $creditLines = [];
            $goods       = 0.0;

            foreach ($lines as $l) {
                $lineTotal = round((float)$l['qty'] * (float)$l['unit_price'], 2);
                $goods    += $lineTotal;

                $creditLines[] = [
                    'product_id'      => $l['product_id'],
                    'quickbooks_item' => null,
                    'description'     => 'Returned: ' . $l['product_name'],
                    'qty'             => (float)$l['qty'],
                    'uom_id'          => null,
                    'unit_price'      => (float)$l['unit_price'],
                    'discount_pct'    => 0,
                    'is_taxable'      => 0,
                    // Negative, so SUM(line_total) nets correctly everywhere.
                    'line_total'      => -$lineTotal,
                ];
            }

            // Tax comes back at the rate frozen on the original invoice, never today's —
            // the customer is owed what they were actually charged.
            $taxRate = ($original && ($original['tax_source'] ?? '') === 'usscos')
                ? (float)($original['tax_rate_applied'] ?? 0)
                : 0.0;
            $tax     = round($goods * $taxRate, 2);
            $total   = round($goods + $tax, 2);

            $creditId = $this->invoices->insert([
                ':customer_id'        => (int)$return['customer_id'],
                ':sales_order_id'     => null,
                ':invoice_number'     => $this->invoices->nextInvoiceNumber(),
                ':invoice_type'       => 'credit_memo',
                ':status'             => 'pending',
                ':credits_invoice_id' => $return['invoice_id'] ? (int)$return['invoice_id'] : null,
                ':po_number'          => $original['po_number'] ?? null,
                ':invoice_date'       => date('Y-m-d'),
                ':due_date'           => date('Y-m-d'),
                ':payment_term_id'    => null,
                ':ship_date'          => null,
                ':tracking_number'    => null,
                ':ship_via'           => null,
                ':ship_address_1'     => null,
                ':ship_address_2'     => null,
                ':ship_city'          => null,
                ':ship_state'         => null,
                ':ship_zip'           => null,
                ':subtotal'           => -$goods,
                ':discount_amount'    => 0,
                ':tax_amount'         => -$tax,
                ':total_amount'       => -$total,
                ':balance_due'        => -$total,
                ':memo'               => 'Credit for return ' . $return['return_number']
                                       . ($original ? ' against invoice ' . $original['invoice_number'] : ''),
                ':internal_notes'     => null,
                ':created_by'         => $userId,
                ':rep_id'             => $original['rep_id'] ?? null,
            ]);

            $this->invoices->replaceLineItems($creditId, $creditLines);

            // A credit memo needs no shipping review and must not sit in that queue.
            Database::statement(
                "UPDATE invoices SET review_status = 'not_required', tax_rate_applied = ?, tax_source = ? WHERE id = ?",
                [$taxRate, $taxRate > 0 ? 'usscos' : 'none', $creditId]
            );

            $returns->attachCredit($returnId, $creditId);

            $pdo->commit();
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }

        return $creditId;
    }

    public function setStatus(int $id, string $status): void
    {
        $this->invoices->setStatus($id, $status);
    }
}
