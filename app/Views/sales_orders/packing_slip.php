<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Packing Slip — Order #<?= e($so['so_number']) ?></title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body { font-family: Arial, sans-serif; font-size: 11pt; color: #1a1a1a; background: #fff; }
.page { max-width: 780px; margin: 0 auto; padding: 32px; }

.hdr { display: table; width: 100%; margin-bottom: 20px; }
.hdr-l { display: table-cell; vertical-align: top; width: 55%; }
.hdr-r { display: table-cell; vertical-align: top; text-align: right; }
.company-name { font-size: 18pt; font-weight: 700; color: #222b59; }
.company-info { font-size: 9pt; color: #555; margin-top: 4px; line-height: 1.6; }
.doc-title { font-size: 20pt; font-weight: 700; color: #222b59; }
.doc-num { font-size: 11pt; color: #555; margin-top: 4px; }

.addr-row { display: table; width: 100%; margin-bottom: 20px; border-top: 2px solid #222b59; padding-top: 14px; }
.addr-col { display: table-cell; vertical-align: top; width: 50%; padding-right: 16px; }
.lbl { font-size: 8pt; font-weight: 700; text-transform: uppercase; letter-spacing: .05em; color: #888; margin-bottom: 5px; }
.val { font-size: 10pt; line-height: 1.6; }

.details-bar { background: #f3f4f6; border: 1px solid #e5e7eb; border-radius: 4px; padding: 8px 14px; margin-bottom: 18px; font-size: 10pt; }
.details-bar table { width: 100%; border-collapse: collapse; }
.details-bar td { padding: 2px 12px 2px 0; }
.details-bar .dlbl { color: #666; font-size: 9pt; }

table.lines { width: 100%; border-collapse: collapse; margin-bottom: 24px; }
table.lines th { background: #222b59; color: #fff; padding: 7px 10px; font-size: 9pt; text-align: left; font-weight: 600; }
table.lines th.r { text-align: right; }
table.lines td { padding: 8px 10px; font-size: 10pt; border-bottom: 1px solid #e5e7eb; vertical-align: middle; }
table.lines td.r { text-align: right; }
table.lines tr:nth-child(even) td { background: #f9fafb; }
.sku { font-family: monospace; font-size: 9pt; color: #666; }

/* Check boxes for warehouse */
.qty-check { display: inline-block; width: 28px; height: 28px; border: 2px solid #374151; border-radius: 4px; vertical-align: middle; }

.sig-row { display: table; width: 100%; margin-top: 32px; }
.sig-col { display: table-cell; width: 45%; padding-right: 24px; vertical-align: bottom; }
.sig-line { border-top: 1px solid #1a1a1a; margin-top: 40px; padding-top: 4px; font-size: 9pt; color: #555; }

.footer { margin-top: 32px; border-top: 1px solid #e5e7eb; padding-top: 12px; font-size: 8pt; color: #999; text-align: center; }

@media print {
    body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
    .no-print { display: none !important; }
    .page { padding: 16px; }
}
</style>
</head>
<body>

<div class="no-print" style="background:#f3f4f6;padding:10px 32px;display:flex;gap:10px;align-items:center">
    <button onclick="window.print()" style="background:#222b59;color:#fff;border:none;padding:8px 20px;border-radius:5px;font-size:11pt;cursor:pointer;font-weight:600">🖨 Print / Save PDF</button>
    <a href="#" onclick="window.close();return false;" style="color:#222b59;font-size:10pt;text-decoration:none">&larr; Close</a>
</div>

<div class="page">

    <div class="hdr">
        <div class="hdr-l">
            <div class="company-name"><?= e($company['name'] ?? 'US Specialty Coatings') ?></div>
            <div class="company-info">
                <?php if ($company['address_line1'] ?? ''): ?><?= e($company['address_line1']) ?><br><?php endif; ?>
                <?php if ($company['city'] ?? ''): ?><?= e($company['city']) ?><?= ($company['state'] ?? '') ? ', ' . e($company['state']) : '' ?> <?= e($company['postal_code'] ?? '') ?><br><?php endif; ?>
                <?php if ($company['phone'] ?? ''): ?><?= e($company['phone']) ?><?php endif; ?>
            </div>
        </div>
        <div class="hdr-r">
            <div class="doc-title">PACKING SLIP</div>
            <div class="doc-num">Order #<?= e($so['so_number']) ?></div>
            <div style="font-size:9pt;color:#888;margin-top:6px"><?= date('M j, Y') ?></div>
        </div>
    </div>

    <!-- Addresses -->
    <div class="addr-row">
        <div class="addr-col">
            <div class="lbl">Ship To</div>
            <div class="val">
                <strong><?= e($so['ship_to_name'] ?? $so['company_name']) ?></strong><br>
                <?php $addr = $so['ship_to_address_1'] ?? $so['bill_address_1'] ?? ''; ?>
                <?php if ($addr): ?><?= e($addr) ?><br><?php endif; ?>
                <?php
                $city  = $so['ship_to_city']  ?? $so['bill_city']  ?? '';
                $state = $so['ship_to_state'] ?? $so['bill_state'] ?? '';
                $zip   = $so['ship_to_zip']   ?? $so['bill_zip']   ?? '';
                if ($city): ?><?= e($city) ?><?= $state ? ', ' . e($state) : '' ?> <?= e($zip) ?><?php endif; ?>
            </div>
        </div>
        <div class="addr-col" style="padding-right:0">
            <div class="lbl">Order Info</div>
            <div class="val">
                <?php if ($so['po_number'] ?? ''): ?><strong>Customer PO:</strong> <?= e($so['po_number']) ?><br><?php endif; ?>
                <?php if ($so['requested_ship_date'] ?? ''): ?><strong>Ship Date:</strong> <?= e(date('M j, Y', strtotime($so['requested_ship_date']))) ?><br><?php endif; ?>
                <?php if ($so['ship_via_name'] ?? ''): ?><strong>Ship Via:</strong> <?= e($so['ship_via_name']) ?><br><?php endif; ?>
                <?php if (($so['ship_to_phone'] ?? '') || ($so['phone'] ?? '')): ?>
                    <strong>Phone:</strong> <?= e($so['ship_to_phone'] ?? $so['phone'] ?? '') ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Line items — NO prices on packing slip -->
    <table class="lines">
        <thead>
            <tr>
                <th style="width:14%">SKU</th>
                <th>Item Description</th>
                <th class="r" style="width:11%">Ordered</th>
                <th class="r" style="width:13%">This delivery</th>
                <th class="r" style="width:11%">To follow</th>
                <th class="r" style="width:9%">&#10003;</th>
            </tr>
        </thead>
        <tbody>
            <?php
            /*
             * The slip describes THIS box.
             *
             * The Shipped column repeated the ordered quantity, so a slip said the whole
             * order was in the box whatever was really going. On a part shipment it also
             * listed lines that went weeks ago, which is the one thing a customer uses
             * the slip to check.
             *
             * When anything has shipped before, only what is going now is listed. When
             * nothing has, every line is — that slip is printed ahead of picking and is
             * a checklist rather than a record.
             */
            // Charges are not in the box. Shipping and handling is money on the
            // invoice; printing it on the list of contents asks the customer to look
            // for it among the pails.
            $line_items = array_values(array_filter(
                $line_items,
                fn (array $l) => !\App\Repositories\SalesOrderRepository::isChargeLine($l)
            ));

            $slipShipped = fn (array $l) => (float)($l['qty_shipped'] ?? 0);
            $slipGoing   = fn (array $l) => max(0.0, (float)($l['qty_picked'] ?? 0) - $slipShipped($l));

            $slipPrior  = array_sum(array_map($slipShipped, $line_items));
            $slipNow    = array_sum(array_map($slipGoing,   $line_items));

            /*
             * Three different slips, and they were two.
             *
             * qty_shipped counts everything that has ever gone out, THIS shipment
             * included — so once an order was complete it read as entirely "earlier",
             * every line was filtered out as having nothing left to send, and the slip
             * printed with no contents at all under a line saying 17.00 went on an
             * earlier shipment and 3 lines are complete. Chip hit it reprinting the slip
             * for SO #27, which had shipped in one go: there was no earlier shipment.
             *
             *   REPRINT   nothing outstanding, something shipped — the record of what
             *             went. Lists the shipped quantities.
             *   PART      something going now, something gone before. Lists only what is
             *             in this box.
             *   CHECKLIST nothing shipped at all, printed ahead of picking. Lists
             *             everything ordered.
             */
            $slipReprint = $slipNow <= 0.0001 && $slipPrior > 0;
            $slipPart    = $slipNow > 0.0001  && $slipPrior > 0;

            /*
             * Worked out once, per line, and then only read.
             *
             * The note under the table and the rows above it were each deciding for
             * themselves what was in this delivery, and they disagreed: a slip printed
             * before picking listed every line as being in the box AND told the customer
             * the rest was to follow. The same mistake as the three places on the label
             * screen that each decided the ship mode for themselves.
             */
            $slipRows = [];

            foreach ($line_items as $slipLi) {
                $ordered = (float)($slipLi['qty_ordered'] ?? $slipLi['qty'] ?? 0);
                $sent    = $slipShipped($slipLi);
                $here    = $slipReprint ? $sent : $slipGoing($slipLi);

                // Printed ahead of picking: the slip is a checklist of the whole order,
                // so what is "in the box" is what was ordered.
                if (!$slipReprint && $slipPrior <= 0 && $here <= 0) {
                    $here = $ordered;
                }

                $slipRows[] = [
                    'line'    => $slipLi,
                    'ordered' => $ordered,
                    'here'    => $here,
                    // An over-ship is not a back order, hence the floor at zero.
                    'follow'  => max(0.0, $ordered - ($slipReprint ? $sent : $sent + $here)),
                    // Gone already, and nothing of it in front of him. Without this the
                    // line reads ordered 7, in this delivery 0, to follow 0 — which to
                    // the man on the dock says he is never getting it.
                    'earlier' => !$slipReprint && $here <= 0 && $sent > 0,
                ];
            }

            $slipToFollow = array_sum(array_column($slipRows, 'follow'));

            /*
             * Every line, every time. Chip, 3 Dec 2026: "Why would it not show all?
             * Let's say it's a 3 pallet order, one of the pallets needs the packing
             * slip."
             *
             * Hiding the lines that are not in this delivery was backwards. The man on
             * the dock with pallet two of three is holding the only piece of paper that
             * can tell him whether the rest of the order is coming or missing, and a
             * slip that silently leaves those lines off makes it look like the order
             * was only ever this much.
             *
             * So the lines all stay and the columns say which is which: what was
             * ordered, what is in front of him now, and what is still to come. Nothing
             * is left to be worked out from a sentence at the bottom.
             */
            ?>
            <?php foreach ($slipRows as $slipRow): ?>
            <?php
                $li       = $slipRow['line'];
                $mainDesc = trim($li['product_name'] ?? $li['description'] ?? '');
                $subDesc  = trim($li['description'] ?? '');
                $showSub  = $subDesc !== '' && strtolower($subDesc) !== strtolower($mainDesc);
            ?>
            <tr>
                <td class="sku"><?= e($li['sku'] ?? $li['quickbooks_item'] ?? '') ?></td>
                <td>
                    <?= e($mainDesc) ?>
                    <?php if ($showSub): ?>
                        <div style="font-size:9pt;color:#666;margin-top:2px"><?= e($subDesc) ?></div>
                    <?php endif; ?>
                </td>
                <?php
                // Going in this box: what has been picked and not yet sent. Before
                // anything is picked that is nothing, and the slip is a checklist — so
                // it falls back to the ordered quantity rather than printing zeros.
                $slipQty = $slipRow['here'];
                ?>
                <td class="r"><?= number_format($slipRow['ordered'], 2) ?> <?= e($li['uom_code'] ?? '') ?></td>
                <td class="r"<?= $slipQty <= 0 ? ' style="color:#999"' : '' ?>><?= number_format($slipQty, 2) ?> <?= e($li['uom_code'] ?? '') ?></td>
                <td class="r"<?= $slipRow['follow'] > 0 ? ' style="font-weight:700"' : ' style="color:#999"' ?>>
                    <?= $slipRow['earlier'] ? 'sent earlier' : number_format($slipRow['follow'], 2) ?>
                </td>
                <?php /* Nothing to tick on a line that is not in this delivery. */ ?>
                <td class="r"><?= $slipQty > 0 ? '<span class="qty-check"></span>' : '' ?></td>
            </tr>
            <?php endforeach; ?>
        </tbody>
    </table>

    <?php
    /*
     * One sentence, and only where the columns leave a real question.
     *
     * The old note tried to carry the whole story — what went before, how many lines
     * were done — because the table was hiding half of it. The table says all of that
     * now, so this is down to the one thing a column cannot say: whether what is
     * missing is coming. $slipToFollow comes off the same rows that were printed.
     */
    ?>
    <?php if ($slipToFollow > 0.0001): ?>
        <div style="font-size:10pt;color:#555;margin-bottom:16px">
            <strong>Part of order #<?= e($so['so_number']) ?>.</strong>
            Anything in the <strong>To follow</strong> column is not missing — it is
            coming on a later delivery.
        </div>
    <?php elseif ($slipReprint || $slipPart): ?>
        <div style="font-size:10pt;color:#555;margin-bottom:16px">
            Order #<?= e($so['so_number']) ?> complete — this delivery finishes it.
        </div>
    <?php endif; ?>

    <?php if ($so['notes'] ?? ''): ?>
    <div style="background:#fffbeb;border:1px solid #fde68a;border-radius:4px;padding:10px 14px;font-size:10pt;margin-bottom:20px">
        <strong>Note:</strong> <?= nl2br(e($so['notes'])) ?>
    </div>
    <?php endif; ?>

    <!-- Signature lines -->
    <div class="sig-row">
        <div class="sig-col">
            <div class="sig-line">Packed By</div>
        </div>
        <div class="sig-col">
            <div class="sig-line">Checked By</div>
        </div>
    </div>

    <div class="footer">
        <?= e($company['name'] ?? 'US Specialty Coatings') ?> &bull; Thank you for your business!
    </div>

</div>
</body>
</html>
