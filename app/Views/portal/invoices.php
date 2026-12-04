<?php ob_start();

/*
 * What the distributor has been billed, and what is still outstanding.
 *
 * Settled or not is read from `status` and `balance_due` - never from
 * total_amount - amount_paid. See DistributorPortalRepository::settlement(): on 32,452
 * of the 35,050 invoices in this database that subtraction says the full value is still
 * owed, because the QuickBooks import wrote the balance and left amount_paid at zero.
 */

if (!function_exists('portalInvoiceBadge')) {
    /** The state of an invoice, in the words the person reading it would use. */
    function portalInvoiceBadge(array $invoice): array
    {
        if (($invoice['invoice_type'] ?? '') === 'credit_memo') {
            return ['Credit', 'info'];
        }

        return match ((string)$invoice['status']) {
            'paid'    => ['Paid', 'success'],
            'void'    => ['Void', 'neutral'],
            'partial' => ['Part paid', 'warning'],
            'overdue' => ['Overdue', 'danger'],
            'draft'   => ['Not issued', 'neutral'],
            default   => ['Outstanding', 'warning'],
        };
    }
}

$pages = (int)ceil(($total ?: 0) / max(1, $per));
?>

<div class="page-header">
    <h1 class="page-title">My Invoices</h1>
</div>

<?php if ($owing > 0 && $search === ''): ?>
    <?php /* The one number somebody opens this page to find. Saying it here means they
             do not have to add up a column of their own. */ ?>
    <div class="kpi-card" style="margin-bottom:1rem">
        <div class="text-muted" style="font-size:.8rem">Outstanding</div>
        <div style="font-size:1.6rem;font-weight:700;color:#222b59"><?= money($owing) ?></div>
    </div>
<?php endif; ?>

<div class="card" style="margin-bottom:1rem">
    <form method="get" action="/portal/invoices">
        <table style="width:100%">
            <tr>
                <td style="padding-right:.5rem">
                    <input type="text" name="q" value="<?= e($search) ?>"
                           placeholder="Invoice number or your PO"
                           style="width:100%;padding:.55rem .7rem;border:1px solid #cbd5e1;border-radius:6px">
                </td>
                <td style="width:1%;white-space:nowrap">
                    <button type="submit" class="btn btn--primary">Search</button>
                    <?php if ($search !== ''): ?>
                        <a href="/portal/invoices" class="btn btn--secondary">Clear</a>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
    </form>
</div>

<div class="card">
    <?php if ($invoices === []): ?>
        <p class="text-muted" style="margin:0">
            <?= $search !== '' ? 'Nothing matched that.' : 'No invoices yet.' ?>
        </p>
    <?php else: ?>
        <table style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="text-align:left;border-bottom:2px solid #e2e8f0">
                    <th style="padding:.5rem .4rem">Invoice</th>
                    <th style="padding:.5rem .4rem">Your PO</th>
                    <th style="padding:.5rem .4rem">Date</th>
                    <th style="padding:.5rem .4rem">Due</th>
                    <th style="padding:.5rem .4rem">Status</th>
                    <th style="padding:.5rem .4rem;text-align:right">Total</th>
                    <th style="padding:.5rem .4rem;text-align:right">Outstanding</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($invoices as $inv): ?>
                <?php
                [$label, $tone] = portalInvoiceBadge($inv);
                $settle = \App\Repositories\DistributorPortalRepository::settlement($inv);
                ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:.55rem .4rem">
                        <a href="/portal/invoices/<?= (int)$inv['id'] ?>"
                           style="color:#0A3D91;font-weight:600;text-decoration:none">
                            <?= e((string)$inv['invoice_number']) ?>
                        </a>
                        <?php if (!empty($inv['so_number'])): ?>
                            <div class="text-muted" style="font-size:.75rem">
                                Order <?= e((string)$inv['so_number']) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td style="padding:.55rem .4rem"><?= e((string)($inv['po_number'] ?? '')) ?></td>
                    <td style="padding:.55rem .4rem">
                        <?= $inv['invoice_date'] ? e(date('j M Y', strtotime((string)$inv['invoice_date']))) : '' ?>
                    </td>
                    <td style="padding:.55rem .4rem">
                        <?= $inv['due_date'] ? e(date('j M Y', strtotime((string)$inv['due_date']))) : '' ?>
                    </td>
                    <td style="padding:.55rem .4rem">
                        <span class="badge badge--<?= e($tone) ?>"><?= e($label) ?></span>
                    </td>
                    <td style="padding:.55rem .4rem;text-align:right"><?= money((float)$inv['total_amount']) ?></td>
                    <td style="padding:.55rem .4rem;text-align:right">
                        <?= $settle['outstanding'] > 0
                            ? '<strong>' . money($settle['outstanding']) . '</strong>'
                            : '<span class="text-muted">&mdash;</span>' ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<?php if ($pages > 1): ?>
    <p style="margin-top:1rem">
        <?php if ($page > 1): ?>
            <a class="btn btn--secondary btn--sm"
               href="/portal/invoices?page=<?= $page - 1 ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">Previous</a>
        <?php endif; ?>
        <span class="text-muted" style="margin:0 .5rem">Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?>
            <a class="btn btn--secondary btn--sm"
               href="/portal/invoices?page=<?= $page + 1 ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">Next</a>
        <?php endif; ?>
    </p>
<?php endif; ?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
