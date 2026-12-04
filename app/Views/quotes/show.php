<?php ob_start();

$q = $quote;

$statusBadge = [
    'draft'    => 'badge--secondary',
    'sent'     => 'badge--info',
    'accepted' => 'badge--success',
    'declined' => 'badge--danger',
    'expired'  => 'badge--warning',
];
$statusLabel = [
    'draft'    => 'Draft',
    'sent'     => 'Sent',
    'accepted' => 'Accepted',
    'declined' => 'Declined',
    'expired'  => 'Expired',
];
$isExpired = $q['status'] === 'sent' && !empty($q['expiry_date']) && $q['expiry_date'] < date('Y-m-d');
$canConvert = in_array($q['status'], ['accepted', 'sent']) && empty($q['sales_order_id']);

/*
 * A quote raised against a lead has no customer, and a sales order needs one.
 * Offering Convert to SO anyway meant pressing it failed on a foreign key and
 * printed the raw SQL. The lead has to become a customer first — which is one
 * button on the lead, so say that instead of refusing.
 */
$quoteOnLead = (int)($q['customer_id'] ?? 0) === 0 && !empty($q['lead_id']);
$showEmail  = in_array($q['status'], ['draft', 'sent']);
?>

<div style="display:flex;align-items:flex-start;justify-content:space-between;margin-bottom:1.25rem;flex-wrap:wrap;gap:.75rem">
    <div>
        <a href="/quotes" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Quotes
        </a>
        <div style="display:flex;align-items:center;gap:.75rem;margin-top:.25rem;flex-wrap:wrap">
            <h1 class="page-title" style="margin:0"><?= e($q['quote_number']) ?></h1>
            <span class="badge <?= $statusBadge[$q['status']] ?? 'badge--secondary' ?>" style="font-size:.85rem;padding:.3rem .75rem">
                <?= $statusLabel[$q['status']] ?? e($q['status']) ?>
                <?php if ($isExpired): ?> <span style="font-size:.75em;opacity:.8">(Expired)</span><?php endif; ?>
            </span>
            <?php if (!empty($q['sales_order_id'])): ?>
                <a href="/sales-orders/<?= (int)$q['sales_order_id'] ?>" class="badge badge--success" style="font-size:.85rem;padding:.3rem .75rem;text-decoration:none">
                    SO #<?= e($q['so_number'] ?? $q['sales_order_id']) ?>
                </a>
            <?php endif; ?>
        </div>
    </div>

    <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
        <?php if (!in_array($q['status'], ['accepted', 'converted'])): ?>
        <a href="/quotes/<?= (int)$q['id'] ?>/edit" class="btn btn--secondary">
            <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
            Edit
        </a>
        <?php endif; ?>
        <?php if ($showEmail): ?>
        <button type="button" class="btn btn--secondary" onclick="document.getElementById('emailModal').style.display='flex'">
            <svg width="15" height="15" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
            Email
        </button>
        <?php endif; ?>

        <!-- Status buttons -->
        <?php if ($q['status'] === 'draft'): ?>
            <form method="post" action="/quotes/<?= (int)$q['id'] ?>/status" style="display:inline">
            <?= csrf_field() ?>
                <input type="hidden" name="status" value="sent">
                <button type="submit" class="btn btn--secondary">Mark Sent</button>
            </form>
        <?php endif; ?>
        <?php if (in_array($q['status'], ['draft','sent'])): ?>
            <form method="post" action="/quotes/<?= (int)$q['id'] ?>/status" style="display:inline">
            <?= csrf_field() ?>
                <input type="hidden" name="status" value="accepted">
                <button type="submit" class="btn btn--secondary">Mark Accepted</button>
            </form>
            <form method="post" action="/quotes/<?= (int)$q['id'] ?>/status" style="display:inline">
            <?= csrf_field() ?>
                <input type="hidden" name="status" value="declined">
                <button type="submit" class="btn btn--secondary">Mark Declined</button>
            </form>
        <?php endif; ?>
        <?php if ($canConvert && $quoteOnLead): ?>
            <?php /*
                 This is a SIGNPOST, not the action. It used to be styled and worded like
                 the Convert to SO button it replaces — same primary blue, same imperative
                 — so pressing it looked like converting the lead, when all it does is
                 take you to the lead page where the real button lives. Chip, 3 Dec 2026,
                 did exactly that and came back to find the quote still asking. Said as a
                 link to somewhere, with the next step named. */ ?>
            <a href="/leads/<?= (int)$q['lead_id'] ?>#top" class="btn btn--secondary"
               title="A sales order needs a customer, and this quote is still on a lead">
                Open the lead &rarr;
            </a>
            <div style="flex-basis:100%;font-size:.8rem;color:#b45309;margin-top:.35rem;text-align:right">
                This quote is on a lead, and a sales order needs a customer.
                Press <strong>Convert to Customer</strong> on the lead, then come back here.
            </div>
        <?php elseif ($canConvert): ?>
            <form method="post" action="/quotes/<?= (int)$q['id'] ?>/convert" style="display:inline" onsubmit="return confirm('Convert this quote to a Sales Order?')">
            <?= csrf_field() ?>
                <button type="submit" class="btn btn--primary">Convert to SO</button>
            </form>
        <?php endif; ?>
        <?php if (!empty($q['sales_order_id'])): ?>
            <a href="/sales-orders/<?= (int)$q['sales_order_id'] ?>" class="btn btn--primary">View Sales Order</a>
        <?php endif; ?>
    </div>
</div>

<?php if ($flash = \App\Core\Session::getFlash('success')): ?>
    <div class="alert alert--success" style="margin-bottom:1rem"><?= e($flash) ?></div>
<?php endif; ?>
<?php if ($flash = \App\Core\Session::getFlash('error')): ?>
    <div class="alert alert--danger" style="margin-bottom:1rem"><?= e($flash) ?></div>
<?php endif; ?>

<!-- Main document card -->
<div style="background:#fff;border:1px solid #d1d5db;border-radius:8px;box-shadow:0 1px 4px rgba(0,0,0,.08);overflow:hidden;font-family:inherit;margin-bottom:1.5rem">

    <!-- Document header -->
    <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #d1d5db;table-layout:fixed">
        <colgroup><col style="width:220px"><col style="width:180px"><col><col></colgroup>
        <tr>
            <td style="padding:1.25rem 1.5rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="font-size:1.75rem;font-weight:700;color:#111;letter-spacing:-.02em;margin-bottom:1.25rem">Quote</div>
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.35rem">Quote No.</div>
                <div style="font-weight:700;font-size:1.05rem;color:#222b59"><?= e($q['quote_number']) ?></div>
            </td>
            <td style="padding:1.25rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="margin-bottom:.85rem">
                    <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.2rem">Quote Date</div>
                    <div><?= date('M j, Y', strtotime($q['quote_date'])) ?></div>
                </div>
                <div>
                    <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.2rem">Expiry Date</div>
                    <div style="color:<?= $isExpired ? '#dc2626' : 'inherit' ?>;font-weight:<?= $isExpired ? '700' : 'normal' ?>">
                        <?= !empty($q['expiry_date']) ? date('M j, Y', strtotime($q['expiry_date'])) : '—' ?>
                        <?php if ($isExpired): ?><span style="font-size:.8rem"> (Past Due)</span><?php endif; ?>
                    </div>
                </div>
            </td>
            <td style="padding:1.25rem;vertical-align:top;border-right:1px solid #d1d5db">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">Bill To</div>
                <div style="font-size:.925rem;line-height:1.8">
                    <a href="/customers/<?= (int)$q['customer_id'] ?>" class="link" style="font-weight:700"><?= e($q['company_name']) ?></a>
                    <?php if (!empty($q['bill_address_1'])): ?>
                        <br><?= e($q['bill_address_1']) ?>
                        <?php if (!empty($q['bill_address_2'])): ?><br><?= e($q['bill_address_2']) ?><?php endif; ?>
                        <?php if (!empty($q['bill_city'])): ?>
                            <br><?= e($q['bill_city']) ?><?= !empty($q['bill_state']) ? ', ' . e($q['bill_state']) : '' ?> <?= e($q['bill_zip'] ?? '') ?>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>
            </td>
            <td style="padding:1.25rem;vertical-align:top">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">Ship To</div>
                <?php if (!empty($q['ship_address_1'])): ?>
                <div style="font-size:.925rem;line-height:1.8">
                    <?php if (!empty($q['ship_name'])): ?><strong><?= e($q['ship_name']) ?></strong><br><?php endif; ?>
                    <?= e($q['ship_address_1']) ?>
                    <?php if (!empty($q['ship_address_2'])): ?><br><?= e($q['ship_address_2']) ?><?php endif; ?>
                    <?php if (!empty($q['ship_city'])): ?>
                        <br><?= e($q['ship_city']) ?><?= !empty($q['ship_state']) ? ', ' . e($q['ship_state']) : '' ?> <?= e($q['ship_zip'] ?? '') ?>
                    <?php endif; ?>
                </div>
                <?php else: ?>
                    <div style="font-size:.9rem;color:#6b7280;font-style:italic">Same as billing</div>
                <?php endif; ?>
            </td>
        </tr>
    </table>

    <!-- Meta row -->
    <table style="width:100%;border-collapse:collapse;border-bottom:1px solid #d1d5db;background:#f8f9fb;table-layout:fixed">
        <tr>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.3rem">P.O. No.</div>
                <div style="font-size:.925rem"><?= !empty($q['po_number']) ? e($q['po_number']) : '—' ?></div>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.3rem">Terms</div>
                <div style="font-size:.925rem"><?= !empty($q['payment_term_name']) ? e($q['payment_term_name']) : '—' ?></div>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.3rem">Rep</div>
                <div style="font-size:.925rem">
                    <?= !empty($q['rep_first']) ? e($q['rep_first'] . ' ' . $q['rep_last']) : '—' ?>
                </div>
            </td>
            <td style="padding:.85rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:top;width:20%">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.3rem">Prepared By</div>
                <div style="font-size:.925rem">
                    <?= !empty($q['created_first']) ? e($q['created_first'] . ' ' . $q['created_last']) : '—' ?>
                </div>
            </td>
            <td style="padding:.85rem 1.25rem;vertical-align:top;width:20%">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.3rem">Ship Via</div>
                <div style="font-size:.925rem"><?= !empty($q['ship_via_name']) ? e($q['ship_via_name']) : '—' ?></div>
            </td>
        </tr>
    </table>

    <!-- Opportunity / Lead row -->
    <table style="width:100%;border-collapse:collapse;border-bottom:2px solid #d1d5db;background:#f8f9fb;table-layout:fixed">
        <tr>
            <!-- Opportunity cell -->
            <td style="padding:.75rem 1.25rem;border-right:1px solid #d1d5db;vertical-align:middle;width:40%">
                <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.35rem">Opportunity</div>
                <?php if (!empty($q['opportunity_name'])): ?>
                    <div style="font-size:.925rem;font-weight:600"><?= e($q['opportunity_name']) ?></div>
                    <?php if (!empty($q['opportunity_stage'])): ?>
                        <div style="margin-top:.2rem"><span class="badge badge--info" style="font-size:.75rem"><?= ucfirst(str_replace('_',' ',$q['opportunity_stage'])) ?></span></div>
                    <?php endif; ?>
                    <div style="margin-top:.4rem">
                        <a href="#" onclick="document.getElementById('opp-link-form').style.display='block';this.style.display='none';return false" style="font-size:.8rem;color:#6b7280;text-decoration:underline">Change</a>
                    </div>
                <?php else: ?>
                    <div style="color:#9ca3af;font-size:.875rem;font-style:italic;margin-bottom:.4rem">No opportunity linked</div>
                <?php endif; ?>
                <!-- Inline link form -->
                <div id="opp-link-form" style="display:<?= empty($q['opportunity_name']) ? 'block' : 'none' ?>;margin-top:.35rem">
                    <form method="POST" action="/quotes/<?= (int)$q['id'] ?>/link-opportunity" style="display:flex;gap:.5rem;align-items:center">
                    <?= csrf_field() ?>
                        <select name="opportunity_id" id="oppLinkSelect" style="flex:1;padding:.35rem .5rem;border:1px solid #d1d5db;border-radius:6px;font-size:.875rem">
                            <option value="">— None —</option>
                        </select>
                        <button type="submit" class="btn btn--xs btn--primary">Save</button>
                        <?php if (!empty($q['opportunity_name'])): ?>
                        <a href="#" onclick="document.getElementById('opp-link-form').style.display='none';this.closest('td').querySelector('a[onclick]').style.display='';return false" style="font-size:.8rem;color:#6b7280">Cancel</a>
                        <?php endif; ?>
                    </form>
                </div>
            </td>
            <!-- Lead cell -->
            <td style="padding:.75rem 1.25rem;vertical-align:middle;width:35%">
                <?php if (!empty($q['lead_id'])): ?>
                    <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.35rem">Lead</div>
                    <div style="font-size:.925rem">
                        <a href="/leads/<?= (int)$q['lead_id'] ?>" class="link"><?= e($q['company_name']) ?></a>
                        <span style="font-size:.8rem;color:#d97706;background:#fffbeb;border:1px solid #fde68a;border-radius:4px;padding:.1rem .4rem;margin-left:.4rem">Lead</span>
                    </div>
                <?php elseif (!empty($q['customer_id'])): ?>
                    <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.35rem">Customer</div>
                    <div style="font-size:.925rem">
                        <a href="/customers/<?= (int)$q['customer_id'] ?>" class="link"><?= e($q['company_name']) ?></a>
                    </div>
                <?php endif; ?>
            </td>
            <td></td>
        </tr>
    </table>
    <script>
    (function(){
        var sel = document.getElementById('oppLinkSelect');
        if (!sel) return;
        <?php if (!empty($q['lead_id'])): ?>
        fetch('/opportunities?lead_id=<?= (int)$q['lead_id'] ?>&json=1')
            .then(function(r){return r.json();}).then(function(opps){
                (opps||[]).forEach(function(o){
                    var opt = document.createElement('option');
                    opt.value = o.id;
                    opt.textContent = o.name;
                    <?php if (!empty($q['opportunity_id'])): ?>
                    if (o.id == <?= (int)$q['opportunity_id'] ?>) opt.selected = true;
                    <?php endif; ?>
                    sel.appendChild(opt);
                });
            });
        <?php elseif (!empty($q['customer_id'])): ?>
        fetch('/customers/<?= (int)$q['customer_id'] ?>/opportunities')
            .then(function(r){return r.json();}).then(function(opps){
                (opps||[]).forEach(function(o){
                    var opt = document.createElement('option');
                    opt.value = o.id;
                    opt.textContent = o.name;
                    <?php if (!empty($q['opportunity_id'])): ?>
                    if (o.id == <?= (int)$q['opportunity_id'] ?>) opt.selected = true;
                    <?php endif; ?>
                    sel.appendChild(opt);
                });
            });
        <?php endif; ?>
    })();
    </script>

    <!-- Line items -->
    <div style="overflow-x:auto;border-bottom:2px solid #d1d5db">
        <table style="width:100%;border-collapse:collapse;font-size:.925rem">
            <colgroup>
                <col style="width:130px"><col><col style="width:90px"><col style="width:60px">
                <col style="width:120px"><col style="width:70px"><col style="width:48px"><col style="width:120px">
            </colgroup>
            <thead>
                <tr style="background:#f8f9fb;border-bottom:1px solid #d1d5db">
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:left">Item</th>
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:left">Description</th>
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:right">Quantity</th>
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:left">U/M</th>
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:right">Price Each</th>
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:right">Disc %</th>
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:center">Tax</th>
                    <th style="padding:.6rem .75rem;font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;text-align:right">Amount</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($line_items as $li): ?>
                <tr style="border-bottom:1px solid #f3f4f6">
                    <td style="padding:.65rem .75rem;font-family:monospace;font-size:.875rem;color:#0A3D91;font-weight:600"><?= e($li['quickbooks_item'] ?? $li['sku'] ?? '') ?></td>
                    <td style="padding:.65rem .75rem;color:#374151"><?= e($li['product_name'] ?? $li['description'] ?? '') ?></td>
                    <td style="padding:.65rem .75rem;text-align:right;font-family:monospace"><?= number_format((float)$li['qty'], 2) ?></td>
                    <td style="padding:.65rem .75rem;color:#6b7280;font-size:.875rem"><?= e($li['uom_name'] ?? $li['uom'] ?? '') ?></td>
                    <td style="padding:.65rem .75rem;text-align:right;font-family:monospace"><?= money((float)$li['unit_price']) ?></td>
                    <td style="padding:.65rem .75rem;text-align:right;color:#6b7280;font-size:.875rem">
                        <?= (float)($li['discount_pct'] ?? 0) > 0 ? number_format((float)$li['discount_pct'], 1) . '%' : '—' ?>
                    </td>
                    <td style="padding:.65rem .75rem;text-align:center">
                        <?php if ($li['is_taxable']): ?>
                            <svg width="14" height="14" viewBox="0 0 20 20" fill="#16a34a"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                        <?php else: ?>
                            <span style="color:#9ca3af">—</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:.65rem .75rem;text-align:right;font-family:monospace;font-weight:600"><?= money((float)$li['line_total']) ?></td>
                </tr>
                <?php endforeach; ?>
                <?php if (empty($line_items)): ?>
                <tr><td colspan="8" style="padding:1.5rem;text-align:center;color:#9ca3af">No line items</td></tr>
                <?php endif; ?>
            </tbody>
            <tfoot>
                <tr style="border-top:1px solid #e5e7eb">
                    <td colspan="7" style="padding:.6rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">Subtotal</td>
                    <td style="padding:.6rem .75rem;text-align:right;font-family:monospace;font-weight:600"><?= money((float)$q['subtotal']) ?></td>
                </tr>
                <?php if ((float)($q['discount_amount'] ?? 0) > 0): ?>
                <tr>
                    <td colspan="7" style="padding:.4rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">Discount</td>
                    <td style="padding:.4rem .75rem;text-align:right;font-family:monospace;color:#ef4444">−<?= money((float)$q['discount_amount']) ?></td>
                </tr>
                <?php endif; ?>
                <?php if ((float)($q['tax_amount'] ?? 0) > 0): ?>
                <tr>
                    <td colspan="7" style="padding:.6rem .75rem;text-align:right;color:#6b7280;font-size:.9rem">
                        Tax<?= !empty($q['tax_rate_name']) ? ' (' . e($q['tax_rate_name']) . ')' : '' ?>
                    </td>
                    <td style="padding:.6rem .75rem;text-align:right;font-family:monospace;font-weight:600"><?= money((float)$q['tax_amount']) ?></td>
                </tr>
                <?php endif; ?>
                <tr style="border-top:2px solid #d1d5db">
                    <td colspan="7" style="padding:.85rem .75rem;text-align:right;font-weight:700;font-size:1.05rem">Total</td>
                    <td style="padding:.85rem .75rem;text-align:right;font-family:monospace;font-weight:700;font-size:1.15rem;color:#222b59"><?= money((float)$q['total_amount']) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>

    <!-- Memo / Notes -->
    <?php if (!empty($q['memo']) || !empty($q['internal_notes'])): ?>
    <div style="display:grid;grid-template-columns:1fr 1fr;gap:1.5rem;padding:1.25rem 1.5rem">
        <?php if (!empty($q['memo'])): ?>
        <div>
            <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">Memo</div>
            <div style="font-size:.9rem;color:#374151;white-space:pre-line"><?= e($q['memo']) ?></div>
        </div>
        <?php endif; ?>
        <?php if (!empty($q['internal_notes'])): ?>
        <div>
            <div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">Internal Notes</div>
            <div style="font-size:.9rem;color:#374151;background:#fffbeb;border:1px solid #fde68a;border-radius:6px;padding:.75rem;white-space:pre-line"><?= e($q['internal_notes']) ?></div>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>

</div>

<?php
/* Revision history.
   Only shown once there is one: a panel reading "no previous versions" on every quote
   that has never been edited is noise on the majority of quotes. */
$revs = $revisions ?? [];
if (!empty($revs)):
?>
<div class="card" style="padding:0;overflow:hidden;margin-top:1rem">
    <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;gap:.6rem">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Earlier versions</h3>
        <span class="badge badge--neutral"><?= count($revs) ?></span>
        <span style="font-size:.8rem;color:#6b7280;margin-left:auto">
            This quote is on revision <?= (int)($q['revision_number'] ?? 1) ?>
        </span>
    </div>

    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Version</th>
                    <th>Replaced</th>
                    <th>By</th>
                    <th class="text-right">Lines</th>
                    <th class="text-right">Total</th>
                    <th>Customer saw it?</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($revs as $rev):
                    $revWho = trim(($rev['first_name'] ?? '') . ' ' . ($rev['last_name'] ?? ''));
                    $revDiff = (float)($rev['total_amount'] ?? 0) - (float)($q['total_amount'] ?? 0);
                ?>
                <tr onclick="window.location='/quotes/<?= (int)$q['id'] ?>/revisions/<?= (int)$rev['revision_number'] ?>'" style="cursor:pointer">
                    <td class="text-sm">Revision <?= (int)$rev['revision_number'] ?></td>
                    <td class="text-sm text-muted"><?= e(date('M j, Y g:i a', strtotime((string)$rev['created_at']))) ?></td>
                    <td class="text-sm text-muted"><?= $revWho !== '' ? e($revWho) : '—' ?></td>
                    <td class="text-sm text-right text-muted"><?= (int)$rev['line_count'] ?></td>
                    <td class="text-sm text-right">
                        <?= money((float)($rev['total_amount'] ?? 0)) ?>
                        <?php if (abs($revDiff) >= 0.01): ?>
                            <?php /* Against the CURRENT total, which is the comparison
                                     somebody actually wants: "we came down $420". */ ?>
                            <div style="font-size:.75rem;color:<?= $revDiff > 0 ? '#16a34a' : '#b91c1c' ?>">
                                <?= $revDiff > 0 ? '−' : '+' ?><?= money(abs($revDiff)) ?> since
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-sm">
                        <?php if (!empty($rev['emailed_at'])): ?>
                            <span class="badge badge--info">Sent <?= e(date('M j', strtotime((string)$rev['emailed_at']))) ?></span>
                        <?php else: ?>
                            <span style="color:#9ca3af">Never sent</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-right">
                        <a href="/quotes/<?= (int)$q['id'] ?>/revisions/<?= (int)$rev['revision_number'] ?>"
                           class="btn btn--secondary btn--xs" onclick="event.stopPropagation()">View</a>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php
/*
 * The quote's binder.
 *
 * Chip, 3 Dec 2026: "Can we let quotes hold files too? Like customer proofs."
 *
 * The same artwork and document sections as the sales order, from the same partials,
 * posting to the quote instead. When this quote is converted, everything here moves
 * onto the new order — so a proof approved at quoting time is on the job the shop
 * actually works from, and nobody uploads it twice.
 */
$binderBase = '/quotes/' . (int)$q['id'];
$binderPo   = $q['po_number'] ?? '';
?>

<?php if (!empty($convertedTo)): ?>
    <?php /* After conversion the binder lives on the order. Saying so beats showing an
             empty section that used to have the proof in it. */ ?>
    <div class="card" style="margin-top:1.5rem;padding:1rem 1.25rem;background:#f8fafc">
        <strong>Files moved to the order.</strong>
        Anything filed on this quote now sits on
        <a href="/sales-orders/<?= (int)$convertedTo['id'] ?>#artwork" class="link">SO #<?= e($convertedTo['so_number']) ?></a>,
        which is where the job is made from.
    </div>
<?php else: ?>
    <?php
    /*
     * Sending the proof out for approval, and what came back.
     *
     * Sits above the binder because it is the thing somebody came here to do once there
     * is artwork on the quote. See docs/PROOF_APPROVAL.md.
     */
    $pqLink = $proofLink ?? null;
    $pqLive = $pqLink && $pqLink['revoked_at'] === null;
    $pqUrl  = $pqLive ? (new \App\Services\ProofApprovalService())->urlFor((string)$pqLink['token']) : '';
    ?>

    <div style="margin-top:1.5rem">
        <div style="display:block;border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:1rem">
            <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
                Proof approval
            </span>
        </div>

        <div class="card" style="padding:1.1rem 1.25rem">
            <?php if (!$pqLive): ?>
                <p style="margin:0 0 .8rem;font-size:.9rem;color:#374151">
                    Send the customer a link to approve the proof. They do not need a login —
                    they open it, look at the drawing, and either approve it or say what is wrong.
                    <?php if ($pqLink): ?>
                        <br><span style="color:#b45309">The previous link was withdrawn; sending again makes a new one.</span>
                    <?php endif; ?>
                </p>
                <form method="POST" action="/quotes/<?= (int)$q['id'] ?>/proof-link">
                    <?= csrf_field() ?>
                    <table style="width:100%;border-collapse:collapse">
                        <tr>
                            <td style="padding-right:.6rem">
                                <input type="email" name="proof_to" required
                                       value="<?= e($proofTo ?? '') ?>"
                                       placeholder="Where should it go?"
                                       style="<?= $jbInp ?? 'width:100%;padding:.5rem' ?>">
                            </td>
                            <td style="width:12rem">
                                <button type="submit" class="btn btn--primary" style="width:100%">Send for approval</button>
                            </td>
                        </tr>
                    </table>
                </form>
            <?php else: ?>
                <table style="width:100%;border-collapse:collapse">
                    <tr>
                        <td style="vertical-align:top">
                            <div style="font-size:.85rem;color:#6b7280">Sent to</div>
                            <div style="font-weight:600"><?= e($pqLink['sent_to']) ?></div>
                            <div style="font-size:.82rem;color:#6b7280;margin-top:.3rem">
                                <?= date('j M Y, g:ia', strtotime((string)$pqLink['sent_at'])) ?>
                                <?= $pqLink['sent_by_name'] ? ' by ' . e($pqLink['sent_by_name']) : '' ?>
                            </div>
                            <?php /* Opened-but-silent and never-opened are different
                                     conversations: the second one is usually a spam folder. */ ?>
                            <?php if (!empty($proofFailure)): ?>
                                <?php /* The provider's own words. This outranks the
                                         opened/not-opened line below it: a proof that
                                         never arrived is not a customer taking their
                                         time, and the two look identical without this. */ ?>
                                <div style="margin-top:.5rem;padding:.55rem .7rem;border-left:3px solid #b91c1c;
                                            background:#fef2f2;font-size:.84rem;color:#991b1b">
                                    <strong>Did not arrive.</strong>
                                    <?= e(\App\Services\EmailEventIntake::words($proofFailure)) ?>.
                                    <?php if (!empty($proofFailure['reason'])): ?>
                                        <div style="color:#6b7280;font-size:.78rem;margin-top:.25rem">
                                            <?= e($proofFailure['reason']) ?>
                                        </div>
                                    <?php endif; ?>
                                    <div style="font-size:.78rem;margin-top:.25rem">
                                        Fix the address and send it again.
                                    </div>
                                </div>
                            <?php endif; ?>
                            <div style="font-size:.82rem;margin-top:.45rem;color:<?= $pqLink['opened_at'] ? '#166534' : '#b45309' ?>">
                                <?php if ($pqLink['opened_at']): ?>
                                    Opened <?= date('j M, g:ia', strtotime((string)$pqLink['opened_at'])) ?><?php
                                    if ((int)$pqLink['opened_count'] > 1): ?> · <?= (int)$pqLink['opened_count'] ?> times<?php endif; ?>
                                <?php else: ?>
                                    Not opened yet — if it stays that way, check their spam folder
                                <?php endif; ?>
                            </div>
                        </td>
                        <td style="width:46%;vertical-align:top">
                            <div style="font-size:.85rem;color:#6b7280">The link</div>
                            <input type="text" readonly value="<?= e($pqUrl) ?>"
                                   onclick="this.select()"
                                   style="width:100%;padding:.45rem;font-size:.78rem;font-family:monospace;border:1px solid #d1d5db;border-radius:5px;background:#f9fafb">
                            <div style="font-size:.78rem;color:#9ca3af;margin-top:.3rem">
                                Click to select — send it by hand if the email did not arrive.
                            </div>
                            <form method="POST" action="/quotes/<?= (int)$q['id'] ?>/proof-link/revoke" style="margin-top:.5rem">
                                <?= csrf_field() ?>
                                <button type="submit" class="btn btn--secondary btn--sm"
                                        onclick="return confirm('Withdraw this link? Anybody who opens it is told to contact us.')">
                                    Withdraw the link
                                </button>
                            </form>
                        </td>
                    </tr>
                </table>
            <?php endif; ?>

            <?php
            /*
             * Why the customer is NOT being offered "approve and place the order".
             *
             * Shown to STAFF, not to the customer. Without it the absence of the button
             * is indistinguishable from the feature being broken - when the truth is
             * usually that the quote has no payment terms on it and would take ten
             * seconds to fix.
             */
            $pqOrdering = $proofOrdering ?? null;
            ?>
            <?php if ($pqLink !== null && $pqOrdering !== null && !$pqOrdering['ready']): ?>
                <div style="margin-top:.9rem;border:1px solid #fcd34d;background:#fffbeb;
                            border-radius:6px;padding:.7rem .9rem;font-size:.85rem;color:#92400e">
                    <strong>They can approve, but not place the order.</strong>
                    <?= e(implode(' ', $pqOrdering['reasons'])) ?>
                </div>
            <?php elseif ($pqLink !== null && $pqOrdering !== null): ?>
                <div style="margin-top:.9rem;font-size:.82rem;color:#6b7280">
                    This quote is complete, so the proof page offers
                    <strong>Approve and place the order</strong> as a second button.
                    Pressing it raises a confirmed sales order with no further keying.
                </div>
            <?php endif; ?>

            <?php if (!empty($proofResponses)): ?>
                <div style="margin-top:1rem;border-top:1px solid #e5e7eb;padding-top:.9rem">
                    <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">
                        What came back
                    </div>
                    <?php foreach ($proofResponses as $pqR): ?>
                        <?php
                        $pqOrdered = $pqR['action'] === 'approved_ordered';
                        $pqOk      = $pqOrdered || $pqR['action'] === 'approved';
                        ?>
                        <div style="border-left:3px solid <?= $pqOk ? '#bbf7d0' : '#fcd34d' ?>;background:#fff;
                                    border:1px solid #e5e7eb;border-left-width:3px;border-radius:0 6px 6px 0;
                                    padding:.7rem .9rem;margin-bottom:.5rem">
                            <div style="font-size:.9rem">
                                <strong><?= e($pqR['respondent_name']) ?></strong>
                                <?= $pqOrdered ? 'approved and ordered' : ($pqOk ? 'approved' : 'asked for a change to') ?>
                                <strong><?= e($pqR['artwork_title']) ?></strong>
                                (v<?= (int)$pqR['revision_no'] ?>)
                            </div>
                            <?php if (!empty($pqR['body'])): ?>
                                <div style="font-size:.88rem;margin-top:.35rem;white-space:pre-wrap"><?= e($pqR['body']) ?></div>
                            <?php endif; ?>
                            <?php /* Said as it happened. The link proves the address it went to,
                                     not who typed the name — and the record should not imply more. */ ?>
                            <div style="font-size:.76rem;color:#9ca3af;margin-top:.4rem">
                                <?= date('j M Y, g:ia', strtotime((string)$pqR['created_at'])) ?>
                                · through the link sent to <?= e($pqR['sent_to']) ?>
                                <?= $pqR['respondent_ip'] ? ' · from ' . e($pqR['respondent_ip']) : '' ?>
                            </div>
                            <?php /* The live link always shows the CURRENT drawing, so it
                                     can never be the record of what was agreed. The sheet
                                     names one revision and freezes it. */ ?>
                            <div style="margin-top:.45rem">
                                <a href="/proofs/<?= (int)$pqR['id'] ?>/sheet" target="_blank" rel="noopener"
                                   style="font-size:.78rem;color:#0A3D91;text-decoration:none">
                                    Print this <?= $pqOk ? 'approval' : 'request' ?> for the binder &rarr;
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php include BASE_PATH . '/app/Views/partials/binder_documents.php'; ?>
    <?php include BASE_PATH . '/app/Views/partials/binder_artwork.php'; ?>
<?php endif; ?>

<!-- Email Modal -->
<div id="emailModal" style="display:none;position:fixed;inset:0;z-index:10000;background:rgba(0,0,0,.5);align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:10px;box-shadow:0 20px 60px rgba(0,0,0,.3);width:100%;max-width:540px;overflow:hidden">
        <div style="padding:1.25rem 1.5rem;background:#222b59;display:flex;align-items:center;justify-content:space-between">
            <h3 style="margin:0;color:#fff;font-size:1rem">Email Quote <?= e($q['quote_number']) ?></h3>
            <button type="button" onclick="document.getElementById('emailModal').style.display='none'" style="background:none;border:none;color:#fff;font-size:1.5rem;cursor:pointer;line-height:1;padding:0">&times;</button>
        </div>
        <form method="post" action="/quotes/<?= (int)$q['id'] ?>/email">
        <?= csrf_field() ?>
            <div style="padding:1.5rem;display:flex;flex-direction:column;gap:1rem">
                <div>
                    <label style="display:block;font-size:.8rem;font-weight:700;color:#374151;margin-bottom:.4rem">To (Customer Email)</label>
                    <input type="email" name="email_to" required value="<?= e($q['customer_email'] ?? '') ?>"
                        style="width:100%;padding:.65rem .85rem;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
                </div>
                <div>
                    <label style="display:block;font-size:.8rem;font-weight:700;color:#374151;margin-bottom:.4rem">From (Reply-To)</label>
                    <input type="email" name="email_from" required value="<?= e(\App\Core\Auth::user()['email'] ?? '') ?>"
                        style="width:100%;padding:.65rem .85rem;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;box-sizing:border-box">
                </div>
                <div>
                    <label style="display:block;font-size:.8rem;font-weight:700;color:#374151;margin-bottom:.4rem">Note to Customer (optional)</label>
                    <textarea name="email_note" rows="4"
                        placeholder="Add a personal message or instructions…"
                        style="width:100%;padding:.65rem .85rem;border:1px solid #d1d5db;border-radius:6px;font-size:.95rem;font-family:inherit;resize:vertical;box-sizing:border-box"></textarea>
                </div>
            </div>
            <div style="padding:1rem 1.5rem;border-top:1px solid #e5e7eb;display:flex;justify-content:flex-end;gap:.75rem;background:#f8f9fb">
                <button type="button" onclick="document.getElementById('emailModal').style.display='none'" class="btn btn--secondary">Cancel</button>
                <button type="submit" class="btn btn--primary">Send Email</button>
            </div>
        </form>
    </div>
</div>

<!-- Status change modal backdrop close -->
<script>
document.getElementById('emailModal').addEventListener('click', function(e) {
    if (e.target === this) this.style.display = 'none';
});
</script>

<?php include BASE_PATH . '/app/Views/partials/binder_dropzone.php'; ?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
