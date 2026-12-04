<?php ob_start();

/*
 * One order, as the distributor needs to see it.
 *
 * Nothing here is internal: no cost, no margin, no internal note, no pick or pack state.
 * That is a property of the query (DistributorPortalRepository::lines()) rather than of
 * this file - a view that leaves a column out is one careless edit from putting it back.
 */

if (!function_exists('portalRow')) {
    /** A label and value pair, skipped entirely when there is no value. */
    function portalRow(string $label, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            return;
        }
        echo '<tr><td style="padding:.3rem .75rem .3rem 0;color:#64748b;white-space:nowrap">'
            . e($label) . '</td><td style="padding:.3rem 0">' . e($value) . '</td></tr>';
    }
}

$shipLines = array_filter([
    (string)($order['ship_name'] ?? ''),
    (string)($order['ship_address_1'] ?? ''),
    (string)($order['ship_address_2'] ?? ''),
    trim(((string)($order['ship_city'] ?? '')) . ' ' . ((string)($order['ship_state'] ?? '')) . ' ' . ((string)($order['ship_zip'] ?? ''))),
], static fn (string $l): bool => trim($l) !== '');
?>

<div class="page-header">
    <h1 class="page-title">Order <?= e((string)($order['so_number'] ?? $order['id'])) ?></h1>
    <a href="/portal" class="btn btn--secondary btn--sm">Back to my orders</a>
</div>

<table style="width:100%;border-collapse:separate;border-spacing:0 0">
    <tr>
        <td style="width:50%;vertical-align:top;padding-right:.75rem">
            <div class="card">
                <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Order</h3>
                <table>
                    <?php
                    portalRow('Your PO', (string)($order['po_number'] ?? ''));
                    portalRow('Ordered', $order['order_date'] ? date('j M Y', strtotime((string)$order['order_date'])) : '');
                    portalRow('Shipped', $order['shipped_date'] ? date('j M Y', strtotime((string)$order['shipped_date'])) : '');
                    portalRow('Ship via', (string)($order['ship_via_name'] ?? ''));
                    ?>
                </table>
            </div>
        </td>
        <td style="width:50%;vertical-align:top;padding-left:.75rem">
            <div class="card">
                <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Shipped to</h3>
                <?php if ($shipLines === []): ?>
                    <p class="text-muted" style="margin:0">No shipping address on this order.</p>
                <?php else: ?>
                    <?php foreach ($shipLines as $line): ?>
                        <div><?= e($line) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </td>
    </tr>
</table>

<?php if ($invoice !== null): ?>
    <?php
    $settle = \App\Repositories\DistributorPortalRepository::settlement($invoice);
    ?>
    <div class="card" style="margin-top:1rem">
        <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Invoice</h3>
        <a href="/portal/invoices/<?= (int)$invoice['id'] ?>"
           style="color:#0A3D91;font-weight:600;text-decoration:none">
            <?= e((string)$invoice['invoice_number']) ?>
        </a>
        <?php if ($settle['outstanding'] > 0): ?>
            <span style="margin-left:.5rem;color:#92400e">
                <?= money($settle['outstanding']) ?> outstanding
            </span>
        <?php else: ?>
            <span class="badge badge--success" style="margin-left:.5rem">Paid</span>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if ($tracking !== []): ?>
    <div class="card" style="margin-top:1rem">
        <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Tracking</h3>
        <?php foreach ($tracking as $t): ?>
            <div style="padding:.2rem 0">
                <?= e((string)($t['carrier_name'] ?? '')) ?>
                <strong style="margin-left:.4rem"><?= e((string)$t['tracking_number']) ?></strong>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card" style="margin-top:1rem">
    <h3 style="margin:0 0 .6rem;font-size:.95rem;color:#222b59">Items</h3>
    <table style="width:100%;border-collapse:collapse">
        <thead>
            <tr style="text-align:left;border-bottom:2px solid #e2e8f0">
                <th style="padding:.45rem .4rem">Item</th>
                <th style="padding:.45rem .4rem;text-align:right">Ordered</th>
                <th style="padding:.45rem .4rem;text-align:right">Shipped</th>
                <th style="padding:.45rem .4rem;text-align:right">Price</th>
                <th style="padding:.45rem .4rem;text-align:right">Total</th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($lines as $l): ?>
            <?php
            $ordered = (float)$l['qty_ordered'];
            $shipped = (float)$l['qty_shipped'];
            ?>
            <tr style="border-bottom:1px solid #f1f5f9">
                <td style="padding:.5rem .4rem">
                    <?php if (!empty($l['sku'])): ?>
                        <strong><?= e((string)$l['sku']) ?></strong><br>
                    <?php endif; ?>
                    <?= e((string)($l['description'] ?? '')) ?>
                </td>
                <td style="padding:.5rem .4rem;text-align:right"><?= e(\App\Services\CustomerPricing::qty($ordered)) ?></td>
                <td style="padding:.5rem .4rem;text-align:right">
                    <?= e(\App\Services\CustomerPricing::qty($shipped)) ?>
                    <?php if ($shipped < $ordered && ($order['status'] ?? '') !== 'cancelled'): ?>
                        <?php /* Says the line is short rather than leaving two numbers to
                                 be compared. A number that is quietly lower than the one
                                 beside it is the kind of thing nobody notices until the
                                 delivery is opened. */ ?>
                        <div style="font-size:.75rem;color:#92400e">
                            <?= e(\App\Services\CustomerPricing::qty($ordered - $shipped)) ?> to come
                        </div>
                    <?php endif; ?>
                </td>
                <td style="padding:.5rem .4rem;text-align:right"><?= money((float)$l['unit_price']) ?></td>
                <td style="padding:.5rem .4rem;text-align:right"><?= money((float)$l['line_total']) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr>
                <td colspan="4" style="padding:.6rem .4rem;text-align:right;color:#64748b">Total</td>
                <td style="padding:.6rem .4rem;text-align:right;font-weight:700">
                    <?= money((float)$order['total_amount']) ?>
                </td>
            </tr>
        </tfoot>
    </table>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
