<?php ob_start();
$company_defaults = $company_defaults ?? [];

$termDaysMap = [];
foreach ($payment_terms as $pt) {
    $termDaysMap[(int)$pt['id']] = (int)$pt['days_due'];
}

$defaultTaxId  = (int)($company_defaults['default_tax_rate_id'] ?? 0);
$defaultTaxPct = 0;
if (!$defaultTaxId) {
    foreach ($tax_rates as $tr) {
        if (stripos($tr['name'], 'out of state') !== false) {
            $defaultTaxId  = (int)$tr['id'];
            break;
        }
    }
}
foreach ($tax_rates as $tr) {
    if ((int)$tr['id'] === $defaultTaxId) {
        $defaultTaxPct = (float)$tr['rate'] * 100;
        break;
    }
}

$defaultTermId    = (int)($company_defaults['default_payment_term_id'] ?? 0);
$defaultShipViaId = (int)($company_defaults['default_ship_via_id']     ?? 0);
$currentUser = \App\Core\Auth::user();
?>

<div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.25rem">
    <div>
        <a href="/sales-orders" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Sales Orders
        </a>
        <h1 class="page-title" style="margin-top:.25rem">New Sales Order</h1>
    </div>
</div>

<form method="post" action="/sales-orders" id="soForm" enctype="multipart/form-data">
<?= csrf_field() ?>

<!-- ═══════════════════════════════════════════════════════════════════════════
     SALES ORDER DOCUMENT
     ═══════════════════════════════════════════════════════════════════════════ -->
<div style="background:#fff;border:1px solid #d1d5db;border-radius:8px;box-shadow:0 1px 4px rgba(0,0,0,.08);overflow:visible;font-family:inherit">

    <!-- ── Customer/Job bar ─────────────────────────────────────────────── -->
    <div style="padding:1rem 1.5rem;background:#f8f9fb;border-bottom:1px solid #d1d5db">
        <div style="display:flex;align-items:center;gap:1rem;flex-wrap:wrap">
            <label style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;white-space:nowrap">Customer / Job</label>
            <div style="position:relative;flex:1;max-width:520px">
                <input type="text" id="customerSearch" placeholder="Search by name…" autocomplete="off"
                    style="width:100%;padding:.65rem .85rem;font-size:1rem;border:1px solid #d1d5db;border-radius:6px;background:#fff;box-sizing:border-box">
                <input type="hidden" name="customer_id" id="customerId" required>
                <div id="customerSuggestions" style="display:none;position:absolute;top:100%;left:0;right:0;z-index:9999;margin-top:2px;background:#fff;border:1px solid #c8c8c8;border-radius:6px;box-shadow:0 8px 28px rgba(0,0,0,.18);max-height:300px;overflow-y:auto"></div>
            </div>
            <div id="customerSelected" style="display:none;flex:1;max-width:520px;padding:.55rem .85rem;background:#fff;border:1px solid #d1d5db;border-radius:6px;font-size:1rem;font-weight:600;display:none;align-items:center;justify-content:space-between;gap:.5rem"></div>
        </div>
    </div>

    <!-- ── Header: SO title | date+SO# | Bill To | Ship To ──────────────── -->
    <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #d1d5db;table-layout:fixed">
        <colgroup>
            <col style="width:200px">
            <col style="width:175px">
            <col>
            <col>
        </colgroup>
        <tr>
            <!-- Sales Order title + SO# -->
            <td style="width:200px;padding:1.25rem 1.5rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="font-size:1.75rem;font-weight:700;color:#111;letter-spacing:-.02em;margin-bottom:1.25rem">Sales Order</div>
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem">S.O. No.</div>
                <div style="padding:.6rem .85rem;background:#f3f4f6;border:1px solid #d1d5db;border-radius:6px;font-size:1rem;font-weight:700;color:#374151"><?= e($next_so_number) ?></div>
            </td>
            <!-- Date + Ship Date -->
            <td style="width:175px;padding:1rem 1.25rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem">Date</div>
                <input type="date" name="order_date" value="<?= date('Y-m-d') ?>" required
                    style="width:100%;padding:.65rem .75rem;font-size:.95rem;border:1px solid #d1d5db;border-radius:6px;background:#fff;box-sizing:border-box;margin-bottom:.85rem">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem">Ship Date</div>
                <input type="date" name="requested_ship_date"
                    style="width:100%;padding:.65rem .75rem;font-size:.95rem;border:1px solid #d1d5db;border-radius:6px;background:#fff;box-sizing:border-box">
            </td>
            <!-- Bill To -->
            <td style="padding:1rem 1.25rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem">Name / Address</div>
                <div id="billToBox" style="padding:.75rem 1rem;min-height:110px;background:#f8f9fb;border:1px solid #d1d5db;border-radius:6px;font-size:.9rem;line-height:1.8;color:#374151">
                    <span style="color:#9ca3af">Select a customer above</span>
                </div>
            </td>
            <!-- Ship To -->
            <td style="padding:1rem 1.25rem;vertical-align:top">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem;display:flex;align-items:center;gap:.5rem">
                    Ship To
                    <label style="font-size:.8rem;font-weight:600;text-transform:none;letter-spacing:0;display:inline-flex;align-items:center;gap:.3rem;cursor:pointer;color:#6b7280">
                        <input type="checkbox" id="sameAsBilling" checked style="accent-color:#0A3D91"> Same as billing
                    </label>
                </div>
                <div id="shipSameBox" style="padding:.75rem 1rem;min-height:110px;background:#f8f9fb;border:1px solid #d1d5db;border-radius:6px;font-size:.9rem;color:#9ca3af">
                    Same as billing address
                </div>
                                <?php /* Saved ship-to locations. Hidden until a customer is chosen and
                         they have some: an empty dropdown on every order is clutter, and
                         most accounts ship to one place. */ ?>
                <select id="shipLocationPicker" style="<?= soInpStyle() ?>;display:none;margin-bottom:.4rem">
                    <option value="">— Pick a saved location —</option>
                </select>
                <div id="shipEditBox" style="display:none">
                    <div style="display:flex;flex-direction:column;gap:.4rem">
                        <input type="text" name="ship_name"      placeholder="Name / Attn"  style="<?= soInpStyle() ?>">
                        <input type="text" name="ship_address_1" placeholder="Address"      style="<?= soInpStyle() ?>">
                        <input type="text" name="ship_address_2" placeholder="Address 2"    style="<?= soInpStyle() ?>">
                        <div style="display:grid;grid-template-columns:1fr 52px 85px;gap:.35rem">
                            <input type="text" name="ship_city"  placeholder="City"         style="<?= soInpStyle() ?>">
                            <input type="text" name="ship_state" placeholder="ST" maxlength="2" style="<?= soInpStyle() ?>;text-transform:uppercase">
                            <input type="text" name="ship_zip"   placeholder="Zip"          style="<?= soInpStyle() ?>">
                        </div>
                        <input type="text" name="ship_phone" placeholder="Phone" style="<?= soInpStyle() ?>">
                    </div>
                </div>
                <div id="shipLocationNote" style="display:none;font-size:.82rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:4px;padding:.4rem .55rem;margin-top:.4rem;white-space:pre-wrap"></div>
            </td>
        </tr>
    </table>


    <!-- ── Channel ───────────────────────────────────────────────────────
         Where the order came from. Not cosmetic: a marketplace order must NOT be
         charged sales tax, because Amazon has already collected and remitted it, and
         the channel is what tells the tax engine so. It also decides which records the
         QuickBooks bridge is allowed to take.
    -->
    <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #d1d5db;background:#f8f9fb;table-layout:fixed">
        <tr>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="<?= soLblStyle() ?>">Channel</div>
                <select name="channel" id="soChannel" style="<?= soInpStyle() ?>">
                    <?php foreach ([
                        'direct'  => 'Direct',
                        'amazon'  => 'Amazon',
                        'website' => 'Website',
                        'pickup'  => 'Pickup',
                        'edi'     => 'EDI',
                        'other'   => 'Other',
                    ] as $chKey => $chLabel): ?>
                        <option value="<?= e($chKey) ?>"<?= ($soChannelValue ?? 'direct') === $chKey ? ' selected' : '' ?>><?= e($chLabel) ?></option>
                    <?php endforeach; ?>
                </select>
                <div id="chHint" style="font-size:.72rem;color:#6b7280;margin-top:.4rem;line-height:1.4"></div>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:30%">
                <div style="<?= soLblStyle() ?>">Marketplace Order ID</div>
                <input type="text" name="channel_reference" id="soChannelRef" maxlength="100"
                       value="<?= e($soChannelRef ?? '') ?>"
                       placeholder="e.g. 113-1234567-1234567" style="<?= soInpStyle() ?>">
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:25%" id="mktTaxCell">
                <div style="<?= soLblStyle() ?>">Tax Amazon Collected</div>
                <input type="number" step="0.01" min="0" name="marketplace_tax_collected"
                       value="<?= e((string)($soMktTax ?? '')) ?>"
                       placeholder="0.00" style="<?= soInpStyle() ?>">
                <div style="font-size:.72rem;color:#9ca3af;margin-top:.3rem;line-height:1.35">
                    From the packing slip. Recorded only &mdash; never billed, never remitted.
                </div>
            </td>
            <td style="padding:.85rem 1.25rem;vertical-align:top;width:25%" id="mktFeeCell">
                <div style="<?= soLblStyle() ?>">Amazon Fee</div>
                <input type="number" step="0.01" min="0" name="marketplace_fee"
                       value="<?= e((string)($soMktFee ?? '')) ?>"
                       placeholder="0.00" style="<?= soInpStyle() ?>">
                <div style="font-size:.72rem;color:#9ca3af;margin-top:.3rem;line-height:1.35">
                    What Amazon keeps. A cost to USSC &mdash; never billed to the buyer.
                </div>
            </td>
        </tr>
    </table>

    <!-- ── Meta row: PO · Terms · Rep · Processed By · Ship Via ──────────── -->
    <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #d1d5db;background:#f8f9fb;table-layout:fixed">
        <tr>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="<?= soLblStyle() ?>">P.O. No.</div>
                <input type="text" name="po_number" id="poNumber" maxlength="100" style="<?= soInpStyle() ?>">
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="<?= soLblStyle() ?>">Terms</div>
                <select name="payment_term_id" id="soTermSelect" style="<?= soInpStyle() ?>">
                    <option value="">— Select —</option>
                    <?php foreach ($payment_terms as $pt): ?>
                        <option value="<?= (int)$pt['id'] ?>" <?= (int)$pt['id'] === $defaultTermId ? 'selected' : '' ?>><?= e($pt['name']) ?></option>
                    <?php endforeach; ?>
                </select>

                <?php /*
                 * How this order is being paid for. Chip, 2 Dec 2026: every order and invoice
                 * needs it on the face of the document, and a credit card order cannot go to
                 * shipping until the money is in.
                 *
                 * Not the same thing as Terms above: terms are when payment is due, this is by
                 * what means. An order can be on Net 30 and settled by ACH.
                 */ ?>
                <div style="margin-top:.6rem">
                    <div style="<?= soLblStyle() ?>">Payment type <span style="color:#b91c1c">*</span></div>
                    <select name="payment_type" required style="<?= soInpStyle() ?>">
                        <option value="">— Not recorded —</option>
                        <?php foreach (\App\Services\PaymentType::LABELS as $ptKey => $ptLabel): ?>
                            <option value="<?= $ptKey ?>" <?= (string)old('payment_type', '') === $ptKey ? 'selected' : '' ?>><?= e($ptLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="<?= soLblStyle() ?>">Rep</div>
                <select name="rep_id" style="<?= soInpStyle() ?>">
                    <option value="">— None —</option>
                    <?php foreach ($reps as $rep): ?>
                        <option value="<?= (int)$rep['id'] ?>"><?= e($rep['last_name'] . ', ' . $rep['first_name']) ?><?= $rep['rep_code'] ? ' (' . e($rep['rep_code']) . ')' : '' ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="<?= soLblStyle() ?>">Processed By</div>
                <select name="processed_by_id" style="<?= soInpStyle() ?>">
                    <?php foreach ($users as $u): ?>
                        <option value="<?= (int)$u['id'] ?>" <?= (int)$u['id'] === (int)$currentUser['id'] ? 'selected' : '' ?>>
                            <?= e($u['first_name'] . ' ' . $u['last_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </td>
            <td style="padding:.85rem 1.25rem;vertical-align:top;width:20%">
                <div style="<?= soLblStyle() ?>">Ship Via</div>
                <select name="ship_via_id" id="shipViaSelect" style="<?= soInpStyle() ?>">
                    <option value="" data-mode="">— Select —</option>
                    <?php foreach ($ship_via_options as $sv): ?>
                        <option value="<?= (int)$sv['id'] ?>" data-mode="<?= e($sv['ship_mode'] ?? 'other') ?>" data-carrier="<?= e($sv['carrier_code'] ?? '') ?>"
                            <?= (int)$sv['id'] === $defaultShipViaId ? 'selected' : '' ?>><?= e($sv['name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </td>
        </tr>
    </table>

<?php /*
 * The shortage alert and the customer's answer, directly above the lines.
 *
 * It used to sit below the Submit buttons, at the very bottom of the page. Chip, 2 Dec
 * 2026: a sales person keying an order has to be told WHILE the customer is on the
 * phone, and an alert below the button that ends the task is one nobody reads. The row
 * badge marks which line; this says what to do about it.
 */ ?>
<?php include BASE_PATH . '/app/Views/partials/stock_alert.php'; ?>

    <!-- ── Line Items ───────────────────────────────────────────────────── -->
    <div style="border-bottom:2px solid #d1d5db">
        <div style="display:flex;justify-content:flex-end;padding:.6rem 1rem;background:#f8f9fb;border-bottom:1px solid #d1d5db">
            <button type="button" class="btn btn--sm btn--secondary" id="addLineBtn">+ Add Line</button>
        </div>
        <div style="overflow-x:auto">
            <table style="width:100%;border-collapse:collapse;font-size:.925rem">
                <colgroup>
                    <col style="width:155px">
                    <col><!-- desc -->
                    <col style="width:88px">
                    <col style="width:65px">
                    <col style="width:120px">
                    <col style="width:72px">
                    <col style="width:50px">
                    <col style="width:120px">
                    <col style="width:34px">
                </colgroup>
                <thead>
                    <tr style="background:#f8f9fb;border-bottom:1px solid #d1d5db">
                        <th style="<?= soThStyle() ?>">Item</th>
                        <th style="<?= soThStyle() ?>">Description</th>
                        <th style="<?= soThStyle() ?>;text-align:right">Quantity</th>
                        <th style="<?= soThStyle() ?>">U/M</th>
                        <th style="<?= soThStyle() ?>;text-align:right">Price Each</th>
                        <th style="<?= soThStyle() ?>;text-align:right">Disc %</th>
                        <th style="<?= soThStyle() ?>;text-align:center">Tax</th>
                        <th style="<?= soThStyle() ?>;text-align:right">Amount</th>
                        <th style="<?= soThStyle() ?>"></th>
                    </tr>
                </thead>
                <tbody id="lineBody"></tbody>
                <tfoot>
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
                    <?php /* Shipping is charged, not picked. It becomes its own line on
                             the order so it reads correctly on the invoice, and the
                             shipping screens already know to keep charge lines off the
                             bench — nobody goes and finds a box of handling. */ ?>
                    <tr>
                        <td colspan="7" style="padding:.5rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">
                            Shipping &amp; handling
                        </td>
                        <td style="padding:.5rem .75rem;text-align:right">
                            <input type="number" name="shipping_amount" id="fShipAmount"
                                   step="0.01" min="0" placeholder="0.00"
                                   style="width:100%;max-width:7.5rem;padding:.35rem .5rem;border:1px solid #d1d5db;
                                          border-radius:6px;font-family:monospace;text-align:right;font-size:.9rem">
                            <div style="margin-top:.35rem;text-align:right">
                                <button type="button" id="fQuoteBtn" class="btn btn--sm btn--secondary"
                                        style="font-size:.78rem">Get FedEx quote</button>
                            </div>
                            <div id="fQuoteOut" style="margin-top:.4rem;font-size:.8rem;text-align:left"></div>
                        </td>
                        <td></td>
                    </tr>
                    <tr>
                        <td colspan="7" style="padding:.7rem .75rem;text-align:right">
                            <label style="display:inline-flex;align-items:center;gap:.6rem;font-weight:600;color:#374151">
                                Tax
                                <select name="tax_rate_id" id="taxRateSelect"
                                    style="padding:.4rem .6rem;font-size:.875rem;border:1px solid #d1d5db;border-radius:6px;background:#fff">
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
                </tfoot>
            </table>
        </div>
    </div>

    <!-- ── Footer: Customer Message · Internal Notes · Memo ─────────────── -->
    <div style="display:grid;grid-template-columns:300px 1fr 1fr;gap:1.5rem;padding:1.25rem 1.5rem;border-bottom:1px solid #d1d5db;align-items:start">
        <div>
            <div style="<?= soLblStyle() ?>">Customer Message</div>
            <select name="customer_message_id" style="<?= soInpStyle() ?>;margin-bottom:.85rem">
                <option value="">— None —</option>
                <?php foreach ($customer_messages as $cm): ?>
                    <option value="<?= (int)$cm['id'] ?>"><?= e($cm['message']) ?></option>
                <?php endforeach; ?>
            </select>
            <div style="<?= soLblStyle() ?>">Internal Notes</div>
            <textarea name="internal_notes" rows="3" style="<?= soInpStyle() ?>;resize:vertical"></textarea>
        </div>
        <div>
            <div style="<?= soLblStyle() ?>">Memo</div>
            <textarea name="memo" rows="5" style="<?= soInpStyle() ?>;resize:vertical"></textarea>
        </div>
        <!--
            Attach the customer's PO while keying the order from it.

            The file is held until the order is saved, because a document has to hang off
            a sales order id and there is no id until then. Making someone save, reopen
            and scroll to file the one document most likely to need filing is backwards -
            the PO is usually open on screen at this exact moment.
        -->
        <div>
            <div style="<?= soLblStyle() ?>">Customer PO <span style="font-weight:400;color:#9ca3af">(optional)</span></div>
            <input type="file" name="binder_file[]" multiple
                   accept=".pdf,.png,.jpg,.jpeg,.gif,.webp,.tif,.tiff,.txt,.csv,.doc,.docx,.xls,.xlsx,.eml,.msg"
                   id="binderFile"
                   style="<?= soInpStyle() ?>;padding:.4rem;background:#fff">
            <div style="font-size:.75rem;color:#9ca3af;margin-top:.4rem;line-height:1.4">
                Several files are fine — a PO that arrived as separate scanned pages, say.
                All are filed as the Customer PO; other kinds of paperwork can be added from
                the saved order, where you pick the type. Keep one upload under 40&nbsp;MB.
            </div>
        </div>
    </div>

    <!-- ── Actions ──────────────────────────────────────────────────────── -->
    <div style="display:flex;justify-content:flex-end;gap:.75rem;padding:1rem 1.5rem;background:#f8f9fb">
        <a href="/sales-orders" class="btn btn--secondary">Cancel</a>
        <?php /* This one sends no so_action, so the order is saved as a draft - and a
                 draft is invisible to shipping. It used to say just "Save & New", which
                 made it the quietest way in the system to lose an order: enter five,
                 press it five times, and none of them reach the warehouse. The button
                 still does the same thing; it now says so. */ ?>
        <button type="submit" name="_action" value="save_new" class="btn btn--secondary">Save draft &amp; New</button>
        <?php /* Two actions, because there are two things somebody means. A draft is
                 work in progress that nobody else can see; submitting is what puts it
                 in front of the shipping clerk. Saying so on the buttons beats leaving
                 it to a status dropdown nobody reads. */ ?>
        <button type="submit" name="so_action" value="draft" class="btn btn--secondary">Save as draft</button>
        <button type="submit" name="so_action" value="submit" class="btn btn--primary">Submit for shipping</button>
    </div>

</div><!-- /document -->
</form>

<?php
function soInpStyle(): string {
    return 'width:100%;padding:.62rem .75rem;font-size:.95rem;font-family:inherit;line-height:1.45;background:#fff;color:#111;border:1px solid #d1d5db;border-radius:6px;box-sizing:border-box';
}
function soLblStyle(): string {
    return 'font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem';
}
function soThStyle(): string {
    return 'padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;white-space:nowrap;text-align:left';
}
?>

<script>
/*
 * The marketplace fields only make sense for a marketplace order, and the tax
 * consequence is worth stating on screen rather than leaving someone to discover it
 * on the invoice.
 */
(function () {
    var sel  = document.getElementById('soChannel');
    var cell = document.getElementById('mktTaxCell');
    var ref  = document.getElementById('soChannelRef');
    var hint = document.getElementById('chHint');
    if (!sel) return;

    function sync() {
        var amazon = sel.value === 'amazon';
        if (cell) cell.style.display = amazon ? '' : 'none';
        var feeCell = document.getElementById('mktFeeCell');
        if (feeCell) feeCell.style.display = amazon ? '' : 'none';
        if (ref)  ref.closest('td').style.display = (amazon || sel.value === 'website') ? '' : 'none';
        if (hint) {
            hint.textContent = amazon
                ? 'No sales tax will be charged — Amazon collected and remits it.'
                : (sel.value === 'website' ? 'Tax is calculated from the ship-to address.' : '');
        }
    }
    sel.addEventListener('change', sync);
    sync();
})();

/*
 * A customer PO is filed under its PO number - that is what people search by years
 * later - so the binder refuses one without it. Ask here, where the order can still be
 * fixed in place, rather than after saving when the message arrives too late to be
 * useful.
 */
(function () {
    var file = document.getElementById('binderFile');
    var po   = document.getElementById('poNumber');
    if (!file || !po) return;

    file.addEventListener('change', function () {
        po.required = !!file.files.length;
        if (po.required && !po.value.trim()) {
            po.focus();
        }
    });
})();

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
                <div class="f-stock" style="margin-top:.15rem;min-height:1em"></div>
            </td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="text" name="line_desc[]" value="${esc(d.name||d.description||'')}" class="f-desc" placeholder="Description" style="${INP}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="number" name="line_qty[]"      value="${d.qty||1}"   class="f-qty f-calc"   step="1" min="0" style="${INP_R}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="text"   name="line_uom[]"      value="${esc(d.uom||'')}" class="f-uom" maxlength="10" style="${INP}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="number" name="line_price[]"    value="${d.price||''}" class="f-price f-calc" step="0.01" min="0" placeholder="0.00" style="${INP_R}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle"><input type="number" name="line_discount[]" value="${d.disc||0}"  class="f-disc f-calc"  step="any" min="0" max="100" style="${INP_R}"></td>
            <td style="padding:.3rem .4rem;vertical-align:middle;text-align:center"><input type="checkbox" name="line_taxable[]" value="1" class="f-tax f-calc" ${d.taxable?'checked':''}></td>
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

        /*
         * Shipping is part of the total.
         *
         * It saves as a line, so the stored total has always included it — but the
         * figure on the screen was adding up the line ROWS only, and the shipping
         * field is not one of them. The number you read and the number that saved
         * disagreed, which is the worst way for a total to be wrong.
         *
         * Subtotal stays goods-only, which is what a subtotal means.
         */
        const ship=parseFloat(document.getElementById('fShipAmount').value)||0;

        document.getElementById('fSubtotal').textContent=fmt(sub);
        const dr=document.getElementById('fDiscRow');
        dr.style.display=disc>0?'':'none';
        if(disc>0) document.getElementById('fDiscount').textContent='−'+fmt(disc);
        document.getElementById('fTax').textContent=fmt(taxAmt);
        document.getElementById('fTotal').textContent=fmt(sub-disc+taxAmt+ship);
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
                // Whoever is buying decides the price, so the lookup is told.
                const cust=document.getElementById('customerId');
                const who=cust && cust.value ? '&customer_id='+encodeURIComponent(cust.value) : '';
                fetch('/products/autocomplete?q='+encodeURIComponent(q)+who)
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
                (p.price?`<span style="margin-left:auto;color:#6b7280;font-size:.85rem">${fmt(p.price)}`
                    + (p.price_label && p.price_label!=='retail'
                        ? ` <span style="color:${p.price_fell_back?'#b45309':'#0A3D91'}">${esc(p.price_label)}</span>` : '')
                    + `</span>`:'');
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
     * Keep one empty row at the bottom.
     *
     * The form drew three and then made you reach for a button, which breaks the
     * rhythm of typing an order — the next line should just be there. Only ever one
     * spare, so a saved order does not collect blanks.
     */
    function ensureSpareRow(){
        const rows=[...document.querySelectorAll('#lineBody tr')];
        if(!rows.length){addLine();return;}
        const last=rows[rows.length-1];
        const used=['.f-code','.f-desc'].some(sel=>(last.querySelector(sel)?.value||'').trim()!=='')
                 || parseFloat(last.querySelector('.f-price')?.value||0)>0;
        if(used) addLine();
    }
    var FREIGHT_MARKUP = <?= json_encode((float)(\App\Core\Config::get('shipping.freight_markup') ?? 20.0)) ?>;
    document.getElementById('lineBody').addEventListener('input',ensureSpareRow);
    document.getElementById('fShipAmount').addEventListener('input',recalcAll);

    /*
     * Ask FedEx what it would cost.
     *
     * Quoted from what is on the form, because the order is not saved yet. The boxes
     * come from the same cartonizer the label screen uses, so the quote and the label
     * are describing the same parcels rather than two guesses.
     */
    (function(){
        const btn=document.getElementById('fQuoteBtn'), out=document.getElementById('fQuoteOut');
        if(!btn) return;

        /*
         * Only offer the quote when a parcel carrier is selected.
         *
         * Nobody can ask FedEx what an LTL pallet costs, and a button that is always
         * going to answer "this is freight" is just a thing to press and be told off
         * by. Freight gets the Keubix reminder instead, which is the actual next step.
         */
        const via=document.getElementById('shipViaSelect');
        const wrap=btn.parentNode;
        function syncQuoteBtn(){
            const opt = via && via.selectedIndex>=0 ? via.options[via.selectedIndex] : null;
            const mode = opt ? (opt.dataset.mode||'') : '';
            const carrier = opt ? (opt.dataset.carrier||'') : '';

            // FedEx only, and only once something is actually chosen. Nothing selected
            // is not a parcel shipment, it is an unanswered question.
            const canQuote = carrier==='fedex';
            wrap.style.display = canQuote ? '' : 'none';

            if(canQuote){
                if(out.textContent.indexOf('Keubix')>-1 || out.textContent.indexOf('Choose')>-1) out.innerHTML='';
                return;
            }
            if(mode==='freight'){
                out.innerHTML='<div style="color:#6b7280">Freight — get the price from Keubix and add $'
                             + FREIGHT_MARKUP.toFixed(2) + '.</div>';
            } else if(!opt || opt.value===''){
                out.innerHTML='<div style="color:#9ca3af">Choose how it ships to price it.</div>';
            } else {
                out.innerHTML='<div style="color:#9ca3af">No quote for this carrier — type the amount.</div>';
            }
        }
        if(via) via.addEventListener('change',syncQuoteBtn);
        syncQuoteBtn();
        btn.addEventListener('click',function(){
            // The order form by id, not the first form on the page. The topbar has a
            // company-switch form above it, so querySelector('form') posted that one —
            // no customer, no lines, no address, and a quote that could only ever
            // answer "add the delivery ZIP code first".
            const fd=new FormData(document.getElementById('soForm'));
            btn.disabled=true; btn.textContent='Asking FedEx…';
            out.innerHTML='';
            fetch('/sales-orders/quote-shipping',{method:'POST',body:fd})
                .then(r=>r.json())
                .then(d=>{
                    btn.disabled=false; btn.textContent='Get FedEx quote';
                    if(!d.ok){ out.innerHTML='<div style="color:#b45309">'+esc(d.message||'No quote.')+'</div>'; return; }
                    let h='<div style="color:#6b7280;margin-bottom:.3rem">'+d.boxes+' box(es), '+d.weight+' lb — '
                        +'FedEx price plus $'+Number(d.markup).toFixed(2)+'. Click one to use it.</div>';
                    if(d.sandbox){
                        h+='<div style="color:#b45309;margin-bottom:.3rem">Sandbox rates — list price, not '
                          +'USSC\u2019s negotiated account rates. Expect these to be high.</div>';
                    }
                    d.rates.forEach(function(r){
                        h+='<div class="q-rate" data-charge="'+r.charge+'" style="display:flex;justify-content:space-between;'
                          +'gap:1rem;padding:.3rem .45rem;cursor:pointer;border-radius:5px">'
                          +'<span>'+esc(r.label)+'</span>'
                          +'<span style="font-family:monospace"><span style="color:#9ca3af">'+fmt(r.cost)+'</span> → <strong>'+fmt(r.charge)+'</strong></span>'
                          +'</div>';
                    });
                    out.innerHTML=h;
                    out.querySelectorAll('.q-rate').forEach(function(el){
                        el.addEventListener('mouseover',()=>el.style.background='#eff6ff');
                        el.addEventListener('mouseout', ()=>el.style.background='');
                        el.addEventListener('click',function(){
                            document.getElementById('fShipAmount').value=Number(this.dataset.charge).toFixed(2);
                            out.innerHTML='<div style="color:#166534">Shipping set to '+fmt(this.dataset.charge)+'.</div>';
                            recalcAll();
                        });
                    });
                })
                .catch(()=>{ btn.disabled=false; btn.textContent='Get FedEx quote';
                             out.innerHTML='<div style="color:#b45309">Could not reach the quote service.</div>'; });
        });
    }());


    /* Same-as-billing */
    const sameCb=document.getElementById('sameAsBilling');
    function toggleShip(){
        const s=sameCb.checked;
        document.getElementById('shipEditBox').style.display=s?'none':'block';
        document.getElementById('shipSameBox').style.display=s?'block':'none';
    }
    sameCb.addEventListener('change',toggleShip);
    toggleShip();

    /* Customer autocomplete */
    const csearch=document.getElementById('customerSearch');
    const cid=document.getElementById('customerId');
    const csugg=document.getElementById('customerSuggestions');
    const csel=document.getElementById('customerSelected');
    const billBox=document.getElementById('billToBox');
    let ctimer;

    csearch.addEventListener('input',function(){
        clearTimeout(ctimer);
        const q=this.value.trim();
        if(q.length<2){csugg.style.display='none';return;}
        ctimer=setTimeout(()=>{
            fetch('/customers/autocomplete?q='+encodeURIComponent(q))
                .then(r=>r.json()).then(items=>{
                    csugg.innerHTML='';
                    if(!items.length){csugg.style.display='none';return;}
                    items.slice(0,12).forEach(c=>{
                        const d=document.createElement('div');
                        d.style.cssText='padding:.65rem 1rem;cursor:pointer;font-size:.95rem;border-bottom:1px solid #eee;color:#111';
                        d.textContent=c.company_name;
                        d.addEventListener('mouseover',()=>d.style.background='#f0f4ff');
                        d.addEventListener('mouseout', ()=>d.style.background='');
                        d.addEventListener('mousedown',e=>{e.preventDefault();selectCustomer(c);});
                        csugg.appendChild(d);
                    });
                    csugg.style.display='block';
                }).catch(()=>{});
        },250);
    });

    function selectCustomer(c){
        cid.value=c.id;
        csearch.style.display='none';
        csugg.style.display='none';
        csel.style.display='flex';
        csel.innerHTML=`<strong>${esc(c.company_name)}</strong><button type="button" class="btn btn--xs btn--secondary" id="chgCust">Change</button>`;
        document.getElementById('chgCust').addEventListener('click',()=>{
            cid.value='';csearch.value='';
            csearch.style.display='';csel.style.display='none';
            billBox.innerHTML='<span style="color:#9ca3af">Select a customer above</span>';
            csearch.focus();
        });
        fetch('/customers/'+c.id+'/json').then(r=>r.json()).then(cd=>{
            if(!cd) return;
            let h='<strong>'+esc(cd.company_name||'')+'</strong>';
            if(cd.bill_address_1) h+='<br>'+esc(cd.bill_address_1);
            if(cd.bill_address_2) h+='<br>'+esc(cd.bill_address_2);
            if(cd.bill_city) h+='<br>'+esc(cd.bill_city)+(cd.bill_state?', '+esc(cd.bill_state):'')+' '+esc(cd.bill_zip||'');
            if(cd.phone) h+='<br><span style="color:#9ca3af">'+esc(cd.phone)+'</span>';
            billBox.innerHTML=h;
            renderShipLocations(cd.locations);
            if(cd.payment_term_id){
                const sel=document.querySelector('[name="payment_term_id"]');
                if(sel) sel.value=cd.payment_term_id;
            }
        }).catch(()=>{});
    }

    const preId=new URLSearchParams(window.location.search).get('customer_id');
    if(preId){
        fetch('/customers/'+preId+'/json').then(r=>r.json())
            .then(cd=>{if(cd&&cd.id) selectCustomer({id:cd.id,company_name:cd.company_name});}).catch(()=>{});
    }
    document.addEventListener('click',e=>{
        if(!csearch.contains(e.target)&&!csugg.contains(e.target)) csugg.style.display='none';
    });

    addLine();addLine();addLine();
    recalcAll();
})();

    /*
     * Ship-to locations.
     *
     * The dropdown FILLS the address fields; it does not replace them, and the order
     * stores the address it was given rather than a pointer to the location. An order
     * shipped to an address has to still say that address in five years, after somebody
     * has edited or closed the location it came from.
     */
    let _shipLocations = [];

    function renderShipLocations(list) {
        _shipLocations = Array.isArray(list) ? list : [];
        const sel = document.getElementById('shipLocationPicker');
        if (!sel) return;

        if (!_shipLocations.length) { sel.style.display = 'none'; return; }

        /* Its own escaper on purpose: this block is appended to a page that defines
           esc() more than once, in scopes that are not all the same one. Depending on
           which esc() happens to be visible here is how a page breaks later. */
        const escLoc = t => String(t == null ? '' : t)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/"/g, '&quot;');

        sel.innerHTML = '<option value="">— Pick a saved location —</option>' +
            _shipLocations.map((l, i) =>
                '<option value="' + i + '">' + escLoc(l.label) +
                (l.city ? ' — ' + escLoc(l.city) + (l.state ? ', ' + escLoc(l.state) : '') : '') +
                (l.is_default ? ' (default)' : '') + '</option>'
            ).join('');
        sel.style.display = '';
    }

    document.addEventListener('change', function (ev) {
        if (!ev.target || ev.target.id !== 'shipLocationPicker') return;
        const loc = _shipLocations[parseInt(ev.target.value, 10)];
        if (!loc) return;

        const same = document.getElementById('sameAsBilling');
        if (same && same.checked) { same.checked = false; same.dispatchEvent(new Event('change')); }

        const put = (name, value) => {
            const el = document.querySelector('[name="' + name + '"]');
            if (el) el.value = value || '';
        };
        put('ship_name',      loc.attn || loc.label);
        put('ship_address_1', loc.address_1);
        put('ship_address_2', loc.address_2);
        put('ship_city',      loc.city);
        put('ship_state',     loc.state);
        put('ship_zip',       loc.postal_code);
        // The order form has a dock phone field; the quote form does not. put() is a
        // no-op when the field is absent.
        put('ship_phone',     loc.phone);

        if (loc.notes) {
            const box = document.getElementById('shipLocationNote');
            if (box) { box.textContent = loc.notes; box.style.display = ''; }
        }
    });

</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
