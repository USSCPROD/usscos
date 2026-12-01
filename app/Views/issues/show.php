<?php ob_start();

use App\Repositories\CustomerIssueRepository as Issues;

/* issue_badge() is defined in issues/index.php, which is never rendered in the same
   request as this one — but the guard is what makes that safe to be wrong about. */
if (!function_exists('issue_badge')) {
    function issue_badge(string $status): string
    {
        $map = [
            'open'             => 'badge--danger',
            'investigating'    => 'badge--warning',
            'waiting_customer' => 'badge--info',
            'resolved'         => 'badge--success',
            'closed'           => 'badge--neutral',
        ];

        return $map[$status] ?? 'badge--neutral';
    }
}

$i        = $issue;
$done     = in_array($i['status'], Issues::DONE, true);
$promised = $i['promised_by_date'] ?? null;
$late     = $promised !== null && $promised < date('Y-m-d') && !$done;
$owner    = trim(($i['owner_first'] ?? '') . ' ' . ($i['owner_last'] ?? ''));
?>

<div class="page-header">
    <div>
        <h1 class="page-title">
            Issue #<?= (int)$i['id'] ?>
            <span class="badge <?= issue_badge((string)$i['status']) ?>" style="margin-left:.5rem;vertical-align:middle">
                <?= e(Issues::label('status', $i['status'])) ?>
            </span>
        </h1>
        <p class="text-muted" style="margin:.25rem 0 0;font-size:.9rem">
            <a href="/customers/<?= (int)$i['customer_id'] ?>"><?= e($i['company_name']) ?></a>
            <?php if (($i['source'] ?? 'staff') === 'customer'): ?>
                <?php /* Worth saying out loud: the customer is already waiting for an
                         answer on this one, which is not true of an issue we raised. */ ?>
                <span class="badge badge--warning" style="margin:0 .25rem">Raised by the customer</span>
            <?php endif; ?>
            · <?= e(Issues::label('type', $i['issue_type'])) ?>
            · raised <?= e(date('M j, Y', strtotime((string)$i['reported_at']))) ?>
            <?php if (trim(($i['reporter_first'] ?? '') . ($i['reporter_last'] ?? '')) !== ''): ?>
                by <?= e(trim($i['reporter_first'] . ' ' . $i['reporter_last'])) ?>
            <?php endif; ?>
        </p>
    </div>
    <a href="/issues" class="btn btn--secondary btn--sm">Back to issues</a>
</div>

<table style="width:100%;border-collapse:collapse">
<tr>
<td style="vertical-align:top;width:62%;padding-right:1rem">

    <div class="card" style="padding:1.25rem;margin-bottom:1rem">
        <h2 style="margin:0 0 .5rem;font-size:1.05rem;color:#111"><?= e($i['summary']) ?></h2>

        <?php if (trim((string)($i['detail'] ?? '')) !== ''): ?>
            <div style="font-size:.92rem;color:#374151;line-height:1.6;white-space:pre-wrap"><?= e($i['detail']) ?></div>
        <?php endif; ?>

        <?php if (trim((string)($i['promised_action'] ?? '')) !== '' || $promised): ?>
            <?php /* The promise sits on its own, boxed: it is the thing that gets
                     checked, and it should be answerable without reading the detail. */ ?>
            <div style="margin-top:1rem;padding:.85rem 1rem;border-left:3px solid <?= $late ? '#b91c1c' : '#0A3D91' ?>;background:#f8f9fb">
                <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;font-weight:700">
                    What we promised<?= $promised ? ', by ' . e(date('M j, Y', strtotime((string)$promised))) : '' ?>
                    <?= $late ? ' — <span style="color:#b91c1c">past due</span>' : '' ?>
                </div>
                <div style="font-size:.92rem;color:#111;margin-top:.3rem;white-space:pre-wrap"><?= e((string)($i['promised_action'] ?? '—')) ?></div>
            </div>
        <?php endif; ?>

        <?php
        /* Photographs the customer sent.
           Shown as thumbnails on the issue itself, because a freight claim is argued
           with pictures and nobody is going to go looking for an attachments tab.
           Each links to the full file, served through a staff-only route. */
        $issuePhotos = $photos ?? [];
        if ($issuePhotos):
        ?>
            <div style="margin-top:1rem">
                <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;font-weight:700;margin-bottom:.4rem">
                    <?= count($issuePhotos) ?> photo<?= count($issuePhotos) === 1 ? '' : 's' ?> from the customer
                </div>
                <div style="display:flex;flex-wrap:wrap;gap:.5rem">
                    <?php foreach ($issuePhotos as $ph):
                        $src = '/issues/' . (int)$i['id'] . '/photo?f=' . rawurlencode((string)$ph['stored_name']);
                    ?>
                        <a href="<?= e($src) ?>" target="_blank" rel="noopener"
                           title="<?= e((string)($ph['original_name'] ?? '')) ?>">
                            <img src="<?= e($src) ?>" alt="<?= e((string)($ph['original_name'] ?? 'Photo')) ?>"
                                 style="width:150px;height:150px;object-fit:cover;border:1px solid #e5e7eb;border-radius:6px;background:#f8f9fb">
                        </a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <?php if (trim((string)($i['resolution'] ?? '')) !== ''): ?>
            <div style="margin-top:1rem;padding:.85rem 1rem;border-left:3px solid #16a34a;background:#f6fdf8">
                <div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;font-weight:700">
                    How it ended<?= !empty($i['resolved_at']) ? ' · ' . e(date('M j, Y', strtotime((string)$i['resolved_at']))) : '' ?>
                </div>
                <div style="font-size:.92rem;color:#111;margin-top:.3rem;white-space:pre-wrap"><?= e($i['resolution']) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <div class="card" style="padding:0;overflow:hidden">
        <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb">
            <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Updates</h3>
        </div>

        <form method="POST" action="/issues/<?= (int)$i['id'] ?>/update" style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb;background:#fafafa">
            <?= csrf_field() ?>
            <textarea class="form-input" name="body" rows="3" placeholder="What happened, what you did, what they said…" style="resize:vertical"></textarea>

            <div style="display:flex;gap:.6rem;align-items:flex-end;margin-top:.6rem;flex-wrap:wrap">
                <div>
                    <label class="form-label" style="font-size:.78rem">Move to</label>
                    <select class="form-input" name="status" style="max-width:14rem">
                        <option value="">Leave as <?= e(Issues::label('status', $i['status'])) ?></option>
                        <?php foreach (Issues::STATUSES as $statusKey => $statusLabel): ?>
                            <?php if ($statusKey === $i['status']) continue; ?>
                            <option value="<?= e($statusKey) ?>"><?= e($statusLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div style="flex:1;min-width:14rem">
                    <label class="form-label" style="font-size:.78rem">Resolution <span style="font-weight:400;color:#9ca3af">(if closing it out)</span></label>
                    <input class="form-input" name="resolution" placeholder="Credit issued, replacement shipped…">
                </div>
                <button type="submit" class="btn btn--primary btn--sm">Post update</button>
            </div>
        </form>

        <?php if (empty($updates)): ?>
            <div style="padding:1.75rem;text-align:center;color:#9ca3af;font-size:.9rem">No updates yet.</div>
        <?php else: ?>
        <div style="padding:.9rem 1.25rem;display:flex;flex-direction:column;gap:.75rem">
            <?php foreach (array_reverse($updates) as $up):
                $who = trim(($up['first_name'] ?? '') . ' ' . ($up['last_name'] ?? '')) ?: 'Someone';
            ?>
            <div style="border:1px solid #e5e7eb;border-radius:7px;padding:.8rem 1rem;background:#fff">
                <div style="display:flex;align-items:center;gap:.5rem;flex-wrap:wrap;margin-bottom:.35rem">
                    <span style="font-size:.82rem;font-weight:600;color:#374151"><?= e($who) ?></span>
                    <?php if (!empty($up['status_to'])): ?>
                        <span style="font-size:.78rem;color:#6b7280">
                            moved it from <strong><?= e(Issues::label('status', $up['status_from'])) ?></strong>
                            to <strong><?= e(Issues::label('status', $up['status_to'])) ?></strong>
                        </span>
                    <?php endif; ?>
                    <span style="font-size:.78rem;color:#9ca3af;margin-left:auto"><?= e(date('M j, Y g:i a', strtotime((string)$up['created_at']))) ?></span>
                </div>
                <?php if (trim((string)($up['body'] ?? '')) !== ''): ?>
                    <div style="font-size:.9rem;color:#374151;line-height:1.6;white-space:pre-wrap"><?= e($up['body']) ?></div>
                <?php endif; ?>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

</td>
<td style="vertical-align:top;width:38%">

    <div class="card" style="padding:1.1rem 1.25rem">
        <h3 style="margin:0 0 .75rem;font-size:.95rem;font-weight:700;color:#111">Details</h3>

        <form method="POST" action="/issues/<?= (int)$i['id'] ?>/edit">
            <?= csrf_field() ?>

            <label class="form-label" style="font-size:.78rem">Summary</label>
            <input class="form-input" name="summary" required value="<?= e($i['summary']) ?>">

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">Detail</label>
            <textarea class="form-input" name="detail" rows="4" style="resize:vertical"><?= e((string)($i['detail'] ?? '')) ?></textarea>

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">Type</label>
            <select class="form-input" name="issue_type">
                <?php foreach (Issues::TYPES as $typeKey => $typeLabel): ?>
                    <option value="<?= e($typeKey) ?>" <?= $i['issue_type'] === $typeKey ? 'selected' : '' ?>><?= e($typeLabel) ?></option>
                <?php endforeach; ?>
            </select>

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">Priority</label>
            <select class="form-input" name="priority">
                <?php foreach (Issues::PRIORITIES as $priKey => $priLabel): ?>
                    <option value="<?= e($priKey) ?>" <?= $i['priority'] === $priKey ? 'selected' : '' ?>><?= e($priLabel) ?></option>
                <?php endforeach; ?>
            </select>

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">Owner</label>
            <select class="form-input" name="assigned_to">
                <option value="">Nobody yet</option>
                <?php foreach ($users as $u): ?>
                    <option value="<?= (int)$u['id'] ?>" <?= (int)($i['assigned_to'] ?? 0) === (int)$u['id'] ? 'selected' : '' ?>>
                        <?= e(trim($u['first_name'] . ' ' . $u['last_name'])) ?>
                    </option>
                <?php endforeach; ?>
            </select>

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">What we promised</label>
            <textarea class="form-input" name="promised_action" rows="2" style="resize:vertical"><?= e((string)($i['promised_action'] ?? '')) ?></textarea>

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">By when</label>
            <input class="form-input" name="promised_by_date" type="date" value="<?= e((string)($i['promised_by_date'] ?? '')) ?>">

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">Batch / lot <span style="font-weight:400;color:#9ca3af">(off the label)</span></label>
            <input class="form-input" name="batch_lot" value="<?= e((string)($i['batch_lot'] ?? '')) ?>">

            <label class="form-label" style="font-size:.78rem;margin-top:.6rem">Sales order #<span style="font-weight:400;color:#9ca3af"> (ours, if known)</span></label>
            <input class="form-input" name="sales_order_id" value="<?= e((string)($i['sales_order_id'] ?? '')) ?>">

            <div style="display:flex;justify-content:flex-end;margin-top:.8rem">
                <button type="submit" class="btn btn--primary btn--sm">Save details</button>
            </div>
        </form>

        <div style="margin-top:1rem;padding-top:.85rem;border-top:1px solid #f1f3f5;font-size:.85rem;color:#6b7280">
            <div><strong style="color:#374151">Customer:</strong> <a href="/customers/<?= (int)$i['customer_id'] ?>"><?= e($i['company_name']) ?></a></div>
            <?php if (!empty($i['customer_phone'])): ?><div><a href="tel:<?= e($i['customer_phone']) ?>"><?= e($i['customer_phone']) ?></a></div><?php endif; ?>
            <?php if (!empty($i['customer_email'])): ?><div><a href="mailto:<?= e($i['customer_email']) ?>"><?= e($i['customer_email']) ?></a></div><?php endif; ?>
            <?php if (!empty($i['customer_reference'])): ?>
                <div style="margin-top:.35rem"><strong style="color:#374151">They called it:</strong> <?= e((string)$i['customer_reference']) ?></div>
            <?php endif; ?>
            <?php if (!empty($i['so_number'])): ?>
                <div style="margin-top:.35rem"><strong style="color:#374151">Order:</strong> <a href="/sales-orders/<?= (int)$i['sales_order_id'] ?>"><?= e($i['so_number']) ?></a></div>
            <?php endif; ?>
            <?php /* The invoice matters as much as the order on a freight claim — often
                     more, because it is the paperwork that travelled with the pallet. */ ?>
            <?php if (!empty($i['invoice_number'])): ?>
                <div style="margin-top:.35rem"><strong style="color:#374151">Invoice:</strong> <a href="/invoices/<?= (int)$i['invoice_id'] ?>"><?= e($i['invoice_number']) ?></a></div>
            <?php endif; ?>
            <?php if ($owner === ''): ?>
                <div style="margin-top:.35rem;color:#b91c1c;font-weight:600">Nobody owns this yet.</div>
            <?php endif; ?>
        </div>
    </div>

</td>
</tr>
</table>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
