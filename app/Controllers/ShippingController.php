<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Database;
use App\Core\Session;
use App\Repositories\SalesOrderRepository;
use App\Services\CartonizerService;
use App\Services\FedExShippingService;

class ShippingController extends Controller
{
    private SalesOrderRepository $repo;

    public function __construct()
    {
        parent::__construct();
        $this->repo = new SalesOrderRepository();
    }

    public function index(Request $request, Response $response): Response
    {
        $orders    = $this->repo->getShippingQueue();
        $shipVias  = $this->repo->getShipViaOptions();

        // Grouped by BENCH, not by carrier. Parcel and freight are worked by
        // different people, and FedEx and FedEx Freight sitting next to each other as
        // two tabs put one person's work inside the other's list.
        $grouped = [];

        foreach ($orders as $o) {
            $key = empty($o['ship_via_id']) ? 'none' : ($o['ship_mode'] ?? 'other');
            $grouped[$key][] = $o;
        }

        return $this->view('shipping.index', [
            'title'     => 'Shipping Queue',
            'orders'    => $orders,
            'grouped'   => $grouped,
            'shipVias'  => $shipVias,

            /*
             * Which rows must not be picked, in one query for the whole queue. The row
             * shows why instead of a Pick button that bounces.
             */
            'blocked'   => \App\Services\StockAvailability::blockedOrders(
                array_map('intval', array_column($orders, 'id'))
            ),

            /*
             * What is short, blocking or not. blockedOrders() goes quiet the moment
             * somebody starts picking, which left a genuinely short order looking fine.
             */
            'shortages' => \App\Services\StockAvailability::shortages(
                array_map('intval', array_column($orders, 'id'))
            ),
        ]);
    }

    /**
     * How each picked line breaks down into boxes, keyed by line id.
     *
     * The bench counts cases; the boxes are what actually get taped shut. "9" and
     * "4 double boxes and a single" are the same fact, and only one of them is useful
     * when you are standing in front of the tape gun.
     *
     * @return array<int,string>
     */
    private function boxPlanByLine(array $lines): array
    {
        $forPacking = array_map(
            // What is going out on THIS shipment. Including quantities already shipped
            // had the box breakdown describing boxes that were taped shut last week.
            fn (array $l) => $l + [
                'qty' => max(0.0, (float)($l['qty_picked'] ?? 0) - (float)($l['qty_shipped'] ?? 0)),
            ],
            $lines
        );

        try {
            $plan = (new CartonizerService())->pack($forPacking);
        } catch (\Throwable) {
            return [];   // no packing rules yet is not a reason to break the screen
        }

        $packages = $plan['packages'] ?? [];
        $names    = [];

        foreach ((new CartonizerService())->boxes() as $b) {
            $names[(string)$b['code']] = (string)$b['name'];
        }

        $out = [];

        foreach ($lines as $l) {
            $productId = (int)($l['product_id'] ?? 0);

            if ($productId > 0) {
                $out[(int)$l['id']] = \App\Services\PackUnit::boxBreakdown($packages, $productId, $names);
            }
        }

        return $out;
    }

    /**
     * Make the stock match what is on the pallet right now.
     *
     * Chip, 3 Dec 2026: "In freight, when he scans what is on the pallet, that should
     * update the inventory." The drums leave the rack when they go on the pallet, which
     * can be a day before anybody raises the invoice — until now the shelf count said
     * they were still there while they were wrapped and waiting for a truck.
     *
     * Called after every scan, every hand correction and the confirm button, because it
     * moves the DIFFERENCE rather than the quantity: nothing is deducted twice, and a
     * line corrected downwards puts the drums back on the shelf they came off.
     *
     * Counted as packed-minus-shipped, which is what is physically on the pallet. Once
     * the order is invoiced the movements are handed over to the invoice and that figure
     * is zero, so this has nothing left to do and does nothing.
     *
     * A stock failure must never stop the man loading the pallet. The scan is already
     * recorded by the time this runs; the warning goes back with the scan result so it is
     * seen at the bench rather than discovered in a count three weeks later.
     */
    private function syncPalletStock(int $soId, array $order): ?string
    {
        $loaded = array_map(
            static fn (array $l) => [
                'product_id' => $l['product_id'],
                'qty'        => max(0.0, (float)$l['qty_packed'] - (float)($l['qty_shipped'] ?? 0)),
            ],
            $this->repo->getPickLines($soId)
        );

        try {
            (new \App\Services\StockService())->syncOrderLoaded($soId, $loaded, [
                'reference_num' => $order['so_number'] ?? null,
                'user_id'       => \App\Core\Auth::id(),
                'notes'         => 'Loaded onto the pallet',
            ]);

            return null;
        } catch (\Throwable $e) {
            \App\Core\Logger::error('Pallet stock sync failed for SO ' . $soId . ': ' . $e->getMessage());

            return 'Recorded, but the stock count did not move — tell the office.';
        }
    }

    /** The picking screen for one order — built for a shared tablet at the bench. */
    public function pick(Request $request, Response $response, string $id = '0'): Response
    {
        $order = $this->repo->findWithDetails((int)$id);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        /*
         * Refused outright, not warned about. An order that cannot be filled and whose
         * customer has not been asked is work that cannot be finished, and a picker is
         * the wrong person to be making that call standing at a shelf.
         */
        $pickBlock = \App\Services\StockAvailability::pickBlock((int)$id);

        if ($pickBlock !== null) {
            \App\Core\Session::flash('error', 'This order is not ready to pick. ' . $pickBlock);

            return $response->redirect('/sales-orders/' . (int)$id);
        }

        return $this->view('shipping.pick', [
            'title'      => 'Pick SO #' . $order['so_number'],
            // Held by the customer. Not a block - staging it is reasonable - but the
            // picker has to know nothing leaves until stock lands.
            // What the customer agreed about the short items. The picker is about to
            // handle the goods and is the last person who can act on it.
            'shortage'   => $order['shortage_decision'] ?? null,
            'shortNote'  => $order['shortage_note'] ?? null,
            'order'      => $order,
            'lines'      => $this->repo->getPickLines((int)$id),

            // Whether this order could be invoiced yet. The pick screen offers a
            // shortcut to labelling, and a label needs an invoice — so without this
            // the shortcut led straight to a refusal.
            'pack_block' => $this->repo->packGate((int)$id),
        ]);
    }

    /**
     * Handle one scan and answer immediately.
     *
     * Returns JSON so the tablet can show the result without a page reload — a picker
     * scanning through an order needs the wrong-item warning at the moment of the scan,
     * not after a round trip they might not read.
     */
    public function scan(Request $request, Response $response, string $id = '0'): Response
    {
        $order = $this->repo->findWithDetails((int)$id);

        if (!$order) {
            return $response->json(['ok' => false, 'message' => 'Order not found.'], 404);
        }

        // The screen is refused above, but a tablet left open on it would keep posting
        // scans at an order that has since gone short. The gate belongs on the action.
        $pickBlock = \App\Services\StockAvailability::pickBlock((int)$id);

        if ($pickBlock !== null) {
            return $response->json(['ok' => false, 'message' => 'Not ready to pick. ' . $pickBlock], 409);
        }

        $code    = trim((string)$request->post('code', ''));
        $match   = $this->repo->resolveScan($code);
        $lines   = $this->repo->getPickLines((int)$id);

        if ($match === null) {
            return $response->json([
                'ok'      => false,
                'status'  => 'unknown',
                'message' => 'Not recognized: ' . $code,
            ]);
        }

        $product = $match['product'];
        $line    = $this->matchLine($lines, $product);

        if ($line === null) {
            return $response->json([
                'ok'      => false,
                'status'  => 'not_on_order',
                'message' => $product['name'] . ' is not on this order.',
            ]);
        }

        // A case barcode means a whole case of units, not one unit.
        $step = $match['is_case'] && (int)$product['units_per_case'] > 0
            ? (float)$product['units_per_case']
            : 1.0;

        $ordered = (float)$line['qty_ordered'];
        $picked  = (float)$line['qty_picked'] + $step;
        $over    = $picked > $ordered;

        $this->repo->setPicked((int)$line['id'], $picked, $line['pick_note']);
        $status = $this->repo->refreshPickStatus((int)$id, \App\Core\Auth::id());

        return $response->json([
            'ok'          => !$over,
            'status'      => $over ? 'over' : 'ok',
            'line_id'     => (int)$line['id'],
            'product'     => $product['name'],
            'step'        => $step,
            'qty_picked'  => $picked,
            'qty_ordered' => $ordered,
            'pick_status' => $status,
            'message'     => $over
                ? 'Too many — ' . rtrim(rtrim(number_format($picked, 2), '0'), '.') . ' picked of ' . rtrim(rtrim(number_format($ordered, 2), '0'), '.')
                : $product['name'],
        ]);
    }

    /**
     * The packing screen — the second scan, as the box is filled.
     *
     * Deliberately separate from picking rather than a mode on the same page. It is a
     * second look at work already done, and a second look that shares a screen with the
     * first one stops being independent.
     */
    public function pack(Request $request, Response $response, string $id = '0'): Response
    {
        $order = $this->repo->findWithDetails((int)$id);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $oneJob = \App\Services\ShipMode::scanIsPick($order['ship_mode'] ?? null);
        $pallet = \App\Services\ShipMode::isPallet($order['ship_mode'] ?? null);

        /*
         * On these benches this screen is the first time anybody touches the goods, so
         * it inherits the gate that used to sit on the pick screen: an order that cannot
         * be filled, whose customer has not been asked what to do about it, is not work
         * somebody should be starting at the rack.
         *
         * Parcel is untouched — those orders passed this gate on the way to the bench.
         */
        if ($oneJob) {
            $block = \App\Services\StockAvailability::pickBlock((int)$id);

            if ($block !== null) {
                Session::flash('error', 'This order is not ready to ' . ($pallet ? 'load' : 'pull') . '. ' . $block);

                return $response->redirect('/sales-orders/' . (int)$id);
            }
        }

        $lines = $this->repo->getPickLines((int)$id);

        return $this->view('shipping.pack', [
            'title'    => ($oneJob ? ($pallet ? 'Load SO #' : 'Pull SO #') : 'Pack SO #') . $order['so_number'],
            'order'    => $order,
            'lines'    => $lines,
            'oneJob'   => $oneJob,
            'pallet'   => $pallet,
            'boxPlan'  => $oneJob ? [] : $this->boxPlanByLine($lines),
        ]);
    }

    /** The warehouse has dealt with a change — stop shouting about it. */
    public function ackChange(Request $request, Response $response, string $id = '0'): Response
    {
        $this->repo->acknowledgePickedChange((int)$id);
        Session::flash('success', 'Noted — the warning is cleared.');

        return $response->redirect('/shipping/pull');
    }

    /**
     * The shipping clerk's release queue.
     *
     * Hers, not the warehouse's. The guys pull whatever they can reach and she decides
     * what actually goes out — full, partial, or wait for the rest — which is why this
     * runs alongside the pull list rather than after it.
     */
    /**
     * Gate one: orders the clerk has not yet let out to the warehouse.
     *
     * The warehouse cannot see an unapproved order at all - not on the pull list, not
     * in the queue, not on a pick screen. Work starts because somebody said it should,
     * which is the whole point of the gate.
     */
    public function approve(Request $request, Response $response): Response
    {
        return $this->view('shipping.approve', [
            'title'   => 'Waiting for your OK',
            'orders'  => $this->repo->approvalQueue(),
            'carriers'=> $this->repo->getShipViaOptions(),
        ]);
    }

    /** Let one order out to the floor. */
    public function approveOrder(Request $request, Response $response, string $id = '0'): Response
    {
        $soId      = (int)$id;
        $userId    = (int)(\App\Core\Auth::user()['id'] ?? 0);
        $shipVia   = (int)($_POST['ship_via_id'] ?? 0);

        $refused = $this->repo->approve($soId, $userId, $shipVia > 0 ? $shipVia : null);

        if ($refused !== null) {
            Session::flash('error', $refused);

            return $response->redirect('/shipping/approve');
        }

        Session::flash('success', 'Approved — it is on the warehouse list now.');

        return $response->redirect('/shipping/approve');
    }

    /** Take one back off the floor, while that is still honest. */
    public function unapproveOrder(Request $request, Response $response, string $id = '0'): Response
    {
        if ($this->repo->unapprove((int)$id)) {
            Session::flash('success', 'Pulled back — the warehouse can no longer see it.');
        } else {
            Session::flash('error', 'Picking has already started on that one. Flag it short or hold it instead.');
        }

        return $response->redirect('/shipping/approve');
    }

    /**
     * Every approved order's packing slip as one print job.
     *
     * The clerk used to print labels and staple them to slips so the warehouse had
     * something physical to work from. The labels are gone from that habit - they need
     * a packed box before they mean anything - but the batch of paperwork is real work
     * and still wanted.
     */
    public function packingSlips(Request $request, Response $response): Response
    {
        $ids = array_values(array_filter(
            array_map('intval', (array)($_POST['so'] ?? $request->query('so') ?? [])),
            fn ($n) => $n > 0
        ));

        if ($ids === []) {
            Session::flash('error', 'Tick the orders whose slips you want.');
            return $response->redirect('/shipping/approve');
        }

        $company = Database::selectOne('SELECT * FROM companies WHERE id = 1');
        $service = new \App\Services\SalesOrderService();
        $pages   = [];

        foreach ($ids as $soId) {
            try {
                $data = $service->show($soId);
            } catch (\PDOException $e) {
                // PDOException extends RuntimeException: without this a real
                // database error is swallowed by the catch below.
                throw $e;
            } catch (\RuntimeException) {
                continue;   // deleted between ticking the box and pressing print
            }

            $so         = $data['so'];
            $line_items = $data['line_items'];

            ob_start();
            require BASE_PATH . '/app/Views/sales_orders/packing_slip.php';
            $pages[] = ob_get_clean();
        }

        if ($pages === []) {
            Session::flash('error', 'None of those orders could be found.');
            return $response->redirect('/shipping/approve');
        }

        return $response->html(\App\Services\PrintBatch::stitch($pages));
    }

    public function release(Request $request, Response $response): Response
    {
        return $this->view('shipping.release', [
            'title'  => 'Ready to ship',
            'orders' => $this->repo->releaseQueue(),
        ]);
    }

    /**
     * Release an order: invoice what has been picked, and leave the rest owed.
     *
     * shipAndInvoice already bills qty_picked minus qty_shipped, so a partial is not a
     * special case here — invoicing a half-picked order produces an invoice for that
     * half and leaves the remainder on the order. What this adds is the clerk's
     * intent: she is saying "send what we have", and the order has to show afterwards
     * that something is still owed rather than looking finished.
     */
    public function releaseOrder(Request $request, Response $response, string $id = '0'): Response
    {
        $soId   = (int)$id;
        $userId = (int)(\App\Core\Auth::user()['id'] ?? 0);

        // Goods only. A shipping charge is a line nobody picks, so counting it as
        // outstanding left every order carrying freight looking part-shipped.
        $outstanding = Database::selectOne("
            SELECT SUM(li.qty_ordered - COALESCE(li.qty_picked,0)) AS remaining,
                   SUM(COALESCE(li.qty_picked,0) - COALESCE(li.qty_shipped,0)) AS to_ship
            FROM sales_order_line_items li
            LEFT JOIN products p ON p.id = li.product_id
            WHERE li.sales_order_id = ?
              AND NOT " . \App\Repositories\SalesOrderRepository::notGoodsSql() . "
        ", [$soId]);

        // The box has to have been checked. Packing used to be advisory, so an order
        // could go from Picked straight to invoiced with nobody having looked in it.
        $blocked = $this->repo->packGate($soId);

        if ($blocked !== null) {
            Session::flash('error', $blocked);
            return $response->redirect('/shipping/' . $soId . '/pack');
        }

        if ((float)($outstanding['to_ship'] ?? 0) <= 0) {
            Session::flash('error', 'Nothing picked that has not already shipped — there is nothing to invoice.');
            return $response->redirect('/shipping/release');
        }

        try {
            $invoiceId = (new \App\Services\InvoiceService())->shipAndInvoice($soId, $userId, $_POST);
        } catch (\PDOException $e) {
            // PDOException extends RuntimeException: without this a real
            // database error is swallowed by the catch below.
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());
            return $response->redirect('/shipping/release');
        }

        // Still owed? Say so on the order itself. An order that reads 'shipped' while
        // paint is still owed is how a backorder gets forgotten, and the customer finds
        // out before anybody here does.
        $remaining = (float)($outstanding['remaining'] ?? 0);

        if ($remaining > 0) {
            Database::statement(
                "UPDATE sales_orders SET status='partially_shipped' WHERE id=?", [$soId]
            );
        }

        $inv = Database::selectOne("SELECT invoice_number FROM invoices WHERE id=?", [$invoiceId]);

        Session::flash('success', sprintf(
            'Invoice %s created.%s Create the label next.',
            $inv['invoice_number'] ?? ('#' . $invoiceId),
            $remaining > 0
                ? sprintf(' %s still owed on this order — it stays open.',
                    rtrim(rtrim(number_format($remaining, 2), '0'), '.'))
                : ''
        ));

        return $response->redirect('/shipping/' . $soId . '/label');
    }

    /**
     * Hold an order back, with the reason attached.
     *
     * A hold with no reason is indistinguishable from an order nobody got to, and the
     * difference matters to whoever picks the queue up tomorrow.
     */
    /**
     * Mark an order urgent, high or normal from the queue it is sitting in.
     *
     * The priority column has been read by the pull list, the approval board and the
     * release queue since it was added, and written by nothing at all — there was no
     * field on any form and no route to post to. An order could not be made urgent.
     *
     * It belongs here because the person who finds out a job has to go today is the
     * one standing at the queue, not the salesperson who keyed it last week.
     */
    public function setPriority(Request $request, Response $response, string $id = '0'): Response
    {
        $back     = (string)($_POST['return'] ?? '/shipping');
        $priority = (string)($_POST['priority'] ?? '');

        if (!(new \App\Repositories\SalesOrderRepository())->setPriority((int)$id, $priority)) {
            Session::flash('error', 'That priority is not one of normal, high or urgent.');

            return $response->redirect($back);
        }

        Session::flash('success', $priority === 'normal'
            ? 'Back to normal priority.'
            : 'Marked ' . $priority . ' — it moves up the queue.');

        return $response->redirect($back);
    }

    public function holdOrder(Request $request, Response $response, string $id = '0'): Response
    {
        $reason = trim((string)($_POST['reason'] ?? ''));

        if ($reason === '') {
            Session::flash('error', 'Say why it is being held — "on hold" with no reason tells the next person nothing.');
            return $response->redirect('/shipping/release');
        }

        Database::statement(
            "UPDATE sales_orders SET pick_note = ? WHERE id = ?",
            ['HOLD: ' . $reason, (int)$id]
        );

        Session::flash('success', 'Held — the reason is on the order.');

        return $response->redirect('/shipping/release');
    }

    /**
     * The warehouse pull list — everything owed, totalled by product.
     *
     * Deliberately not a per-order screen. The warehouse and the shipping clerk work at
     * the same time rather than in sequence: the guys keep pulling against open orders
     * while she approves whichever ones look ready, so neither is ever waiting on the
     * other to finish a batch.
     */
    public function pull(Request $request, Response $response): Response
    {
        $benches = ['parcel', 'freight', 'delivery', 'pickup', 'other'];
        $bench   = (string)($request->query('bench') ?? '');
        $bench   = in_array($bench, $benches, true) ? $bench : '';

        $list = $this->repo->pullList($bench);

        // Counts for the tabs, so somebody can see there is freight waiting without
        // having to click into it.
        $counts = ['' => count($this->repo->pullList())];

        foreach ($benches as $b) {
            $counts[$b] = count($this->repo->pullList($b));
        }

        return $this->view('shipping.pull', [
            'title'   => 'Pull list',
            'changes' => $this->repo->pickedChanges(),
            'list'    => $list,
            'bench'   => $bench,
            'counts'  => $counts,
            'short'  => array_values(array_filter($list, fn($p) => $p['qty_on_hand'] < $p['total_needed'])),
        ]);
    }

    /**
     * Record what came off the shelf, from the pull list.
     *
     * Adds to what is already picked rather than replacing it, because the warehouse
     * works this list in passes - a second trip for the rest of the DSW should not
     * silently undo the first.
     */
    public function pullPick(Request $request, Response $response): Response
    {
        $lineId = (int)($_POST['line_id'] ?? 0);
        $qty    = (float)($_POST['qty'] ?? 0);

        if ($lineId <= 0 || $qty <= 0) {
            Session::flash('error', 'Nothing recorded — enter how many came off the shelf.');
            return $response->redirect('/shipping/pull');
        }

        $line = Database::selectOne(
            "SELECT li.id, li.sales_order_id, li.qty_ordered, COALESCE(li.qty_picked,0) AS qty_picked
             FROM sales_order_line_items li WHERE li.id = ?",
            [$lineId]
        );

        if ($line === false) {
            Session::flash('error', 'That order line no longer exists.');
            return $response->redirect('/shipping/pull');
        }

        // The pull list picks across many orders at once, so the gate is checked per
        // line against the order that line belongs to.
        $pickBlock = \App\Services\StockAvailability::pickBlock((int)$line['sales_order_id']);

        if ($pickBlock !== null) {
            Session::flash('error', 'That line is on an order that is not ready to pick. ' . $pickBlock);

            return $response->redirect('/shipping/pull');
        }

        // Never more than was ordered. Over-picking here would quietly promise stock to
        // an order that cannot use it, while the next order on the list goes short.
        $newQty = min((float)$line['qty_ordered'], (float)$line['qty_picked'] + $qty);

        Database::statement("UPDATE sales_order_line_items SET qty_picked = ? WHERE id = ?",
            [$newQty, $lineId]);

        $this->repo->refreshPickStatus((int)$line['sales_order_id']);

        Session::flash('success', sprintf('Picked %s — SO #%s now has %s of %s.',
            rtrim(rtrim(number_format($qty, 2), '0'), '.'),
            Database::selectOne("SELECT so_number FROM sales_orders WHERE id=?", [(int)$line['sales_order_id']])['so_number'] ?? '?',
            rtrim(rtrim(number_format($newQty, 2), '0'), '.'),
            rtrim(rtrim(number_format((float)$line['qty_ordered'], 2), '0'), '.')));

        return $response->redirect('/shipping/pull');
    }

    /**
     * The label screen, after the pack has been verified.
     *
     * Shows what the cartonizer worked out - which boxes, how many, what they weigh -
     * and lets the packer correct it before anything is printed. It is a suggestion,
     * not an instruction: the person at the bench can see the actual parcel and the
     * software cannot.
     */
    public function label(Request $request, Response $response, string $id = '0'): Response
    {
        $order = $this->repo->findWithDetails((int)$id);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (\App\Repositories\FulfillmentRepository::orderIsManaged((int)$id)) {
            return $response->redirect('/shipping/fulfillments/order/' . (int)$id);
        }

        $fedex = new FedExShippingService();
        $lines = $this->repo->getPickLines((int)$id);

        // The cartonizer wants a plain `qty` — how many of this product are going in
        // boxes — and getPickLines returns qty_ordered, qty_picked, qty_packed and
        // qty_shipped, none of which is called that. It was silently skipping every
        // line and returning no packages at all, which read as missing product data
        // rather than as a mismatch between two function signatures.
        //
        // WHICH QUANTITY DEPENDS ON WHETHER IT HAS BEEN INVOICED, and getting this wrong
        // is why SO 11 showed an empty packing plan. Releasing an order marks its lines
        // shipped, so picked-minus-shipped drops to zero the moment the invoice exists -
        // and the label is made AFTER the invoice. Reading it that way meant the screen
        // had nothing to pack at exactly the point somebody wanted a label.
        //
        // Once invoiced, the parcel is whatever the invoice bills. Before that, it is
        // what has been picked and not yet sent. Either way the label and the invoice
        // describe the same goods.
        $invoice = Database::selectOne(
            "SELECT id, invoice_number, ship_address_1, ship_city, ship_state, ship_zip
             FROM invoices WHERE sales_order_id = ? ORDER BY id DESC LIMIT 1",
            [(int)$id]
        );

        $forPacking = $invoice === false
            ? array_map(
                fn(array $l) => $l + ['qty' => max(0.0, (float)($l['qty_picked'] ?? 0) - (float)($l['qty_shipped'] ?? 0))],
                $lines
              )
            : (new \App\Repositories\PackingProductRepository())->invoiceLines((int)$invoice['id']);

        $plan = (new CartonizerService())->pack($forPacking);

        return $this->view('shipping.label', [
            'title'      => 'Label SO #' . $order['so_number'],
            'order'      => $order,
            'lines'      => $lines,
            'plan'       => $plan,
            'invoice'    => $invoice === false ? null : $invoice,
            // What this order actually ships on. A freight order has no FedEx label to
            // make, and the screen should say so rather than offer the form.
            'shipMode'   => Database::selectOne(
                'SELECT COALESCE(v.ship_mode, \'other\') m FROM sales_orders s
                 LEFT JOIN ship_via v ON v.id = s.ship_via_id WHERE s.id = ?',
                [(int)$id]
            )['m'] ?? 'other',
            'freightCarriers' => (new \App\Repositories\AdminRepository())->activeFreightCarriers(),
            'configured' => $fedex->configured(),
            'sandbox'    => $fedex->isSandbox(),
            'services'   => FedExShippingService::SERVICES,
            'existing'   => $invoice === false ? [] : Database::select(
                "SELECT * FROM shipment_tracking WHERE invoice_id = ? ORDER BY id",
                [(int)$invoice['id']]
            ),
        ]);
    }

    /**
     * Ask FedEx for the label.
     *
     * Everything that decides what gets printed comes from the form rather than from the
     * cartonizer, because the packer has already been shown the suggestion and either
     * accepted it or corrected it. Silently using the computed figure after someone typed
     * a different one would make the correction look like it worked when it did not.
     */
    /**
     * Every label on this shipment as one PDF.
     *
     * Twelve boxes is twelve labels, and twelve trips to a Print button with a pause
     * between each is how one gets missed and a box goes out unlabelled.
     */
    public function labelSheet(Request $request, Response $response, string $id = '0'): Response
    {
        $order = $this->repo->findWithDetails((int)$id);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        $paths = array_column(Database::select("
            SELECT t.label_path
            FROM shipment_tracking t
            JOIN invoices i ON i.id = t.invoice_id
            WHERE i.sales_order_id = ? AND t.label_path IS NOT NULL AND t.label_path <> ''
            ORDER BY t.id
        ", [(int)$id]), 'label_path');

        $pdf = \App\Services\LabelSheet::merge($paths);

        if ($pdf === null) {
            Session::flash('error', $paths === []
                ? 'No label files to print on this shipment yet.'
                : 'Could not combine the labels — print them one at a time below.');

            return $response->redirect('/shipping/' . (int)$id . '/label');
        }

        header('Content-Type: application/pdf');
        header('Content-Disposition: inline; filename="labels-so-' . $order['so_number'] . '.pdf"');
        header('Content-Length: ' . strlen($pdf));
        echo $pdf;
        exit;
    }

    /**
     * The CPU counter, where the customer is standing.
     *
     * Chip, 3 Dec 2026: "Customer comes in, goes to Hannah, she makes them sign and
     * takes payment if needed. She prints out the receipt, grabs his stuff and that
     * order is complete."
     *
     * One screen with those steps on it in that order, rather than a workflow: she has
     * somebody in front of her, and a sequence of pages is a sequence of chances to be
     * interrupted with the order half finished.
     */
    public function collect(Request $request, Response $response, string $id = '0'): Response
    {
        $soId  = (int)$id;
        $order = $this->repo->findWithDetails($soId);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (\App\Services\AccessScope::isRestricted()) {
            Session::flash('error', 'That isn\'t available for your account.');

            return $response->redirect('/sales-orders/' . $soId);
        }

        $served = Database::selectOne(
            'SELECT first_name AS served_first, last_name AS served_last FROM users WHERE id = ?',
            [(int)($order['collected_served_by'] ?? 0)]
        );

        $lines   = $this->repo->getPickLines($soId);
        $invoice = Database::selectOne(
            'SELECT id, invoice_number, balance_due FROM invoices WHERE sales_order_id = ? ORDER BY id DESC LIMIT 1',
            [$soId]
        );

        return $this->view('shipping.collect', [
            'title'       => 'Collection — SO #' . $order['so_number'],
            'order'       => $order + ($served === false ? [] : $served),
            'lines'       => $lines,
            'invoice'     => $invoice === false ? null : $invoice,
            'collected'   => !empty($order['collected_at']),
            'balance'     => $this->collectBalance($soId, $order, $invoice === false ? null : $invoice),
            'blockReason' => $this->collectBlock($soId, $lines),
            'blockLabel'  => 'Not ready to hand over',
        ]);
    }

    /**
     * What is still owed on this order right now.
     *
     * Before the invoice exists there is nothing to read a balance from, so it is the
     * order total less what has been taken. Afterwards the invoice is the document that
     * gets chased and its balance is the answer.
     */
    private function collectBalance(int $soId, array $order, ?array $invoice): float
    {
        if ($invoice !== null) {
            return (float)$invoice['balance_due'];
        }

        return max(0.0, (float)$order['total_amount'] - \App\Services\PaymentType::paidOn($soId));
    }

    /**
     * Why this cannot be handed over yet, or null.
     *
     * Three things stop it, and all three are better said on the screen than discovered
     * by a button that bounces while a customer watches.
     */
    private function collectBlock(int $soId, array $lines): ?string
    {
        $pulled = 0.0;

        foreach ($lines as $l) {
            $pulled += max(0.0, (float)$l['qty_packed'] - (float)($l['qty_shipped'] ?? 0));
        }

        if ($pulled <= 0.0001) {
            return 'Nothing has been pulled for this order yet — it needs to come out to the '
                 . 'collection area and be scanned first.';
        }

        // The card rule, at the one moment it is easiest to act on: they are here.
        $payBlock = \App\Services\PaymentType::releaseBlock($soId);

        if ($payBlock !== null) {
            return $payBlock;
        }

        return \App\Services\StockAvailability::pickBlock($soId);
    }

    /**
     * Put a pull back on the rack.
     *
     * The other end of a collection that is not happening: the customer has not come,
     * or has cancelled over the phone, and the goods are standing outside Hannah\'s
     * office counted as gone. The order itself may still be perfectly alive — they are
     * coming next week — so this is deliberately not a cancel.
     *
     * Nothing is scanned back in. The system made the movements when the goods were
     * pulled and knows exactly what to reverse; asking somebody to scan their way back
     * to a number it already holds is a chance to get it wrong, not a check.
     */
    public function unpull(Request $request, Response $response, string $id = '0'): Response
    {
        $soId  = (int)$id;
        $order = $this->repo->findWithDetails($soId);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (!empty($order['collected_at'])) {
            Session::flash('error', 'That order has already been collected — it is with the customer.');

            return $response->redirect('/shipping/' . $soId . '/collect');
        }

        $returned = $this->repo->clearPull($soId);

        if ($returned === []) {
            Session::flash('error', 'Nothing is pulled on that order.');

            return $response->redirect('/shipping/' . $soId . '/collect');
        }

        (new \App\Services\StockService())->releaseOrderLoaded($soId, [
            'reference_num' => 'SO' . ($order['so_number'] ?? $soId),
            'notes'         => 'Pull returned to stock',
            'user_id'       => \App\Core\Auth::id(),
        ]);

        $what = implode(', ', array_map(
            static fn (array $r): string
                => rtrim(rtrim(number_format($r['qty'], 2), '0'), '.') . ' x ' . $r['name'],
            array_slice($returned, 0, 4)
        ));

        Session::flash('success', 'Back in stock: ' . $what . (count($returned) > 4 ? ' and more' : '')
            . '. Put it back on the rack — the count already says it is there. The order is '
            . 'still open and can be pulled again.');

        return $response->redirect('/shipping');
    }

    /**
     * Hand it over: invoice what was pulled, record who took it, open the receipt.
     *
     * All of it or none of it. A collection that invoiced and then failed to record who
     * took it is the exact gap this was built to close, so the stamp goes on inside the
     * same transaction that bills it.
     */
    public function collectOrder(Request $request, Response $response, string $id = '0'): Response
    {
        $soId  = (int)$id;
        $order = $this->repo->findWithDetails($soId);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        if (\App\Services\AccessScope::isRestricted()) {
            Session::flash('error', 'That isn\'t available for your account.');

            return $response->redirect('/sales-orders/' . $soId);
        }

        $name = trim((string)$request->post('collected_by_name', ''));

        if ($name === '') {
            Session::flash('error', 'Put the name of the person taking it on the order first.');

            return $response->redirect('/shipping/' . $soId . '/collect');
        }

        if (!empty($order['collected_at'])) {
            Session::flash('error', 'This order has already been collected.');

            return $response->redirect('/shipping/' . $soId . '/collect');
        }

        $block = $this->collectBlock($soId, $this->repo->getPickLines($soId));

        if ($block !== null) {
            Session::flash('error', $block);

            return $response->redirect('/shipping/' . $soId . '/collect');
        }

        $userId = (int)(\App\Core\Auth::id() ?? 0);

        try {
            $invoiceId = (new \App\Services\InvoiceService())->shipAndInvoice($soId, $userId, $_POST);

            $this->repo->recordCollection($soId, $name, $userId);
        } catch (\PDOException $e) {
            throw $e;
        } catch (\RuntimeException $e) {
            Session::flash('error', $e->getMessage());

            return $response->redirect('/shipping/' . $soId . '/collect');
        }

        Session::flash('success', 'Collected by ' . $name . '. Receipt is ready to print.');

        // Straight to the thing she prints and they sign.
        return $response->redirect('/invoices/' . $invoiceId . '/print');
    }

    /**
     * Record a freight shipment: the carrier that took it and the PRO number.
     *
     * Nothing to buy and nothing to print — the booking happens at Keubix. This is the
     * record of what left and on whose truck, which is what somebody needs when the
     * customer rings asking where the pallet is.
     */
    public function recordFreight(Request $request, Response $response, string $id = '0'): Response
    {
        $invoice = Database::selectOne(
            'SELECT id FROM invoices WHERE sales_order_id = ? ORDER BY id DESC LIMIT 1',
            [(int)$id]
        );

        if ($invoice === false) {
            Session::flash('error', 'Invoice the order first — the tracking belongs on the invoice.');

            return $response->redirect('/shipping/' . (int)$id . '/label');
        }

        $numbers   = trim((string)($_POST['tracking_number'] ?? ''));
        $carrierId = (int)($_POST['freight_carrier_id'] ?? 0);
        $carrier   = trim((string)($_POST['carrier_name'] ?? ''));

        // A carrier from the list wins; the free-text box is for the one-off nobody
        // wants to add to it. Either way a name is stored, so a shipment recorded
        // today still reads correctly if the carrier is retired next year.
        if ($carrierId > 0) {
            $chosen  = (new \App\Repositories\AdminRepository())->findFreightCarrier($carrierId);
            $carrier = $chosen === false ? $carrier : (string)$chosen['name'];
        }
        // Always a PRO. Offering the choice was a question with one sensible answer.
        $type    = 'pro';

        if ($numbers === '') {
            Session::flash('error', 'Enter the PRO number.');

            return $response->redirect('/shipping/' . (int)$id . '/label');
        }

        $stored = (new \App\Services\ShipmentNotificationService())->addTracking(
            (int)$invoice['id'],
            $numbers,
            null,
            (string)$type,
            $carrier !== '' ? $carrier : null,
            $carrierId > 0 ? $carrierId : null
        );

        Session::flash(
            $stored === [] ? 'error' : 'success',
            $stored === []
                ? 'Nothing recorded — those numbers are already on this shipment.'
                : count($stored) . ' ' . strtoupper((string)$type) . ' number(s) recorded'
                  . ($carrier !== '' ? ' against ' . $carrier : '') . '.'
        );

        return $response->redirect('/shipping/' . (int)$id . '/label');
    }

    public function createLabel(Request $request, Response $response, string $id = '0'): Response
    {
        if (\App\Repositories\FulfillmentRepository::orderIsManaged((int)$id)) {
            Session::flash('error','Use the fulfillment record. The legacy label action is invoice-based.');
            return $response->redirect('/shipping/fulfillments/order/' . (int)$id);
        }
        /*
         * Freight orders cannot buy a parcel label, whatever is posted.
         *
         * The form is gone from the screen, but a screen is not a lock: a stale tab, a
         * bookmark or a back button all still reach this. SO #15 collected nine FedEx
         * labels on a freight order exactly this way, before the form was taken away.
         */
        $mode = Database::selectOne(
            'SELECT COALESCE(v.ship_mode, \'other\') m FROM sales_orders s
             LEFT JOIN ship_via v ON v.id = s.ship_via_id WHERE s.id = ?',
            [(int)$id]
        )['m'] ?? 'other';

        if (in_array($mode, ['freight', 'pickup', 'delivery'], true)) {
            Session::flash('error', 'This order is not going by parcel — there is no FedEx label to make.');

            return $response->redirect('/shipping/' . (int)$id . '/label');
        }

        $invoiceId = (int)($_POST['invoice_id'] ?? 0);

        /*
         * Invoice it here if it has not been invoiced.
         *
         * Standing at the bench with a packed order, making the label IS the act of
         * sending it — the invoice is a consequence of that, not a separate decision
         * somebody wants to take first. Two buttons in sequence, where the first one
         * only exists to enable the second, is a step that teaches people to click
         * without reading.
         *
         * The quantity question is already settled by this point: the label screen
         * labels what was picked and packed, which is exactly what releasing invoices.
         * The gate still applies — an unpacked order cannot buy its way past it here.
         */
        if ($invoiceId <= 0) {
            $blocked = $this->repo->packGate((int)$id);

            if ($blocked !== null) {
                Session::flash('error', $blocked);

                return $response->redirect('/shipping/' . (int)$id . '/pack');
            }

            try {
                $invoiceId = (new \App\Services\InvoiceService())->shipAndInvoice(
                    (int)$id,
                    (int)(\App\Core\Auth::user()['id'] ?? 0),
                    $_POST
                );
            } catch (\PDOException $e) {
                // PDOException extends RuntimeException: without this a real
                // database error is swallowed by the catch below.
                throw $e;
            } catch (\RuntimeException $e) {
                Session::flash('error', 'Could not invoice it: ' . $e->getMessage());

                return $response->redirect('/shipping/' . (int)$id . '/label');
            }

            // Said out loud: the money moved even if the label then fails, and somebody
            // needs to know that rather than assume nothing happened.
            Session::flash('success', 'Invoiced. Now making the label…');
        }

        // Boxes typed on the bench, one row each. Rows with no weight are dropped rather
        // than sent as zero — an empty row is somebody adding a box and changing their
        // mind, not a parcel weighing nothing.
        $boxes = [];

        foreach ((array)($_POST['box'] ?? []) as $row) {
            $w = (float)($row['weight'] ?? 0);

            if ($w <= 0) {
                continue;
            }

            $boxes[] = [
                'weight' => $w,
                'length' => (float)($row['length'] ?? 0),
                'width'  => (float)($row['width'] ?? 0),
                'height' => (float)($row['height'] ?? 0),
            ];
        }

        $result = (new FedExShippingService())->createLabel($invoiceId, [
            'weight'   => (float)($_POST['weight'] ?? 0),
            'packages' => (int)($_POST['packages'] ?? 1),
            'service'  => (string)($_POST['service'] ?? 'FEDEX_GROUND'),
            'boxes'    => $boxes,
        ]);

        Session::flash($result['ok'] ? 'success' : 'error', $result['message']);

        return $response->redirect('/shipping/' . (int)$id . '/label');
    }

    /**
     * One scan at the packing bench.
     *
     * Checked against what was picked, not what was ordered: a deliberate short pick is
     * not a packing error, and flagging it as one would teach people to ignore the warning
     * that matters.
     */
    public function packScan(Request $request, Response $response, string $id = '0'): Response
    {
        $order = $this->repo->findWithDetails((int)$id);

        if (!$order) {
            return $response->json(['ok' => false, 'message' => 'Order not found.'], 404);
        }

        $code  = trim((string)$request->post('code', ''));
        $match = $this->repo->resolveScan($code);
        $lines = $this->repo->getPickLines((int)$id);

        if ($match === null) {
            return $response->json([
                'ok'      => false,
                'status'  => 'unknown',
                'message' => 'Not recognized: ' . $code,
            ]);
        }

        $product = $match['product'];
        $line    = $this->matchLine($lines, $product);

        if ($line === null) {
            // The error this whole screen exists to catch: something in the box that was
            // never on the order at all.
            return $response->json([
                'ok'      => false,
                'status'  => 'not_on_order',
                'message' => $product['name'] . ' is not on this order — take it out of the box.',
            ]);
        }

        $step = $match['is_case'] && (int)$product['units_per_case'] > 0
            ? (float)$product['units_per_case']
            : 1.0;

        $oneJob = \App\Services\ShipMode::scanIsPick($order['ship_mode'] ?? null);
        $pallet = \App\Services\ShipMode::isPallet($order['ship_mode'] ?? null);

        $packed = (float)$line['qty_packed'] + $step;

        /*
         * On a pallet, the scan IS the pick. Chip, 3 Dec 2026: the freight man loads the
         * pallet and scans what he puts on it — there is no earlier pick for this to be
         * checked against, and leaving qty_picked at zero would make every scan read as
         * "more in the box than was picked" and then invoice nothing.
         *
         * So what goes on the pallet is recorded as picked as well as packed, and what
         * is being counted towards is the ORDER rather than a pick that never happened.
         *
         * Set equal, not raised to the higher of the two. If the pull list pre-picked ten
         * and three went on the pallet, three is what left the building — keeping the ten
         * would invoice the customer for seven drums still on the rack.
         */
        $picked = $oneJob
            ? $packed
            : (float)$line['qty_picked'];

        $over = $packed > ($oneJob ? (float)$line['qty_ordered'] : $picked);

        $this->repo->setPacked((int)$line['id'], $packed, $line['pack_note']);

        $stockWarning = null;

        if ($oneJob) {
            $this->repo->setPicked((int)$line['id'], $picked, $line['pick_note'] ?? null);
            $this->repo->refreshPickStatus((int)$id, \App\Core\Auth::id());

            // What is on the pallet, or in the collection area, has left the rack.
            $stockWarning = $this->syncPalletStock((int)$id, $order);
        }

        $status = $this->repo->refreshPackStatus((int)$id, \App\Core\Auth::id());

        $n = fn(float $v) => rtrim(rtrim(number_format($v, 2), '0'), '.');

        return $response->json([
            'ok'          => !$over,
            'status'      => $over ? 'over' : 'ok',
            'line_id'     => (int)$line['id'],
            'product'     => $product['name'],
            'qty_packed'  => $packed,
            'qty_picked'  => $picked,
            'pack_status' => $status,
            'stock_warning' => $stockWarning,
            'message'     => $over
                ? ($oneJob
                    ? 'More ' . ($pallet ? 'on the pallet' : 'pulled') . ' than was ordered — '
                        . $n($packed) . ($pallet ? ' loaded, ' : ' pulled, ')
                        . $n((float)$line['qty_ordered']) . ' ordered'
                    : 'More in the box than was picked — ' . $n($packed) . ' packed, ' . $n($picked) . ' picked')
                : $product['name'],
        ]);
    }

    /** Correct a packed line by hand, for a label that will not scan. */
    public function packSetLine(Request $request, Response $response, string $id = '0'): Response
    {
        $lineId = (int)$request->post('line_id', 0);
        $qty    = (float)$request->post('qty', 0);
        $note   = trim((string)$request->post('note', '')) ?: null;

        $this->repo->setPacked($lineId, $qty, $note);

        /*
         * Same rule as the scan: on a pallet what is loaded is what was picked. Typing a
         * quantity in by hand is the same act as scanning it, for a drum whose label has
         * been scuffed off — so it has to move both numbers, or the order ends up packed
         * and unpicked and nothing can be invoiced.
         */
        $order = $this->repo->findWithDetails((int)$id);

        if ($order && \App\Services\ShipMode::scanIsPick($order['ship_mode'] ?? null)) {
            $this->repo->setPicked($lineId, $qty, null);
            $this->repo->refreshPickStatus((int)$id, \App\Core\Auth::id());

            $warning = $this->syncPalletStock((int)$id, $order);

            if ($warning !== null) {
                Session::flash('error', $warning);
            }
        }

        $this->repo->refreshPackStatus((int)$id, \App\Core\Auth::id());

        \App\Core\Session::flash('success', 'Line updated.');

        return $response->redirect('/shipping/' . (int)$id . '/pack');
    }

    /**
     * Confirm the whole order matches the pick, without scanning it.
     *
     * Scanning every case does not survive contact with pallet volume, and a pre-made
     * double box carries no barcode to scan in the first place. Refusing to offer this
     * would not produce more scanning — it would produce people typing quantities into
     * the per-line boxes until the screen let them past, which is the same act with
     * worse evidence and no record of what happened.
     *
     * Recorded as 'confirmed', never 'verified'. A person saying it is right is a real
     * check and worth having, but it is not a machine reading a barcode, and the two
     * must stay distinguishable afterwards.
     */
    public function packConfirmAll(Request $request, Response $response, string $id = '0'): Response
    {
        $orderId = (int)$id;
        $order   = $this->repo->findWithDetails($orderId);

        if (!$order) {
            return $this->view('errors.404', ['title' => 'Not Found'], 404);
        }

        /*
         * A pallet has no pick to confirm against, so confirming one means saying the
         * whole order went onto it. Without this the button refused every freight order
         * with "nothing has been picked" — true, and useless, because on a pallet order
         * nothing ever is until the scan happens.
         */
        if (\App\Services\ShipMode::scanIsPick($order['ship_mode'] ?? null)) {
            $this->repo->confirmPalletAsOrdered($orderId, \App\Core\Auth::id());

            // Confirming it is saying the goods went on the pallet, so the stock moves
            // for exactly the same reason a scan moves it.
            $warning = $this->syncPalletStock($orderId, $order);

            Session::flash(
                $warning === null ? 'success' : 'error',
                $warning ?? 'Confirmed as loaded — recorded without a scan, and the stock is out.'
            );

            return $response->redirect('/shipping');
        }

        $lines  = $this->repo->getPickLines($orderId);
        $picked = 0.0;

        foreach ($lines as $l) {
            $picked += (float)$l['qty_picked'];
        }

        if ($picked <= 0) {
            \App\Core\Session::flash('error', 'Nothing has been picked on this order yet.');

            return $response->redirect('/shipping/' . $orderId . '/pack');
        }

        $this->repo->confirmPackedAsPicked($orderId, \App\Core\Auth::id());

        \App\Core\Session::flash('success', 'Confirmed as packed — recorded without a scan.');

        return $response->redirect('/shipping');
    }

    /**
     * Seal a box that does not match the pick.
     *
     * Allowed, because refusing would just move the problem off the system — but it needs
     * a reason, and it is recorded as a mismatch rather than as verified.
     */
    public function packMismatch(Request $request, Response $response, string $id = '0'): Response
    {
        $note = trim((string)$request->post('pack_note', ''));

        if ($note === '') {
            \App\Core\Session::flash('error', 'Say why the box does not match the pick.');

            return $response->redirect('/shipping/' . (int)$id . '/pack');
        }

        $this->repo->recordPackMismatch((int)$id, $note, \App\Core\Auth::id());
        \App\Core\Session::flash('success', 'Recorded as a mismatch, with your note.');

        return $response->redirect('/shipping');
    }

    /**
     * Find a product on the order.
     *
     * By product_id first, then by the item text — imported lines often carry only
     * `quickbooks_item`, and an unlinked line would otherwise be impossible to scan.
     * Shared by picking and packing so the two cannot disagree about what is on an order.
     *
     * @param list<array<string,mixed>> $lines
     */
    private function matchLine(array $lines, array $product): ?array
    {
        foreach ($lines as $l) {
            if ($l['product_id'] !== null && (int)$l['product_id'] === (int)$product['id']) {
                return $l;
            }
        }

        $sku = strtoupper(trim((string)$product['sku']));

        if ($sku === '') {
            return null;
        }

        foreach ($lines as $l) {
            if ($l['product_id'] !== null) {
                continue;
            }

            $item = strtoupper(trim((string)($l['quickbooks_item'] ?? '')));

            // QuickBooks writes PARENT:CHILD, so compare the trailing segment too.
            $tail = str_contains($item, ':') ? substr($item, strrpos($item, ':') + 1) : $item;

            if ($item === $sku || $tail === $sku) {
                return $l;
            }
        }

        return null;
    }

    /** Set a line by hand — damaged label, or correcting an over-scan. */
    public function setLine(Request $request, Response $response, string $id = '0'): Response
    {
        $lineId = (int)$request->post('line_id', 0);
        $qty    = (float)$request->post('qty', 0);
        $note   = trim((string)$request->post('note', '')) ?: null;

        // Typing a quantity in by hand is the way round a scanner, so it is gated too.
        $pickBlock = \App\Services\StockAvailability::pickBlock((int)$id);

        if ($pickBlock !== null) {
            \App\Core\Session::flash('error', 'This order is not ready to pick. ' . $pickBlock);

            return $response->redirect('/sales-orders/' . (int)$id);
        }

        $this->repo->setPicked($lineId, $qty, $note);
        $status = $this->repo->refreshPickStatus((int)$id, \App\Core\Auth::id());

        \App\Core\Session::flash('success', 'Line updated.');

        return $response->redirect('/shipping/' . (int)$id . '/pick');
    }

    /**
     * Give somebody the job of ringing the customer, and say who got it.
     *
     * Assigned to the person who entered the order where there is one, because they are
     * the one who spoke to the customer about it. Falls back to the account's rep.
     *
     * Returns the name for the message, or null when there is nobody to assign it to —
     * which the caller says out loud rather than quietly dropping the job.
     */
    private function shortStockTask(int $soId, string $note): ?string
    {
        $order = \App\Core\Database::selectOne(
            'SELECT so.so_number, so.customer_id, so.created_by,
                    c.company_name,
                    sr.user_id AS rep_user_id
               FROM sales_orders so
          LEFT JOIN customers c   ON c.id = so.customer_id
          LEFT JOIN sales_reps sr ON sr.id = c.sales_rep_id
              WHERE so.id = ?',
            [$soId]
        );

        if ($order === false) {
            return null;
        }

        $assignTo = (int)($order['created_by'] ?? 0) ?: (int)($order['rep_user_id'] ?? 0);

        if ($assignTo <= 0) {
            return null;
        }

        $who = \App\Core\Database::selectOne(
            'SELECT first_name, last_name FROM users WHERE id = ? AND is_active = 1',
            [$assignTo]
        );

        if ($who === false) {
            return null;
        }

        /*
         * Urgent and due today. A customer waiting on goods we have already picked part
         * of is not a next-week job, and this is the one task in the system where the
         * delay is visible to the person paying us.
         */
        (new \App\Repositories\TaskRepository())->insert([
            ':title'          => 'Short on SO #' . $order['so_number'] . ' — ask about splitting',
            ':description'    => "The warehouse cannot fill this order in full.\n\n"
                               . 'They said: ' . $note . "\n\n"
                               . 'Ask the customer whether to split the shipment (they pay '
                               . 'freight twice) or hold the order until stock arrives, then '
                               . 'record the answer on the order. Nothing ships until you do.',
            ':status'         => 'open',
            ':priority'       => 'urgent',
            ':due_date'       => date('Y-m-d'),
            ':assigned_to'    => $assignTo,
            ':created_by'     => \App\Core\Auth::id(),
            ':customer_id'    => $order['customer_id'] ?: null,
            ':lead_id'        => null,
            ':opportunity_id' => null,
            ':quote_id'       => null,
            ':sales_order_id' => $soId,
        ]);

        return trim((string)$who['first_name'] . ' ' . (string)$who['last_name']);
    }

    /** "We don't have everything" — hand the order back to whoever owns it. */
    public function short(Request $request, Response $response, string $id = '0'): Response
    {
        $note = trim((string)$request->post('pick_note', ''));

        if ($note === '') {
            \App\Core\Session::flash('error', 'Say what is missing so someone can act on it.');
            return $response->redirect('/shipping/' . (int)$id . '/pick');
        }

        $this->repo->reportShort((int)$id, $note, \App\Core\Auth::id());

        /*
         * A flag on a queue is not a hand-off.
         *
         * This used to set pick_status = 'short' and send the picker back to the queue,
         * where the order sat with a badge on it. Nobody was told, so the only way the
         * customer ever got asked was somebody noticing the badge. The warehouse cannot
         * ring the customer and the sales person does not open the shipping queue, so
         * the report has to travel to a named person.
         */
        $owner = $this->shortStockTask((int)$id, $note);

        \App\Core\Session::flash(
            'success',
            $owner !== null
                ? 'Reported as short. ' . $owner . ' has been given the job of asking the '
                  . 'customer whether to split it or hold it. Nothing ships until they answer.'
                : 'Reported as short. Nothing on this order ships until somebody asks the '
                  . 'customer whether to split it or hold it — but this order has no owner '
                  . 'to give that job to, so tell the office.'
        );

        return $response->redirect('/shipping');
    }
}
