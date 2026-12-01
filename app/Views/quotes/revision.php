<?php ob_start();

/**
 * One past version of a quote, read-only.
 *
 * Everything on this page comes out of the stored snapshot. Nothing is joined back to
 * products, prices or the customer record: the point of a revision is that it reads the
 * same in two years as it did the day it was replaced.
 */
$q     = $quote ?? [];
$lines = $lines ?? [];
$who   = trim(($revision['first_name'] ?? '') . ' ' . ($revision['last_name'] ?? ''));
?>

<div class="page-header">
    <div>
        <h1 class="page-title">
            Quote <?= e((string)($q['quote_number'] ?? '')) ?>
            <span class="badge badge--neutral" style="margin-left:.5rem;vertical-align:middle">
                Revision <?= (int)$revision['revision_number'] ?>
            </span>
        </h1>
        <p class="text-muted" style="margin:.25rem 0 0;font-size:.9rem">
            <?= e((string)($q['customer_name'] ?? $q['company_name'] ?? '')) ?>
            · replaced <?= e(date('M j, Y g:i a', strtotime((string)$revision['created_at']))) ?><?= $who !== '' ? ' by ' . e($who) : '' ?>
        </p>
    </div>
    <a href="/quotes/<?= (int)$quote_id ?>" class="btn btn--secondary btn--sm">Back to the current quote</a>
</div>

<?php /* Said at the top, not the bottom: somebody who lands here from a link needs to
         know immediately that this is not the live quote. */ ?>
<div class="alert" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;margin-bottom:1rem">
    This is a past version, kept as a record. It cannot be edited, emailed or converted.
    <?php if (!empty($revision['emailed_at'])): ?>
        <strong>It was sent to the customer on <?= e(date('M j, Y', strtotime((string)$revision['emailed_at']))) ?>.</strong>
    <?php else: ?>
        It was never emailed to the customer.
    <?php endif; ?>
</div>

<div class="card" style="padding:1.25rem;margin-bottom:1rem">
    <table style="width:100%;border-collapse:collapse;font-size:.9rem">
        <tr>
            <td style="padding:.25rem 1rem .25rem 0;color:#6b7280">Quote date</td>
            <td style="padding:.25rem 0"><?= !empty($q['quote_date']) ? e(date('M j, Y', strtotime((string)$q['quote_date']))) : '—' ?></td>
            <td style="padding:.25rem 1rem .25rem 2rem;color:#6b7280">Expires</td>
            <td style="padding:.25rem 0"><?= !empty($q['expiry_date']) ? e(date('M j, Y', strtotime((string)$q['expiry_date']))) : '—' ?></td>
        </tr>
        <tr>
            <td style="padding:.25rem 1rem .25rem 0;color:#6b7280">PO number</td>
            <td style="padding:.25rem 0"><?= e((string)($q['po_number'] ?? '—')) ?></td>
            <td style="padding:.25rem 1rem .25rem 2rem;color:#6b7280">Status then</td>
            <td style="padding:.25rem 0"><?= e(ucfirst((string)($q['status'] ?? ''))) ?></td>
        </tr>
    </table>
</div>

<div class="card" style="padding:0;overflow:hidden">
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>SKU</th>
                    <th>Description</th>
                    <th class="text-right">Qty</th>
                    <th class="text-right">Price</th>
                    <th class="text-right">Total</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($lines)): ?>
                    <tr><td colspan="5" style="text-align:center;color:#9ca3af;padding:1.5rem">No line items on this version.</td></tr>
                <?php else: ?>
                    <?php foreach ($lines as $line): ?>
                    <tr>
                        <?php /* The joined SKU when the line pointed at a product, else
                                 the code typed on the line. A free-text line has no
                                 product and showing a dash for it loses what was quoted. */ ?>
                        <td class="text-sm text-muted"><?= e((string)($line['sku'] ?? '') ?: (string)($line['quickbooks_item'] ?? '') ?: '—') ?></td>
                        <td class="text-sm"><?= e((string)($line['description'] ?? $line['product_name'] ?? '')) ?></td>
                        <?php /* The column is qty, not quantity: reading the snapshot by
                                 the wrong name printed an empty quantity column. */ ?>
                        <td class="text-sm text-right"><?= e(rtrim(rtrim(number_format((float)($line['qty'] ?? 0), 2), '0'), '.')) ?></td>
                        <td class="text-sm text-right"><?= isset($line['unit_price']) ? money((float)$line['unit_price']) : '—' ?></td>
                        <td class="text-sm text-right"><?= isset($line['line_total']) ? money((float)$line['line_total']) : '—' ?></td>
                    </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr>
                    <td colspan="4" class="text-right text-sm" style="color:#6b7280">Subtotal</td>
                    <td class="text-right text-sm"><?= money((float)($q['subtotal'] ?? 0)) ?></td>
                </tr>
                <?php if ((float)($q['discount_amount'] ?? 0) != 0.0): ?>
                <tr>
                    <td colspan="4" class="text-right text-sm" style="color:#6b7280">Discount</td>
                    <td class="text-right text-sm"><?= money((float)$q['discount_amount']) ?></td>
                </tr>
                <?php endif; ?>
                <tr>
                    <td colspan="4" class="text-right text-sm" style="color:#6b7280">Tax</td>
                    <td class="text-right text-sm"><?= money((float)($q['tax_amount'] ?? 0)) ?></td>
                </tr>
                <tr>
                    <td colspan="4" class="text-right" style="font-weight:700">Total quoted</td>
                    <td class="text-right" style="font-weight:700"><?= money((float)($q['total_amount'] ?? 0)) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <?php if (trim((string)($q['memo'] ?? '')) !== ''): ?>
        <div style="padding:1rem 1.25rem;border-top:1px solid #e5e7eb">
            <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;font-weight:700">Memo as it stood</div>
            <div style="font-size:.9rem;color:#374151;margin-top:.3rem;white-space:pre-wrap"><?= e((string)$q['memo']) ?></div>
        </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
