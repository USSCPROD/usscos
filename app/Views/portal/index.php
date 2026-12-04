<?php ob_start();

/*
 * A distributor's own orders, and a search over where they went.
 *
 * The search box is the point of this screen, not an extra. A distributor is usually
 * here because one of their own customers has rung them asking where something is, and
 * the only thing they can be sure of is that customer's name - not an order number.
 */

if (!function_exists('portalBadge')) {
    /** The order's state, in the words a customer uses rather than the column's. */
    function portalBadge(string $status): array
    {
        return match ($status) {
            'shipped', 'invoiced', 'paid' => ['Shipped', 'success'],
            'partially_shipped'           => ['Part shipped', 'info'],
            'cancelled'                   => ['Cancelled', 'neutral'],
            'draft'                       => ['Not placed', 'neutral'],
            default                       => ['In progress', 'warning'],
        };
    }
}

$pages = (int)ceil(($total ?: 0) / max(1, $per));
?>

<div class="page-header">
    <h1 class="page-title">My Orders</h1>
</div>

<div class="card" style="margin-bottom:1rem">
    <form method="get" action="/portal">
        <table style="width:100%">
            <tr>
                <td style="padding-right:.5rem">
                    <input type="text" name="q" value="<?= e($search) ?>"
                           placeholder="Ship-to name, city, order number or your PO"
                           style="width:100%;padding:.55rem .7rem;border:1px solid #cbd5e1;border-radius:6px">
                </td>
                <td style="width:1%;white-space:nowrap">
                    <button type="submit" class="btn btn--primary">Search</button>
                    <?php if ($search !== ''): ?>
                        <a href="/portal" class="btn btn--secondary">Clear</a>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
    </form>
</div>

<?php if ($search !== ''): ?>
    <p class="text-muted" style="margin:0 0 .75rem">
        <?= (int)$total ?> order<?= $total === 1 ? '' : 's' ?> matching
        &ldquo;<?= e($search) ?>&rdquo;.
    </p>
<?php endif; ?>

<div class="card">
    <?php if ($orders === []): ?>
        <?php /* Says which of the two empties this is. "No orders" on a search reads as
                 "you have never ordered from us", and that is a phone call. */ ?>
        <p class="text-muted" style="margin:0">
            <?= $search !== ''
                ? 'Nothing matched that. Try the town, or part of the name as it appears on the label.'
                : 'No orders yet.' ?>
        </p>
    <?php else: ?>
        <table style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="text-align:left;border-bottom:2px solid #e2e8f0">
                    <th style="padding:.5rem .4rem">Order</th>
                    <th style="padding:.5rem .4rem">Your PO</th>
                    <th style="padding:.5rem .4rem">Date</th>
                    <th style="padding:.5rem .4rem">Shipped to</th>
                    <th style="padding:.5rem .4rem">Status</th>
                    <th style="padding:.5rem .4rem;text-align:right">Total</th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($orders as $o): ?>
                <?php [$label, $tone] = portalBadge((string)$o['status']); ?>
                <tr style="border-bottom:1px solid #f1f5f9">
                    <td style="padding:.55rem .4rem">
                        <a href="/portal/orders/<?= (int)$o['id'] ?>"
                           style="color:#0A3D91;font-weight:600;text-decoration:none">
                            <?= e((string)($o['so_number'] ?? $o['id'])) ?>
                        </a>
                    </td>
                    <td style="padding:.55rem .4rem"><?= e((string)($o['po_number'] ?? '')) ?></td>
                    <td style="padding:.55rem .4rem">
                        <?= $o['order_date'] ? e(date('j M Y', strtotime((string)$o['order_date']))) : '' ?>
                    </td>
                    <td style="padding:.55rem .4rem">
                        <?= e((string)($o['ship_name'] ?? '')) ?>
                        <?php if (!empty($o['ship_city'])): ?>
                            <span class="text-muted">
                                — <?= e((string)$o['ship_city']) ?><?= !empty($o['ship_state']) ? ', ' . e((string)$o['ship_state']) : '' ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:.55rem .4rem">
                        <span class="badge badge--<?= e($tone) ?>"><?= e($label) ?></span>
                    </td>
                    <td style="padding:.55rem .4rem;text-align:right"><?= money((float)$o['total_amount']) ?></td>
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
               href="/portal?page=<?= $page - 1 ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">Previous</a>
        <?php endif; ?>
        <span class="text-muted" style="margin:0 .5rem">Page <?= $page ?> of <?= $pages ?></span>
        <?php if ($page < $pages): ?>
            <a class="btn btn--secondary btn--sm"
               href="/portal?page=<?= $page + 1 ?><?= $search !== '' ? '&q=' . urlencode($search) : '' ?>">Next</a>
        <?php endif; ?>
    </p>
<?php endif; ?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
