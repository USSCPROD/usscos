<?php ob_start(); ?>
<?php
$c     = $customer;
$stats = $stats ?? [];
$notes = $notes ?? [];

$noteTypeLabel = ['note' => 'Note', 'call' => 'Call', 'email' => 'Email', 'meeting' => 'Meeting'];
$noteTypeIcon  = [
    'note'    => '<svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>',
    'call'    => '<svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 5a2 2 0 012-2h3.28a1 1 0 01.948.684l1.498 4.493a1 1 0 01-.502 1.21l-2.257 1.13a11.042 11.042 0 005.516 5.516l1.13-2.257a1 1 0 011.21-.502l4.493 1.498a1 1 0 01.684.949V19a2 2 0 01-2 2h-1C9.716 21 3 14.284 3 6V5z"/></svg>',
    'email'   => '<svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>',
    'meeting' => '<svg width="14" height="14" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>',
];
$noteTypeBg = ['note' => '#f3f4f6', 'call' => '#d1fae5', 'email' => '#dbeafe', 'meeting' => '#ede9fe'];
$noteTypeColor = ['note' => '#374151', 'call' => '#065f46', 'email' => '#1e40af', 'meeting' => '#5b21b6'];

$isAtRisk = isset($stats['days_since']) && $stats['days_since'] !== null && $stats['days_since'] >= 90;
?>

<div class="page-header">
    <div class="page-header__left">
        <a href="/customers" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Customers
        </a>
        <h1 class="page-title"><?= e($c['company_name']) ?></h1>
        <div style="display:flex;flex-wrap:wrap;gap:.4rem;align-items:center;margin-top:.3rem">
            <?php if (!empty($c['customer_type'])): ?>
                <span class="badge badge--info"><?= e($c['customer_type']) ?></span>
            <?php endif; ?>
            <?php if ($isAtRisk): ?>
                <span class="badge badge--warning">At Risk — <?= $stats['days_since'] ?> days since last order</span>
            <?php endif; ?>
            <?php if (!empty($c['parent_name'])): ?>
                <span class="badge badge--neutral">Under: <a href="/customers/<?= (int)$c['parent_id'] ?>" style="color:inherit;font-weight:700"><?= e($c['parent_name']) ?></a></span>
            <?php endif; ?>
            <?php if (!empty($c['sales_rep_name'])): ?>
                <a href="/customers?rep=<?= (int)$c['sales_rep_id_val'] ?>" class="badge badge--info"
                   style="text-decoration:none" title="Sales rep from QuickBooks — see their other accounts">
                    Rep: <?= e($c['sales_rep_name']) ?>
                </a>
            <?php endif; ?>
            <?php if (!empty($c['rep_first_name'])): ?>
                <span class="badge badge--neutral">Assigned: <?= e($c['rep_first_name'] . ' ' . $c['rep_last_name']) ?></span>
            <?php endif; ?>
        </div>
        <?php if ($c['quickbooks_name'] !== $c['company_name']): ?>
            <p class="page-subtitle">QB: <?= e($c['quickbooks_name']) ?></p>
        <?php endif; ?>

        <?php /* Editing the record and viewing its prices belong to the ACCOUNT, so
                 they sit under its name. The buttons on the right create new documents
                 — a quote, an order, an invoice — and mixing the two groups put "Edit"
                 one careless click from "New Invoice". */ ?>
        <div style="display:flex;gap:.75rem;margin-top:.5rem">
            <a href="/customers/<?= (int)$c['id'] ?>/edit" style="font-size:.85rem;font-weight:600">Edit this customer</a>
            <span style="color:#d1d5db">·</span>
            <a href="/customers/<?= (int)$c['id'] ?>/pricing" style="font-size:.85rem;font-weight:600">Pricing</a>
        </div>
    </div>
    <div class="page-header__right">
        <a href="/quotes/create?customer_id=<?= (int)$c['id'] ?>" class="btn btn--secondary">New Quote</a>
        <a href="/sales-orders/create?customer_id=<?= (int)$c['id'] ?>" class="btn btn--secondary">New Sales Order</a>
        <a href="/customers/<?= (int)$c['id'] ?>/payment" class="btn btn--secondary">Receive Payment</a>
        <a href="/invoices/create?customer_id=<?= (int)$c['id'] ?>" class="btn btn--primary">New Invoice</a>
    </div>
</div>

<!-- KPI Row -->
<div class="kpi-row">
    <div class="kpi-card">
        <div class="kpi-card__label">Lifetime Revenue</div>
        <div class="kpi-card__value">$<?= number_format((float)($stats['lifetime_revenue'] ?? 0), 0) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card__label">Open Balance</div>
        <div class="kpi-card__value <?= (float)$c['qb_balance'] > 0 ? 'text-warning' : '' ?>">
            $<?= number_format((float)$c['qb_balance'], 2) ?>
        </div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card__label">Avg Order</div>
        <div class="kpi-card__value">$<?= number_format((float)($stats['avg_invoice'] ?? 0), 0) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card__label">Total Orders</div>
        <div class="kpi-card__value"><?= (int)($stats['order_count'] ?? 0) ?></div>
    </div>
    <div class="kpi-card">
        <div class="kpi-card__label">Last Activity</div>
        <div class="kpi-card__value kpi-card__value--sm <?= $isAtRisk ? 'text-warning' : '' ?>">
            <?php if ($stats['last_activity'] ?? null): ?>
                <?= date('M j, Y', strtotime($stats['last_activity'])) ?>
            <?php else: ?>
                <span class="text-muted">None</span>
            <?php endif; ?>
        </div>
    </div>
    <?php if ($c['payment_term_name']): ?>
    <div class="kpi-card">
        <div class="kpi-card__label">Payment Terms</div>
        <div class="kpi-card__value kpi-card__value--sm"><?= e($c['payment_term_name']) ?></div>
    </div>
    <?php endif; ?>
</div>

<?php
/* ---------------- Customer Intelligence ---------------- */
$prof      = $profile          ?? [];
$topProds  = $top_products     ?? [];
$revMonths = $revenue_by_month ?? [];
$ciAlerts  = $alerts           ?? [];

$ciCard = 'background:#fff;border:1px solid #e5e7eb;border-radius:8px;margin-bottom:1.25rem';
$ciHead = 'padding:.7rem 1rem;border-bottom:1px solid #e5e7eb;font-size:.72rem;font-weight:700;'
        . 'text-transform:uppercase;letter-spacing:.06em;color:#6b7280';
$ciLbl  = 'padding:.45rem .9rem;font-size:.82rem;color:#6b7280;white-space:nowrap';
$ciVal  = 'padding:.45rem .9rem;font-size:.9rem;font-weight:600;text-align:right';
?>

<?php if (!empty($ciAlerts)): ?>
<div style="margin-bottom:1.25rem">
    <?php foreach ($ciAlerts as $a):
        $bg = ['danger' => '#fef2f2', 'warning' => '#fffbeb', 'neutral' => '#f8f9fb'][$a['level']] ?? '#f8f9fb';
        $bd = ['danger' => '#dc2626', 'warning' => '#d97706', 'neutral' => '#9ca3af'][$a['level']] ?? '#9ca3af';
    ?>
        <div style="background:<?= $bg ?>;border-left:4px solid <?= $bd ?>;padding:.6rem .9rem;margin-bottom:.4rem;border-radius:4px;font-size:.87rem">
            <?= e($a['text']) ?>
        </div>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<table style="width:100%;border-collapse:separate;border-spacing:1.25rem 0;margin:0 -1.25rem">
    <tr>

    <!-- Purchase rhythm -->
    <td style="vertical-align:top;padding:0;width:34%">
        <div style="<?= $ciCard ?>">
            <div style="<?= $ciHead ?>">Buying Pattern</div>
            <table style="width:100%;border-collapse:collapse">
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="<?= $ciLbl ?>">Orders per year</td>
                    <td style="<?= $ciVal ?>">
                        <?= $prof['orders_per_year'] !== null ? number_format((float)$prof['orders_per_year'], 1) : '<span class="text-muted">—</span>' ?>
                    </td>
                </tr>
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="<?= $ciLbl ?>">Typically orders every</td>
                    <td style="<?= $ciVal ?>">
                        <?= $prof['order_frequency_days'] !== null ? (int)$prof['order_frequency_days'] . ' days' : '<span class="text-muted">—</span>' ?>
                    </td>
                </tr>
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="<?= $ciLbl ?>">Last order</td>
                    <td style="<?= $ciVal ?>">
                        <?php if (!empty($prof['last_order_date'])):
                            $d = (int)$prof['days_since_order'];
                            $col = $d >= 180 ? '#dc2626' : ($d >= 90 ? '#d97706' : '#111'); ?>
                            <span style="color:<?= $col ?>"><?= $d ?> days ago</span>
                        <?php else: ?><span class="text-muted">Never</span><?php endif; ?>
                    </td>
                </tr>
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="<?= $ciLbl ?>">Customer since</td>
                    <td style="<?= $ciVal ?>">
                        <?= !empty($prof['first_order_date']) ? date('M Y', strtotime($prof['first_order_date'])) : '<span class="text-muted">—</span>' ?>
                    </td>
                </tr>
                <tr>
                    <td style="<?= $ciLbl ?>">Overdue</td>
                    <td style="<?= $ciVal ?>">
                        <?php $od = (float)($prof['overdue_balance'] ?? 0); ?>
                        <span style="color:<?= $od > 0 ? '#dc2626' : '#16a34a' ?>"><?= money($od) ?></span>
                    </td>
                </tr>
            </table>
        </div>
    </td>

    <!-- Top products -->
    <td style="vertical-align:top;padding:0;width:38%">
        <div style="<?= $ciCard ?>">
            <div style="<?= $ciHead ?>">Buys Most</div>
            <?php if (empty($topProds)): ?>
                <div style="padding:1.4rem 1rem;text-align:center;color:#9ca3af;font-size:.85rem">
                    No product-level history yet.
                </div>
            <?php else: ?>
            <table style="width:100%;border-collapse:collapse">
                <?php foreach ($topProds as $tp): ?>
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="padding:.45rem .9rem">
                        <a href="/products/<?= (int)$tp['id'] ?>" style="color:#222b59;font-weight:500;font-size:.85rem;text-decoration:none">
                            <?= e($tp['name']) ?>
                        </a>
                        <div style="font-size:.72rem;color:#9ca3af;font-family:monospace"><?= e($tp['sku']) ?></div>
                    </td>
                    <td style="padding:.45rem .9rem;text-align:right;white-space:nowrap">
                        <div style="font-size:.85rem;font-weight:600"><?= money((float)$tp['total_revenue']) ?></div>
                        <div style="font-size:.72rem;color:#9ca3af"><?= (int)$tp['times_ordered'] ?>× ordered</div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            <?php endif; ?>
        </div>

<?php
/* Worth asking about.
   Sits directly under what they already buy, because the suggestion only means
   anything next to the thing it was derived from. Every line carries the evidence with
   the actual numbers in it: "9 of the 11 customers who buy X also buy this" is a claim
   somebody can check and argue with, which "recommended" is not. */
$xsell = $cross_sell['items'] ?? [];
if (!empty($xsell)):
?>
<div style="<?= $ciCard ?>;margin-top:1rem">
    <div style="<?= $ciHead ?>">Worth Asking About</div>
    <table style="width:100%;border-collapse:collapse">
        <?php foreach ($xsell as $sug): ?>
        <tr style="border-bottom:1px solid #f3f4f6">
            <td style="padding:.5rem .9rem">
                <?php if (!empty($sug['product_id'])): ?>
                    <a href="/products/<?= (int)$sug['product_id'] ?>" style="color:#222b59;font-weight:500;font-size:.85rem;text-decoration:none">
                        <?= e($sug['name']) ?>
                    </a>
                    <?php if (!empty($sug['sku'])): ?>
                        <div style="font-size:.72rem;color:#9ca3af;font-family:monospace"><?= e($sug['sku']) ?></div>
                    <?php endif; ?>
                <?php else: ?>
                    <span style="font-weight:500;font-size:.85rem;color:#222b59"><?= e($sug['name']) ?></span>
                <?php endif; ?>
                <div style="font-size:.74rem;color:#6b7280;margin-top:.15rem"><?= e($sug['reason']) ?></div>
            </td>
            <td style="padding:.5rem .9rem;text-align:right;white-space:nowrap;vertical-align:top">
                <?php if ($sug['kind'] === 'profile'): ?>
                    <?php /* A fact somebody recorded beats a statistic about strangers,
                             and the badge says which this is. */ ?>
                    <span class="badge badge--success">They told us</span>
                <?php else: ?>
                    <span style="font-size:.8rem;font-weight:600;color:#374151"><?= (int)round($sug['confidence'] * 100) ?>%</span>
                    <div style="font-size:.7rem;color:#9ca3af">of similar buyers</div>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php if (!empty($cross_sell['computed_at'])): ?>
        <div style="padding:.4rem .9rem .6rem;font-size:.7rem;color:#9ca3af">
            <?php /* An old table quietly recommending yesterday's range is the failure
                     mode here, so the date is on the screen. */ ?>
            From buying patterns as at <?= e(date('M j, Y', strtotime((string)$cross_sell['computed_at']))) ?>.
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>
    </td>

    <!-- Revenue trend -->
    <td style="vertical-align:top;padding:0;width:28%">
        <div style="<?= $ciCard ?>">
            <div style="<?= $ciHead ?>">Last 12 Months</div>
            <?php if (empty($revMonths)): ?>
                <div style="padding:1.4rem 1rem;text-align:center;color:#9ca3af;font-size:.85rem">
                    No orders in the last year.
                </div>
            <?php else:
                $peak = max(array_map(fn($m) => (float)$m['revenue'], $revMonths)) ?: 1; ?>
            <table style="width:100%;border-collapse:collapse">
                <?php foreach ($revMonths as $m):
                    $pct = max(2, (int)round(((float)$m['revenue'] / $peak) * 100)); ?>
                <tr>
                    <td style="padding:.2rem .5rem .2rem .9rem;font-size:.72rem;color:#6b7280;white-space:nowrap;width:1%">
                        <?= date('M y', strtotime($m['period'] . '-01')) ?>
                    </td>
                    <td style="padding:.2rem .9rem .2rem 0">
                        <table style="width:100%;border-collapse:collapse"><tr>
                            <td style="width:<?= $pct ?>%;background:#222b59;height:12px;border-radius:2px"></td>
                            <td style="width:<?= 100 - $pct ?>%"></td>
                        </tr></table>
                    </td>
                    <td style="padding:.2rem .9rem .2rem 0;font-size:.72rem;color:#374151;text-align:right;white-space:nowrap">
                        <?= money((float)$m['revenue']) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            <?php endif; ?>
        </div>
    </td>

    </tr>
</table>

<div class="detail-layout">

    <!-- Left: Tabbed Customer Info -->
    <div class="detail-layout__side">
        <div class="card" style="padding:0;overflow:hidden">

            <!-- Info tab bar -->
            <div style="display:flex;flex-wrap:wrap;border-bottom:2px solid #e5e7eb;background:#f8f9fb">
                <button type="button" id="itab-contact" onclick="switchInfoTab('contact')"
                    style="padding:.65rem 1rem;font-size:.8rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid #0A3D91;margin-bottom:-2px;color:#0A3D91;white-space:nowrap">
                    Contact
                </button>
                <button type="button" id="itab-address" onclick="switchInfoTab('address')"
                    style="padding:.65rem 1rem;font-size:.8rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280;white-space:nowrap">
                    Address
                </button>
            </div>

            <!-- Contact tab -->
            <div id="ipanel-contact" style="padding:1.25rem">
                <dl class="detail-list">
                    <?php if ($c['first_name'] || $c['last_name']): ?>
                        <dt>Contact</dt><dd><?= e(trim($c['first_name'] . ' ' . $c['last_name'])) ?></dd>
                    <?php endif; ?>
                    <?php if ($c['phone']): ?>
                        <dt>Phone</dt><dd><a href="tel:<?= e($c['phone']) ?>"><?= e($c['phone']) ?></a></dd>
                    <?php endif; ?>
                    <?php if ($c['work_phone'] ?? null): ?>
                        <dt>Work Phone</dt><dd><a href="tel:<?= e($c['work_phone']) ?>"><?= e($c['work_phone']) ?></a></dd>
                    <?php endif; ?>
                    <?php if ($c['mobile'] ?? null): ?>
                        <dt>Mobile</dt><dd><a href="tel:<?= e($c['mobile']) ?>"><?= e($c['mobile']) ?></a></dd>
                    <?php endif; ?>
                    <?php if ($c['fax']): ?>
                        <dt>Fax</dt><dd><?= e($c['fax']) ?></dd>
                    <?php endif; ?>
                    <?php if ($c['email']): ?>
                        <dt>Email</dt><dd><a href="mailto:<?= e($c['email']) ?>"><?= e($c['email']) ?></a></dd>
                    <?php endif; ?>
                    <?php if ($c['cc_email'] ?? null): ?>
                        <dt>CC Email</dt><dd><?= e($c['cc_email']) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>

            <!-- Address tab -->
            <div id="ipanel-address" style="display:none;padding:1.25rem">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">Billing Address</div>
                <?php if ($c['bill_address_1'] || $c['bill_city']): ?>
                    <address class="address-block" style="margin-bottom:1.25rem">
                        <?php if ($c['bill_address_1']): ?><?= e($c['bill_address_1']) ?><br><?php endif; ?>
                        <?php if ($c['bill_address_2']): ?><?= e($c['bill_address_2']) ?><br><?php endif; ?>
                        <?php if ($c['bill_city']): ?>
                            <?= e($c['bill_city']) ?><?= $c['bill_state'] ? ', ' . e($c['bill_state']) : '' ?> <?= e($c['bill_zip'] ?? '') ?>
                        <?php endif; ?>
                        <?php if (($c['bill_country'] ?? 'US') !== 'US'): ?>
                            <br><?= e($c['bill_country']) ?>
                        <?php endif; ?>
                    </address>
                <?php else: ?>
                    <p class="text-muted text-sm" style="margin-bottom:1.25rem">No billing address on file.</p>
                <?php endif; ?>

                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">Shipping Address</div>
                <?php if ($c['ship_address_1'] || $c['ship_city']): ?>
                    <address class="address-block">
                        <?php if ($c['ship_address_1']): ?><?= e($c['ship_address_1']) ?><br><?php endif; ?>
                        <?php if ($c['ship_address_2']): ?><?= e($c['ship_address_2']) ?><br><?php endif; ?>
                        <?php if ($c['ship_city']): ?>
                            <?= e($c['ship_city']) ?><?= $c['ship_state'] ? ', ' . e($c['ship_state']) : '' ?> <?= e($c['ship_zip'] ?? '') ?>
                        <?php endif; ?>
                        <?php if (($c['ship_country'] ?? 'US') !== 'US'): ?>
                            <br><?= e($c['ship_country']) ?>
                        <?php endif; ?>
                    </address>
                <?php else: ?>
                    <p class="text-muted text-sm">Same as billing / not set.</p>
                <?php endif; ?>

                <?php
                /* Other places this customer takes delivery. Here, in the Address tab,
                   rather than as an eleventh tab across the top: addresses belong with
                   addresses, and the person looking for one is already here.

                   The account's ship-to above is not in this list — it is always
                   offered on an order, and it is edited on the customer record. */
                $locs = $locations ?? [];
                ?>
                <div id="locations" style="margin-top:1.5rem;padding-top:1.1rem;border-top:1px solid #e5e7eb">
                    <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">
                        Other Ship-To Locations
                        <?php if (!empty($locs)): ?><span style="color:#9ca3af">(<?= count($locs) ?>)</span><?php endif; ?>
                    </div>

                    <?php if (empty($locs)): ?>
                        <p class="text-muted text-sm" style="margin:0 0 .75rem">
                            None. Add the schools, yards or stores this account ships to and they
                            can be picked on a quote or an order instead of typed out.
                        </p>
                    <?php else: ?>
                        <?php foreach ($locs as $loc):
                            $locGone = !$loc['is_active'];
                            $locCity = trim(trim(($loc['city'] ?? '') . ', ' . ($loc['state'] ?? '') . ' ' . ($loc['postal_code'] ?? '')), ' ,');
                        ?>
                        <div style="border:1px solid #e5e7eb;border-radius:6px;padding:.6rem .75rem;margin-bottom:.5rem;background:<?= $locGone ? '#fafafa' : '#fff' ?>;<?= $locGone ? 'opacity:.65' : '' ?>">
                            <div style="display:flex;align-items:center;gap:.4rem;flex-wrap:wrap">
                                <span style="font-weight:600;font-size:.88rem;color:#111"><?= e($loc['label']) ?></span>
                                <?php if (!empty($loc['is_default'])): ?><span class="badge badge--info">Default</span><?php endif; ?>
                                <?php if ($locGone): ?><span class="badge badge--neutral">Closed</span><?php endif; ?>
                            </div>
                            <div style="font-size:.84rem;color:#374151;line-height:1.5;margin-top:.2rem">
                                <?php if (!empty($loc['attn'])): ?><?= e($loc['attn']) ?><br><?php endif; ?>
                                <?php if (!empty($loc['address_1'])): ?><?= e($loc['address_1']) ?><br><?php endif; ?>
                                <?php if (!empty($loc['address_2'])): ?><?= e($loc['address_2']) ?><br><?php endif; ?>
                                <?php if ($locCity !== ''): ?><?= e($locCity) ?><?php endif; ?>
                                <?php if (!empty($loc['country'])): ?><br><?= e($loc['country']) ?><?php endif; ?>
                            </div>
                            <?php if (!empty($loc['phone'])): ?>
                                <div style="font-size:.84rem;margin-top:.15rem"><a href="tel:<?= e($loc['phone']) ?>"><?= e($loc['phone']) ?></a></div>
                            <?php endif; ?>
                            <?php if (!empty($loc['notes'])): ?>
                                <?php /* Delivery instructions belong to the place, not to
                                         one order: "box truck only", "gate code 4417". */ ?>
                                <div style="font-size:.82rem;color:#92400e;background:#fffbeb;border:1px solid #fde68a;border-radius:4px;padding:.35rem .5rem;margin-top:.35rem;white-space:pre-wrap"><?= e($loc['notes']) ?></div>
                            <?php endif; ?>

                            <details style="margin-top:.4rem">
                                <summary style="cursor:pointer;font-size:.78rem;color:#6b7280">Edit</summary>
                                <form method="POST" action="/customers/<?= (int)$c['id'] ?>/locations/<?= (int)$loc['id'] ?>/edit" style="margin-top:.5rem">
                                    <?= csrf_field() ?>
                                    <?= view('customers._location_fields', ['loc' => $loc]) ?>
                                    <div style="display:flex;justify-content:flex-end;margin-top:.5rem">
                                        <button type="submit" class="btn btn--primary btn--sm">Save</button>
                                    </div>
                                </form>
                                <form method="POST" action="/customers/<?= (int)$c['id'] ?>/locations/<?= (int)$loc['id'] ?>/toggle" style="margin-top:.35rem;text-align:right">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="btn btn--secondary btn--sm"><?= $locGone ? 'Reopen' : 'Mark closed' ?></button>
                                </form>
                            </details>
                        </div>
                        <?php endforeach; ?>
                    <?php endif; ?>

                    <details style="margin-top:.4rem">
                        <summary style="cursor:pointer;font-size:.82rem;font-weight:700;color:#0A3D91">+ Add a location</summary>
                        <form method="POST" action="/customers/<?= (int)$c['id'] ?>/locations" style="margin-top:.6rem">
                            <?= csrf_field() ?>
                            <?= view('customers._location_fields', ['loc' => []]) ?>
                            <div style="display:flex;justify-content:flex-end;margin-top:.5rem">
                                <button type="submit" class="btn btn--primary btn--sm">Add location</button>
                            </div>
                        </form>
                    </details>
                </div>

            </div>

        </div>
    </div>

    <!-- Right: Tabbed History -->
    <div class="detail-layout__main">
        <div class="card" style="padding:0;overflow:hidden">

            <!-- Tab bar -->
            <div style="display:flex;flex-wrap:wrap;border-bottom:2px solid #e5e7eb;background:#f8f9fb">
                <button type="button" id="tab-notes" onclick="switchTab('notes')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid #0A3D91;margin-bottom:-2px;color:#0A3D91">
                    Notes <?php if (count($notes)): ?><span style="font-size:.75rem;background:#222b59;color:#fff;border-radius:999px;padding:.1rem .5rem;margin-left:.3rem"><?= count($notes) ?></span><?php endif; ?>
                </button>
                <button type="button" id="tab-contacts" onclick="switchTab('contacts')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Contacts <?php if (!empty($contacts)): ?><span style="font-size:.75rem;background:#222b59;color:#fff;border-radius:999px;padding:.1rem .5rem;margin-left:.3rem"><?= count($contacts) ?></span><?php endif; ?>
                </button>
                <button type="button" id="tab-profile" onclick="switchTab('profile')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Profile
                </button>
                <button type="button" id="tab-issues" onclick="switchTab('issues')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Issues <?php
                        $openIssueCount = count(array_filter($issues ?? [], fn($row) => !in_array($row['status'], ['resolved','closed'], true)));
                        if ($openIssueCount): ?><span style="background:#ef4444;color:white;border-radius:10px;padding:.1rem .45rem;font-size:.7rem;margin-left:.3rem"><?= $openIssueCount ?></span><?php endif; ?>
                </button>
                <button type="button" id="tab-all" onclick="switchTab('all')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    All Activity
                </button>
                <button type="button" id="tab-invoices" onclick="switchTab('invoices')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Invoices
                </button>
                <button type="button" id="tab-salesorders" onclick="switchTab('salesorders')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Sales Orders
                </button>
                <button type="button" id="tab-files" onclick="switchTab('files')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Files <?php if (!empty($attachedJobs)): ?><span style="background:#e5e7eb;color:#374151;border-radius:10px;padding:.1rem .45rem;font-size:.7rem;margin-left:.3rem"><?= count($attachedJobs) ?></span><?php endif; ?>
                </button>
                <button type="button" id="tab-quotes" onclick="switchTab('quotes')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Quotes
                </button>
                <button type="button" id="tab-payments" onclick="switchTab('payments')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Payments
                </button>
                <button type="button" id="tab-tasks" onclick="switchTab('tasks')"
                    style="padding:.75rem 1.25rem;font-size:.875rem;font-weight:600;border:none;background:none;cursor:pointer;border-bottom:2px solid transparent;margin-bottom:-2px;color:#6b7280">
                    Tasks <?php if (!empty($tasks)): ?><span style="background:#ef4444;color:white;border-radius:10px;padding:.1rem .45rem;font-size:.7rem;margin-left:.3rem"><?= count(array_filter($tasks, fn($t) => !in_array($t['status'],['completed','cancelled']))) ?></span><?php endif; ?>
                </button>
            </div>

            <!-- Notes tab -->
            <div id="panel-notes" id="notes">
                <!-- Log a note -->
                <form method="POST" action="/customers/<?= (int)$c['id'] ?>/note" style="padding:1.1rem 1.25rem;border-bottom:1px solid #e5e7eb;background:#fafafa">
                <?= csrf_field() ?>
                    <div style="display:flex;gap:.6rem;margin-bottom:.6rem">
                        <?php foreach (['note' => 'Note', 'call' => 'Call', 'email' => 'Email', 'meeting' => 'Meeting'] as $val => $lbl): ?>
                            <label style="display:inline-flex;align-items:center;gap:.3rem;font-size:.85rem;font-weight:600;cursor:pointer;padding:.3rem .75rem;border:1px solid #d1d5db;border-radius:5px;color:#374151;background:#fff">
                                <input type="radio" name="note_type" value="<?= $val ?>" <?= $val === 'note' ? 'checked' : '' ?> style="accent-color:#222b59">
                                <?= $lbl ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <textarea name="body" rows="2" required placeholder="Log a note, call, email, or meeting…"
                        style="width:100%;padding:.6rem .75rem;border:1px solid #d1d5db;border-radius:6px;font-family:inherit;font-size:.9rem;resize:vertical;box-sizing:border-box"></textarea>
                    <div style="display:flex;justify-content:flex-end;margin-top:.5rem">
                        <button type="submit" class="btn btn--primary btn--sm">Save</button>
                    </div>
                </form>

                <!-- Note feed -->
                <?php if (empty($notes)): ?>
                    <div style="padding:2rem;text-align:center;color:#9ca3af;font-size:.9rem">No notes yet. Log the first one above.</div>
                <?php else: ?>
                    <div style="padding:.75rem 1.25rem;display:flex;flex-direction:column;gap:.75rem">
                        <?php foreach ($notes as $note):
                            $bg    = $noteTypeBg[$note['note_type']]    ?? '#f3f4f6';
                            $color = $noteTypeColor[$note['note_type']] ?? '#374151';
                            $icon  = $noteTypeIcon[$note['note_type']]  ?? '';
                            $label = $noteTypeLabel[$note['note_type']] ?? 'Note';
                            $author = trim(($note['first_name'] ?? '') . ' ' . ($note['last_name'] ?? '')) ?: 'Unknown';
                        ?>
                        <div style="border:1px solid #e5e7eb;border-radius:7px;padding:.85rem 1rem;background:#fff">
                            <div style="display:flex;align-items:center;gap:.5rem;margin-bottom:.5rem">
                                <span style="display:inline-flex;align-items:center;gap:.3rem;font-size:.75rem;font-weight:700;padding:.2rem .6rem;border-radius:4px;background:<?= $bg ?>;color:<?= $color ?>">
                                    <?= $icon ?> <?= $label ?>
                                </span>
                                <span style="font-size:.8rem;font-weight:600;color:#374151"><?= e($author) ?></span>
                                <span style="font-size:.78rem;color:#9ca3af;margin-left:auto"><?= date('M j, Y g:i a', strtotime($note['created_at'])) ?></span>
                            </div>
                            <div style="font-size:.9rem;color:#374151;line-height:1.6;white-space:pre-wrap"><?= e($note['body']) ?></div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Contacts tab -->
            <?php
            /* The other people at this account. The account's own contact — the name on
               the invoice and in QuickBooks — is shown first, read-only, with a link to
               the customer edit form: one editable copy of that person, not two.

               $roleKey/$roleLabel below, never $val: a foreach key that shadows a helper
               closure's name is the fault recorded in CLAUDE.md. */
            $contacts   = $contacts ?? [];
            $roleLabels = \App\Repositories\CustomerContactRepository::ROLES;
            $acctName   = trim((string)($c['first_name'] ?? '') . ' ' . (string)($c['last_name'] ?? ''));
            ?>
            <div id="panel-contacts" style="display:none">

                <?php if ($acctName !== '' || !empty($c['email'])): ?>
                <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb;background:#fafafa">
                    <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.35rem">
                        Account contact
                    </div>
                    <div style="display:flex;align-items:baseline;gap:.6rem;flex-wrap:wrap">
                        <span style="font-weight:600;color:#111"><?= e($acctName ?: '—') ?></span>
                        <?php if (!empty($c['email'])): ?>
                            <a href="mailto:<?= e($c['email']) ?>" style="font-size:.88rem"><?= e($c['email']) ?></a>
                        <?php endif; ?>
                        <?php if (!empty($c['phone'])): ?>
                            <a href="tel:<?= e($c['phone']) ?>" style="font-size:.88rem"><?= e($c['phone']) ?></a>
                        <?php endif; ?>
                        <a href="/customers/<?= (int)$c['id'] ?>/edit" style="font-size:.82rem;margin-left:auto">Edit on the account →</a>
                    </div>
                    <p class="text-muted" style="margin:.4rem 0 0;font-size:.78rem">
                        This is the name on invoices and in QuickBooks. Everyone else at this
                        company goes below.
                    </p>
                </div>
                <?php endif; ?>

                <?php if (empty($contacts)): ?>
                    <div style="padding:2rem;text-align:center;color:#9ca3af;font-size:.9rem">
                        No other contacts yet. Add whoever raises the PO, decides, or pays the bill.
                    </div>
                <?php else: ?>
                <div style="padding:.75rem 1.25rem;display:flex;flex-direction:column;gap:.6rem">
                    <?php foreach ($contacts as $ct):
                        $ctName = trim((string)$ct['first_name'] . ' ' . (string)($ct['last_name'] ?? ''));
                        $gone   = !$ct['is_active'];
                    ?>
                    <div style="border:1px solid #e5e7eb;border-radius:7px;padding:.85rem 1rem;background:<?= $gone ? '#fafafa' : '#fff' ?>;<?= $gone ? 'opacity:.65' : '' ?>">
                        <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                            <span style="font-weight:600;color:#111"><?= e($ctName) ?></span>
                            <?php if (!empty($ct['is_primary'])): ?>
                                <span class="badge badge--info">Primary</span>
                            <?php endif; ?>
                            <?php if ($gone): ?>
                                <span class="badge badge--neutral">No longer here</span>
                            <?php endif; ?>
                            <?php if (!empty($ct['contact_role'])): ?>
                                <span style="font-size:.8rem;color:#6b7280"><?= e($roleLabels[$ct['contact_role']] ?? $ct['contact_role']) ?></span>
                            <?php endif; ?>
                            <?php if (!empty($ct['job_title'])): ?>
                                <span style="font-size:.8rem;color:#9ca3af"><?= e($ct['job_title']) ?></span>
                            <?php endif; ?>
                        </div>

                        <div style="display:flex;gap:1.1rem;flex-wrap:wrap;margin-top:.35rem;font-size:.88rem">
                            <?php if (!empty($ct['email'])): ?>
                                <a href="mailto:<?= e($ct['email']) ?>"><?= e($ct['email']) ?></a>
                            <?php endif; ?>
                            <?php if (!empty($ct['phone'])): ?>
                                <a href="tel:<?= e($ct['phone']) ?>"><?= e($ct['phone']) ?><?= !empty($ct['phone_ext']) ? ' ext ' . e($ct['phone_ext']) : '' ?></a>
                            <?php endif; ?>
                            <?php if (!empty($ct['mobile'])): ?>
                                <a href="tel:<?= e($ct['mobile']) ?>"><?= e($ct['mobile']) ?> (mobile)</a>
                            <?php endif; ?>
                        </div>

                        <?php if (!empty($ct['notes'])): ?>
                            <div style="font-size:.86rem;color:#374151;line-height:1.5;margin-top:.4rem;white-space:pre-wrap"><?= e($ct['notes']) ?></div>
                        <?php endif; ?>

                        <details style="margin-top:.5rem">
                            <summary style="cursor:pointer;font-size:.8rem;color:#6b7280">Edit</summary>
                            <form method="POST" action="/customers/<?= (int)$c['id'] ?>/contacts/<?= (int)$ct['id'] ?>/edit" style="margin-top:.6rem">
                                <?= csrf_field() ?>
                                <?= view('customers._contact_fields', ['ct' => $ct, 'roleLabels' => $roleLabels]) ?>
                                <div style="display:flex;gap:.5rem;justify-content:flex-end;margin-top:.6rem">
                                    <button type="submit" class="btn btn--primary btn--sm">Save</button>
                                </div>
                            </form>
                            <form method="POST" action="/customers/<?= (int)$c['id'] ?>/contacts/<?= (int)$ct['id'] ?>/toggle" style="margin-top:.4rem;text-align:right">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn--secondary btn--sm">
                                    <?= $gone ? 'Still here after all' : 'Mark as gone' ?>
                                </button>
                            </form>
                        </details>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

                <details style="padding:1rem 1.25rem;border-top:1px solid #e5e7eb;background:#fafafa">
                    <summary style="cursor:pointer;font-size:.85rem;font-weight:700;color:#0A3D91">+ Add a contact</summary>
                    <form method="POST" action="/customers/<?= (int)$c['id'] ?>/contacts" style="margin-top:.75rem">
                        <?= csrf_field() ?>
                        <?= view('customers._contact_fields', ['ct' => [], 'roleLabels' => $roleLabels]) ?>
                        <div style="display:flex;justify-content:flex-end;margin-top:.6rem">
                            <button type="submit" class="btn btn--primary btn--sm">Add contact</button>
                        </div>
                    </form>
                </details>
            </div>

            <!-- Application profile tab -->
            <?php
            /* What this customer marks, with what, and when they buy it. The order
               history says what was bought; it cannot say that their fields are
               synthetic or that they run a robot, and that is what a rep needs before
               picking up the phone.

               $optKey/$optLabel and $fieldKey below, never $val: a foreach key that
               shadows a helper closure's name is the fault recorded in CLAUDE.md. */
            $profileRepo = \App\Repositories\CustomerProfileRepository::class;
            $ap          = $app_profile ?? null;
            $apEmpty     = $profileRepo::isEmpty($ap);
            ?>
            <div id="panel-profile" style="display:none">

                <?php if ($apEmpty): ?>
                    <div style="padding:1.5rem 1.25rem;border-bottom:1px solid #e5e7eb;background:#fafafa;color:#6b7280;font-size:.9rem">
                        Nothing recorded yet. Fill this in after a call and the next person
                        to pick up this account knows what they run before they dial.
                    </div>
                <?php else: ?>
                    <div style="padding:1.1rem 1.25rem;border-bottom:1px solid #e5e7eb">
                        <table style="width:100%;border-collapse:collapse">
                            <?php foreach ($profileRepo::LABELS as $fieldKey => $fieldLabel):
                                $chosen = $profileRepo::labelsFor($fieldKey, $ap[$fieldKey] ?? []);
                                if (!$chosen) continue;
                            ?>
                            <tr>
                                <td style="padding:.35rem 1rem .35rem 0;font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;vertical-align:top;width:170px">
                                    <?= e($fieldLabel) ?>
                                </td>
                                <td style="padding:.35rem 0;font-size:.9rem;color:#111">
                                    <?php foreach ($chosen as $one): ?>
                                        <span style="display:inline-block;background:#eef2ff;color:#222b59;border-radius:4px;padding:.12rem .5rem;margin:0 .25rem .25rem 0;font-size:.82rem"><?= e($one) ?></span>
                                    <?php endforeach; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>

                            <?php foreach ([
                                'colors'           => 'Colors',
                                'equipment_detail' => 'Equipment detail',
                                'field_count'      => 'Fields / sites',
                                'competitor_brand' => 'Buys today from',
                                'buying_pattern'   => 'Buying pattern',
                            ] as $fieldKey => $fieldLabel):
                                $text = trim((string)($ap[$fieldKey] ?? ''));
                                if ($text === '') continue;
                            ?>
                            <tr>
                                <td style="padding:.35rem 1rem .35rem 0;font-size:.78rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;vertical-align:top">
                                    <?= e($fieldLabel) ?>
                                </td>
                                <td style="padding:.35rem 0;font-size:.9rem;color:#111"><?= e($text) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </table>

                        <?php if (trim((string)($ap['notes'] ?? '')) !== ''): ?>
                            <div style="margin-top:.75rem;padding-top:.75rem;border-top:1px solid #f1f3f5;font-size:.9rem;color:#374151;line-height:1.6;white-space:pre-wrap"><?= e($ap['notes']) ?></div>
                        <?php endif; ?>

                        <?php
                        $apWho  = trim((string)($ap['updated_by_first'] ?? '') . ' ' . (string)($ap['updated_by_last'] ?? ''));
                        $apWhen = $ap['updated_at'] ?? '';
                        if ($apWhen):
                        ?>
                        <p class="text-muted" style="margin:.75rem 0 0;font-size:.78rem">
                            <?php /* Said plainly: a profile is somebody's answer on a day, and
                                     how old it is changes how much to trust it. */ ?>
                            Last updated <?= e(date('M j, Y', strtotime((string)$apWhen))) ?><?= $apWho !== '' ? ' by ' . e($apWho) : '' ?>.
                        </p>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>

                <details style="padding:1rem 1.25rem;background:#fafafa" <?= $apEmpty ? 'open' : '' ?>>
                    <summary style="cursor:pointer;font-size:.85rem;font-weight:700;color:#0A3D91">
                        <?= $apEmpty ? 'Fill in the profile' : 'Edit the profile' ?>
                    </summary>

                    <form method="POST" action="/customers/<?= (int)$c['id'] ?>/profile" style="margin-top:.9rem">
                        <?= csrf_field() ?>

                        <?php foreach ($profileRepo::LISTS as $fieldKey => $options):
                            $chosen = (array)($ap[$fieldKey] ?? []);
                        ?>
                        <div style="margin-bottom:.9rem">
                            <label class="form-label" style="font-size:.78rem"><?= e($profileRepo::LABELS[$fieldKey] ?? $fieldKey) ?></label>
                            <div style="display:flex;flex-wrap:wrap;gap:.3rem .9rem;font-size:.88rem">
                                <?php foreach ($options as $optKey => $optLabel): ?>
                                    <label style="display:inline-flex;align-items:center;gap:.3rem;cursor:pointer">
                                        <input type="checkbox" name="<?= e($fieldKey) ?>[]" value="<?= e($optKey) ?>"
                                               <?= in_array($optKey, $chosen, true) ? 'checked' : '' ?>>
                                        <?= e($optLabel) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endforeach; ?>

                        <table style="width:100%;border-collapse:collapse">
                            <tr>
                                <td style="width:50%;padding:.25rem .4rem .25rem 0;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Colors</label>
                                    <input class="form-input" name="colors" placeholder="White, Carolina blue…" value="<?= e((string)($ap['colors'] ?? '')) ?>">
                                </td>
                                <td style="width:50%;padding:.25rem 0 .25rem .4rem;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Equipment detail</label>
                                    <input class="form-input" name="equipment_detail" placeholder="Robot make and model, sprayer…" value="<?= e((string)($ap['equipment_detail'] ?? '')) ?>">
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:.25rem .4rem .25rem 0;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Fields / sites</label>
                                    <input class="form-input" name="field_count" placeholder="About 12" value="<?= e((string)($ap['field_count'] ?? '')) ?>">
                                </td>
                                <td style="padding:.25rem 0 .25rem .4rem;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Buys today from</label>
                                    <input class="form-input" name="competitor_brand" placeholder="If they buy elsewhere" value="<?= e((string)($ap['competitor_brand'] ?? '')) ?>">
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2" style="padding:.25rem 0;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Buying pattern</label>
                                    <input class="form-input" name="buying_pattern" placeholder="Every March, before the season" value="<?= e((string)($ap['buying_pattern'] ?? '')) ?>">
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2" style="padding:.25rem 0;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Notes</label>
                                    <textarea class="form-input" name="notes" rows="3" style="resize:vertical"><?= e((string)($ap['notes'] ?? '')) ?></textarea>
                                </td>
                            </tr>
                        </table>

                        <div style="display:flex;justify-content:flex-end;margin-top:.7rem">
                            <button type="submit" class="btn btn--primary btn--sm">Save profile</button>
                        </div>
                    </form>
                </details>
            </div>

            <!-- Issues tab -->
            <?php
            /* Complaints and shipping problems. The list is here, but the work happens on
               the issue's own page: an issue needs a thread, and a thread does not belong
               in a tab on another record.

               $issueTypeKey/$issueTypeLabel below, never $val. */
            $issueRepo = \App\Repositories\CustomerIssueRepository::class;
            $cIssues   = $issues ?? [];
            $cOpen     = array_filter($cIssues, fn($row) => !in_array($row['status'], $issueRepo::DONE, true));
            ?>
            <div id="panel-issues" style="display:none">

                <?php if (empty($cIssues)): ?>
                    <div style="padding:1.5rem 1.25rem;border-bottom:1px solid #e5e7eb;background:#fafafa;color:#6b7280;font-size:.9rem">
                        No issues recorded for this customer.
                    </div>
                <?php else: ?>
                    <div style="padding:.75rem 1.25rem;display:flex;flex-direction:column;gap:.5rem">
                        <?php foreach ($cIssues as $row):
                            $rowDone = in_array($row['status'], $issueRepo::DONE, true);
                            $rowLate = !empty($row['promised_by_date'])
                                       && $row['promised_by_date'] < date('Y-m-d')
                                       && !$rowDone;
                        ?>
                        <a href="/issues/<?= (int)$row['id'] ?>" style="text-decoration:none;color:inherit">
                            <div style="border:1px solid #e5e7eb;border-radius:7px;padding:.75rem .9rem;background:<?= $rowDone ? '#fafafa' : '#fff' ?>">
                                <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap">
                                    <span style="font-weight:600;color:#111"><?= e($row['summary']) ?></span>
                                    <span class="badge <?= $rowDone ? 'badge--neutral' : 'badge--danger' ?>">
                                        <?= e($issueRepo::label('status', $row['status'])) ?>
                                    </span>
                                    <?php if ($rowLate): ?>
                                        <span class="badge badge--warning">Past what we promised</span>
                                    <?php endif; ?>
                                    <span style="font-size:.8rem;color:#9ca3af;margin-left:auto">
                                        <?= e(date('M j, Y', strtotime((string)$row['reported_at']))) ?>
                                    </span>
                                </div>
                                <div style="font-size:.82rem;color:#6b7280;margin-top:.25rem">
                                    <?= e($issueRepo::label('type', $row['issue_type'])) ?>
                                    <?= $row['so_number'] ? ' · order ' . e($row['so_number']) : '' ?>
                                    · <?= trim(($row['owner_first'] ?? '') . ' ' . ($row['owner_last'] ?? '')) !== ''
                                        ? e(trim($row['owner_first'] . ' ' . $row['owner_last']))
                                        : '<span style="color:#b91c1c;font-weight:600">nobody owns it</span>' ?>
                                </div>
                            </div>
                        </a>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>

                <details style="padding:1rem 1.25rem;border-top:1px solid #e5e7eb;background:#fafafa">
                    <summary style="cursor:pointer;font-size:.85rem;font-weight:700;color:#0A3D91">+ Raise an issue</summary>
                    <form method="POST" action="/issues" style="margin-top:.75rem">
                        <?= csrf_field() ?>
                        <input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
                        <input type="hidden" name="back" value="/customers/<?= (int)$c['id'] ?>#issues">

                        <label class="form-label" style="font-size:.78rem">What happened</label>
                        <input class="form-input" name="summary" required placeholder="Two pails arrived crushed">

                        <table style="width:100%;border-collapse:collapse;margin-top:.5rem">
                            <tr>
                                <td style="width:50%;padding:.25rem .4rem .25rem 0;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Type</label>
                                    <select class="form-input" name="issue_type">
                                        <?php foreach ($issueRepo::TYPES as $issueTypeKey => $issueTypeLabel): ?>
                                            <option value="<?= e($issueTypeKey) ?>"><?= e($issueTypeLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td style="width:50%;padding:.25rem 0 .25rem .4rem;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Priority</label>
                                    <select class="form-input" name="priority">
                                        <?php foreach ($issueRepo::PRIORITIES as $issuePriKey => $issuePriLabel): ?>
                                            <option value="<?= e($issuePriKey) ?>" <?= $issuePriKey === 'normal' ? 'selected' : '' ?>><?= e($issuePriLabel) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="2" style="padding:.25rem 0;vertical-align:top">
                                    <label class="form-label" style="font-size:.78rem">Detail</label>
                                    <textarea class="form-input" name="detail" rows="3" style="resize:vertical"
                                              placeholder="What they said, what you saw, which items."></textarea>
                                </td>
                            </tr>
                        </table>

                        <div style="display:flex;justify-content:flex-end;margin-top:.6rem">
                            <button type="submit" class="btn btn--primary btn--sm">Raise issue</button>
                        </div>
                    </form>
                </details>
            </div>

            <!-- All Activity tab -->
            <div id="panel-all" style="display:none">
                <?php
                /* Unified feed from CustomerRepository::getActivityTimeline() — one query
                   across notes, invoices, orders, payments, quotes and tasks, ordered
                   properly across all of them rather than only the rows loaded per tab. */
                $tl      = $timeline ?? [];
                $tlTotal = $timeline_total ?? count($tl);

                $evStyle = [
                    'note'    => ['#6b7280', 'Note'],
                    'invoice' => ['#0A3D91', 'Invoice'],
                    'order'   => ['#7c3aed', 'Order'],
                    'payment' => ['#16a34a', 'Payment'],
                    'quote'   => ['#d97706', 'Quote'],
                    'task'    => ['#0891b2', 'Task'],
                    // Things somebody did, as opposed to records that exist. Slate, so a
                    // timeline scanned quickly separates "we sent this" from "this exists".
                    'action'  => ['#475569', 'Activity'],
                ];
                ?>
                <?php if (empty($tl)): ?>
                    <div style="padding:2.5rem 1rem;text-align:center;color:#9ca3af;font-size:.9rem">
                        Nothing on record for this customer yet.
                    </div>
                <?php else: ?>
                    <div style="padding:.5rem 0">
                    <?php
                    $lastMonth = null;
                    foreach ($tl as $ev):
                        [$color, $label] = $evStyle[$ev['event_type']] ?? ['#9ca3af', ucfirst($ev['event_type'])];
                        $month = $ev['event_date'] ? date('F Y', strtotime($ev['event_date'])) : 'Undated';
                        if ($month !== $lastMonth):
                            $lastMonth = $month; ?>
                            <div style="padding:.55rem 1.25rem;background:#f8f9fb;border-top:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb;font-size:.72rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
                                <?= $month ?>
                            </div>
                        <?php endif; ?>

                        <table style="width:100%;border-collapse:collapse;border-bottom:1px solid #f3f4f6">
                            <tr style="vertical-align:top">
                                <td style="width:78px;padding:.65rem .5rem .65rem 1.25rem;font-size:.78rem;color:#9ca3af;white-space:nowrap">
                                    <?= $ev['event_date'] ? date('M j', strtotime($ev['event_date'])) : '—' ?>
                                </td>
                                <td style="width:4px;padding:.75rem 0">
                                    <div style="width:4px;height:100%;min-height:16px;background:<?= $color ?>;border-radius:2px"></div>
                                </td>
                                <td style="padding:.65rem .75rem">
                                    <div style="font-size:.87rem;font-weight:500;color:#111">
                                        <?php if (!empty($ev['link'])): ?>
                                            <a href="<?= e($ev['link']) ?>" style="color:#111;text-decoration:none"><?= e($ev['title']) ?></a>
                                        <?php else: ?>
                                            <?= e($ev['title']) ?>
                                        <?php endif; ?>
                                        <span style="font-size:.7rem;font-weight:600;color:<?= $color ?>;margin-left:.4rem"><?= strtoupper($label) ?></span>
                                    </div>
                                    <?php if (!empty($ev['detail'])): ?>
                                        <div style="font-size:.8rem;color:#6b7280;margin-top:.15rem;line-height:1.5">
                                            <?= nl2br(e(str_limit((string)$ev['detail'], 220))) ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if (!empty($ev['actor'])): ?>
                                        <div style="font-size:.72rem;color:#9ca3af;margin-top:.15rem"><?= e($ev['actor']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="width:110px;padding:.65rem 1.25rem .65rem .5rem;text-align:right;white-space:nowrap">
                                    <?php if ($ev['amount'] !== null && $ev['amount'] !== ''): ?>
                                        <span style="font-size:.87rem;font-weight:600"><?= money((float)$ev['amount']) ?></span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        </table>
                    <?php endforeach; ?>
                    </div>

                    <?php if ($tlTotal > count($tl)): ?>
                        <div style="padding:.7rem 1.25rem;background:#f8f9fb;border-top:1px solid #e5e7eb;font-size:.78rem;color:#6b7280;text-align:center">
                            Showing the most recent <?= count($tl) ?> of <?= number_format($tlTotal) ?> events.
                            Use the tabs above for the full list by type.
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>

            <?php
            /**
             * The paperclip. One mark, two tables, one meaning: there is a file on this job.
             *
             * Deliberately not a count of each kind — at a glance the only question is
             * "is there anything here", and the answer to "what is it" is one click away.
             * The title attribute carries the breakdown for anybody who hovers.
             */
            if (!function_exists('attachClip')) {
                function attachClip(int $docs, int $art): string
                {
                    $total = $docs + $art;

                    if ($total === 0) {
                        return '';
                    }

                    $parts = [];
                    if ($docs) { $parts[] = $docs . ' document' . ($docs === 1 ? '' : 's'); }
                    if ($art)  { $parts[] = $art . ' artwork'; }

                    return '<span title="' . e(implode(', ', $parts)) . '" '
                         . 'style="font-size:.95rem;color:#0A3D91">&#128206;</span>'
                         . '<span style="font-size:.78rem;color:#6b7280;margin-left:.15rem">' . $total . '</span>';
                }
            }
            ?>

            <!-- Invoices tab -->
            <div id="panel-invoices" style="display:none">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Invoice #</th><th>Date</th><th>Due</th><th>PO #</th>
                                <th class="text-center">Files</th>
                                <th class="text-right">Total</th><th class="text-right">Balance</th><th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($invoices)): ?>
                                <tr><td colspan="8" class="table__empty">No invoices on record.</td></tr>
                            <?php else: ?>
                                <?php foreach ($invoices as $inv): ?>
                                    <tr class="table__row--clickable" onclick="window.location='/invoices/<?= (int)$inv['id'] ?>'">
                                        <td class="font-mono"><?= e($inv['invoice_number']) ?></td>
                                        <td><?= date('M j, Y', strtotime($inv['invoice_date'])) ?></td>
                                        <td class="<?= ($inv['aging_days'] ?? 0) > 0 ? 'text-danger' : '' ?>"><?= date('M j, Y', strtotime($inv['due_date'])) ?></td>
                                        <td class="text-muted text-sm"><?= e($inv['po_number'] ?? '—') ?></td>
                                        <td class="text-center"><?= attachClip((int)($inv['doc_count'] ?? 0), (int)($inv['art_count'] ?? 0)) ?></td>
                                        <td class="text-right">$<?= number_format((float)$inv['total_amount'], 2) ?></td>
                                        <td class="text-right <?= (float)$inv['balance_due'] > 0 ? 'text-warning' : 'text-muted' ?>">
                                            <?= (float)$inv['balance_due'] > 0 ? '$' . number_format((float)$inv['balance_due'], 2) : '—' ?>
                                        </td>
                                        <td class="text-center">
                                            <?php $sc = match($inv['status']) { 'paid'=>'badge--success','overdue'=>'badge--danger','partial'=>'badge--warning','void'=>'badge--neutral',default=>'badge--info' }; ?>
                                            <span class="badge <?= $sc ?>"><?= ucfirst($inv['status']) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Sales Orders tab -->
            <div id="panel-salesorders" style="display:none">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>SO #</th><th>Date</th><th>Ship By</th><th>PO #</th>
                                <th class="text-center">Files</th>
                                <th>Rep</th><th class="text-right">Total</th><th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($sales_orders)): ?>
                                <tr><td colspan="8" class="table__empty">No sales orders on record.</td></tr>
                            <?php else: ?>
                                <?php
                                $soBadge = ['draft'=>'badge--neutral','confirmed'=>'badge--info','processing'=>'badge--info','partially_shipped'=>'badge--warning','shipped'=>'badge--success','invoiced'=>'badge--success','cancelled'=>'badge--neutral'];
                                $soLabel = ['draft'=>'Draft','confirmed'=>'Confirmed','processing'=>'Processing','partially_shipped'=>'Partial','shipped'=>'Shipped','invoiced'=>'Invoiced','cancelled'=>'Cancelled'];
                                ?>
                                <?php foreach ($sales_orders as $so): ?>
                                    <tr class="table__row--clickable" onclick="window.location='/sales-orders/<?= (int)$so['id'] ?>'">
                                        <td class="font-mono"><?= e($so['so_number']) ?></td>
                                        <td><?= date('M j, Y', strtotime($so['order_date'])) ?></td>
                                        <td class="text-muted text-sm"><?= $so['requested_ship_date'] ? date('M j, Y', strtotime($so['requested_ship_date'])) : '—' ?></td>
                                        <td class="text-muted text-sm"><?= e($so['po_number'] ?? '—') ?></td>
                                        <td class="text-center"><?= attachClip((int)($so['doc_count'] ?? 0), (int)($so['art_count'] ?? 0)) ?></td>
                                        <td class="text-sm"><?= $so['rep_first'] ? e($so['rep_first'] . ' ' . $so['rep_last']) : '<span class="text-muted">—</span>' ?></td>
                                        <td class="text-right">$<?= number_format((float)$so['total_amount'], 2) ?></td>
                                        <td class="text-center">
                                            <span class="badge <?= $soBadge[$so['status']] ?? 'badge--neutral' ?>"><?= $soLabel[$so['status']] ?? ucfirst($so['status']) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <?php /*
             * Files: every job here that has something attached to it, and what it is.
             *
             * Chip, 3 Dec 2026: "if someone says 'I ordered stencils a few years ago and
             * I can't remember what size it was' I would like something I can glance at."
             *
             * So this lists the file names, not a count. The size is usually written on
             * the artwork itself — "Walking Man 48in" — which means the answer is often
             * on this screen without opening anything at all.
             *
             * It is NOT capped at 50 the way the Invoices and Sales Orders tabs are. A
             * job from a few years ago at somebody who orders every month is precisely
             * the one that would have dropped off those lists.
             */ ?>
            <div id="panel-files" style="display:none">
                <?php if (empty($attachedJobs)): ?>
                    <p class="text-muted" style="padding:1rem 0;margin:0">
                        Nothing has been attached to any job for this customer — no artwork, no POs,
                        no paperwork. Files are added on the sales order itself.
                    </p>
                <?php else: ?>
                    <p class="text-muted text-sm" style="margin:0 0 .75rem">
                        Every job with something on it, newest first. All of them, not just the recent 50.
                    </p>
                    <div class="table-wrap">
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>SO #</th><th>Date</th><th>Invoice</th><th>PO #</th>
                                    <th>What is on it</th><th class="text-right">Total</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($attachedJobs as $aj): ?>
                                    <tr class="table__row--clickable" onclick="window.location='/sales-orders/<?= (int)$aj['id'] ?>#documents'">
                                        <td class="font-mono"><?= e($aj['so_number']) ?></td>
                                        <td class="text-sm"><?= date('M j, Y', strtotime($aj['order_date'])) ?></td>
                                        <td class="font-mono text-sm"><?= $aj['invoice_numbers'] ? e($aj['invoice_numbers']) : '<span class="text-muted">—</span>' ?></td>
                                        <td class="text-muted text-sm"><?= e($aj['po_number'] ?? '—') ?></td>
                                        <td style="font-size:.85rem;line-height:1.5">
                                            <?php if (!empty($aj['art_titles'])): ?>
                                                <div>
                                                    <span class="badge badge--info" style="font-size:.68rem">Artwork</span>
                                                    <?= e($aj['art_titles']) ?>
                                                </div>
                                            <?php endif; ?>
                                            <?php if (!empty($aj['doc_names'])): ?>
                                                <div style="margin-top:.2rem">
                                                    <span class="badge badge--neutral" style="font-size:.68rem">Docs</span>
                                                    <span class="text-muted"><?= e($aj['doc_names']) ?></span>
                                                </div>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right">$<?= number_format((float)$aj['total_amount'], 2) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Quotes tab -->
            <div id="panel-quotes" style="display:none">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Quote #</th><th>Date</th><th>Expires</th><th>PO #</th>
                                <th>Rep</th><th class="text-right">Total</th><th class="text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($quotes)): ?>
                                <tr><td colspan="7" class="table__empty">No quotes on record.</td></tr>
                            <?php else: ?>
                                <?php
                                $qBadge = ['draft'=>'badge--secondary','sent'=>'badge--info','accepted'=>'badge--success','declined'=>'badge--danger','expired'=>'badge--warning'];
                                $qLabel = ['draft'=>'Draft','sent'=>'Sent','accepted'=>'Accepted','declined'=>'Declined','expired'=>'Expired'];
                                ?>
                                <?php foreach ($quotes as $qt): ?>
                                    <tr class="table__row--clickable" onclick="window.location='/quotes/<?= (int)$qt['id'] ?>'">
                                        <td class="font-mono"><?= e($qt['quote_number']) ?></td>
                                        <td><?= date('M j, Y', strtotime($qt['quote_date'])) ?></td>
                                        <td class="text-sm text-muted"><?= !empty($qt['expiry_date']) ? date('M j, Y', strtotime($qt['expiry_date'])) : '—' ?></td>
                                        <td class="text-sm text-muted"><?= e($qt['po_number'] ?? '—') ?></td>
                                        <td class="text-sm"><?= $qt['rep_first'] ? e($qt['rep_first'] . ' ' . $qt['rep_last']) : '<span class="text-muted">—</span>' ?></td>
                                        <td class="text-right font-mono">$<?= number_format((float)$qt['total_amount'], 2) ?></td>
                                        <td class="text-center">
                                            <span class="badge <?= $qBadge[$qt['status']] ?? 'badge--secondary' ?>"><?= $qLabel[$qt['status']] ?? ucfirst($qt['status']) ?></span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Tasks tab -->
            <div id="panel-tasks" style="display:none">
                <div style="padding:.75rem 1.25rem;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;justify-content:space-between">
                    <span style="font-size:.875rem;color:#6b7280"><?= count($tasks ?? []) ?> task<?= count($tasks ?? []) !== 1 ? 's' : '' ?></span>
                    <a href="/tasks/create?customer_id=<?= (int)$customer['id'] ?>" class="btn btn--xs btn--primary">+ Add Task</a>
                </div>
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width:36px"></th>
                                <th>Task</th>
                                <th>Assigned</th>
                                <th>Due</th>
                                <th>Priority</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($tasks)): ?>
                            <tr><td colspan="6" class="table__empty">No tasks yet. <a href="/tasks/create?customer_id=<?= (int)$customer['id'] ?>" class="link">Add one</a></td></tr>
                        <?php else:
                            $tPriBadge = ['low'=>'badge--secondary','medium'=>'badge--info','high'=>'badge--warning','urgent'=>'badge--danger'];
                            $tStsBadge = ['open'=>'badge--secondary','in_progress'=>'badge--info','completed'=>'badge--success','cancelled'=>'badge--secondary'];
                            foreach ($tasks as $t):
                                $isOverdue = !empty($t['due_date']) && $t['due_date'] < date('Y-m-d') && !in_array($t['status'],['completed','cancelled']);
                        ?>
                            <tr class="table__row--clickable" onclick="window.location='/tasks/<?= (int)$t['id'] ?>/edit'" style="cursor:pointer">
                                <td onclick="event.stopPropagation()">
                                    <form method="POST" action="/tasks/<?= (int)$t['id'] ?>/status">
                                    <?= csrf_field() ?>
                                        <input type="hidden" name="status" value="<?= $t['status']==='completed' ? 'open' : 'completed' ?>">
                                        <input type="hidden" name="redirect" value="/customers/<?= (int)$customer['id'] ?>">
                                        <button type="submit" style="width:20px;height:20px;border-radius:50%;border:2px solid <?= $t['status']==='completed' ? '#10b981' : '#d1d5db' ?>;background:<?= $t['status']==='completed' ? '#10b981' : 'white' ?>;cursor:pointer;padding:0;display:flex;align-items:center;justify-content:center">
                                            <?php if ($t['status']==='completed'): ?>
                                            <svg width="10" height="10" viewBox="0 0 10 10" fill="none"><path d="M2 5l2.5 2.5L8 3" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                            <?php endif; ?>
                                        </button>
                                    </form>
                                </td>
                                <td>
                                    <div style="font-weight:600;<?= $t['status']==='completed' ? 'color:#9ca3af;text-decoration:line-through' : '' ?>"><?= e($t['title']) ?></div>
                                    <?php if (!empty($t['description'])): ?>
                                        <div style="font-size:.8rem;color:#6b7280"><?= e(mb_strimwidth($t['description'], 0, 80, '…')) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td style="font-size:.875rem"><?= !empty($t['assigned_first']) ? e($t['assigned_first'].' '.$t['assigned_last']) : '<span style="color:#9ca3af">—</span>' ?></td>
                                <td style="font-size:.875rem;color:<?= $isOverdue ? '#ef4444' : '#374151' ?>;font-weight:<?= $isOverdue ? '600' : '400' ?>">
                                    <?= !empty($t['due_date']) ? date('M j, Y', strtotime($t['due_date'])) : '—' ?>
                                </td>
                                <td><span class="badge <?= $tPriBadge[$t['priority']] ?? 'badge--secondary' ?>"><?= ucfirst($t['priority']) ?></span></td>
                                <td><span class="badge <?= $tStsBadge[$t['status']] ?? 'badge--secondary' ?>"><?= ucfirst(str_replace('_',' ',$t['status'])) ?></span></td>
                            </tr>
                        <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <!-- Payments tab -->
            <div id="panel-payments" style="display:none">
                <div class="table-wrap">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Date</th><th>Method</th><th>Reference #</th>
                                <th>Applied To</th><th>Memo</th><th class="text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($payments)): ?>
                                <tr><td colspan="6" class="table__empty">No payments on record.</td></tr>
                            <?php else: ?>
                                <?php foreach ($payments as $pmt): ?>
                                    <tr class="table__row--clickable" onclick="window.location='/payments/<?= (int)$pmt['id'] ?>/edit'">
                                        <td><?= date('M j, Y', strtotime($pmt['payment_date'])) ?></td>
                                        <td><?= e(ucwords(str_replace('_', ' ', $pmt['payment_method']))) ?></td>
                                        <td class="font-mono text-sm"><?= e($pmt['reference_number'] ?? '—') ?></td>
                                        <td class="text-sm text-muted"><?= e($pmt['applied_to'] ?? '—') ?></td>
                                        <td class="text-sm text-muted"><?= e($pmt['memo'] ?? '—') ?></td>
                                        <td class="text-right font-mono <?= (float)$pmt['amount'] > (float)$pmt['total_applied'] ? 'text-warning' : 'text-success' ?>">
                                            $<?= number_format((float)$pmt['amount'], 2) ?>
                                            <?php if ((float)$pmt['amount'] > (float)($pmt['total_applied'] ?? 0) + 0.01): ?>
                                                <?php if (!empty($pmt['sales_order_id'])): ?>
                                                    <span style="font-size:.75rem;font-weight:600;color:#6b7280;display:block">Pending Invoice</span>
                                                <?php else: ?>
                                                    <span style="font-size:.75rem;font-weight:600;color:#d97706;display:block">$<?= number_format((float)$pmt['amount'] - (float)$pmt['total_applied'], 2) ?> unapplied</span>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>

        </div>
    </div>

</div>

<script>
var _activeTab = 'notes';
if (window.location.hash === '#notes') _activeTab = 'notes';
// Saving a contact redirects back to #contacts, so the page reopens on that tab
// instead of dropping the person back on Notes with no sign anything happened.
if (window.location.hash === '#contacts') _activeTab = 'contacts';
if (window.location.hash === '#profile')  _activeTab = 'profile';
if (window.location.hash === '#issues')   _activeTab = 'issues';
// Saving a location returns to #locations, which lives in the Address info tab on
// the left - without this the page comes back on Contact and looks like nothing saved.
if (window.location.hash === '#locations') { try { switchInfoTab('address'); } catch (e) {} }
function switchTab(name) {
    var tabs = ['notes','contacts','profile','issues','all','invoices','salesorders','files','quotes','payments','tasks'];
    var active = '#0A3D91', inactive = '#6b7280';
    tabs.forEach(function(t) {
        var btn   = document.getElementById('tab-' + t);
        var panel = document.getElementById('panel-' + t);
        var on    = (t === name);
        if (btn)   { btn.style.color = on ? active : inactive; btn.style.borderBottom = on ? '2px solid ' + active : '2px solid transparent'; }
        if (panel) panel.style.display = on ? '' : 'none';
    });
    _activeTab = name;
}
function switchInfoTab(name) {
    var tabs = ['contact','address'];
    var active = '#0A3D91', inactive = '#6b7280';
    tabs.forEach(function(t) {
        var btn   = document.getElementById('itab-' + t);
        var panel = document.getElementById('ipanel-' + t);
        var on    = (t === name);
        btn.style.color        = on ? active : inactive;
        btn.style.borderBottom = on ? '2px solid ' + active : '2px solid transparent';
        panel.style.display    = on ? '' : 'none';
    });
}
switchTab(_activeTab);
</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
