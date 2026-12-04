<?php ob_start();

/*
 * One invoice, as the distributor's accounts payable needs it.
 *
 * No wholesale_price column and no internal note - the query leaves them out rather than
 * this file choosing not to print them.
 */

if (!function_exists('portalInvRow')) {
    function portalInvRow(string $label, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            return;
        }
        echo '<tr><td style="padding:.3rem .75rem .3rem 0;color:#64748b;white-space:nowrap">'
            . e($label) . '</td><td style="padding:.3rem 0">' . e($value) . '</td></tr>';
    }
}

$settle = \App\Repositories\DistributorPortalRepository::settlement($invoice);

$shipLines = array_filter([
    (string)($invoice['ship_address_1'] ?? ''),
    (string)($invoice['ship_address_2'] ?? ''),
    trim(((string)($invoice['ship_city'] ?? '')) . ' ' . ((string)($invoice['ship_state'] ?? '')) . ' ' . ((string)($invoice['ship_zip'] ?? ''))),
], static fn (string $l): bool => trim($l) !== '');
?>

<div class="page-header">
    <h1 class="page-title">Invoice <?= e((string)$invoice['invoice_number']) ?></h1>
    <a href="/portal/invoices" class="btn btn--secondary btn--sm">Back to my invoices</a>
</div>

<?php if ($settle['outstanding'] > 0): ?>
    <div class="alert" style="border:1px solid #fcd34d;background:#fffbeb;color:#92400e;margin-bottom:1rem">
        <strong><?= money($settle['outstanding']) ?> outstanding</strong>
        <?php if (!empty($invoice['due_date'])): ?>
            — due <?= e(date('j M Y', strtotime((string)$invoice['due_date']))) ?>
        <?php endif; ?>
    </div>
<?php else: ?>
    <div class="alert" style="border:1px solid #86efac;background:#f0fdf4;color:#166534;margin-bottom:1rem">
        <strong>Nothing outstanding on this invoice.</strong>
    </div>
<?php endif; ?>

<table style="width:100%;border-collapse:separate">
    <tr>
        <td style="width:50%;vertical-align:top;padding-right:.75rem">
            <div class="card">
                <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Invoice</h3>
                <table>
                    <?php
                    portalInvRow('Your PO', (string)($invoice['po_number'] ?? ''));
                    portalInvRow('Issued', $invoice['invoice_date'] ? date('j M Y', strtotime((string)$invoice['invoice_date'])) : '');
                    portalInvRow('Due', $invoice['due_date'] ? date('j M Y', strtotime((string)$invoice['due_date'])) : '');
                    portalInvRow('Ship via', (string)($invoice['ship_via'] ?? ''));
                    portalInvRow('Tracking', (string)($invoice['tracking_number'] ?? ''));
                    ?>
                    <?php if (!empty($invoice['so_number'])): ?>
                        <tr>
                            <td style="padding:.3rem .75rem .3rem 0;color:#64748b">Order</td>
                            <td style="padding:.3rem 0">
                                <a href="/portal/orders/<?= (int)$invoice['sales_order_id'] ?>"
                                   style="color:#0A3D91"><?= e((string)$invoice['so_number']) ?></a>
                            </td>
                        </tr>
                    <?php endif; ?>
                </table>
            </div>
        </td>
        <td style="width:50%;vertical-align:top;padding-left:.75rem">
            <div class="card">
                <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Shipped to</h3>
                <?php if ($shipLines === []): ?>
                    <p class="text-muted" style="margin:0">No shipping address on this invoice.</p>
                <?php else: ?>
                    <?php foreach ($shipLines as $line): ?>
                        <div><?= e($line) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </td>
    </tr>
</table>

<div class="card" style="margin-top:1rem">
    <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Items</h3>
    <?php if ($lines === []): ?>
        <?php /* Imported invoices often have a header and no lines. Saying so beats an
                 empty table, which reads as a page that failed to load. */ ?>
        <p class="text-muted" style="margin:0">
            The individual lines for this invoice aren't held here — the totals below are
            what we have.
        </p>
    <?php else: ?>
        <table style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="text-align:left;border-bottom:2px solid #e2e8f0">
                    <th style="padding:.45rem .4rem">Item</th>
                    <th style="padding:.45rem .4rem;text-align:right">Qty</th>
                    <th style="padding:.45rem .4rem;text-align:right">Price</th>
                    <th style="padding:.45rem .4rem;text-align:right">Total</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($lines as $l): ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:.5rem .4rem">
                        <?php if (!empty($l['sku'])): ?>
                            <strong><?= e((string)$l['sku']) ?></strong><br>
                        <?php endif; ?>
                        <?= e((string)($l['description'] ?? '')) ?>
                    </td>
                    <td style="padding:.5rem .4rem;text-align:right">
                        <?= e(\App\Services\CustomerPricing::qty((float)$l['qty'])) ?>
                    </td>
                    <td style="padding:.5rem .4rem;text-align:right"><?= money((float)$l['unit_price']) ?></td>
                    <td style="padding:.5rem .4rem;text-align:right"><?= money((float)$l['line_total']) ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>

    <table style="width:100%;margin-top:.75rem">
        <tr>
            <td style="text-align:right;color:#64748b;padding:.2rem .4rem">Subtotal</td>
            <td style="text-align:right;width:140px;padding:.2rem .4rem"><?= money((float)$invoice['subtotal']) ?></td>
        </tr>
        <?php if ((float)$invoice['tax_amount'] > 0): ?>
            <tr>
                <td style="text-align:right;color:#64748b;padding:.2rem .4rem">Tax</td>
                <td style="text-align:right;padding:.2rem .4rem"><?= money((float)$invoice['tax_amount']) ?></td>
            </tr>
        <?php endif; ?>
        <tr>
            <td style="text-align:right;padding:.3rem .4rem;font-weight:700">Total</td>
            <td style="text-align:right;padding:.3rem .4rem;font-weight:700"><?= money((float)$invoice['total_amount']) ?></td>
        </tr>
    </table>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
