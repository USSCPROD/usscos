<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Auth;
use App\Core\Controller;
use App\Core\Database;
use App\Core\Mailer;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Repositories\SalesOrderRepository;
use App\Services\ArtworkService;
use App\Services\JobDocumentService;
use App\Services\SalesOrderService;

class SalesOrderController extends Controller
{
    private SalesOrderService $service;

    public function __construct()
    {
        parent::__construct();
        $this->service = new SalesOrderService();
    }

    public function index(Request $request, Response $response): Response
    {
        $page    = max(1, (int)($request->query('page') ?? 1));
        $search  = trim($request->query('q') ?? '');
        $status  = $request->query('status') ?? 'open';
        $sort    = $request->query('sort') ?? 'date_desc';

        $data = $this->service->list($page, 50, $search, $status, $sort);

        return $this->view('sales_orders.index', [
            'title' => 'Sales Orders',
            ...$data,
        ]);
    }

    public function show(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $data = $this->service->show((int)$id);
        } catch (\PDOException $e) {
            throw $e;                 // a real database error must not read as "not found"
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $artwork   = new ArtworkService();
        $documents = new JobDocumentService();
        $binder    = new \App\Services\JobBinderService();

        return $this->view('sales_orders.show', [
            'title'         => 'Sales Order #' . $data['so']['so_number'],

            // Why this order cannot be invoiced yet, or null when it can. Worked out
            // here rather than in the view, and used to decide whether Ship & Invoice
            // is offered at all — the gate already refuses, but offering a button that
            // refuses teaches people to distrust the buttons.
            'pack_block'    => (new SalesOrderRepository())->packGate((int)$id),

            /*
             * Stock, worked out now rather than read off the order.
             *
             * An order taken on Monday against stock that was there on Monday is not
             * necessarily fillable on Wednesday, so the shipping clerk needs today's
             * answer, not the one the sales person saw.
             */
            'stock'         => \App\Services\StockAvailability::forOrder((int)$id),
            'artwork'       => $artwork->forSalesOrder((int)$id),
            'artworkCounts' => $artwork->counts((int)$id),
            'jobDocuments'  => $documents->forSalesOrder((int)$id),
            'jobNotes'      => $binder->notes((int)$id),
            'qaChecklist'   => $binder->checklist((int)$id),
            'qaSummary'     => $binder->qaSummary((int)$id),
            'noteTypes'     => \App\Services\JobBinderService::NOTE_TYPES,
            // The website checkout it came from, if any: shipping was quoted to its ZIP.
            'webCheckout'   => (new \App\Repositories\WebCheckoutRepository())->forSalesOrder((int)$id),
            ...$data,
        ]);
    }

    public function create(Request $request, Response $response): Response
    {
        $data = $this->service->create();

        return $this->view('sales_orders.create', [
            'title' => 'New Sales Order',
            ...$data,
        ]);
    }

    public function store(Request $request, Response $response): Response
    {
        $user = Auth::user();

        try {
            $soId = $this->service->store((int)$user['id'], $_POST);
        } catch (\PDOException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            /*
             * Nothing was saved, so the keyed order is still only in the browser. The
             * typed values go back with it — losing a phoned-in order to a validation
             * message would be a worse fault than the one being prevented.
             */
            Session::flashInput($_POST);
            Session::flash('error', $e->getMessage());

            return $response->redirect('/sales-orders/create');
        }

        $fileProblem = $this->fileAttachedDocument($soId);

        // Save & New sends no so_action, so what it just saved is a draft - invisible to
        // shipping. It used to redirect straight to a blank form with no message at all,
        // which made it the quietest way in the system to lose an order: key five, press
        // it five times, and nothing anywhere says the warehouse never heard about any
        // of them. Say so before handing back the empty form.
        if (($_POST['_action'] ?? '') === 'save_new') {
            Session::flash('success', 'Saved SO #' . $this->service->soNumber($soId)
                . ' as a draft - the warehouse cannot see it yet. Open it and press '
                . 'Submit for shipping when it is ready.');
            return $response->redirect('/sales-orders/create');
        }

        // A rejected file must not cost somebody the order they just keyed. The order is
        // already saved, so send them to it with the reason rather than back to a blank
        // form, and let them re-attach from there.
        if ($fileProblem !== null) {
            Session::flash('error', 'Order saved, but the document was not filed: ' . $fileProblem);
            return $response->redirect('/sales-orders/' . $soId . '#documents');
        }

        // Say what happened to it. A rep cannot see any of the screens downstream, so
        // without this there is nothing anywhere telling them the order went.
        Session::flash('success', ($_POST['so_action'] ?? '') === 'submit'
            ? 'Submitted for shipping. It is with the shipping clerk now, and you will see it here as it moves.'
            : 'Saved SO #' . $this->service->soNumber($soId) . ' as a draft. The warehouse '
              . 'cannot see it until you submit it for shipping.');

        return $response->redirect('/sales-orders');
    }

    /**
     * File the PO picked on the create screen, now that the order has an id.
     *
     * Returns null when there was nothing to file or it filed cleanly, otherwise the
     * reason, so the caller can report it without losing the order.
     */
    private function fileAttachedDocument(int $salesOrderId): ?string
    {
        $result = (new \App\Services\JobDocumentService())->addMany(
            $salesOrderId,
            [
                'doc_type'      => 'customer_po',
                // The PO number typed on the order is the reference people search by,
                // so it is taken from the form rather than asked for twice.
                'reference_num' => trim((string)($_POST['po_number'] ?? '')),
            ],
            $_FILES['binder_file'] ?? null
        );

        return $result['problems'] === [] ? null : implode('; ', $result['problems']);
    }

    public function edit(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $data = $this->service->edit((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        return $this->view('sales_orders.edit', [
            'title'        => 'Edit SO #' . $data['so']['so_number'],
            // Editing an order is where people go when something about it changed, which
            // is exactly when a revised PO arrives. Showing the binder here costs one
            // query and saves a trip to the read-only page.
            'jobDocuments' => (new \App\Services\JobDocumentService())->forSalesOrder((int)$id),
            ...$data,
        ]);
    }

    public function update(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $returned = $this->service->update((int)$id, $_POST);
        } catch (\PDOException $e) { throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error',$e->getMessage());
            return $response->redirect('/sales-orders/'.(int)$id);
        }

        if ($returned !== []) {
            /*
             * Cancelled with goods already pulled.
             *
             * The stock is back in the count the moment the cancel saves — the system
             * made those movements and knows exactly what to reverse, so nothing needs
             * scanning back in. What it cannot do is carry the jugs, so it says what is
             * standing in the collection area waiting to go back on the rack.
             */
            $what = implode(', ', array_map(
                static fn (array $r): string
                    => rtrim(rtrim(number_format($r['qty'], 2), '0'), '.') . ' x ' . $r['name'],
                array_slice($returned, 0, 4)
            ));

            Session::flash('success', 'Cancelled, and ' . count($returned) . ' line'
                . (count($returned) === 1 ? '' : 's') . ' put back in stock: ' . $what
                . (count($returned) > 4 ? ' and more' : '')
                . '. Carry it back to the rack — the count already says it is there.');

            return $response->redirect('/sales-orders/' . (int)$id);
        }

        if (($_POST['so_action'] ?? '') === 'submit') {
            Session::flash('success', 'Submitted for shipping. It is with the shipping clerk now.');
        }

        return $response->redirect('/sales-orders');
    }

    /**
     * Send a draft to the shipping clerk.
     *
     * Its own action rather than a status edit: this is the moment an order stops
     * being one person's work and becomes everybody's, and it is worth being a thing
     * somebody did rather than a dropdown they changed.
     */
    public function submit(Request $request, Response $response, string $id = '0'): Response
    {
        $so = (new SalesOrderRepository())->findWithDetails((int)$id);

        if (!$so) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (($so['status'] ?? '') !== 'draft') {
            Session::flash('error', 'That order has already been submitted.');

            return $response->redirect('/sales-orders/' . (int)$id);
        }

        Database::statement(
            "UPDATE sales_orders SET status = 'confirmed' WHERE id = ? AND status = 'draft'",
            [(int)$id]
        );

        Session::flash('success', 'Submitted for shipping. It is with the shipping clerk now, '
            . 'and you will see it here as it moves.');

        return $response->redirect('/sales-orders/' . (int)$id);
    }

    public function destroy(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $returned = $this->service->delete((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            /*
             * Say why.
             *
             * This used to render "Not Found" for every refusal, so an order that
             * cannot be deleted because it has already shipped looked like an order
             * that does not exist — and the person tried again from somewhere else.
             */
            Session::flash('error', $e->getMessage());

            return $response->redirect('/sales-orders/' . (int)$id);
        }

        if ($returned !== []) {
            $what = implode(', ', array_map(
                static fn (array $r): string
                    => rtrim(rtrim(number_format($r['qty'], 2), '0'), '.') . ' x ' . $r['name'],
                array_slice($returned, 0, 4)
            ));

            Session::flash('success', 'Order deleted, and what had been pulled for it is '
                . 'back in stock: ' . $what . (count($returned) > 4 ? ' and more' : '')
                . '. Put it back on the rack — the count already says it is there.');
        }

        return $response->redirect('/sales-orders');
    }

    public function printView(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $data = $this->service->show((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $company    = Database::selectOne('SELECT * FROM companies WHERE id = 1');
        $so         = $data['so'];
        $line_items = $data['line_items'];

        ob_start();
        require BASE_PATH . '/app/Views/sales_orders/print.php';
        $html = ob_get_clean();

        return $response->html($html);
    }

    public function packingSlip(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $data = $this->service->show((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $company    = Database::selectOne('SELECT * FROM companies WHERE id = 1');
        $so         = $data['so'];
        $line_items = $data['line_items'];

        ob_start();
        require BASE_PATH . '/app/Views/sales_orders/packing_slip.php';
        $html = ob_get_clean();

        return $response->html($html);
    }

    public function email(Request $request, Response $response, string $id = '0'): Response
    {
        try {
            $data = $this->service->show((int)$id);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $so        = $data['so'];
        $to        = trim($_POST['email_to']   ?? '');
        $fromEmail = trim($_POST['email_from'] ?? '');
        $note      = trim($_POST['email_note'] ?? '');

        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Invalid recipient email address.');
            return $response->redirect('/sales-orders/' . (int)$id);
        }
        if (!filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            Session::flash('error', 'Invalid from email address.');
            return $response->redirect('/sales-orders/' . (int)$id);
        }

        $user      = Auth::user();
        $company   = Database::selectOne('SELECT * FROM companies WHERE id = 1');
        $fromName  = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) ?: ($company['name'] ?? 'US Specialty Coatings');
        $subject   = 'Sales Order #' . $so['so_number'] . ' from ' . $fromName;

        $body   = $this->buildEmailBody($so, $data['line_items'], $company, $note);
        $mailer = new Mailer();
        $sent   = $mailer->send($to, $subject, $body, $fromName, $fromEmail);

        if ($sent) {
            Session::flash('success', 'Sales order emailed to ' . $to . '.');
        } else {
            Session::flash('error', 'Email failed: ' . $mailer->getLastError());
        }

        return $response->redirect('/sales-orders/' . (int)$id);
    }

    /**
     * What FedEx would charge to send what is on the form, plus USSC's markup.
     *
     * Answers from the posted form rather than from a saved order, because the person
     * asking is part way through typing one.
     */
    /**
     * Stock for the lines on screen, as they are typed.
     *
     * The dropdown answers "is there any" when a product is picked; this answers "is
     * there enough for THIS quantity", which is the question that decides whether the
     * customer needs to be asked about splitting the shipment. It has to be re-asked
     * whenever the quantity changes, so it is one query for every line at once.
     */
    public function stockCheck(Request $request, Response $response): Response
    {
        /*
         * The line field names the FORM already uses, so the browser can post the whole
         * form straight at this and nothing has to assemble a payload by hand. It also
         * means the CSRF token comes along for free, and create and edit work the same
         * way without a line of shared JavaScript between them.
         */
        $ids  = (array)($request->input('line_product_id') ?? []);
        $qtys = (array)($request->input('line_qty') ?? []);

        /*
         * Summed per product, not per row. Two lines of the same item are filled from one
         * shelf, and judging each against the full quantity on hand would tell somebody
         * ordering 60 and 60 of a product with 100 that both lines are fine.
         */
        $wanted = [];
        foreach ($ids as $i => $id) {
            $id = (int)$id;
            if ($id > 0) {
                $wanted[$id] = ($wanted[$id] ?? 0) + max(0.0, (float)($qtys[$i] ?? 0));
            }
        }

        if ($wanted === []) {
            return $this->json(['lines' => [], 'short' => false]);
        }

        $stock = \App\Services\StockAvailability::forLines($wanted);
        $short = false;
        $out   = [];

        foreach ($ids as $i => $id) {
            $id = (int)$id;
            if ($id <= 0 || !isset($stock[$id])) {
                continue;
            }

            $state = $stock[$id]['state'];
            $short = $short || $state === \App\Services\StockAvailability::SHORT;

            $out[$i] = [
                'state'   => $state,
                'label'   => \App\Services\StockAvailability::label($state),
                'colour'  => \App\Services\StockAvailability::colour($state),
                'on_hand' => $stock[$id]['on_hand'],
            ];
        }

        return $this->json(['lines' => $out, 'short' => $short]);
    }

    public function quoteShipping(Request $request, Response $response): Response
    {
        $lines = [];

        foreach ((array)($_POST['line_product_id'] ?? []) as $i => $productId) {
            $qty = (float)str_replace(',', '', (string)($_POST['line_qty'][$i] ?? 0));

            if ($qty > 0) {
                $lines[] = [
                    'product_id'      => $productId !== '' ? (int)$productId : null,
                    'quickbooks_item' => (string)($_POST['line_item'][$i] ?? ''),
                    'qty'             => $qty,
                ];
            }
        }

        $to = [
            'city'  => trim((string)($_POST['ship_city']  ?? '')),
            'state' => trim((string)($_POST['ship_state'] ?? '')),
            'zip'   => trim((string)($_POST['ship_zip']   ?? '')),
        ];

        // "Same as billing" leaves the delivery fields empty, which is correct on the
        // form and useless to a carrier — it asked for a ZIP the person had quite
        // reasonably not typed. Fall back to the customer's billing address, which is
        // exactly what the tick box says is being used.
        if ($to['zip'] === '' && ($_POST['customer_id'] ?? '') !== '') {
            $billing = Database::selectOne(
                'SELECT bill_city, bill_state, bill_zip FROM customers WHERE id = ?',
                [(int)$_POST['customer_id']]
            );

            if ($billing !== false) {
                $to = [
                    'city'  => trim((string)($billing['bill_city']  ?? '')),
                    'state' => trim((string)($billing['bill_state'] ?? '')),
                    'zip'   => trim((string)($billing['bill_zip']   ?? '')),
                ];
            }
        }

        $result = (new \App\Services\ShippingQuoteService())->quote(
            $to + ['residential' => false],
            $lines
        );

        return $response->json($result);
    }

    public function ship(Request $request, Response $response, string $id = '0'): Response
    {
        // A rep sells. Shipping, invoicing and taking money are not theirs, and the
        // button being hidden is not the same as the route being shut — a typed URL
        // or a stale tab walks straight past a sidebar.
        if (\App\Services\AccessScope::isRestricted()) {
            Session::flash('error', 'That isn\'t available for your account.');

            return $response->redirect('/sales-orders/' . (int)$id);
        }

        $user = Auth::user();

        // The same gate the shipping screens enforce. This button is the other door
        // into invoicing, and a gate with a door beside it is not a gate.
        $blocked = (new SalesOrderRepository())->packGate((int)$id);

        if ($blocked !== null) {
            Session::flash('error', $blocked);
            return $response->redirect('/shipping/' . (int)$id . '/pack');
        }

        try {
            $invoiceService = new \App\Services\InvoiceService();
            $invoiceId = $invoiceService->shipAndInvoice((int)$id, (int)$user['id'], $_POST);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect('/sales-orders/' . (int)$id);
        }

        // Tracking is known at the bench, so it is captured here rather than typed onto the
        // invoice afterwards by somebody else. Several numbers can be pasted at once — a
        // parcel shipment is often four cartons.
        $notify   = new \App\Services\ShipmentNotificationService();
        $tracking = trim((string)($_POST['tracking_number'] ?? ''));
        $message  = 'Order shipped — invoice created.';

        if ($tracking !== '') {
            $via   = $notify->shipViaByName($_POST['ship_via'] ?? null);
            $type  = (string)($_POST['tracking_type'] ?? 'parcel');
            $added = $notify->addTracking($invoiceId, $tracking, $via['id'] ?? null, $type);

            if ($added !== []) {
                $message .= ' ' . count($added) . ' tracking number'
                          . (count($added) === 1 ? '' : 's') . ' recorded.';
            }

        }

        // The queueing itself happens in shipAndInvoice(), so that every caller gets it.
        $message .= ' Queued for review before the customer is told.';

        Session::flash('success', $message);

        return $response->redirect('/invoices/' . $invoiceId);
    }

    public function collectPayment(Request $request, Response $response, string $id = '0'): Response
    {
        if (\App\Repositories\FulfillmentRepository::orderIsManaged((int)$id)) {
            Session::flash('error','Record payment against the fulfillment invoice.');
            return $response->redirect('/shipping/fulfillments/order/'.(int)$id);
        }
        // A rep sells. Shipping, invoicing and taking money are not theirs, and the
        // button being hidden is not the same as the route being shut — a typed URL
        // or a stale tab walks straight past a sidebar.
        if (\App\Services\AccessScope::isRestricted()) {
            Session::flash('error', 'That isn\'t available for your account.');

            return $response->redirect('/sales-orders/' . (int)$id);
        }

        $method    = trim($_POST['payment_method']    ?? '');
        $reference = trim($_POST['payment_reference'] ?? '');
        $amount    = (float)($_POST['payment_amount'] ?? 0);

        if ($method === '' || $amount <= 0) {
            Session::flash('error', 'Payment method and amount are required.');
            return $response->redirect('/sales-orders/' . (int)$id);
        }

        $repo = new SalesOrderRepository();
        try {
            $repo->collectPayment((int)$id, $method, $reference, $amount, (int)Auth::user()['id']);
        } catch (\PDOException $e) { throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error',$e->getMessage());
            return $response->redirect('/sales-orders/'.(int)$id);
        }

        Session::flash('success', 'Payment collected. Order marked as paid.');

        /*
         * Back where she was standing.
         *
         * The counter screen posts here so there is one place that takes money, but
         * Hannah has a customer in front of her and being thrown onto the sales order
         * page mid-handover is how a collection gets finished from memory later. Only
         * our own paths are honoured — an absolute URL in a form field is an open
         * redirect waiting to be mailed to somebody.
         */
        $back = (string)($_POST['return_to'] ?? '');

        if ($back !== '' && str_starts_with($back, '/') && !str_starts_with($back, '//')) {
            return $response->redirect($back);
        }

        return $response->redirect('/sales-orders/' . (int)$id);
    }

    private function buildEmailBody(array $so, array $lineItems, array|false $company, string $note): string
    {
        $fromName = $company['name'] ?? 'US Specialty Coatings';
        $lineRows = '';
        foreach ($lineItems as $li) {
            $lineRows .= '<tr>
                <td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;font-family:monospace;font-size:11px">' . htmlspecialchars($li['sku'] ?? '') . '</td>
                <td style="padding:8px 10px;border-bottom:1px solid #e5e7eb">' . htmlspecialchars($li['product_name'] ?? $li['description'] ?? '') . '</td>
                <td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;text-align:right">' . number_format((float)($li['qty_ordered'] ?? $li['qty'] ?? 0), 2) . '</td>
                <td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;text-align:right">$' . number_format((float)$li['unit_price'], 2) . '</td>
                <td style="padding:8px 10px;border-bottom:1px solid #e5e7eb;text-align:right">$' . number_format((float)$li['line_total'], 2) . '</td>
            </tr>';
        }

        $noteHtml = $note
            ? '<p style="background:#fffbeb;border-left:4px solid #d97706;padding:12px 16px;margin:20px 0;font-size:14px">' . nl2br(htmlspecialchars($note)) . '</p>'
            : '';

        $shipDate = !empty($so['requested_ship_date']) ? date('M j, Y', strtotime($so['requested_ship_date'])) : '';

        return '<!DOCTYPE html><html><head><meta charset="UTF-8"></head><body style="font-family:Arial,sans-serif;color:#1a1a1a;max-width:700px;margin:0 auto;padding:20px">
        <div style="background:#222b59;padding:20px 24px;border-radius:6px 6px 0 0">
            <h1 style="color:#fff;margin:0;font-size:20px">Sales Order</h1>
            <div style="color:#a5b4fc;font-size:14px;margin-top:4px">#' . htmlspecialchars($so['so_number']) . '</div>
        </div>
        <div style="border:1px solid #e5e7eb;border-top:none;padding:20px 24px;border-radius:0 0 6px 6px">
            ' . $noteHtml . '
            <table style="width:100%;border-collapse:collapse;margin-bottom:16px">
                <tr>
                    <td style="width:50%;vertical-align:top;padding-right:16px">
                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#888;margin-bottom:6px">Customer</div>
                        <div style="font-size:14px"><strong>' . htmlspecialchars($so['company_name']) . '</strong></div>
                    </td>
                    <td style="width:50%;vertical-align:top;text-align:right">
                        <div style="font-size:11px;font-weight:700;text-transform:uppercase;color:#888;margin-bottom:4px">Order Date</div>
                        <div style="font-size:14px">' . date('M j, Y', strtotime($so['order_date'])) . '</div>
                        ' . ($shipDate ? '<div style="font-size:12px;color:#555;margin-top:4px">Ship by: ' . $shipDate . '</div>' : '') . '
                        ' . (!empty($so['po_number']) ? '<div style="font-size:12px;color:#555;margin-top:4px">Customer PO: ' . htmlspecialchars($so['po_number']) . '</div>' : '') . '
                    </td>
                </tr>
            </table>
            <table style="width:100%;border-collapse:collapse;margin:20px 0">
                <thead>
                    <tr style="background:#222b59">
                        <th style="color:#fff;padding:8px 10px;text-align:left;font-size:12px">SKU</th>
                        <th style="color:#fff;padding:8px 10px;text-align:left;font-size:12px">Description</th>
                        <th style="color:#fff;padding:8px 10px;text-align:right;font-size:12px">Qty</th>
                        <th style="color:#fff;padding:8px 10px;text-align:right;font-size:12px">Unit Price</th>
                        <th style="color:#fff;padding:8px 10px;text-align:right;font-size:12px">Total</th>
                    </tr>
                </thead>
                <tbody>' . $lineRows . '</tbody>
            </table>
            <div style="text-align:right;border-top:2px solid #222b59;padding-top:12px">
                <div style="font-size:13px;color:#555">Subtotal: $' . number_format((float)$so['subtotal'], 2) . '</div>
                ' . ((float)($so['tax_amount'] ?? 0) > 0 ? '<div style="font-size:13px;color:#555">Tax: $' . number_format((float)$so['tax_amount'], 2) . '</div>' : '') . '
                ' . ((float)($so['shipping_amount'] ?? 0) > 0 ? '<div style="font-size:13px;color:#555">Shipping: $' . number_format((float)$so['shipping_amount'], 2) . '</div>' : '') . '
                <div style="font-size:18px;font-weight:700;color:#222b59;margin-top:6px">Order Total: $' . number_format((float)$so['total_amount'], 2) . '</div>
            </div>
            <p style="margin-top:24px;font-size:12px;color:#999;border-top:1px solid #e5e7eb;padding-top:12px">
                ' . htmlspecialchars($fromName) . ' &bull; ' . htmlspecialchars($company['email'] ?? '') . '
            </p>
        </div>
        </body></html>';
    }
}
