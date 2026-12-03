<?php ob_start();

$ship_via_options  = $ship_via_options  ?? [];
$tax_rates         = $tax_rates         ?? [];
$customer_messages = $customer_messages ?? [];
$reps              = $reps              ?? [];
$payment_terms     = $payment_terms     ?? [];
$users             = $users             ?? [];
$line_items        = $line_items        ?? [];
$stock             = $stock             ?? [];

$isLocked = in_array($so['status'], ['invoiced', 'cancelled']);
$isPaid   = $so['status'] === 'paid';

$statusBadge = [
    'draft'             => 'badge--neutral',
    'confirmed'         => 'badge--info',
    'processing'        => 'badge--info',
    'partially_shipped' => 'badge--warning',
    'paid'              => 'badge--success',
    'shipped'           => 'badge--success',
    'invoiced'          => 'badge--success',
    'cancelled'         => 'badge--neutral',
];
$statusLabel = [
    'draft'             => 'Draft',
    'confirmed'         => 'Confirmed',
    'processing'        => 'Processing',
    'partially_shipped' => 'Partially Shipped',
    'paid'              => 'Paid',
    'shipped'           => 'Shipped',
    'invoiced'          => 'Invoiced',
    'cancelled'         => 'Cancelled',
];

$defaultTaxId  = 0;
$defaultTaxPct = 0;
foreach ($tax_rates as $tr) {
    if ((int)$tr['id'] === (int)($so['tax_rate_id'] ?? 0)) {
        $defaultTaxId  = (int)$tr['id'];
        $defaultTaxPct = (float)$tr['rate'] * 100;
        break;
    }
}

$hasShipAddr = !empty($so['ship_address_1']);

function soLbl(): string { return 'font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem'; }
function soInp(): string { return 'width:100%;padding:.62rem .75rem;font-size:.95rem;font-family:inherit;background:#fff;color:#111;border:1px solid #d1d5db;border-radius:6px;box-sizing:border-box'; }
function soRO(): string  { return 'padding:.6rem .85rem;background:#f3f4f6;border:1px solid #e5e7eb;border-radius:6px;font-size:.95rem;min-height:2.4rem;color:#374151'; }
function soTh(): string  { return 'padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;white-space:nowrap;text-align:left'; }
?>
<?php if (\App\Services\FulfillmentPolicy::enabled()): ?><p><a class="btn btn--primary" href="<?= '/shipping/fulfillments/order/'.(int)$so['id'] ?>">Shipping &amp; Fulfillment</a></p><?php endif; ?>

<!-- Page header -->
<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem">
    <div>
        <a href="/sales-orders" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Sales Orders
        </a>
        <div style="display:flex;align-items:center;gap:.75rem;margin-top:.25rem">
            <h1 class="page-title">SO #<?= e($so['so_number']) ?></h1>
            <span class="badge <?= $statusBadge[$so['status']] ?? 'badge--neutral' ?>"><?= $statusLabel[$so['status']] ?? ucfirst($so['status']) ?></span>
            <?php
            /*
             * Where it came from, when that changes how it is treated. An Amazon order
             * ships immediately and is always urgent, so the tag has to be on the order
             * itself and not only in the queue — whoever opens it should not have to
             * infer that from a priority field.
             */
            $soChan = [
                'amazon'  => ['#fff7ed', '#fdba74', '#9a3412', 'AMAZON'],
                'website' => ['#eff6ff', '#bfdbfe', '#1d4ed8', 'WEBSITE'],
                'edi'     => ['#f5f3ff', '#ddd6fe', '#5b21b6', 'EDI'],
            ][$so['channel'] ?? 'direct'] ?? null;
            ?>
            <?php if ($soChan): ?>
                <span style="font-size:.7rem;font-weight:700;letter-spacing:.04em;padding:.2rem .5rem;
                             border-radius:4px;background:<?= $soChan[0] ?>;border:1px solid <?= $soChan[1] ?>;
                             color:<?= $soChan[2] ?>"><?= $soChan[3] ?></span>
                <?php if (!empty($so['channel_reference'])): ?>
                    <span style="font-size:.75rem;color:#9ca3af;font-family:monospace"><?= e($so['channel_reference']) ?></span>
                <?php endif; ?>
            <?php endif; ?>
        </div>
        <p class="page-subtitle"><a href="/customers/<?= (int)$so['customer_id'] ?>" class="link"><?= e($so['company_name']) ?></a></p>
    </div>
    <?php
    /*
     * A rep sells; they do not ship, invoice or take the money.
     *
     * Ship & Invoice was offered to everybody, on a draft, from the page a rep lands
     * on — one click from billing a customer for an order the warehouse had never
     * seen, skipping both gates. The routes behind it are guarded, but a button that
     * refuses you is still a button that should not be there.
     */
    $soRestricted = \App\Services\AccessScope::isRestricted();
    ?>
    <div style="display:flex;gap:.75rem;align-items:center;flex-wrap:wrap">
        <?php if (($so['status'] ?? '') === 'draft'): ?>
            <?php /* The thing to do with a draft, on the page people actually open.
                     It lived only on the edit form, which is not where anybody looks. */ ?>
            <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/submit" style="margin:0">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn--primary"
                        onclick="return confirm('Submit SO #<?= e($so['so_number']) ?> for shipping?')">
                    Submit for shipping
                </button>
            </form>
        <?php endif; ?>
        <?php $packBlock = $pack_block ?? null; ?>
        <?php if (!$isLocked && !$soRestricted && ($so['status'] ?? '') !== 'draft'): ?>
            <?php if ($packBlock === null): ?>
                <button class="btn btn--primary" onclick="document.getElementById('shipModal').style.display='flex'">Ship &amp; Invoice</button>
            <?php else: ?>
                <?php /* The gate refuses this already. Offering the button anyway and
                         letting it bounce teaches people that buttons lie — so say
                         what is missing, on the page, and link to the screen that
                         fixes it. Not in a title attribute: the bench is a tablet and
                         hover does not happen there. */ ?>
                <a href="/shipping/<?= (int)$so['id'] ?>/pick" class="btn btn--secondary">Pick &amp; pack first</a>
                <span style="font-size:.8rem;color:#92400e;max-width:26rem"><?= e($packBlock) ?></span>
            <?php endif; ?>
        <?php endif; ?>
        <?php if (!$soRestricted && in_array($so['status'], ['confirmed', 'processing', 'partially_shipped'])): ?>
            <button class="btn btn--success" onclick="document.getElementById('paymentModal').style.display='flex'">Collect Payment</button>
        <?php endif; ?>
        <a href="/sales-orders/<?= (int)$so['id'] ?>/print" target="_blank" class="btn btn--secondary">Print / PDF</a>
        <a href="/sales-orders/<?= (int)$so['id'] ?>/packing-slip" target="_blank" class="btn btn--secondary">Packing Slip</a>
        <button class="btn btn--secondary" onclick="document.getElementById('emailModal').style.display='flex'">Email</button>
    </div>
</div>

<?php
/*
 * The shortage banner. The one thing a shipping clerk opening this order must not have
 * to go looking for.
 *
 * Whether the order IS short is recomputed here — stock moves after an order is taken.
 * What the customer said about it is read off the order, because that was a conversation
 * and it does not change on its own.
 */
$shortLines = array_filter(
    $stock,
    fn (array $a) => $a['state'] === \App\Services\StockAvailability::SHORT
);
$shortDecision = $so['shortage_decision'] ?? null;

/*
 * Two ways an order is short, and the second one is the stronger.
 *
 * The stock records say what we think is on the shelf. A short report says what the
 * picker FOUND when they went to it — and with almost nothing counted yet, that is
 * routinely the only evidence there is. An order can be reported short while the stock
 * table says nothing at all, so the banner has to listen to both.
 */
$benchShort = ($so['pick_status'] ?? '') === 'short';
?>

<?php if ($shortLines !== [] || $benchShort): ?>
    <?php
    [$bannerBg, $bannerBorder, $bannerText, $bannerHead] = $shortDecision === null
        ? ['#fef2f2', '#fca5a5', '#7f1d1d',
           $benchShort
               ? 'The warehouse reported this order short — the customer has not been asked'
               : 'Short — and nobody has asked the customer yet']
        : ($shortDecision === 'split'
            ? ['#eff6ff', '#bfdbfe', '#1e3a5f', 'Short — the customer agreed to split the shipment']
            : ['#fffbeb', '#fcd34d', '#92400e', 'Short — the customer wants the order held']);
    ?>
    <div style="margin:0 0 1rem;border:1px solid <?= $bannerBorder ?>;border-radius:8px;background:<?= $bannerBg ?>;padding:.9rem 1.1rem;color:<?= $bannerText ?>">
        <strong style="font-size:.95rem"><?= e($bannerHead) ?></strong>

        <div style="font-size:.88rem;margin-top:.35rem">
            <?php if ($benchShort): ?>
                <?php /* The picker's own words, quoted. A paraphrase of "only 4 cases of
                         white, need 9" loses the part somebody has to read out on the
                         phone. */ ?>
                The warehouse went to the shelf and could not fill it<?php
                    if (!empty($so['pick_note'])): ?>:
                    <em>&ldquo;<?= e((string)$so['pick_note']) ?>&rdquo;</em><?php
                    else: ?>.<?php endif; ?>
            <?php else: ?>
                <?php /*
                 * Named, not counted. Chip, 2 Dec 2026: the banner used to say "2 lines
                 * cannot be filled" and left whoever read it to go and find out which —
                 * and you cannot ring a customer about "2 lines".
                 *
                 * Each one says how many are needed and how many are on the shelf,
                 * because that is the sentence the phone call is made of: "we have four
                 * of the nine".
                 */ ?>
                <div style="margin:.3rem 0 .1rem">
                    <?php foreach ($shortLines as $sl): ?>
                        <div style="padding:.2rem 0">
                            <strong><?= e((string)($sl['sku'] ?? '')) ?></strong>
                            <?= e((string)($sl['name'] ?? '')) ?>
                            &mdash; need <?= rtrim(rtrim(number_format((float)$sl['wanted'], 2), '0'), '.') ?>,
                            <?= (float)$sl['on_hand'] > 0
                                ? rtrim(rtrim(number_format((float)$sl['on_hand'], 2), '0'), '.') . ' on hand'
                                : 'none on hand' ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <?php if ($shortDecision === 'split'): ?>
                Ship what is here now; the rest follows when it arrives. The customer
                has agreed to pay freight twice.
            <?php elseif ($shortDecision === 'hold'): ?>
                <strong>Do not ship any of it</strong> until every item is in stock.
            <?php else: ?>
                <?php if ($benchShort): ?>
                    <strong>Nothing ships until the customer is asked</strong> whether to
                    split the shipment or hold it. Record their answer below.
                <?php else: ?>
                    <strong>Do not pick this order.</strong> Somebody has to ask the customer
                    whether to split the shipment or hold it, and record the answer on the
                    order first.
                <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if (!empty($so['shortage_note'])): ?>
            <div style="font-size:.86rem;margin-top:.4rem;padding:.4rem .6rem;background:rgba(255,255,255,.7);border-radius:5px">
                <?= e((string)$so['shortage_note']) ?>
            </div>
        <?php endif; ?>

        <?php if ($shortDecision !== null && !empty($so['shortage_decided_at'])): ?>
            <?php /* The date matters: an answer given three weeks ago about an item that
                     has still not arrived is worth asking again. */ ?>
            <div style="font-size:.8rem;margin-top:.35rem;opacity:.8">
                Recorded <?= date('M j, Y', strtotime((string)$so['shortage_decided_at'])) ?>.
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (($so['status'] ?? '') === 'draft'): ?>
    <?php /* A draft is invisible to the shipping queue, and nothing on this page used to
             say so. The order looks finished - it has a number, a customer and lines -
             so the natural reading of "it is not in shipping" is that shipping is
             broken. Saying it plainly, next to the button that fixes it, is the whole
             repair. Not a .alert, because those read as something going wrong; this is
             a normal state that just needs explaining. */ ?>
    <div style="border:1px solid #fcd34d;background:#fffbeb;border-radius:8px;padding:1rem 1.25rem;margin-bottom:1.25rem;display:flex;gap:.9rem;align-items:flex-start">
        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="#b45309" stroke-width="2" style="flex:none;margin-top:.1rem">
            <circle cx="12" cy="12" r="10"/><path stroke-linecap="round" d="M12 8v5m0 3h.01"/>
        </svg>
        <div style="font-size:.9rem;line-height:1.55;color:#78350f">
            <strong style="display:block;margin-bottom:.15rem">This is a draft. The warehouse cannot see it.</strong>
            It will not appear in the shipping queue, nothing can be picked or packed against
            it, and no one outside sales knows it exists. Press <strong>Submit for shipping</strong>
            above when it is ready to go.
        </div>
    </div>
<?php endif; ?>

<?php
    /* A website order's shipping was priced for the ZIP typed into the cart, but the buyer
       enters the real address on Square's page afterwards and can type a different one.
       When the order now ships somewhere other than where it was quoted, the charge may be
       wrong: say so before anyone ships it. Compared live, so correcting the address back
       clears it. */
    $webZip  = (string)($webCheckout['ship_zip'] ?? '');
    $shipZip = substr(preg_replace('/\D/', '', (string)($so['ship_zip'] ?? '')), 0, 5);
?>
<?php if ($webZip !== '' && $shipZip !== $webZip): ?>
    <div style="border:1px solid #fca5a5;background:#fef2f2;border-radius:8px;padding:1rem 1.25rem;margin-bottom:1.25rem">
        <div style="font-size:.9rem;line-height:1.55;color:#7f1d1d">
            <strong style="display:block;margin-bottom:.15rem">Shipping was quoted for a different ZIP. Check the charge before shipping.</strong>
            The customer was charged <?= money((float)$webCheckout['shipping_amount']) ?> for
            <?= e($webCheckout['shipping_name']) ?> to ZIP <strong><?= e($webZip) ?></strong>, but this order ships to
            <strong><?= $shipZip !== '' ? e($shipZip) : 'no ZIP' ?></strong>. Square let them enter a new
            address after the price was set.
        </div>
    </div>
<?php endif; ?>

<!-- Ship & Invoice Modal -->
<div id="shipModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:10px;padding:28px 32px;width:460px;max-width:95vw;box-shadow:0 8px 40px rgba(0,0,0,.25)">
        <h3 style="margin:0 0 6px;color:#222b59;font-size:1.1rem">Ship &amp; Invoice — SO #<?= e($so['so_number']) ?></h3>
        <p style="margin:0 0 18px;font-size:.85rem;color:#6b7280">Creates the invoice from this order<?= $isPaid ? ' (payment already collected — invoice will show paid)' : '' ?> and closes the sales order.</p>

            <?php
            // State what will actually be invoiced. Silence here is how a short pick turns
            // into a wrong invoice.
            $pickState  = $so['pick_status'] ?? 'not_started';
            $pickedQty  = 0.0;
            $orderedQty = 0.0;
            foreach ($line_items ?? [] as $pli) {
                $orderedQty += (float)($pli['qty_ordered'] ?? 0);
                $pickedQty  += (float)($pli['qty_picked'] ?? 0);
            }
            $n = fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.');
            ?>

            <?php if ($pickState === 'short'): ?>
                <div style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;border-radius:6px;padding:.7rem .85rem;margin-bottom:16px;font-size:.85rem">
                    <strong>Flagged short by shipping.</strong>
                    <?= !empty($so['pick_note']) ? '<br>"' . e($so['pick_note']) . '"' : '' ?>
                    <br>Only what was picked (<?= $n($pickedQty) ?> of <?= $n($orderedQty) ?>) will be
                    invoiced, and the order stays open for the rest.
                </div>
            <?php elseif ($pickState === 'in_progress'): ?>
                <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1d4ed8;border-radius:6px;padding:.7rem .85rem;margin-bottom:16px;font-size:.85rem">
                    <strong>Still being picked.</strong> Only the <?= $n($pickedQty) ?> picked so far
                    will be invoiced. Finish picking unless you mean to ship a partial.
                </div>
            <?php elseif ($pickState === 'not_started'): ?>
                <div style="background:#f9fafb;border:1px solid #e5e7eb;color:#6b7280;border-radius:6px;padding:.7rem .85rem;margin-bottom:16px;font-size:.85rem">
                    Not picked through the shipping station — the full ordered quantity will be
                    invoiced.
                    <a href="/shipping/<?= (int)$so['id'] ?>/pick" style="color:#0A3D91">Pick it first</a>
                    to verify what actually ships.
                </div>
            <?php else: ?>
                <div style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;border-radius:6px;padding:.7rem .85rem;margin-bottom:16px;font-size:.85rem">
                    <strong>Picked and verified</strong> — <?= $n($pickedQty) ?> of <?= $n($orderedQty) ?>
                    confirmed by scan.
                </div>
            <?php endif; ?>
        <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/ship">
        <?= csrf_field() ?>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">Ship Date</label>
                <input type="date" name="ship_date" value="<?= date('Y-m-d') ?>" required
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">
                    Tracking / PRO Number
                </label>
                <textarea name="tracking_number" rows="2"
                    placeholder="One per carton — paste several, separated by spaces or new lines"
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box;resize:vertical"></textarea>
                <div style="font-size:.75rem;color:#9ca3af;margin-top:4px">
                    Entered here rather than typed onto the invoice afterwards — it is already
                    known at the bench, and the customer is emailed from it.
                </div>
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">Number Type</label>
                <select name="tracking_type"
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
                    <option value="parcel">Parcel tracking (FedEx, UPS, USPS)</option>
                    <option value="pro">Freight PRO number</option>
                    <option value="bol">Bill of lading</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div style="margin-bottom:18px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">Ship Via</label>
                <input type="text" name="ship_via" value="<?= e($so['ship_via_name'] ?? '') ?>"
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end">
                <button type="button" onclick="document.getElementById('shipModal').style.display='none'"
                    style="padding:8px 18px;border:1px solid #d1d5db;border-radius:6px;background:#fff;cursor:pointer">Cancel</button>
                <button type="submit" style="padding:8px 20px;background:#222b59;color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer">Ship &amp; Create Invoice</button>
            </div>
        </form>
    </div>
</div>

<!-- Email Modal -->
<?php $emailUser = \App\Core\Auth::user(); ?>
<div id="emailModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:10px;padding:28px 32px;width:460px;max-width:95vw;box-shadow:0 8px 40px rgba(0,0,0,.25)">
        <h3 style="margin:0 0 18px;color:#222b59;font-size:1.1rem">Email Sales Order #<?= e($so['so_number']) ?></h3>
        <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/email">
        <?= csrf_field() ?>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">From</label>
                <input type="email" name="email_from" required value="<?= e($emailUser['email'] ?? '') ?>"
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">To</label>
                <input type="email" name="email_to" required value="<?= e($so['email'] ?? '') ?>"
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
            </div>
            <div style="margin-bottom:18px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">Note (optional)</label>
                <textarea name="email_note" rows="3"
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box;resize:vertical"></textarea>
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end">
                <button type="button" onclick="document.getElementById('emailModal').style.display='none'"
                    style="padding:8px 18px;border:1px solid #d1d5db;border-radius:6px;background:#fff;cursor:pointer">Cancel</button>
                <button type="submit" style="padding:8px 20px;background:#222b59;color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer">Send Email</button>
            </div>
        </form>
    </div>
</div>

<!-- Payment Modal -->
<div id="paymentModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.45);z-index:999;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:10px;padding:28px 32px;width:460px;max-width:95vw;box-shadow:0 8px 40px rgba(0,0,0,.25)">
        <h3 style="margin:0 0 18px;color:#222b59;font-size:1.1rem">Collect Payment — SO #<?= e($so['so_number']) ?></h3>
        <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/payment">
        <?= csrf_field() ?>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">Payment Method</label>
                <select name="payment_method" required style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box;background:#fff">
                    <option value="">— Select —</option>
                    <option value="credit_card">Credit Card</option>
                    <option value="check">Check</option>
                    <option value="ach">ACH / Wire</option>
                    <option value="cash">Cash</option>
                    <option value="other">Other</option>
                </select>
            </div>
            <div style="margin-bottom:14px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">Reference / Check # <span style="font-weight:400;color:#9ca3af">(optional)</span></label>
                <input type="text" name="payment_reference" placeholder="Check #, transaction ID, etc."
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
            </div>
            <div style="margin-bottom:20px">
                <label style="display:block;font-size:.82rem;font-weight:600;color:#374151;margin-bottom:4px">Amount</label>
                <input type="number" name="payment_amount" step="0.01" min="0.01" required
                    value="<?= number_format((float)$so['total_amount'], 2, '.', '') ?>"
                    style="width:100%;padding:8px 10px;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
            </div>
            <div style="display:flex;gap:10px;justify-content:flex-end">
                <button type="button" onclick="document.getElementById('paymentModal').style.display='none'"
                    style="padding:8px 18px;border:1px solid #d1d5db;border-radius:6px;background:#fff;cursor:pointer">Cancel</button>
                <button type="submit" style="padding:8px 20px;background:#16a34a;color:#fff;border:none;border-radius:6px;font-weight:600;cursor:pointer">Mark as Paid</button>
            </div>
        </form>
    </div>
</div>

<?php if ($isPaid): ?>
<div style="background:#dcfce7;border:1px solid #86efac;border-radius:8px;padding:.85rem 1.1rem;margin-bottom:1.25rem;display:flex;align-items:center;gap:.75rem">
    <svg width="18" height="18" fill="none" viewBox="0 0 24 24" stroke="#16a34a" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    <div style="font-size:.9rem;color:#15803d">
        <strong>Payment Collected</strong> —
        <?= ucwords(str_replace('_', ' ', $so['payment_method'] ?? '')) ?>
        <?php if ($so['payment_reference']): ?>&nbsp;&bull;&nbsp;Ref: <?= e($so['payment_reference']) ?><?php endif; ?>
        &nbsp;&bull;&nbsp;$<?= number_format((float)$so['payment_amount'], 2) ?>
        <?php if ($so['paid_at']): ?>&nbsp;&bull;&nbsp;<?= date('M j, Y g:i a', strtotime($so['paid_at'])) ?><?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- KPI row -->
<div class="kpi-row">
    <div class="kpi-card">
        <div class="kpi-card__label">Order Total</div>
        <div class="kpi-card__value" id="kpiTotal">$<?= number_format((float)$so['total_amount'], 2) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card__label">Order Date</div>
        <div class="kpi-card__value kpi-card__value--sm"><?= date('M j, Y', strtotime($so['order_date'])) ?></div>
    </div>
    <?php if ($so['requested_ship_date']): ?>
    <div class="kpi-card">
        <div class="kpi-card__label">Ship By</div>
        <div class="kpi-card__value kpi-card__value--sm"><?= date('M j, Y', strtotime($so['requested_ship_date'])) ?></div>
    </div>
    <?php endif; ?>
    <?php if ($so['ship_via_name']): ?>
    <div class="kpi-card">
        <div class="kpi-card__label">Ship Via</div>
        <div class="kpi-card__value kpi-card__value--sm"><?= e($so['ship_via_name']) ?></div>
    </div>
    <?php endif; ?>
</div>

<?php if (!$isLocked): ?>
<form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/edit" id="soForm">
<?= csrf_field() ?>
    <input type="hidden" name="customer_id" value="<?= (int)$so['customer_id'] ?>">

<?php
/*
 * Where the customer's answer gets recorded.
 *
 * Chip, 2 Dec 2026: the banner above said the order could not ship and then offered
 * nothing to do about it. This is the page everybody opens — the create form had the
 * split/hold choice and this one did not, so the only way to record an answer was to
 * have been the person who keyed the order in the first place.
 *
 * Opened on load when the order is already short, because the server knows that before
 * the page is drawn and should not make somebody tickle a quantity box to find out.
 */
$shortageDecision = $so['shortage_decision'] ?? null;
$shortageNote     = $so['shortage_note']     ?? null;
$shortageForced   = $benchShort;
$shortageOpen     = ($shortLines !== [] || $benchShort);
?>
<?php include BASE_PATH . '/app/Views/partials/stock_alert.php'; ?>
<?php endif; ?>

<div style="background:#fff;border:1px solid #d1d5db;border-radius:8px;box-shadow:0 1px 4px rgba(0,0,0,.08);font-family:inherit">

    <!-- Customer bar -->
    <div style="padding:.85rem 1.5rem;background:#f8f9fb;border-bottom:1px solid #d1d5db">
        <div style="display:flex;align-items:center;gap:1rem">
            <span style="<?= soLbl() ?>">Customer / Job</span>
            <a href="/customers/<?= (int)$so['customer_id'] ?>" style="font-size:1rem;font-weight:700;color:#0A3D91"><?= e($so['company_name']) ?></a>
        </div>
    </div>

    <!-- Header: SO title | Dates+Status | Bill To | Ship To -->
    <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #d1d5db;table-layout:fixed">
        <colgroup>
            <col style="width:200px">
            <col style="width:185px">
            <col>
            <col>
        </colgroup>
        <tr>
            <!-- SO title + number + Status -->
            <td style="padding:1.25rem 1.5rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="font-size:1.75rem;font-weight:700;color:#111;letter-spacing:-.02em;margin-bottom:1.25rem">Sales Order</div>
                <div style="<?= soLbl() ?>">S.O. No.</div>
                <div style="padding:.6rem .85rem;background:#f3f4f6;border:1px solid #d1d5db;border-radius:6px;font-size:1rem;font-weight:700;color:#374151;margin-bottom:.85rem"><?= e($so['so_number']) ?></div>
                <div style="<?= soLbl() ?>">Status</div>
                <?php if (!$isLocked): ?>
                    <select name="status" style="<?= soInp() ?>">
                        <?php foreach ([
                            'draft'             => 'Draft',
                            'confirmed'         => 'Confirmed',
                            'processing'        => 'Processing',
                            'partially_shipped' => 'Partially Shipped',
                            'shipped'           => 'Shipped',
                            'invoiced'          => 'Invoiced',
                            'cancelled'         => 'Cancelled',
                        ] as $val => $lbl): ?>
                            <option value="<?= $val ?>" <?= ($so['status'] ?? '') === $val ? 'selected' : '' ?>><?= $lbl ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <div style="<?= soRO() ?>"><?= $statusLabel[$so['status']] ?? ucfirst($so['status']) ?></div>
                <?php endif; ?>
            </td>

            <!-- Dates -->
            <td style="padding:1rem 1.25rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="<?= soLbl() ?>">Order Date</div>
                <?php if (!$isLocked): ?>
                    <input type="date" name="order_date" value="<?= e($so['order_date']) ?>" required style="<?= soInp() ?>;margin-bottom:.75rem">
                    <div style="<?= soLbl() ?>">Ship Date</div>
                    <input type="date" name="requested_ship_date" value="<?= e($so['requested_ship_date'] ?? '') ?>" style="<?= soInp() ?>">
                <?php else: ?>
                    <div style="<?= soRO() ?>;margin-bottom:.75rem"><?= date('M j, Y', strtotime($so['order_date'])) ?></div>
                    <?php if ($so['requested_ship_date']): ?>
                        <div style="<?= soLbl() ?>">Ship Date</div>
                        <div style="<?= soRO() ?>"><?= date('M j, Y', strtotime($so['requested_ship_date'])) ?></div>
                    <?php endif; ?>
                <?php endif; ?>
            </td>

            <!-- Bill To -->
            <td style="padding:1rem 1.25rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="<?= soLbl() ?>">Bill To</div>
                <div style="padding:.75rem 1rem;min-height:120px;background:#f8f9fb;border:1px solid #d1d5db;border-radius:6px;font-size:.9rem;line-height:1.8;color:#374151">
                    <strong><?= e($so['company_name']) ?></strong>
                    <?php if ($so['bill_address_1'] ?? ''): ?><br><?= e($so['bill_address_1']) ?><?php endif; ?>
                    <?php if ($so['bill_city'] ?? ''): ?>
                        <br><?= e($so['bill_city']) ?><?= ($so['bill_state'] ?? '') ? ', ' . e($so['bill_state']) : '' ?> <?= e($so['bill_zip'] ?? '') ?>
                    <?php endif; ?>
                    <?php if ($so['phone'] ?? ''): ?><br><span style="color:#9ca3af"><?= e($so['phone']) ?></span><?php endif; ?>
                </div>
            </td>

            <!-- Ship To -->
            <td style="padding:1rem 1.25rem;vertical-align:top">
                <?php if (!$isLocked): ?>
                    <div style="<?= soLbl() ?>;display:flex;align-items:center;gap:.5rem">
                        Ship To
                        <label style="font-size:.8rem;font-weight:600;text-transform:none;letter-spacing:0;display:inline-flex;align-items:center;gap:.3rem;cursor:pointer;color:#6b7280">
                            <input type="checkbox" id="sameAsBilling" <?= !$hasShipAddr ? 'checked' : '' ?>> Same as billing
                        </label>
                    </div>
                    <div id="shipSameBox" style="padding:.75rem 1rem;min-height:110px;background:#f8f9fb;border:1px solid #d1d5db;border-radius:6px;font-size:.9rem;color:#9ca3af;<?= $hasShipAddr ? 'display:none' : '' ?>">
                        Same as billing address
                    </div>
                    <div id="shipEditBox" style="<?= !$hasShipAddr ? 'display:none' : '' ?>">
                        <div style="display:flex;flex-direction:column;gap:.4rem;margin-top:.4rem">
                            <input type="text" name="ship_name"      value="<?= e($so['ship_name'] ?? '') ?>"      placeholder="Name / Attn"  style="<?= soInp() ?>">
                            <input type="text" name="ship_address_1" value="<?= e($so['ship_address_1'] ?? '') ?>" placeholder="Address"      style="<?= soInp() ?>">
                            <input type="text" name="ship_address_2" value="<?= e($so['ship_address_2'] ?? '') ?>" placeholder="Address 2"    style="<?= soInp() ?>">
                            <table width="100%" cellpadding="0" cellspacing="0"><tr>
                                <td style="padding-right:.3rem"><input type="text" name="ship_city"  value="<?= e($so['ship_city']  ?? '') ?>" placeholder="City" style="<?= soInp() ?>"></td>
                                <td style="width:48px;padding-right:.3rem"><input type="text" name="ship_state" value="<?= e($so['ship_state'] ?? '') ?>" placeholder="ST" maxlength="2" style="<?= soInp() ?>"></td>
                                <td style="width:85px"><input type="text" name="ship_zip" value="<?= e($so['ship_zip'] ?? '') ?>" placeholder="Zip" style="<?= soInp() ?>"></td>
                            </tr></table>
                            <input type="text" name="ship_phone" value="<?= e($so['ship_phone'] ?? '') ?>" placeholder="Phone" style="<?= soInp() ?>">
                        </div>
                    </div>
                <?php else: ?>
                    <div style="<?= soLbl() ?>">Ship To</div>
                    <div style="padding:.75rem 1rem;min-height:120px;background:#f8f9fb;border:1px solid #d1d5db;border-radius:6px;font-size:.9rem;line-height:1.8;color:#374151">
                        <?php
                        $sName  = $so['ship_name']      ?: $so['company_name'];
                        $sAddr1 = $so['ship_address_1'] ?: ($so['bill_address_1'] ?? '');
                        $sCity  = $so['ship_city']      ?: ($so['bill_city']  ?? '');
                        $sSt    = $so['ship_state']     ?: ($so['bill_state'] ?? '');
                        $sZip   = $so['ship_zip']       ?: ($so['bill_zip']   ?? '');
                        ?>
                        <strong><?= e($sName) ?></strong>
                        <?php if ($sAddr1): ?><br><?= e($sAddr1) ?><?php endif; ?>
                        <?php if ($sCity): ?><br><?= e($sCity) ?><?= $sSt ? ', ' . e($sSt) : '' ?> <?= e($sZip) ?><?php endif; ?>
                        <?php if (!$hasShipAddr): ?><br><span style="color:#9ca3af;font-size:.8rem">Same as billing</span><?php endif; ?>
                    </div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <!-- Meta row: PO · Ship Via · Rep · Processed By -->
    <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #d1d5db;background:#f8f9fb;table-layout:fixed">
        <tr>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:25%">
                <div style="<?= soLbl() ?>">P.O. No.</div>
                <?php if (!$isLocked): ?>
                    <input type="text" name="po_number" value="<?= e($so['po_number'] ?? '') ?>" maxlength="100" style="<?= soInp() ?>">
                <?php else: ?>
                    <div style="<?= soRO() ?>"><?= e($so['po_number'] ?? '—') ?></div>
                <?php endif; ?>

                <?php /*
                 * How this order is being paid for. Chip, 2 Dec 2026.
                 *
                 * Shown even when the order is locked, because this is the page somebody
                 * opens to ask why a card order has not gone to the warehouse. The reason
                 * is spelled out underneath rather than left to be worked out from a
                 * payment type and a total.
                 */ ?>
                <?php $soPayBlock = \App\Services\PaymentType::releaseBlock((int)$so['id']); ?>
                <div style="margin-top:.6rem">
                    <div style="<?= soLbl() ?>">Payment Type <span style="color:#b91c1c">*</span></div>
                    <?php if (!$isLocked): ?>
                        <select name="payment_term_id" required style="<?= soInp() ?>">
                            <option value="">— Select —</option>
                            <?php foreach ($payment_terms as $pt): ?>
                                <option value="<?= (int)$pt['id'] ?>" <?= (int)($so['payment_term_id'] ?? 0) === (int)$pt['id'] ? 'selected' : '' ?>><?= e($pt['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    <?php else: ?>
                        <div style="<?= soRO() ?>"><?= e($so['payment_term_name'] ?? 'Not recorded') ?></div>
                    <?php endif; ?>
                    <?php if ($soPayBlock !== null): ?>
                        <div style="margin-top:.4rem;padding:.5rem .65rem;background:#fef2f2;border:1px solid #fca5a5;
                                    border-radius:6px;color:#b91c1c;font-size:.78rem;line-height:1.35">
                            <strong>Not going to shipping yet.</strong><br><?= e($soPayBlock) ?>
                        </div>
                    <?php endif; ?>
                </div>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:25%">
                <div style="<?= soLbl() ?>">Ship Via</div>
                <?php if (!$isLocked): ?>
                    <?php /* data-mode carries the ship mode so the freight carrier
                             field below can show itself. The edit form already did
                             this; this page did not, which is the third time a field
                             has been added to create and edit and forgotten here. */ ?>
                    <select name="ship_via_id" style="<?= soInp() ?>">
                        <option value="" data-mode="">— Select —</option>
                        <?php foreach ($ship_via_options as $sv): ?>
                            <option value="<?= (int)$sv['id'] ?>" data-mode="<?= e($sv['ship_mode'] ?? 'other') ?>"
                                <?= (string)($so['ship_via_id'] ?? '') === (string)$sv['id'] ? 'selected' : '' ?>><?= e($sv['name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <div style="<?= soRO() ?>"><?= e($so['ship_via_name'] ?? '—') ?></div>
                <?php endif; ?>

                <?php if ($isLocked): ?>
                    <div style="margin-top:.6rem">
                        <div style="<?= soLbl() ?>">Priority</div>
                        <div style="<?= soRO() ?>"><?= ucfirst(e($so['priority'] ?? 'normal')) ?></div>
                    </div>
                <?php else: ?>
                <?php /*
                 * How urgent this one is, set where the order is written.
                 *
                 * The shipping queue can set it too — the clerk is often who finds out.
                 * It is here as well because sales sometimes know at the point of
                 * taking the order, and an Amazon order arrives urgent on its own:
                 * a marketplace deadline is not ours to negotiate.
                 */ ?>
                <?php $isMarketplace = ($so['channel'] ?? 'direct') === 'amazon'; ?>
                <?php if ($isMarketplace): ?>
                    <?php /* Not a choice. An Amazon order ships immediately, so the
                             priority is what the channel means rather than something
                             somebody sets — showing a dropdown would invite it to be
                             changed and the repository would only put it back. */ ?>
                    <div style="margin-top:.6rem">
                        <div style="<?= soLbl() ?>">Priority</div>
                        <div style="padding:.5rem .65rem;background:#fef2f2;border:1px solid #fca5a5;
                                    border-radius:6px;color:#b91c1c;font-weight:700;font-size:.9rem">
                            Urgent
                        </div>
                        <div style="font-size:.75rem;color:#6b7280;margin-top:.25rem">
                            Amazon orders ship immediately — always urgent.
                        </div>
                    </div>
                <?php else: ?>
                <div style="margin-top:.6rem">
                    <div style="<?= soLbl() ?>">Priority</div>
                    <select name="priority" style="<?= soInp() ?>">
                        <?php foreach (['normal' => 'Normal', 'high' => 'High', 'urgent' => 'Urgent'] as $pv => $pl): ?>
                            <option value="<?= $pv ?>" <?= ($so['priority'] ?? 'normal') === $pv ? 'selected' : '' ?>><?= $pl ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
                <?php endif; ?>
                <?php
                /*
                 * Who is taking the pallet. Ship Via above stops at "Freight", which is
                 * a method rather than a carrier - the carrier is Old Dominion. When a
                 * price is got by phone, this is where that name goes.
                 */
                $soFreightName = $so['freight_carrier_name'] ?? null;
                $soIsFreight   = ($so['ship_mode'] ?? '') === 'freight';
                ?>
                <?php if (!$isLocked): ?>
                    <div id="freightCarrierWrap" style="display:none;margin-top:.6rem">
                        <div style="<?= soLbl() ?>">Freight carrier</div>
                        <?php if (!empty($freight_carriers)): ?>
                            <select name="freight_carrier_id" style="<?= soInp() ?>">
                                <option value="">— Not chosen yet —</option>
                                <?php foreach ($freight_carriers as $fc): ?>
                                    <option value="<?= (int)$fc['id'] ?>"
                                        <?= (int)($so['freight_carrier_id'] ?? 0) === (int)$fc['id'] ? 'selected' : '' ?>><?= e($fc['name']) ?><?php
                                        if (!empty($fc['scac'])): ?> (<?= e($fc['scac']) ?>)<?php endif; ?></option>
                                <?php endforeach; ?>
                            </select>
                        <?php else: ?>
                            <div style="font-size:.78rem;color:#b45309">
                                No carriers yet — <a href="/admin/freight-carriers" style="color:#0A3D91">add them under Admin</a>.
                            </div>
                        <?php endif; ?>
                    </div>
                <?php elseif ($soIsFreight): ?>
                    <div style="margin-top:.6rem">
                        <div style="<?= soLbl() ?>">Freight carrier</div>
                        <div style="<?= soRO() ?>"><?= e($soFreightName ?? '—') ?></div>
                    </div>
                <?php endif; ?>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:25%">
                <div style="<?= soLbl() ?>">Rep</div>
                <?php if (!$isLocked): ?>
                    <select name="rep_id" style="<?= soInp() ?>">
                        <option value="">— None —</option>
                        <?php foreach ($reps as $rep): ?>
                            <option value="<?= (int)$rep['id'] ?>" <?= (string)($so['rep_id'] ?? '') === (string)$rep['id'] ? 'selected' : '' ?>><?= e($rep['last_name'] . ', ' . $rep['first_name']) ?><?= $rep['rep_code'] ? ' (' . e($rep['rep_code']) . ')' : '' ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <div style="<?= soRO() ?>"><?= ($so['rep_first'] ?? '') ? e($so['rep_first'] . ' ' . $so['rep_last']) : '—' ?></div>
                <?php endif; ?>
            </td>
            <td style="padding:.85rem 1.25rem;vertical-align:top;width:25%">
                <div style="<?= soLbl() ?>">Processed By</div>
                <?php if (!$isLocked): ?>
                    <select name="processed_by_id" style="<?= soInp() ?>">
                        <option value="">— None —</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= (int)$u['id'] ?>" <?= (string)($so['created_by'] ?? '') === (string)$u['id'] ? 'selected' : '' ?>><?= e($u['first_name'] . ' ' . $u['last_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <div style="<?= soRO() ?>"><?= e(trim(($so['created_first'] ?? '') . ' ' . ($so['created_last'] ?? '')) ?: '—') ?></div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <!-- Line Items -->
    <div style="border-bottom:2px solid #d1d5db">
        <?php if (!$isLocked): ?>
        <div style="display:flex;justify-content:flex-end;padding:.6rem 1rem;background:#f8f9fb;border-bottom:1px solid #d1d5db">
            <button type="button" class="btn btn--sm btn--secondary" id="addLineBtn">+ Add Line</button>
        </div>
        <?php endif; ?>
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.925rem">
                <colgroup>
                    <col style="width:155px">
                    <col>
                    <col style="width:88px">
                    <col style="width:65px">
                    <col style="width:120px">
                    <?php if (!$isLocked): ?><col style="width:72px"><?php endif; ?>
                    <col style="width:50px">
                    <col style="width:120px">
                    <?php if (!$isLocked): ?><col style="width:34px"><?php endif; ?>
                </colgroup>
                <thead>
                    <tr style="background:#f8f9fb;border-bottom:1px solid #d1d5db">
                        <th style="<?= soTh() ?>">Item</th>
                        <th style="<?= soTh() ?>">Description</th>
                        <th style="<?= soTh() ?>;text-align:right">Qty</th>
                        <th style="<?= soTh() ?>">U/M</th>
                        <th style="<?= soTh() ?>;text-align:right">Price Each</th>
                        <?php if (!$isLocked): ?><th style="<?= soTh() ?>;text-align:right">Disc %</th><?php endif; ?>
                        <th style="<?= soTh() ?>;text-align:center">Tax</th>
                        <th style="<?= soTh() ?>;text-align:right">Amount</th>
                        <?php if (!$isLocked): ?><th style="<?= soTh() ?>"></th><?php endif; ?>
                    </tr>
                </thead>
                <tbody id="lineBody">
                    <?php if ($isLocked): ?>
                        <?php if (empty($line_items)): ?>
                            <tr><td colspan="7" class="table__empty">No line items.</td></tr>
                        <?php else: ?>
                            <?php foreach ($line_items as $li): ?>
                            <tr style="border-bottom:1px solid #f3f4f6">
                                <td style="padding:.6rem .75rem;font-family:monospace;font-size:.875rem">
                                    <?php if ($li['product_id']): ?>
                                        <a href="/products/<?= (int)$li['product_id'] ?>" style="color:#0A3D91;font-weight:700"><?= e($li['sku'] ?? $li['quickbooks_item'] ?? '') ?></a>
                                    <?php else: ?>
                                        <span style="color:#6b7280"><?= e($li['quickbooks_item'] ?? '—') ?></span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:.6rem .75rem;font-size:.875rem;color:#374151">
                                    <?= e($li['description'] ?? $li['product_name'] ?? '') ?>
                                    <?php
                                    /* Today's stock for this line, so the clerk about to
                                       pick it is not relying on what was true when the
                                       order was taken. */
                                    $av = $stock[(int)$li['id']] ?? null;
                                    if ($av !== null && $av['state'] !== \App\Services\StockAvailability::NOT_STOCKED
                                        && $av['state'] !== \App\Services\StockAvailability::OK):
                                    ?>
                                        <div style="font-size:.74rem;font-weight:700;margin-top:.15rem;color:<?= \App\Services\StockAvailability::colour($av['state']) ?>">
                                            <?= e(\App\Services\StockAvailability::label($av['state'])) ?>
                                            <span style="font-weight:400">(<?= rtrim(rtrim(number_format($av['on_hand'], 2), '0'), '.') ?> on hand)</span>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:.6rem .75rem;text-align:right"><?= rtrim(rtrim(number_format((float)$li['qty_ordered'], 4), '0'), '.') ?></td>
                                <td style="padding:.6rem .75rem;font-size:.8rem;color:#6b7280"><?= e($li['uom_code'] ?? '') ?></td>
                                <td style="padding:.6rem .75rem;text-align:right">$<?= number_format((float)$li['unit_price'], 2) ?></td>
                                <td style="padding:.6rem .75rem;text-align:center;font-size:.8rem"><?= $li['taxable'] ? '✓' : '' ?></td>
                                <td style="padding:.6rem .75rem;text-align:right;font-family:monospace;font-weight:600">$<?= number_format((float)$li['line_total'], 2) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    <?php endif; ?>
                    <!-- Editable rows injected by JS when not locked -->
                </tbody>
                <tfoot>
                    <?php if ($isLocked): ?>
                        <?php if ((float)$so['discount_amount'] > 0): ?>
                        <tr>
                            <td colspan="6" style="padding:.5rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">Discount</td>
                            <td style="padding:.5rem .75rem;text-align:right;font-family:monospace;color:#ef4444">−$<?= number_format((float)$so['discount_amount'], 2) ?></td>
                        </tr>
                        <?php endif; ?>
                        <?php if ((float)$so['tax_amount'] > 0): ?>
                        <tr>
                            <td colspan="6" style="padding:.5rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">Tax <?= $so['tax_rate_name'] ? '(' . e($so['tax_rate_name']) . ')' : '' ?></td>
                            <td style="padding:.5rem .75rem;text-align:right;font-family:monospace">$<?= number_format((float)$so['tax_amount'], 2) ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr style="border-top:2px solid #d1d5db">
                            <td colspan="6" style="padding:.85rem .75rem;text-align:right;font-weight:700;font-size:1.05rem">Total</td>
                            <td style="padding:.85rem .75rem;text-align:right;font-family:monospace;font-weight:700;font-size:1.1rem">$<?= number_format((float)$so['total_amount'], 2) ?></td>
                        </tr>
                    <?php else: ?>
                        <tr style="border-top:1px solid #e5e7eb">
                            <td colspan="7" style="padding:.6rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">Subtotal</td>
                            <td style="padding:.6rem .75rem;text-align:right;font-family:monospace;font-weight:600" id="fSubtotal">$0.00</td>
                            <td></td>
                        </tr>
                        <tr id="fDiscRow" style="display:none">
                            <td colspan="7" style="padding:.4rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">Discount</td>
                            <td style="padding:.4rem .75rem;text-align:right;font-family:monospace;color:#ef4444" id="fDiscount"></td>
                            <td></td>
                        </tr>
                        <?php
                        /*
                         * Shipping belongs on the screen people actually use.
                         *
                         * This page is where an order is edited once it exists — the
                         * line rows are editable right here — so putting the shipping
                         * field only on create and edit meant there was nowhere to add
                         * freight to an order already placed, which is exactly when
                         * the carrier's price becomes known.
                         */
                        $soShipAmount = null;

                        foreach ($line_items as $li) {
                            if (($li['product_id'] ?? null) === null
                                && preg_match('~^\s*(shipping|handling|freight)~i', (string)($li['description'] ?? ''))) {
                                $soShipAmount = (float)($li['line_total'] ?? $li['unit_price'] ?? 0);
                                break;
                            }
                        }
                        ?>
                        <tr>
                            <td colspan="7" style="padding:.5rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">
                                Shipping &amp; handling
                            </td>
                            <td style="padding:.5rem .75rem;text-align:right">
                                <input type="number" name="shipping_amount" id="fShipAmount"
                                       step="0.01" min="0" placeholder="0.00"
                                       value="<?= $soShipAmount !== null ? number_format($soShipAmount, 2, '.', '') : '' ?>"
                                       style="width:100%;max-width:7.5rem;padding:.35rem .5rem;border:1px solid #d1d5db;
                                              border-radius:6px;font-family:monospace;text-align:right;font-size:.9rem">
                            </td>
                            <td></td>
                        </tr>
                        <tr>
                            <td colspan="7" style="padding:.7rem .75rem;text-align:right">
                                <label style="display:inline-flex;align-items:center;gap:.6rem;font-weight:600;color:#374151">
                                    Tax
                                    <select name="tax_rate_id" id="taxRateSelect" style="padding:.4rem .6rem;font-size:.875rem;border:1px solid #d1d5db;border-radius:6px;background:#fff">
                                        <option value="" data-rate="0">— None —</option>
                                        <?php foreach ($tax_rates as $tr): ?>
                                            <option value="<?= (int)$tr['id'] ?>" data-rate="<?= (float)$tr['rate'] * 100 ?>"
                                                <?= (int)$tr['id'] === $defaultTaxId ? 'selected' : '' ?>><?= e($tr['name']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </label>
                                <input type="hidden" name="tax_rate_pct" id="taxRatePct" value="<?= $defaultTaxPct ?>">
                            </td>
                            <td style="padding:.7rem .75rem;text-align:right;font-family:monospace;font-weight:600" id="fTax">$0.00</td>
                            <td></td>
                        </tr>
                        <tr style="border-top:2px solid #d1d5db">
                            <td colspan="7" style="padding:.85rem .75rem;text-align:right;font-weight:700;font-size:1.05rem">Total</td>
                            <td style="padding:.85rem .75rem;text-align:right;font-family:monospace;font-weight:700;font-size:1.1rem" id="fTotal">$0.00</td>
                            <td></td>
                        </tr>
                    <?php endif; ?>
                </tfoot>
            </table>
        </div>
    </div>

    <!-- Footer: Memo · Customer Message · Internal Notes -->
    <table width="100%" cellpadding="0" cellspacing="0">
        <tr valign="top">
            <td style="padding:1.25rem 1.5rem;width:34%;border-right:1px solid #e5e7eb">
                <div style="<?= soLbl() ?>">Memo</div>
                <?php if (!$isLocked): ?>
                    <textarea name="memo" rows="3" style="<?= soInp() ?>;resize:vertical"><?= e($so['memo'] ?? '') ?></textarea>
                <?php else: ?>
                    <div style="font-size:.9rem;color:#374151;line-height:1.6;min-height:2rem"><?= $so['memo'] ? nl2br(e($so['memo'])) : '<span style="color:#9ca3af">—</span>' ?></div>
                <?php endif; ?>
            </td>
            <td style="padding:1.25rem 1.5rem;width:33%;border-right:1px solid #e5e7eb">
                <div style="<?= soLbl() ?>">Customer Message</div>
                <?php if (!$isLocked): ?>
                    <select name="customer_message_id" style="<?= soInp() ?>">
                        <option value="">— None —</option>
                        <?php foreach ($customer_messages as $cm): ?>
                            <option value="<?= (int)$cm['id'] ?>" <?= (string)($so['customer_message_id'] ?? '') === (string)$cm['id'] ? 'selected' : '' ?>><?= e($cm['message']) ?></option>
                        <?php endforeach; ?>
                    </select>
                <?php else: ?>
                    <div style="font-size:.9rem;color:#374151;line-height:1.6;min-height:2rem"><?= $so['customer_message'] ? e($so['customer_message']) : '<span style="color:#9ca3af">—</span>' ?></div>
                <?php endif; ?>
            </td>
            <td style="padding:1.25rem 1.5rem;width:33%">
                <div style="<?= soLbl() ?>">Internal Notes</div>
                <?php if (!$isLocked): ?>
                    <textarea name="internal_notes" rows="3" style="<?= soInp() ?>;resize:vertical"><?= e($so['internal_notes'] ?? '') ?></textarea>
                <?php else: ?>
                    <div style="font-size:.9rem;color:#6b7280;line-height:1.6;min-height:2rem"><?= $so['internal_notes'] ? nl2br(e($so['internal_notes'])) : '<span style="color:#9ca3af">—</span>' ?></div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <?php if (!$isLocked): ?>
    <!-- Save bar -->
    <div style="display:flex;justify-content:flex-end;gap:.75rem;padding:1rem 1.5rem;background:#f8f9fb;border-top:1px solid #d1d5db">
        <a href="/sales-orders" class="btn btn--secondary">Cancel</a>
        <button type="submit" class="btn btn--primary">Save Order</button>
    </div>
    <?php endif; ?>

</div><!-- /so document -->

<?php if (!$isLocked): ?>
</form>

<script>
<?php
/*
 * The shipping line is edited in its own field, not as a row.
 *
 * Shown as both, it would be billed twice on save — once from the row and once from
 * the field, because the service replaces the shipping line from the field.
 */
$soGoodsLines = array_values(array_filter($line_items, fn (array $li) => !(
    ($li['product_id'] ?? null) === null
    && preg_match('~^\s*(shipping|handling|freight)~i', (string)($li['description'] ?? ''))
)));
?>
var EXISTING_LINES = <?= json_encode($soGoodsLines, JSON_HEX_TAG) ?>;
</script>

<script>
(function(){
    function fmt(n){return '$'+(parseFloat(n)||0).toFixed(2).replace(/\B(?=(\d{3})+(?!\d))/g,',');}
    function esc(s){return String(s||'').replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');}

    const INP  = 'width:100%;padding:.35rem .5rem;font-size:.9rem;font-family:inherit;background:#fff;border:1px solid #d1d5db;border-radius:5px;box-sizing:border-box';
    const INP_R= INP+';text-align:right';

    function addLine(d){
        d=d||{};
        const tr=document.createElement('tr');
        tr.className='so-line';
        tr.style.borderBottom='1px solid #e5e7eb';
        tr.innerHTML=`
            <td style="padding:.3rem .4rem;vertical-align:middle;position:relative">
                <input type="hidden" name="line_product_id[]" class="f-pid" value="${esc(d.product_id||'')}">
                <input type="text" name="line_item[]" value="${esc(d.sku||d.quickbooks_item||'')}" class="f-code" placeholder="Item" autocomplete="off" style="${INP}">
                <div class="f-drop" style="display:none;position:absolute;top:100%;left:0;min-width:440px;z-index:9999;margin-top:1px;background:#fff;border:1px solid #c8c8c8;border-radius:6px;box-shadow:0 8px 28px rgba(0,0,0,.18);max-height:300px;overflow-y:auto"></div>
                <!-- Stock verdict for this line, filled in by the shortage lookup. The
                     create form has had one of these since the alert was built; this
                     page did not, so the banner named a count and the rows said nothing. -->
                <div class="f-stock" style="margin-top:.15rem;min-height:1em"></div>
            </td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="text" name="line_desc[]" value="${esc(d.description||d.product_name||'')}" class="f-desc" placeholder="Description" style="${INP}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="number" name="line_qty[]"      value="${d.qty_ordered!=null?parseFloat(d.qty_ordered):1}" class="f-qty f-calc" step="0.01" min="0" style="${INP_R}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="text"   name="line_uom[]"      value="${esc(d.uom_code||'')}" class="f-uom" maxlength="10" style="${INP}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="number" name="line_price[]"    value="${d.unit_price!=null?parseFloat(d.unit_price).toFixed(2):''}" class="f-price f-calc" step="0.01" min="0" placeholder="0.00" style="${INP_R}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="number" name="line_discount[]" value="${d.discount_pct!=null?d.discount_pct:0}" class="f-disc f-calc" step="any" min="0" max="100" style="${INP_R}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle;text-align:center"><input type="checkbox" name="line_taxable[]" value="1" class="f-tax f-calc" ${d.taxable==1?'checked':''}></td>
            <td style="padding:.3rem .75rem;vertical-align:middle;text-align:right;font-family:monospace;font-weight:600" class="f-total">$0.00</td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><button type="button" class="so-del-btn" title="Remove" style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:#9ca3af;line-height:1;padding:0 .3rem;border-radius:4px">&times;</button></td>`;
        document.getElementById('lineBody').appendChild(tr);
        recalcRow(tr); bindRow(tr);
    }

    function recalcRow(tr){
        const q=parseFloat(tr.querySelector('.f-qty').value)||0;
        const p=parseFloat(tr.querySelector('.f-price').value)||0;
        const d=parseFloat(tr.querySelector('.f-disc').value)||0;
        tr.querySelector('.f-total').textContent=fmt(q*p*(1-d/100));
    }
    function recalcAll(){
        let sub=0,disc=0,taxable=0;
        document.querySelectorAll('.so-line').forEach(tr=>{
            const q=parseFloat(tr.querySelector('.f-qty').value)||0;
            const p=parseFloat(tr.querySelector('.f-price').value)||0;
            const d=parseFloat(tr.querySelector('.f-disc').value)||0;
            const gross=q*p,da=gross*d/100,net=gross-da;
            sub+=gross;disc+=da;
            if(tr.querySelector('.f-tax').checked) taxable+=net;
        });
        const rate=parseFloat(document.getElementById('taxRatePct').value)||0;
        const taxAmt=taxable*rate/100;
        document.getElementById('fSubtotal').textContent=fmt(sub);
        const dr=document.getElementById('fDiscRow');
        dr.style.display=disc>0?'':'none';
        if(disc>0) document.getElementById('fDiscount').textContent='−'+fmt(disc);
        document.getElementById('fTax').textContent=fmt(taxAmt);
        const shipEl=document.getElementById('fShipAmount');
        const ship=shipEl?(parseFloat(shipEl.value)||0):0;
        const total=sub-disc+taxAmt+ship;
        document.getElementById('fTotal').textContent=fmt(total);
        document.getElementById('kpiTotal').textContent=fmt(total);
    }
    function bindRow(tr){
        tr.querySelectorAll('.f-calc').forEach(el=>{
            el.addEventListener('input',()=>{recalcRow(tr);recalcAll();});
            el.addEventListener('change',()=>{recalcRow(tr);recalcAll();});
        });
        tr.querySelector('.so-del-btn').addEventListener('click',()=>{tr.remove();recalcAll();});
        const codeEl=tr.querySelector('.f-code'),dropEl=tr.querySelector('.f-drop');
        let timer;
        codeEl.addEventListener('input',function(){
            clearTimeout(timer);
            const q=this.value.trim();
            if(!q){dropEl.style.display='none';return;}
            timer=setTimeout(()=>{
                fetch('/products/autocomplete?q='+encodeURIComponent(q))
                    .then(r=>r.json()).then(items=>showDrop(items,dropEl,tr)).catch(()=>{});
            },220);
        });
        codeEl.addEventListener('blur',()=>setTimeout(()=>{dropEl.style.display='none';},180));
    }
    function showDrop(items,dropEl,tr){
        dropEl.innerHTML='';
        if(!items||!items.length){dropEl.style.display='none';return;}
        items.forEach(p=>{
            const d=document.createElement('div');
            d.style.cssText='display:flex;align-items:baseline;gap:.75rem;padding:.6rem 1rem;cursor:pointer;border-bottom:1px solid #eee;font-size:.9rem;color:#111';
            d.innerHTML=`<span style="font-weight:700;font-family:monospace;color:#0A3D91;min-width:110px;flex-shrink:0">${esc(p.sku||p.quickbooks_item)}</span>`+
                `<span style="flex:1;color:#222">${esc(p.name||'')}</span>`+
                (p.price?`<span style="margin-left:auto;color:#6b7280;font-size:.85rem">${fmt(p.price)}</span>`:'');
            d.addEventListener('mouseover',()=>d.style.background='#f0f4ff');
            d.addEventListener('mouseout', ()=>d.style.background='');
            d.addEventListener('mousedown',e=>{
                e.preventDefault();
                tr.querySelector('.f-code').value=p.sku||p.quickbooks_item;
                tr.querySelector('.f-pid').value=p.id;
                tr.querySelector('.f-desc').value=p.name||'';
                if(p.price) tr.querySelector('.f-price').value=parseFloat(p.price).toFixed(2);
                dropEl.style.display='none';
                recalcRow(tr);recalcAll();
                tr.querySelector('.f-qty').focus();
            });
            dropEl.appendChild(d);
        });
        dropEl.style.display='block';
    }

    document.getElementById('taxRateSelect').addEventListener('change',function(){
        document.getElementById('taxRatePct').value=this.options[this.selectedIndex].dataset.rate||0;
        recalcAll();
    });
    document.getElementById('addLineBtn').addEventListener('click',()=>addLine());

    /*
     * Typing a freight figure has to move the total.
     *
     * The total already added the field in, but nothing told it to recalculate when
     * the field changed — so the number sat there while the figure above it did not,
     * which reads as the order refusing the amount rather than the screen not having
     * noticed.
     */
    (function(){
        const ship=document.getElementById('fShipAmount');
        if(ship) ship.addEventListener('input',recalcAll);
    }());

    const sameCb=document.getElementById('sameAsBilling');
    sameCb.addEventListener('change',function(){
        document.getElementById('shipEditBox').style.display=this.checked?'none':'block';
        document.getElementById('shipSameBox').style.display=this.checked?'block':'none';
    });

    if(EXISTING_LINES && EXISTING_LINES.length){
        EXISTING_LINES.forEach(l=>addLine(l));
    } else {
        addLine();addLine();addLine();
    }
    recalcAll();
})();
</script>
<?php endif; ?>

<?php
// ---------------------------------------------------------------- Digital Job Binder
// Helpers are guarded and jb-prefixed: two views declaring the same function name in one
// request is a fatal error, and there is no global fileSize().
if (!function_exists('jbFileSize')) {
    function jbFileSize(?int $bytes): string {
        if (!$bytes) return '';
        $u = ['B','KB','MB','GB']; $i = 0;
        while ($bytes >= 1024 && $i < 3) { $bytes /= 1024; $i++; }
        return round($bytes, $i ? 1 : 0) . ' ' . $u[$i];
    }
}
if (!function_exists('jbIsImage')) {
    function jbIsImage(?string $mime, string $path): bool {
        if ($mime && str_starts_with($mime, 'image/')) return true;
        return in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), ['png','jpg','jpeg','gif','webp'], true);
    }
}
if (!function_exists('jbSourceLabel')) {
    function jbSourceLabel(?string $s): string {
        return [
            'internal'        => 'internally',
            'customer_email'  => 'by email',
            'customer_phone'  => 'by phone',
            'customer_portal' => 'via the portal',
        ][$s] ?? '';
    }
}

// Named uniquely and guarded: two views defining the same function in one request is a
// fatal error, and there is no global fileSize() to lean on.
if (!function_exists('jbDocType')) {
    function jbDocType(string $t): string
    {
        return \App\Services\JobDocumentService::TYPES[$t] ?? 'Document';
    }
}

if (!function_exists('jbFileSize')) {
    function jbFileSize(int $bytes): string
    {
        if ($bytes >= 1048576) return round($bytes / 1048576, 1) . ' MB';
        if ($bytes >= 1024)    return round($bytes / 1024) . ' KB';
        return $bytes . ' B';
    }
}

$jbInp = 'width:100%;padding:.5rem .65rem;font-size:.9rem;font-family:inherit;border:1px solid #d1d5db;'
       . 'border-radius:5px;box-sizing:border-box;background:#fff;color:#111';
?>

<!--
    Jump links.

    This page runs to well over a thousand lines and the binder sits past the line items,
    so Documents was invisible unless you knew to scroll - which read as "we never built
    it". Counts are shown so an empty section is obvious without going there.
-->
<div style="margin-top:1.5rem;padding:.6rem .9rem;background:#f8fafc;border:1px solid #e5e7eb;border-radius:6px;
            font-size:.82rem;color:#6b7280">
    <span style="font-weight:700;text-transform:uppercase;letter-spacing:.06em;font-size:.75rem">On this job</span>
    <span style="margin:0 .5rem;color:#d1d5db">|</span>
    <a href="#documents" style="color:#0A3D91;font-weight:600;text-decoration:none">Documents</a>
    <span style="color:#9ca3af">(<?= count($jobDocuments ?? []) ?>)</span>
    <span style="margin:0 .5rem;color:#d1d5db">·</span>
    <a href="#notes" style="color:#0A3D91;font-weight:600;text-decoration:none">Notes</a>
    <span style="color:#9ca3af">(<?= count($jobNotes ?? []) ?>)</span>
    <?php if (!empty($qaChecklist)): ?>
        <span style="margin:0 .5rem;color:#d1d5db">·</span>
        <a href="#qa" style="color:#0A3D91;font-weight:600;text-decoration:none">Quality</a>
    <?php endif; ?>
    <span style="margin:0 .5rem;color:#d1d5db">·</span>
    <a href="#artwork" style="color:#0A3D91;font-weight:600;text-decoration:none">Artwork</a>
    <span style="color:#9ca3af">(<?= count($artwork ?? []) ?>)</span>
</div>

<!-- Job documents — the customer's PO and the rest of the paperwork -->
<div id="documents" style="margin-top:1.5rem">
    <div style="display:block;border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:1rem">
        <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
            Documents
        </span>
        <?php if (!empty($jobDocuments)): ?>
            <span style="font-size:.78rem;color:#9ca3af">
                &nbsp;— <?= count($jobDocuments) ?> on file
            </span>
        <?php endif; ?>
    </div>

    <?php if (empty($jobDocuments)): ?>
        <p style="color:#9ca3af;font-size:.9rem;margin:0 0 1rem">
            Nothing filed yet. The customer's PO belongs here — it stays with this job for
            good, and is still one click from the invoice long after the order is closed.
        </p>
    <?php else: ?>
        <table style="width:100%;border-collapse:collapse;margin-bottom:1rem">
            <?php foreach ($jobDocuments as $jd): ?>
                <?php
                $isPo = $jd['doc_type'] === 'customer_po';
                $td   = 'padding:.6rem .5rem;border-bottom:1px solid #f3f4f6;vertical-align:top';
                ?>
                <tr>
                    <td style="<?= $td ?>;width:8.5rem">
                        <span class="badge <?= $isPo ? 'badge--info' : 'badge--neutral' ?>">
                            <?= e(jbDocType($jd['doc_type'])) ?>
                        </span>
                    </td>
                    <td style="<?= $td ?>">
                        <a href="<?= e($jd['file_path']) ?>" target="_blank" rel="noopener"
                           style="color:#0A3D91;font-weight:600;font-size:.92rem;text-decoration:none">
                            <?= e($jd['reference_num'] ?: ($jd['title'] ?: $jd['file_name'])) ?>
                        </a>
                        <?php if ($jd['reference_num'] && $jd['title']): ?>
                            <span style="color:#6b7280;font-size:.85rem"> — <?= e($jd['title']) ?></span>
                        <?php endif; ?>
                        <div style="font-size:.78rem;color:#9ca3af;margin-top:.15rem">
                            <?= e($jd['file_name']) ?><?= $jd['file_size'] ? ' · ' . jbFileSize((int)$jd['file_size']) : '' ?>
                        </div>
                        <?php if (!empty($jd['notes'])): ?>
                            <div style="font-size:.82rem;color:#6b7280;margin-top:.2rem"><?= e($jd['notes']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="<?= $td ?>;width:11rem;font-size:.78rem;color:#9ca3af;text-align:right">
                        <?= date('M j, Y', strtotime($jd['created_at'])) ?>
                        <?php if (!empty($jd['uploaded_by_name'])): ?>
                            <div><?= e($jd['uploaded_by_name']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="<?= $td ?>;width:5rem;text-align:right">
                        <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/documents/<?= (int)$jd['id'] ?>/remove"
                              onsubmit="return confirm('Take this off the binder? The file is kept.')" style="margin:0">
                            <?= csrf_field() ?>
                            <button type="submit" style="background:none;border:none;padding:0;cursor:pointer;color:#9ca3af;
                                                         font-size:.75rem;text-decoration:underline">Remove</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    <?php endif; ?>

    <!-- File a document -->
    <div class="card" style="padding:1.25rem;background:#f8fafc">
        <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.8rem">
            File a document
        </div>
        <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/documents" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <table style="width:100%;border-collapse:collapse">
                <tr>
                    <td style="padding:.3rem .6rem .3rem 0;font-size:.85rem;color:#6b7280;width:7rem">Kind</td>
                    <td style="padding:.3rem 0;width:40%">
                        <select name="doc_type" style="<?= $jbInp ?>">
                            <?php foreach (\App\Services\JobDocumentService::TYPES as $typeKey => $typeLabel): ?>
                                <option value="<?= e($typeKey) ?>"><?= e($typeLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td style="padding:.3rem .6rem .3rem 1rem;font-size:.85rem;color:#6b7280;width:7rem">PO / reference</td>
                    <td style="padding:.3rem 0">
                        <input type="text" name="reference_num" maxlength="100"
                               placeholder="The customer's PO number"
                               value="<?= e($so['po_number'] ?? '') ?>" style="<?= $jbInp ?>">
                    </td>
                </tr>
                <tr>
                    <td style="padding:.3rem .6rem .3rem 0;font-size:.85rem;color:#6b7280">File</td>
                    <td style="padding:.3rem 0"><input type="file" name="document_file[]" multiple required
                               data-drop="Drop the paperwork here" style="font-size:.9rem"></td>
                    <td style="padding:.3rem .6rem .3rem 1rem;font-size:.85rem;color:#6b7280">Notes</td>
                    <td style="padding:.3rem 0">
                        <input type="text" name="notes" maxlength="500" placeholder="Optional" style="<?= $jbInp ?>">
                    </td>
                </tr>
            </table>
            <div style="text-align:right;margin-top:.8rem">
                <button type="submit" class="btn btn--primary">File on Binder</button>
            </div>
        </form>
        <div style="font-size:.75rem;color:#9ca3af;margin-top:.7rem">
            Accepted: PDF, images, Office files, email files — up to 20 MB.
            A customer PO needs its number, because that is what people search by later.
        </div>
    </div>
</div>

<!-- What happened on the job -->
<div id="notes" style="margin-top:1.5rem">
    <div style="display:block;border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:1rem">
        <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
            Job notes
        </span>
        <?php if (!empty($jobNotes)): ?>
            <span style="font-size:.78rem;color:#9ca3af">&nbsp;— <?= count($jobNotes) ?></span>
        <?php endif; ?>
    </div>

    <div class="card" style="padding:1.1rem 1.25rem;margin-bottom:1rem;background:#f8fafc">
        <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/notes">
            <?= csrf_field() ?>
            <table style="width:100%;border-collapse:separate;border-spacing:.5rem 0;margin:0 -.5rem">
                <tr>
                    <td style="width:11rem;vertical-align:top">
                        <select name="note_type" style="<?= $jbInp ?>">
                            <?php foreach ($noteTypes as $ntKey => $ntLabel): ?>
                                <option value="<?= e($ntKey) ?>"><?= e($ntLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                    <td>
                        <textarea name="body" rows="2" required
                                  placeholder="What happened? e.g. color mixed twice, second batch used for the last 3 cases"
                                  style="<?= $jbInp ?>;resize:vertical"></textarea>
                    </td>
                    <td style="width:8rem;vertical-align:top">
                        <button type="submit" class="btn btn--primary" style="width:100%">Add Note</button>
                    </td>
                </tr>
            </table>
        </form>
        <div style="font-size:.75rem;color:#9ca3af;margin-top:.6rem">
            Notes cannot be edited or deleted once saved. A job history that can be quietly
            changed is not a history.
        </div>
    </div>

    <?php if (empty($jobNotes)): ?>
        <p style="color:#9ca3af;font-size:.9rem;margin:0 0 1rem">
            Nothing recorded yet.
        </p>
    <?php else: ?>
        <?php foreach ($jobNotes as $jn): ?>
            <?php
            $ntColour = [
                'production' => ['#eff6ff', '#bfdbfe', '#1d4ed8'],
                'quality'    => ['#fffbeb', '#fcd34d', '#92400e'],
                'customer'   => ['#f0fdf4', '#bbf7d0', '#166534'],
                'general'    => ['#f8f9fb', '#e5e7eb', '#6b7280'],
            ][$jn['note_type']] ?? ['#f8f9fb', '#e5e7eb', '#6b7280'];
            ?>
            <div style="border-left:3px solid <?= $ntColour[1] ?>;background:#fff;border:1px solid #e5e7eb;
                        border-left-width:3px;border-radius:0 6px 6px 0;padding:.75rem 1rem;margin-bottom:.6rem">
                <div style="display:flex;justify-content:space-between;align-items:baseline;margin-bottom:.3rem">
                    <span style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;
                                 padding:.1rem .45rem;border-radius:3px;
                                 background:<?= $ntColour[0] ?>;color:<?= $ntColour[2] ?>">
                        <?= e($noteTypes[$jn['note_type']] ?? $jn['note_type']) ?>
                    </span>
                    <span style="font-size:.76rem;color:#9ca3af">
                        <?= e($jn['author'] ?: 'Unknown') ?> · <?= date('j M Y, g:ia', strtotime($jn['created_at'])) ?>
                    </span>
                </div>
                <div style="font-size:.92rem;white-space:pre-wrap"><?= e($jn['body']) ?></div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>

<?php /*
 * Quality checks: shown only when somebody has defined some.
 *
 * Chip, 3 Dec 2026, asked what this was for and then answered it: "We really don't do
 * anything. Stencils get approved but there is no color involved so we don't need that.
 * Paint is paint... I can't think of anything we do that needs quality control for an
 * order."
 *
 * So the panel goes. It used to explain itself on every single job — a paragraph about
 * why it was empty, on a page where it will always be empty, which is a worse answer
 * than no panel at all. The stencil approval he mentions is a different thing and
 * already has its own place: Artwork, below, with its proofs and sign-off.
 *
 * Deliberately conditional rather than deleted. The checks, the admin screen and the
 * results table all stay exactly as they are, so if a reason ever appears — a customer
 * who demands a signed check sheet, a spec job — adding one check under Admin > Quality
 * Checks brings the section back on every order, with no code change.
 */ ?>
<?php if (!empty($qaChecklist)): ?>
<!-- Quality checks -->
<div id="qa" style="margin-top:1.5rem">
    <div style="display:block;border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:1rem">
        <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
            Quality checks
        </span>
        <?php if (($qaSummary['total'] ?? 0) > 0): ?>
            <span style="font-size:.78rem;color:<?= ($qaSummary['failed'] ?? 0) > 0 ? '#b91c1c' : '#9ca3af' ?>">
                &nbsp;— <?= (int)$qaSummary['answered'] ?> of <?= (int)$qaSummary['total'] ?> answered<?php
                    if (($qaSummary['failed'] ?? 0) > 0): ?>, <strong><?= (int)$qaSummary['failed'] ?> failed</strong><?php endif; ?>
            </span>
        <?php endif; ?>
    </div>

    <div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden">
            <?php foreach ($qaChecklist as $qc): ?>
                <?php
                $answered = $qc['result'] !== null;
                $failed   = $qc['result'] === 'fail';
                $bg       = $failed ? '#fef2f2' : ($answered ? '#fff' : '#fcfcfd');
                ?>
                <div style="border-bottom:1px solid #f3f4f6;padding:.85rem 1rem;background:<?= $bg ?>">
                    <table style="width:100%;border-collapse:collapse">
                        <tr>
                            <td style="vertical-align:top">
                                <div style="font-size:.93rem;font-weight:<?= $answered ? '400' : '600' ?>">
                                    <?= e($qc['label']) ?>
                                    <?php if ((int)$qc['is_required'] === 1 && !$answered): ?>
                                        <span style="color:#b45309;font-size:.78rem">· required</span>
                                    <?php endif; ?>
                                </div>
                                <?php if (!empty($qc['help'])): ?>
                                    <div style="font-size:.79rem;color:#9ca3af"><?= e($qc['help']) ?></div>
                                <?php endif; ?>
                                <?php if ($answered): ?>
                                    <div style="font-size:.78rem;color:#6b7280;margin-top:.25rem">
                                        <?= e(ucfirst(str_replace('_', ' ', $qc['result']))) ?>
                                        <?= $qc['checked_by_name'] ? '· ' . e($qc['checked_by_name']) : '' ?>
                                        · <?= date('j M, g:ia', strtotime($qc['checked_at'])) ?>
                                        <?php if (!empty($qc['note'])): ?>
                                            <div style="color:<?= $failed ? '#b91c1c' : '#6b7280' ?>"><?= e($qc['note']) ?></div>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="width:22rem;vertical-align:top;text-align:right">
                                <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/qa" style="margin:0">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="qa_check_id" value="<?= (int)$qc['id'] ?>">
                                    <input type="text" name="note" maxlength="500"
                                           value="<?= e($qc['note'] ?? '') ?>"
                                           placeholder="Note — required on a fail"
                                           style="<?= $jbInp ?>;margin-bottom:.4rem">
                                    <button type="submit" name="result" value="pass" class="btn btn--sm"
                                            style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534">Pass</button>
                                    <button type="submit" name="result" value="fail" class="btn btn--sm"
                                            style="background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c">Fail</button>
                                    <button type="submit" name="result" value="not_applicable" class="btn btn--sm btn--secondary">N/A</button>
                                </form>
                            </td>
                        </tr>
                    </table>
                </div>
            <?php endforeach; ?>
        </div>
    <?php if (($qaSummary['outstanding'] ?? 0) > 0): ?>
        <p style="font-size:.8rem;color:#b45309;margin:.7rem 0 0">
            <?= (int)$qaSummary['outstanding'] ?> required check<?= (int)$qaSummary['outstanding'] === 1 ? '' : 's' ?>
            still unanswered.
        </p>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Artwork -->
<div id="artwork" style="margin-top:1.5rem">
    <div style="display:block;border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:1rem">
        <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
            Artwork
        </span>
        <?php if (($artworkCounts['items'] ?? 0) > 0): ?>
            <span style="font-size:.78rem;color:#9ca3af">
                &nbsp;— <?= (int)$artworkCounts['items'] ?> design<?= $artworkCounts['items'] === 1 ? '' : 's' ?>,
                <?= (int)$artworkCounts['revisions'] ?> revision<?= $artworkCounts['revisions'] === 1 ? '' : 's' ?>
                <?php if (($artworkCounts['pending'] ?? 0) > 0): ?>
                    · <strong style="color:#b45309"><?= (int)$artworkCounts['pending'] ?> awaiting approval</strong>
                <?php endif; ?>
            </span>
        <?php endif; ?>
    </div>

    <?php if (empty($artwork)): ?>
        <p style="color:#9ca3af;font-size:.9rem;margin:0 0 1rem">
            No artwork on this job yet. Upload the first proof below — every later version is
            kept, so you can always see what the customer approved.
        </p>
    <?php endif; ?>

    <?php foreach ($artwork as $art): ?>
        <?php
        $latest   = $art['latest'] ?? null;
        $approved = $art['approved'] ?? null;
        $stale    = $approved && $latest && (int)$approved['id'] !== (int)$latest['id'];
        ?>
        <div class="card" style="padding:1.25rem;margin-bottom:1rem">
            <table style="width:100%;border-collapse:collapse;margin-bottom:.75rem">
                <tr>
                    <td style="vertical-align:top">
                        <div style="font-weight:600;font-size:1rem"><?= e($art['title']) ?></div>
                        <?php if (!empty($art['notes'])): ?>
                            <div style="font-size:.85rem;color:#6b7280;margin-top:.2rem"><?= e($art['notes']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="vertical-align:top;text-align:right;white-space:nowrap">
                        <?php if ($approved && !$stale): ?>
                            <span class="badge badge--success">Approved</span>
                        <?php elseif ($stale): ?>
                            <span class="badge badge--warning">Rev <?= (int)$approved['revision_no'] ?> approved, newer version pending</span>
                        <?php elseif ($latest && $latest['status'] === 'rejected'): ?>
                            <span class="badge badge--danger">Rejected</span>
                        <?php else: ?>
                            <span class="badge badge--neutral">Awaiting approval</span>
                        <?php endif; ?>
                    </td>
                </tr>
            </table>

            <?php foreach ($art['revisions'] as $rev): ?>
                <?php
                $isApproved = $rev['status'] === 'approved';
                $isRejected = $rev['status'] === 'rejected';
                $edge       = $isApproved ? '#16a34a' : ($isRejected ? '#dc2626' : '#d1d5db');
                ?>
                <table style="width:100%;border-collapse:collapse;border-left:3px solid <?= $edge ?>;
                              background:#fafafa;margin-bottom:.6rem">
                    <tr>
                        <td style="padding:.7rem .9rem;width:84px;vertical-align:top">
                            <?php if (jbIsImage($rev['mime_type'], $rev['file_path'])): ?>
                                <a href="<?= e($rev['file_path']) ?>" target="_blank">
                                    <img src="<?= e($rev['file_path']) ?>" alt=""
                                         style="width:72px;height:72px;object-fit:cover;border:1px solid #e5e7eb;border-radius:4px;background:#fff">
                                </a>
                            <?php else: ?>
                                <a href="<?= e($rev['file_path']) ?>" target="_blank"
                                   style="display:block;width:72px;height:72px;border:1px solid #e5e7eb;border-radius:4px;
                                          background:#fff;text-align:center;line-height:72px;font-size:.7rem;
                                          font-weight:700;color:#6b7280;text-decoration:none">
                                    <?= strtoupper(pathinfo($rev['file_path'], PATHINFO_EXTENSION)) ?>
                                </a>
                            <?php endif; ?>
                        </td>
                        <td style="padding:.7rem .9rem .7rem 0;vertical-align:top">
                            <div style="font-size:.9rem">
                                <strong>Rev <?= (int)$rev['revision_no'] ?></strong>
                                &nbsp;<a href="<?= e($rev['file_path']) ?>" target="_blank" style="color:#0A3D91"><?= e($rev['file_name']) ?></a>
                                <span style="color:#9ca3af;font-size:.8rem"><?= jbFileSize($rev['file_size'] ? (int)$rev['file_size'] : null) ?></span>
                            </div>
                            <div style="font-size:.78rem;color:#6b7280;margin-top:.2rem">
                                Uploaded <?= date('M j, Y', strtotime($rev['created_at'])) ?>
                                <?= $rev['uploaded_by_name'] ? 'by ' . e($rev['uploaded_by_name']) : '' ?>
                            </div>
                            <?php if (!empty($rev['notes'])): ?>
                                <div style="font-size:.82rem;color:#374151;margin-top:.3rem"><?= e($rev['notes']) ?></div>
                            <?php endif; ?>

                            <?php if ($isApproved || $isRejected): ?>
                                <div style="font-size:.8rem;margin-top:.4rem;color:<?= $isApproved ? '#166534' : '#b91c1c' ?>">
                                    <?= $isApproved ? '✓ Approved' : '✕ Rejected' ?>
                                    <?= $rev['decided_name'] ? ' by ' . e($rev['decided_name']) : '' ?>
                                    <?= jbSourceLabel($rev['decision_source']) ?>
                                    <?= $rev['decided_at'] ? ' on ' . date('M j, Y', strtotime($rev['decided_at'])) : '' ?>
                                    <?= $rev['decided_by_name'] ? ' — recorded by ' . e($rev['decided_by_name']) : '' ?>
                                </div>
                                <?php if (!empty($rev['decision_note'])): ?>
                                    <div style="font-size:.8rem;color:#6b7280;margin-top:.2rem">"<?= e($rev['decision_note']) ?>"</div>
                                <?php endif; ?>
                            <?php else: ?>
                                <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/revision/<?= (int)$rev['id'] ?>/decision"
                                      style="margin-top:.5rem">
                                    <?= csrf_field() ?>
                                    <table style="width:100%;border-collapse:separate;border-spacing:.35rem 0;margin:0 -.35rem">
                                        <tr>
                                            <td style="width:26%">
                                                <select name="source" style="<?= $jbInp ?>;font-size:.82rem;padding:.35rem .5rem">
                                                    <option value="customer_email">Customer, by email</option>
                                                    <option value="customer_phone">Customer, by phone</option>
                                                    <option value="internal">Internal sign-off</option>
                                                </select>
                                            </td>
                                            <td style="width:26%">
                                                <input type="text" name="decided_name" placeholder="Their name"
                                                       style="<?= $jbInp ?>;font-size:.82rem;padding:.35rem .5rem">
                                            </td>
                                            <td>
                                                <input type="text" name="decision_note" placeholder="Note (optional)"
                                                       style="<?= $jbInp ?>;font-size:.82rem;padding:.35rem .5rem">
                                            </td>
                                            <td style="width:150px;white-space:nowrap;text-align:right">
                                                <button type="submit" name="decision" value="approved" class="btn btn--xs"
                                                        style="background:#16a34a;color:#fff;border-color:#16a34a">Approve</button>
                                                <button type="submit" name="decision" value="rejected" class="btn btn--xs"
                                                        style="background:#fff;color:#b91c1c;border-color:#fca5a5">Reject</button>
                                            </td>
                                        </tr>
                                    </table>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                </table>
            <?php endforeach; ?>

            <!-- New revision -->
            <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/artwork/<?= (int)$art['id'] ?>/revision"
                  enctype="multipart/form-data" style="margin-top:.6rem;padding-top:.7rem;border-top:1px dashed #e5e7eb">
                <?= csrf_field() ?>
                <table style="width:100%;border-collapse:separate;border-spacing:.4rem 0;margin:0 -.4rem">
                    <tr>
                        <td style="width:36%"><input type="file" name="artwork_file" required data-drop="Drop the new version here"
                                                   style="font-size:.82rem"></td>
                        <td><input type="text" name="revision_notes" placeholder="What changed in this version?"
                                   style="<?= $jbInp ?>;font-size:.82rem;padding:.4rem .5rem"></td>
                        <td style="width:210px;white-space:nowrap;text-align:right">
                            <button type="submit" class="btn btn--xs btn--secondary">Upload Revision</button>
                        </td>
                    </tr>
                </table>
            </form>

            <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/artwork/<?= (int)$art['id'] ?>/remove"
                  style="text-align:right;margin-top:.4rem"
                  onsubmit="return confirm('Remove this artwork from the binder? Its revision history is kept.')">
                <?= csrf_field() ?>
                <button type="submit" style="background:none;border:none;padding:0;color:#9ca3af;cursor:pointer;
                                             font-size:.75rem;text-decoration:underline">Remove this artwork</button>
            </form>
        </div>
    <?php endforeach; ?>

    <!-- Add artwork -->
    <div class="card" style="padding:1.25rem;background:#f8fafc">
        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.8rem">
            Add artwork
        </div>
        <form method="POST" action="/sales-orders/<?= (int)$so['id'] ?>/artwork" enctype="multipart/form-data">
            <?= csrf_field() ?>
            <table style="width:100%;border-collapse:collapse">
                <tr>
                    <td style="width:30%;padding:.3rem .6rem .3rem 0;font-size:.85rem;color:#6b7280">Name</td>
                    <td style="padding:.3rem 0">
                        <input type="text" name="title" required placeholder='e.g. 48in Walking Man' style="<?= $jbInp ?>">
                    </td>
                </tr>
                <tr>
                    <td style="padding:.3rem .6rem .3rem 0;font-size:.85rem;color:#6b7280">File</td>
                    <td style="padding:.3rem 0">
                        <input type="file" name="artwork_file" required data-drop="Drop the artwork here"
                               style="font-size:.9rem">
                    </td>
                </tr>
                <tr>
                    <td style="padding:.3rem .6rem .3rem 0;font-size:.85rem;color:#6b7280">Notes</td>
                    <td style="padding:.3rem 0">
                        <input type="text" name="revision_notes" placeholder="Optional — anything worth knowing about this proof"
                               style="<?= $jbInp ?>">
                    </td>
                </tr>
            </table>
            <div style="text-align:right;margin-top:.8rem">
                <button type="submit" class="btn btn--primary">Add Artwork</button>
            </div>
        </form>
        <div style="font-size:.75rem;color:#9ca3af;margin-top:.7rem">
            Accepted: PDF, PNG, JPG, GIF, WebP, SVG, AI, EPS, DXF, DWG — up to 30 MB.
        </div>
    </div>
</div>

<script>
/* Show the freight carrier only when the order is going freight, from the data-mode
   on each Ship Via option. */
(function () {
    var via  = document.querySelector('select[name="ship_via_id"]');
    var wrap = document.getElementById('freightCarrierWrap');
    if (!via || !wrap) { return; }
    function sync() {
        var opt = via.options[via.selectedIndex];
        wrap.style.display = (opt && opt.getAttribute('data-mode') === 'freight') ? '' : 'none';
    }
    via.addEventListener('change', sync);
    sync();
}());

/*
 * Drag a file onto the box instead of hunting through a file dialog. Used by the
 * artwork forms and by the binder's document upload, which takes several at once.
 *
 * Progressive enhancement, deliberately: the real <input type="file"> stays in the form
 * and is only hidden once this runs, so the page still works without it. The drop zone
 * does not upload anything by itself — it puts the file INTO that input, so the upload
 * is the same POST, with the same validation and the same size limit behind it.
 */
(function () {
    var inputs = document.querySelectorAll('input[type="file"][data-drop]');

    if (!inputs.length || typeof DataTransfer === 'undefined') {
        return;     // no DataTransfer, no way to hand a dropped file to the form
    }

    Array.prototype.forEach.call(inputs, function (input) {
        var idle  = 'border:2px dashed #cbd5e1;background:#fff;color:#6b7280';
        var over  = 'border:2px dashed #0A3D91;background:#eff6ff;color:#0A3D91';
        var ready = 'border:2px solid #bbf7d0;background:#f0fdf4;color:#166534';

        var zone = document.createElement('div');
        zone.className = 'js-dropzone';
        zone.setAttribute('role', 'button');
        zone.setAttribute('tabindex', '0');

        var many   = input.multiple;
        var prompt = input.getAttribute('data-drop') || 'Drop a file here';
        var hint   = '<span style="font-size:.78rem;opacity:.75;display:block;margin-top:.15rem">'
                   + (many ? 'or click to choose them — several at once is fine' : 'or click to choose one')
                   + '</span>';

        function paint(css, html) {
            zone.setAttribute('style', css + ';border-radius:8px;padding:.85rem 1rem;text-align:center;'
                + 'font-size:.85rem;cursor:pointer;transition:background .12s,border-color .12s');
            zone.innerHTML = html;
        }

        function showIdle() {
            paint(idle, '<strong>' + prompt + '</strong>' + hint);
        }

        function showFiles(files) {
            // Said in whole KB or MB: nobody needs three decimal places of a proof.
            var bytes = 0, names = [], i;

            for (i = 0; i < files.length; i++) {
                bytes += files[i].size;
                names.push(files[i].name.replace(/[<>&]/g, ''));
            }

            var size = bytes > 1048576
                ? (bytes / 1048576).toFixed(1) + ' MB'
                : Math.max(1, Math.round(bytes / 1024)) + ' KB';

            // Every name, not "3 files" — the whole reason to look is to catch the
            // screenshot that got dragged in alongside the PO.
            paint(ready, '<strong>' + names.join('<br>') + '</strong>'
                + '<span style="font-size:.78rem;opacity:.8;display:block;margin-top:.15rem">'
                + (names.length > 1 ? names.length + ' files, ' : '') + size
                + ' — click to choose ' + (many ? 'different ones' : 'a different file') + '</span>');
        }

        showIdle();
        input.parentNode.insertBefore(zone, input);
        input.style.display = 'none';

        zone.addEventListener('click', function () { input.click(); });
        zone.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
        });

        ['dragenter', 'dragover'].forEach(function (name) {
            zone.addEventListener(name, function (e) {
                e.preventDefault();
                e.stopPropagation();
                paint(over, '<strong>Let go to attach it</strong>');
            });
        });

        ['dragleave', 'dragend'].forEach(function (name) {
            zone.addEventListener(name, function (e) {
                e.preventDefault();
                if (input.files && input.files.length) { showFiles(input.files); } else { showIdle(); }
            });
        });

        zone.addEventListener('drop', function (e) {
            e.preventDefault();
            e.stopPropagation();

            var dropped = e.dataTransfer && e.dataTransfer.files;

            if (!dropped || !dropped.length) { showIdle(); return; }

            // Artwork takes one file, because one upload is one artwork; the binder
            // takes the lot, because a job's paperwork arrives in a handful. Either way
            // it goes in explicitly, so nothing is silently dropped on the floor.
            var dt = new DataTransfer(), i;

            for (i = 0; i < (many ? dropped.length : 1); i++) { dt.items.add(dropped[i]); }

            input.files = dt.files;

            showFiles(input.files);

            // A name is required on the new-artwork form and is usually the file's own,
            // so fill it in rather than making somebody retype it. Only when it is empty:
            // what they typed always wins.
            var form = many ? null : input.form;
            var title = form ? form.querySelector('input[name="title"]') : null;

            if (title && title.value.trim() === '') {
                title.value = dropped[0].name.replace(/\.[^.]+$/, '');
            }
        });

        input.addEventListener('change', function () {
            if (input.files && input.files.length) { showFiles(input.files); } else { showIdle(); }
        });
    });

    /*
     * A file dropped anywhere else on the page would otherwise be opened by the browser,
     * replacing the order with a picture of a stencil and losing anything typed into the
     * form. Cheap to refuse.
     */
    ['dragover', 'drop'].forEach(function (name) {
        window.addEventListener(name, function (e) {
            if (!e.target.closest || !e.target.closest('.js-dropzone')) {
                e.preventDefault();
            }
        });
    });
}());
</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
