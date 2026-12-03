<?php ob_start(); ?>
<?php
// Variables, not view-local functions. Two views declaring the same function name in one
// request is a fatal that renders half a page — see CLAUDE.md.
$lblCard = 'background:#fff;border:1px solid #d1d5db;border-radius:8px;padding:1.25rem;margin-bottom:1.25rem';
$lblHead = 'font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280;'
         . 'border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:1rem';
$lblInp  = 'width:100%;padding:.55rem .7rem;font-size:.95rem;font-family:inherit;border:1px solid #d1d5db;'
         . 'border-radius:6px;box-sizing:border-box;background:#fff;color:#111';
$lblLbl  = 'font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.35rem';

$plan     = $plan     ?? ['packages' => [], 'freight_required' => false, 'reasons' => [], 'missing' => [], 'total_weight' => null];
$packages = $plan['packages'] ?? [];
$suggestedWeight   = $plan['total_weight'];
$suggestedPackages = max(1, count($packages));
?>

<div class="page-header">
    <div class="page-title">Label SO #<?= e($order['so_number']) ?></div>
    <div class="text-muted" style="font-size:.9rem">
        <?= e($order['company_name'] ?? '') ?>
        <?php if (!empty($invoice)): ?>
            &nbsp;·&nbsp; Invoice <?= e($invoice['invoice_number']) ?>
        <?php endif; ?>
    </div>
</div>

<div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;flex-wrap:wrap">
    <a href="/shipping/<?= (int)$order['id'] ?>/pack" style="font-size:.85rem;color:#0A3D91;text-decoration:none">&larr; Back to packing</a>

    <?php /* The slip goes in the box, and the box is being made on this screen —
             having to go back to the queue for it is a trip nobody should make. */ ?>
    <a href="/sales-orders/<?= (int)$order['id'] ?>/packing-slip" target="_blank" rel="noopener"
       class="btn btn--primary" style="padding:.7rem 1.4rem;font-size:1rem">Print packing slip</a>
</div>

<?php if ($sandbox): ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;margin-top:1rem">
        <strong>Sandbox.</strong> Labels created here are not valid for shipping and the tracking
        numbers are not real. Useful for proving the flow, not for putting on a box.
    </div>
<?php endif; ?>

<?php
/*
 * What this order actually ships on, decided once and used everywhere.
 *
 * The banner and the card below were each asking the question in their own place,
 * which is how a freight order came to be told that creating the label would invoice
 * it — printed directly above a card saying there was no label to create.
 */
$isFreightOrder = ($shipMode ?? 'other') === 'freight';

/*
 * What has been picked and not yet shipped, for the same reason: three places
 * were each working it out, and the freight card and the parcel card disagreeing
 * about whether an order was finished is exactly how a done order came to look
 * stuck.
 */
$pickedUnshipped = 0.0;
foreach (($lines ?? []) as $lbLine) {
    $pickedUnshipped += (float)($lbLine['qty_picked'] ?? 0) - (float)($lbLine['qty_shipped'] ?? 0);
}
?>

<?php if (!$configured && !$isFreightOrder): ?>
    <div class="alert alert--danger" style="margin-top:1rem">
        FedEx is not configured on this server. The account number and API keys go in
        <code>.env</code> — nothing can be printed until they are there.
    </div>
<?php endif; ?>

<?php if (empty($invoice) && !$isFreightOrder): ?>
    <?php
        // How much is ready to go. An order that has been picked does not need sending
        // away to find a different screen - the missing step can be taken from here.
        $readyQty = $pickedUnshipped;
    ?>
    <?php if ($readyQty > 0): ?>
        <!--
            This used to be a flat refusal. Somebody who has picked and packed an order
            and come here to print a label does not need telling that a step they have
            never seen is missing - they need the step. The button is the same release
            the shipping clerk uses, so the decision and the record are identical
            whichever screen it is taken from.
        -->
        <div class="alert" style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e3a8a;margin-top:1rem">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem">
                <div>
                    <strong>Not invoiced yet — the label will do it.</strong>
                    FedEx ships against the invoice, so creating the label below invoices the
                    <?= e(rtrim(rtrim(number_format($readyQty, 2), '0'), '.')) ?> picked and
                    ready in the same step, leaving anything still owed on the order. Use the
                    button here only if you want to invoice it now and label it later.
                </div>
                <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/release" style="flex-shrink:0">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--primary"
                            onclick="return confirm('Invoice the <?= e(rtrim(rtrim(number_format($readyQty, 2), '0'), '.')) ?> picked and ship it?')">
                        Release &amp; invoice
                    </button>
                </form>
            </div>
        </div>
    <?php else: ?>
        <div class="alert" style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;margin-top:1rem">
            <strong>Nothing picked.</strong> There is nothing to invoice or label yet —
            <a href="/shipping/<?= (int)$order['id'] ?>/pick" style="color:#991b1b;font-weight:600">pick it first</a>.
        </div>
    <?php endif; ?>
<?php endif; ?>

<div style="margin-top:1.25rem">

    <!-- ── What the cartonizer worked out ───────────────────────────────── -->
    <div style="<?= $lblCard ?>">
        <div style="<?= $lblHead ?>">Suggested packing</div>

        <?php
        /*
         * Said once, and only where it is news.
         *
         * The cartonizer works out from the quantities whether something can go by
         * parcel, and on an order whose carrier is already Freight that is not a
         * finding — it is the screen telling a man who booked a pallet that he should
         * book a pallet, and then warning him off a FedEx label nothing on the page is
         * offering. Chip, 3 Dec 2026, looking at SO #27: "A FedEx parcel label is
         * probably the wrong answer here."
         *
         * The same facts are still worth having on a pallet order, because they say
         * WHICH lines are the ones that cannot go in a box — so they stay, as a plain
         * note under the packing table's own heading rather than as a warning.
         *
         * This is the third place to have asked this question for itself; see the note
         * at the top of the file about the other two.
         */
        ?>
        <?php if ($plan['freight_required'] && !$isFreightOrder): ?>
            <div class="alert" style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;margin-bottom:1rem">
                <strong>This looks like freight, but the order says parcel.</strong>
                <?= e(implode(' ', $plan['reasons'] ?? [])) ?>
                Change the carrier on the order before buying a FedEx label for it.
            </div>
        <?php elseif ($plan['freight_required'] && ($plan['reasons'] ?? []) !== []): ?>
            <div style="font-size:.85rem;color:#6b7280;margin-bottom:1rem">
                <?= e(implode(' ', $plan['reasons'] ?? [])) ?>
                Those go on the pallet rather than in a box.
            </div>
        <?php endif; ?>

        <?php /* The table still has to be drawn when every line is freight: otherwise
                 an order of nothing but pallets shows "nothing to pack", which is the
                 opposite of true. */ ?>
        <?php if ($packages === [] && ($plan['not_parcel'] ?? []) === []): ?>
            <div class="text-muted" style="font-size:.9rem">
                Nothing to pack, or no box rules for these products.
            </div>
        <?php else: ?>
            <table style="width:100%;border-collapse:collapse;font-size:.9rem">
                <tr style="border-bottom:1px solid #e5e7eb">
                    <th style="text-align:left;padding:.4rem 0;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#6b7280">Item</th>
                    <th style="text-align:left;padding:.4rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#6b7280">Box</th>
                    <th style="text-align:right;padding:.4rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#6b7280">Qty</th>
                    <th style="text-align:right;padding:.4rem;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#6b7280">Weight</th>
                    <th style="text-align:right;padding:.4rem 0;font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#6b7280">L &times; W &times; H</th>
                </tr>
                <?php foreach ($packages as $pkg): ?>
                    <tr style="border-bottom:1px solid #f3f4f6">
                        <td style="padding:.5rem 0">
                            <?php $inside = $pkg['contents'] ?? []; ?>
                            <?php if (count($inside) > 1): ?>
                                <!--
                                    A double box can hold two different colours. The packer
                                    needs to read what goes in THIS box, not a SKU that is
                                    only half its contents.
                                -->
                                <?php foreach ($inside as $it): ?>
                                    <div style="font-family:ui-monospace,monospace;font-size:.82rem">
                                        <?= e($it['sku']) ?>
                                        <span style="color:#6b7280">&times;<?= e(rtrim(rtrim(number_format((float)$it['qty'], 2), '0'), '.')) ?></span>
                                    </div>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <?= e($pkg['sku'] ?? '') ?>
                            <?php endif; ?>
                        </td>
                        <td style="padding:.5rem"><?= e($pkg['box'] ?? '—') ?></td>
                        <td style="padding:.5rem;text-align:right;font-family:monospace"><?= e((string)($pkg['qty'] ?? '')) ?></td>
                        <td style="padding:.5rem;text-align:right;font-family:monospace">
                            <?= $pkg['weight'] !== null ? number_format((float)$pkg['weight'], 2) . ' lb' : '—' ?>
                        </td>
                        <td style="padding:.5rem 0;text-align:right;font-family:monospace;color:#6b7280">
                            <?= ($pkg['length'] ?? null) !== null
                                ? e($pkg['length'] . ' × ' . $pkg['width'] . ' × ' . $pkg['height'])
                                : '—' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>

                <?php /* Too big for a parcel, but still going out. Listed so the table
                         accounts for everything that was packed — leaving them off made
                         the boxes impossible to reconcile against the pack screen. */ ?>
                <?php foreach (($plan['not_parcel'] ?? []) as $np): ?>
                    <tr style="border-bottom:1px solid #f3f4f6;background:#fffbeb">
                        <td style="padding:.5rem 0"><?= e($np['sku']) ?></td>
                        <td style="padding:.5rem;color:#92400e">Freight — no parcel box</td>
                        <td style="padding:.5rem;text-align:right;font-family:monospace"><?= e(rtrim(rtrim(number_format((float)$np['qty'], 2), '0'), '.')) ?></td>
                        <td style="padding:.5rem;text-align:right;color:#92400e">—</td>
                        <td style="padding:.5rem 0;text-align:right;color:#92400e">—</td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>

        <?php if (!empty($plan['missing'])): ?>
            <div class="alert" style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;margin-top:1rem;font-size:.88rem">
                <strong>Packaging information needs review:</strong> <?= e(implode(', ', $plan['missing'])) ?>.
                The total below is short by whatever those weigh, so check it on the scale
                before printing — an understated weight is a bill from FedEx later.
            </div>
        <?php endif; ?>
    </div>

    <!--
        No limited quantity notice here. USSC's boxes arrive pre-printed with the proper
        markings, so there is nothing for the packer to remember or check - and a banner
        telling somebody to verify a thing that is already handled is how the warnings
        that do matter stop being read.
    -->

    <!-- ── Make the label ───────────────────────────────────────────────── -->
    <?php
    /*
     * Once labels exist the form folds away.
     *
     * Every press of Create buys a shipment. Leaving the form open and identical
     * after a successful run means a slow page, a double click or a retry after an
     * error that actually succeeded all produce a second set of labels — and FedEx
     * may bill for every one. One order here reached eighteen tracking numbers that
     * way.
     *
     * It is not removed, because a genuine second carton happens. It just stops being
     * the easiest thing on the screen, and says what pressing it costs.
     */
    $alreadyLabelled = !empty($existing);

    /*
     * No invoice, no label form.
     *
     * FedEx ships against the invoice, so without one the whole form is unusable —
     * and it was drawn in full anyway, weights and dimensions and all, with a dead
     * button at the bottom. Somebody fills it in, presses Create, and nothing happens.
     * The real next step was a banner above it, which reads as commentary rather than
     * the thing to do.
     */
    $canLabel = !empty($invoice);

    /*
     * Freight does not get a FedEx label.
     *
     * The screen warned that an order looked like freight and then offered the parcel
     * form underneath the warning anyway. When the carrier on the order IS freight
     * there is no judgement left to make: FedEx is not shipping it, and a form that
     * buys a parcel label for a pallet should not be on the page.
     *
     * $isFreightOrder is settled at the top of this file.
     */
    ?>
    <?php if ($isFreightOrder): ?>
        <div style="<?= $lblCard ?>;background:#fffbeb;border-color:#fcd34d">
            <div style="<?= $lblHead ?>;color:#92400e">This one goes freight</div>
            <?php
            $freightReady = $pickedUnshipped;
            ?>
            <?php
            /*
             * Is there anything left to do on this order?
             *
             * A freight shipment finishes quietly: it is invoiced, a PRO goes in,
             * and then every button correctly disappears - which from the bench
             * looks identical to being stuck. SO #11 was fully shipped, invoiced
             * and carrying PRO 45566677, and the screen said nothing at all about
             * being finished. The last state needs to announce itself as loudly as
             * the ones in the middle.
             */
            $freightDone = $freightReady <= 0.0001
                        && !empty($invoice)
                        && !empty(array_filter(
                               $existing ?? [],
                               fn ($t) => trim((string)($t['tracking_number'] ?? '')) !== ''
                           ));
            ?>
            <?php if ($freightDone): ?>
                <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:1rem 1.15rem;margin-bottom:1.1rem">
                    <div style="font-size:1rem;font-weight:700;color:#166534;margin-bottom:.3rem">
                        This one is done — nothing left to do here.
                    </div>
                    <div style="font-size:.9rem;color:#166534;line-height:1.6">
                        Everything picked has shipped, it is invoiced<?php
                            if (!empty($invoice['invoice_number'])): ?> as
                            <strong><?= e($invoice['invoice_number']) ?></strong><?php
                            endif; ?>, and the PRO number is recorded against it.
                        The carrier has the pallet; the system has nothing further to add.
                    </div>
                    <div style="margin-top:.85rem">
                        <?php if (!empty($invoice['id'])): ?>
                            <a href="/invoices/<?= (int)$invoice['id'] ?>" class="btn btn--secondary btn--sm"
                               style="margin-right:.5rem">Open the invoice</a>
                        <?php endif; ?>
                        <a href="/sales-orders/<?= (int)$order['id'] ?>/packing-slip" target="_blank"
                           class="btn btn--secondary btn--sm" style="margin-right:.5rem">Packing slip</a>
                        <a href="/shipping" class="btn btn--primary btn--sm">Back to the queue</a>
                    </div>
                </div>
            <?php else: ?>
                <div style="font-size:.92rem;color:#92400e;line-height:1.6;margin-bottom:1.1rem">
                    This order goes on <strong><?= e($order['ship_via_name'] ?? 'Freight') ?></strong>.
                    Book it with Kuebix and print the packing slip for the pallet.
                </div>
            <?php endif; ?>

            <?php if (empty($invoice)): ?>
                <?php /* The missing step, offered rather than described. The record form
                         needs an invoice to hang the PRO number on. */ ?>
                <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;
                            flex-wrap:wrap;background:#fff;border:1px solid #fde68a;border-radius:8px;padding:1rem">
                    <div style="font-size:.9rem;color:#92400e">
                        <strong>Invoice it first.</strong>
                        The PRO number is recorded against the invoice, so there is nowhere
                        to put it until this order has been released.
                        <?php if ($freightReady > 0): ?>
                            <?= e(rtrim(rtrim(number_format($freightReady, 2), '0'), '.')) ?> picked and ready.
                        <?php endif; ?>
                    </div>
                    <?php if ($freightReady > 0): ?>
                        <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/release" style="margin:0">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn--primary" style="white-space:nowrap"
                                    onclick="return confirm('Invoice the <?= e(rtrim(rtrim(number_format($freightReady, 2), '0'), '.')) ?> picked on SO #<?= e($order['so_number']) ?>?')">
                                Invoice it
                            </button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <?php /* Once the order is finished the form is still useful - a second
                         PRO, a correction - but it should not be the thing on screen
                         asking to be filled in. Folded shut, the same way the label
                         form folds after a successful run. */ ?>
                <?php if ($freightDone): ?><details style="margin-top:.2rem">
                    <summary style="cursor:pointer;font-size:.88rem;color:#92400e;padding:.4rem 0">
                        Record another PRO number on this shipment
                    </summary>
                <?php endif; ?>
                <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/freight"
                      style="display:flex;gap:.6rem;align-items:flex-end;flex-wrap:wrap;background:#fff;
                             border:1px solid #fde68a;border-radius:8px;padding:1rem">
                    <?= csrf_field() ?>
                    <label style="font-size:.78rem;font-weight:700;text-transform:uppercase;
                                  letter-spacing:.05em;color:#6b7280">
                        Carrier
                        <?php if (empty($freightCarriers)): ?>
                            <div style="font-size:.78rem;font-weight:400;text-transform:none;letter-spacing:0;
                                        color:#b45309;margin-top:.3rem">
                                No carriers set up yet —
                                <a href="/admin/freight-carriers" style="color:#0A3D91">add them under Admin</a>,
                                or type one in.
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($freightCarriers)): ?>
                            <select name="freight_carrier_id"
                                    style="display:block;margin-top:.3rem;padding:.5rem .6rem;border:1px solid #d1d5db;
                                           border-radius:6px;font:inherit;font-size:.92rem;min-width:14rem">
                                <option value="">— Choose —</option>
                                <?php /* Pre-selected from the order when somebody already
                                         booked it. The carrier was chosen when the price
                                         was got; making the bench pick it again is how
                                         the two come to disagree. */ ?>
                                <?php foreach ($freightCarriers as $fc): ?>
                                    <option value="<?= (int)$fc['id'] ?>"
                                        <?= (int)($order['freight_carrier_id'] ?? 0) === (int)$fc['id'] ? 'selected' : '' ?>><?= e($fc['name']) ?><?php
                                        if (!empty($fc['scac'])): ?> (<?= e($fc['scac']) ?>)<?php endif; ?></option>
                                <?php endforeach; ?>
                                <option value="other">Someone else — type it</option>
                            </select>
                        <?php endif; ?>
                        <?php /* A one-off carrier still has to be recordable. The box is
                                 there when the list is empty, and when "someone else" is
                                 picked. */ ?>
                        <input type="text" name="carrier_name" placeholder="e.g. Old Dominion"
                               <?= !empty($freightCarriers) ? 'style="display:none;' : 'style="' ?>
                               margin-top:.3rem;padding:.5rem .6rem;border:1px solid #d1d5db;
                               border-radius:6px;font:inherit;font-size:.92rem;min-width:14rem"
                               id="freightCarrierOther">
                    </label>
                    <label style="font-size:.78rem;font-weight:700;text-transform:uppercase;
                                  letter-spacing:.05em;color:#6b7280;flex:1;min-width:16rem">
                        PRO number
                        <input type="text" name="tracking_number" required
                               placeholder="Several can be pasted at once"
                               style="display:block;margin-top:.3rem;padding:.5rem .6rem;border:1px solid #d1d5db;
                                      border-radius:6px;font:inherit;font-size:.92rem;width:100%;box-sizing:border-box">
                    </label>
                    <button type="submit" class="btn btn--primary" style="padding:.55rem 1.2rem">Record</button>
                </form>
                <script>
                (function () {
                    var sel = document.querySelector('select[name="freight_carrier_id"]');
                    var txt = document.getElementById('freightCarrierOther');
                    if (!sel || !txt) { return; }
                    sel.addEventListener('change', function () {
                        var other = this.value === 'other';
                        txt.style.display = other ? 'block' : 'none';
                        if (other) { txt.focus(); } else { txt.value = ''; }
                    });
                }());
                </script>
                <?php if ($freightDone): ?></details><?php endif; ?>
            <?php endif; ?>
        </div>
    <?php else: ?>
    <?php
    /*
     * The parcel equivalent of the freight done state.
     *
     * Same silence, one branch over: SO #36 had shipped everything, invoiced as
     * 292165 and printed five labels, and the page offered only a collapsed
     * "another label" summary. Nothing said it was finished and there was no way
     * back to the queue.
     */
    $parcelDone = $pickedUnshipped <= 0.0001 && !empty($invoice) && $alreadyLabelled;
    ?>
    <?php if ($parcelDone): ?>
        <div style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:1rem 1.15rem;margin-bottom:1rem">
            <div style="font-size:1rem;font-weight:700;color:#166534;margin-bottom:.3rem">
                This one is done — nothing left to do here.
            </div>
            <div style="font-size:.9rem;color:#166534;line-height:1.6">
                Everything picked has shipped, it is invoiced<?php
                    if (!empty($invoice['invoice_number'])): ?> as
                    <strong><?= e($invoice['invoice_number']) ?></strong><?php
                    endif; ?>, and <strong><?= count($existing) ?></strong>
                label<?= count($existing) === 1 ? ' is' : 's are' ?> on the shipment.
                Only make another if a box is going out that has no label on it yet —
                each one is a shipment FedEx can bill for.
            </div>
            <div style="margin-top:.85rem">
                <?php if (!empty($invoice['id'])): ?>
                    <a href="/invoices/<?= (int)$invoice['id'] ?>" class="btn btn--secondary btn--sm"
                       style="margin-right:.5rem">Open the invoice</a>
                <?php endif; ?>
                <a href="/sales-orders/<?= (int)$order['id'] ?>/packing-slip" target="_blank"
                   class="btn btn--secondary btn--sm" style="margin-right:.5rem">Packing slip</a>
                <a href="/shipping" class="btn btn--primary btn--sm">Back to the queue</a>
            </div>
        </div>
    <?php endif; ?>
    <div style="<?= $lblCard ?>">
        <?php if ($alreadyLabelled): ?>
            <details>
                <summary style="cursor:pointer;font-size:.8rem;font-weight:700;text-transform:uppercase;
                                letter-spacing:.05em;color:#b45309;list-style:none">
                    ▸ Another label for this shipment
                </summary>
                <div style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;border-radius:7px;
                            padding:.7rem .85rem;font-size:.85rem;margin:.9rem 0">
                    <strong>This shipment already has <?= count($existing) ?>
                    label<?= count($existing) === 1 ? '' : 's' ?>.</strong>
                    Each one is a shipment FedEx can bill for, so only make another if a
                    box is genuinely going out that does not have a label yet. To reprint
                    one you already have, use the Print buttons below.
                </div>
        <?php endif; ?>

        <div style="<?= $lblHead ?>"><?= $alreadyLabelled ? 'Create another label' : 'Create the label' ?></div>

        <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/label">
            <?= csrf_field() ?>
            <input type="hidden" name="invoice_id" value="<?= (int)($invoice['id'] ?? 0) ?>">

            <!--
                Boxes typed on the bench.

                Some orders cannot be worked out in advance: stencils are boxed after
                production, and several can share one box chosen at the bench. Nothing
                upstream knows that box, so this is where it is said, and what is typed
                here is what is sent to FedEx.

                Pre-filled from the packing plan when there is one, so the common case is
                a glance rather than retyping. Dimensions are optional per box — FedEx
                needs all three or none, and the three inputs are validated together.
            -->
            <div style="margin-bottom:1.25rem">
                <div style="<?= $lblLbl ?>">Boxes going out</div>
                <p style="margin:.2rem 0 .7rem;font-size:.78rem;color:#9ca3af">
                    Enter each box with its own weight. Dimensions are optional but worth
                    adding — FedEx charges on size for anything light and bulky, and a
                    parcel sent without them gets re-rated on the bill.
                </p>

                <table style="width:100%;border-collapse:collapse" id="boxTable">
                    <thead>
                        <tr>
                            <th style="<?= $lblLbl ?>;text-align:left;padding:0 .4rem .3rem 0">Box</th>
                            <th style="<?= $lblLbl ?>;text-align:left;padding:0 .4rem .3rem">Weight (lb)</th>
                            <th style="<?= $lblLbl ?>;text-align:left;padding:0 .4rem .3rem">L (in)</th>
                            <th style="<?= $lblLbl ?>;text-align:left;padding:0 .4rem .3rem">W (in)</th>
                            <th style="<?= $lblLbl ?>;text-align:left;padding:0 .4rem .3rem">H (in)</th>
                            <th style="width:2.2rem"></th>
                        </tr>
                    </thead>
                    <tbody id="boxRows">
                        <?php
                            // One row per planned package, or a single empty row when the
                            // cartonizer had nothing to say — which is the stencil case.
                            $seed = $packages !== [] ? $packages : [['weight' => null, 'length' => null, 'width' => null, 'height' => null]];
                        ?>
                        <?php foreach ($seed as $ix => $pkg): ?>
                            <tr>
                                <td style="padding:.2rem .4rem .2rem 0;font-size:.85rem;color:#6b7280;white-space:nowrap">
                                    <span class="boxNum"><?= $ix + 1 ?></span>
                                    <?php if (!empty($pkg['box'])): ?>
                                        <span style="font-size:.72rem;color:#9ca3af">(<?= e($pkg['box']) ?>)</span>
                                    <?php endif; ?>
                                </td>
                                <td style="padding:.2rem .4rem"><input type="number" step="0.01" min="0" name="box[<?= $ix ?>][weight]"
                                    value="<?= ($pkg['weight'] ?? null) !== null ? e(number_format((float)$pkg['weight'], 2, '.', '')) : '' ?>"
                                    style="<?= $lblInp ?>"></td>
                                <td style="padding:.2rem .4rem"><input type="number" step="0.1" min="0" name="box[<?= $ix ?>][length]"
                                    value="<?= ($pkg['length'] ?? null) !== null ? e((string)$pkg['length']) : '' ?>" style="<?= $lblInp ?>"></td>
                                <td style="padding:.2rem .4rem"><input type="number" step="0.1" min="0" name="box[<?= $ix ?>][width]"
                                    value="<?= ($pkg['width'] ?? null) !== null ? e((string)$pkg['width']) : '' ?>" style="<?= $lblInp ?>"></td>
                                <td style="padding:.2rem .4rem"><input type="number" step="0.1" min="0" name="box[<?= $ix ?>][height]"
                                    value="<?= ($pkg['height'] ?? null) !== null ? e((string)$pkg['height']) : '' ?>" style="<?= $lblInp ?>"></td>
                                <td style="padding:.2rem 0;text-align:right">
                                    <button type="button" class="boxDel" title="Remove this box"
                                            style="border:1px solid #e5e7eb;background:#fff;color:#9ca3af;border-radius:6px;
                                                   width:1.9rem;height:1.9rem;cursor:pointer;font-size:1rem;line-height:1">&times;</button>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <div style="display:flex;justify-content:space-between;align-items:center;gap:1rem;margin-top:.6rem;flex-wrap:wrap">
                    <button type="button" id="boxAdd" class="btn btn--secondary btn--sm">+ Add a box</button>
                    <div style="font-size:.85rem;color:#6b7280">
                        <span id="boxCount">0</span> box(es), <strong id="boxTotal">0.00</strong> lb total
                    </div>
                </div>
            </div>

            <table style="width:100%;border-collapse:collapse">
                <tr>
                    <td style="padding:0 .75rem .75rem 0;width:33%;vertical-align:top">
                        <div style="<?= $lblLbl ?>">Total weight (lb)</div>
                        <input type="number" step="0.01" min="0.01" name="weight" required
                               value="<?= $suggestedWeight !== null ? e(number_format((float)$suggestedWeight, 2, '.', '')) : '' ?>"
                               style="<?= $lblInp ?>">
                        <div style="font-size:.72rem;color:#9ca3af;margin-top:.3rem">
                            <?= $suggestedWeight !== null
                                ? 'Worked out from the pack sizes. Weigh it if anything is unusual.'
                                : 'No weights on file — put the parcel on the scale.' ?>
                        </div>
                    </td>
                    <td style="padding:0 .75rem .75rem;width:17%;vertical-align:top">
                        <div style="<?= $lblLbl ?>">Packages</div>
                        <input type="number" min="1" max="50" name="packages" required
                               value="<?= (int)$suggestedPackages ?>" style="<?= $lblInp ?>">
                        <div style="font-size:.72rem;color:#9ca3af;margin-top:.3rem">
                            One tracking number each.
                        </div>
                    </td>
                    <td style="padding:0 0 .75rem;width:50%;vertical-align:top">
                        <div style="<?= $lblLbl ?>">Service</div>
                        <select name="service" style="<?= $lblInp ?>">
                            <?php foreach ($services as $svcKey => $svcLabel): ?>
                                <option value="<?= e($svcKey) ?>"><?= e($svcLabel) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <div style="font-size:.72rem;color:#9ca3af;margin-top:.3rem">
                            Limited quantity aerosol is ground only — it cannot go by air.
                        </div>
                    </td>
                </tr>
            </table>

            <div style="display:flex;justify-content:space-between;align-items:center;margin-top:.5rem">
                <div class="text-muted" style="font-size:.85rem">
                    <?php if (!empty($invoice)): ?>
                        Shipping to
                        <?= e(trim(($invoice['ship_address_1'] ?? '') . ', ' . ($invoice['ship_city'] ?? '')
                            . ' ' . ($invoice['ship_state'] ?? '') . ' ' . ($invoice['ship_zip'] ?? ''), ' ,')) ?: 'the billing address' ?>
                    <?php endif; ?>
                </div>
                <?php /* One action. Making the label IS sending the order, and the
                         invoice is a consequence of that rather than a separate
                         decision — the quantity question was settled at packing. */ ?>
                <button type="submit" class="btn btn--primary"
                        <?= !$configured ? 'disabled' : '' ?>
                        <?php if ($canLabel === false): ?>
                            onclick="return confirm('Invoice the <?= e(rtrim(rtrim(number_format($readyQty, 2), '0'), '.')) ?> packed and create the label?')"
                        <?php endif; ?>>
                    <?= $canLabel ? 'Create FedEx label' : 'Invoice &amp; create label' ?>
                </button>
            </div>
        </form>

        <script>
        (function () {
            var rows  = document.getElementById('boxRows');
            var table = document.getElementById('boxTable');
            if (!rows) { return; }

            // Box numbers and the name="box[N]" indexes are rewritten after every change.
            // Leaving gaps would still submit - PHP takes any keys - but a packer reading
            // "Box 1, Box 3" quite reasonably assumes a box went missing.
            function renumber() {
                var trs = rows.querySelectorAll('tr');
                var total = 0, counted = 0;

                trs.forEach(function (tr, i) {
                    var num = tr.querySelector('.boxNum');
                    if (num) { num.textContent = String(i + 1); }

                    tr.querySelectorAll('input').forEach(function (inp) {
                        inp.name = inp.name.replace(/box\[\d+\]/, 'box[' + i + ']');
                    });

                    var w = parseFloat(tr.querySelector('input[name$="[weight]"]').value);
                    if (!isNaN(w) && w > 0) { total += w; counted++; }
                });

                document.getElementById('boxCount').textContent = String(counted);
                document.getElementById('boxTotal').textContent = total.toFixed(2);

                // The total weight field follows the boxes, because two figures that
                // disagree on one screen is worse than one figure that might be wrong.
                var totalField = document.querySelector('input[name="weight"]');
                var pkgField   = document.querySelector('input[name="packages"]');
                if (counted > 0) {
                    if (totalField) { totalField.value = total.toFixed(2); }
                    if (pkgField)   { pkgField.value = String(counted); }
                }
            }

            rows.addEventListener('input', renumber);

            rows.addEventListener('click', function (e) {
                var btn = e.target.closest('.boxDel');
                if (!btn) { return; }
                // Never remove the last row: an empty table offers no way back.
                if (rows.querySelectorAll('tr').length > 1) {
                    btn.closest('tr').remove();
                    renumber();
                }
            });

            document.getElementById('boxAdd').addEventListener('click', function () {
                var tr = rows.querySelector('tr').cloneNode(true);
                tr.querySelectorAll('input').forEach(function (i) { i.value = ''; });
                var tag = tr.querySelector('.boxNum') ? tr.querySelector('.boxNum').nextElementSibling : null;
                if (tag) { tag.remove(); }   // a new box has no planned box code
                rows.appendChild(tr);
                renumber();
                tr.querySelector('input').focus();
            });

            // A box needs all three dimensions or none — FedEx refuses a partial set and
            // would fail the whole label rather than the one measurement left out.
            table.closest('form').addEventListener('submit', function (e) {
                var bad = null;

                rows.querySelectorAll('tr').forEach(function (tr, i) {
                    var dims = ['[length]', '[width]', '[height]'].map(function (n) {
                        var v = parseFloat(tr.querySelector('input[name$="' + n + '"]').value);
                        return (!isNaN(v) && v > 0);
                    });
                    var some = dims.some(Boolean), all = dims.every(Boolean);
                    if (some && !all && bad === null) { bad = i + 1; }
                });

                if (bad !== null) {
                    e.preventDefault();
                    alert('Box ' + bad + ' has some dimensions but not all three.\n\n' +
                          'Enter length, width and height, or clear all three — FedEx will not take a partial set.');
                }
            });

            renumber();
        }());
        </script>
        <?php if ($alreadyLabelled): ?>
            </details>
        <?php endif; ?>
    </div>
    <?php endif; ?>

    <!-- ── Already labelled ─────────────────────────────────────────────── -->
    <?php if (!empty($existing)): ?>
        <?php
        $printable = array_values(array_filter(
            $existing, fn ($t) => trim((string)($t['label_path'] ?? '')) !== ''
        ));
        ?>
        <div style="<?= $lblCard ?>">
            <div style="<?= $lblHead ?>;display:flex;justify-content:space-between;align-items:center;gap:1rem">
                <span><?= $isFreightOrder ? 'Tracking on this shipment' : 'Labels on this shipment' ?></span>
                <?php if (count($printable) > 1): ?>
                    <a href="/shipping/<?= (int)$order['id'] ?>/labels.pdf" target="_blank" rel="noopener"
                       class="btn btn--primary btn--sm" style="text-transform:none;letter-spacing:0">
                        Print all <?= count($printable) ?>
                    </a>
                <?php endif; ?>
            </div>
            <table style="width:100%;border-collapse:collapse;font-size:.9rem">
                <?php foreach ($existing as $trk): ?>
                    <tr style="border-bottom:1px solid #f3f4f6">
                        <td style="padding:.55rem 0;font-family:monospace"><?= e($trk['tracking_number'] ?? '') ?></td>
                        <td style="padding:.55rem;color:#6b7280">
                            <?= e(strtoupper((string)($trk['tracking_type'] ?? ''))) ?>
                            <?php if (!empty($trk['carrier_name'])): ?>
                                · <?= e($trk['carrier_name']) ?>
                            <?php endif; ?>
                        </td>
                        <td style="padding:.55rem;color:#6b7280"><?= e((string)($trk['created_at'] ?? '')) ?></td>
                        <td style="padding:.55rem 0;text-align:right">
                            <?php if (!empty($trk['label_path'])): ?>
                                <a href="<?= e($trk['label_path']) ?>" target="_blank" rel="noopener"
                                   class="btn btn--secondary btn--sm">Print</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        </div>
    <?php endif; ?>

</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
