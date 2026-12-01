<?php ob_start();

use App\Services\ReorderService;

/* Guarded and uniquely named per the convention — two views defining one function name
   in a request is fatal and the page stops halfway. */
if (!function_exists('reorder_row')) {
    function reorder_row(array $item): void
    {
        $days = (int)$item['days_away'];
        $when = $days === 0 ? 'today'
              : ($days < 0 ? abs($days) . ' days ago' : 'in ' . $days . ' days');

        $sourceBadge = match ($item['source']) {
            'customer' => 'badge--success',
            'rep'      => 'badge--info',
            'season'   => 'badge--warning',
            default    => 'badge--neutral',
        };
        ?>
        <tr>
            <td class="text-sm">
                <a href="/customers/<?= (int)$item['customer_id'] ?>"><?= e($item['company_name']) ?></a>
                <?php if (!empty($item['notes'])): ?>
                    <div style="font-size:.78rem;color:#6b7280"><?= e($item['notes']) ?></div>
                <?php endif; ?>
            </td>
            <td class="text-sm text-muted">
                <?= !empty($item['last_order_date']) ? e(date('M j, Y', strtotime((string)$item['last_order_date']))) : '—' ?>
            </td>
            <td class="text-sm text-muted">
                <?= !empty($item['interval_days']) ? 'every ' . (int)$item['interval_days'] . ' days' : '—' ?>
            </td>
            <td class="text-sm" style="<?= $days <= 0 ? 'color:#b91c1c;font-weight:600' : '' ?>">
                <?= e(date('M j, Y', strtotime((string)$item['expected_date']))) ?>
                <div style="font-size:.78rem;font-weight:400;color:<?= $days <= 0 ? '#b91c1c' : '#6b7280' ?>"><?= e($when) ?></div>
            </td>
            <td class="text-sm">
                <?php /* The weaker claim must not look like the stronger one: a date
                         derived from three invoices reads differently from one the
                         customer gave us, and the badge is where that is said. */ ?>
                <span class="badge <?= $sourceBadge ?>"><?= e(ReorderService::sourceLabel($item['source'])) ?></span>
                <div style="font-size:.76rem;color:#9ca3af;margin-top:.15rem"><?= e((string)($item['confidence'] ?? '')) ?></div>
                <?php if (!empty($item['confirmed_with'])): ?>
                    <div style="font-size:.76rem;color:#6b7280"><?= e($item['confirmed_with']) ?></div>
                <?php endif; ?>
            </td>
            <td class="text-right">
                <details>
                    <summary style="cursor:pointer;font-size:.8rem;color:#0A3D91;font-weight:600">Act</summary>
                    <div style="text-align:left;padding:.6rem;border:1px solid #e5e7eb;border-radius:6px;margin-top:.4rem;background:#fafafa;min-width:17rem">
                        <form method="POST" action="/reorders/<?= (int)$item['customer_id'] ?>">
                            <?= csrf_field() ?>
                            <input type="hidden" name="back" value="/reorders">
                            <label class="form-label" style="font-size:.76rem">Expected date</label>
                            <input class="form-input" type="date" name="expected_date" value="<?= e((string)$item['expected_date']) ?>">
                            <label class="form-label" style="font-size:.76rem;margin-top:.4rem">Confirmed with <span style="font-weight:400;color:#9ca3af">(leave blank if it is our guess)</span></label>
                            <input class="form-input" name="confirmed_with" placeholder="Name at the customer">
                            <label class="form-label" style="font-size:.76rem;margin-top:.4rem">Note</label>
                            <input class="form-input" name="notes" value="<?= e((string)($item['notes'] ?? '')) ?>">
                            <button class="btn btn--primary btn--sm" type="submit" style="margin-top:.5rem;width:100%">Save date</button>
                        </form>

                        <div style="display:flex;gap:.4rem;margin-top:.5rem">
                            <form method="POST" action="/reorders/<?= (int)$item['customer_id'] ?>/snooze" style="flex:1">
                                <?= csrf_field() ?>
                                <input type="hidden" name="back" value="/reorders">
                                <input type="hidden" name="days" value="14">
                                <button class="btn btn--secondary btn--sm" type="submit" style="width:100%">Snooze 14d</button>
                            </form>
                            <form method="POST" action="/reorders/<?= (int)$item['customer_id'] ?>/mute" style="flex:1">
                                <?= csrf_field() ?>
                                <input type="hidden" name="back" value="/reorders">
                                <input type="hidden" name="muted" value="1">
                                <button class="btn btn--secondary btn--sm" type="submit" style="width:100%">Never remind</button>
                            </form>
                        </div>

                        <a href="/quotes/create?customer_id=<?= (int)$item['customer_id'] ?>"
                           class="btn btn--primary btn--sm" style="display:block;text-align:center;margin-top:.4rem">Start a quote</a>
                    </div>
                </details>
            </td>
        </tr>
        <?php
    }
}
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Reorder Reminders</h1>
        <p class="text-muted" style="margin:.25rem 0 0;font-size:.88rem">
            <?php /* Said at the top, every time. A derived date is a guess made from the
                     orders we hold, and the history is a partial extract until cutover —
                     presenting it as a prediction would be overclaiming. */ ?>
            Worked out from the orders we hold, unless somebody set the date or the customer
            confirmed it. Order history is still a partial import, so treat the derived dates
            as a prompt to call, not a forecast.
        </p>
    </div>
    <div style="display:flex;gap:.4rem;align-items:center">
        <form method="GET" action="/reorders" style="display:flex;gap:.4rem">
            <input type="hidden" name="who" value="<?= $mine ? 'mine' : 'all' ?>">
            <input class="form-input" name="q" placeholder="Find a customer…" style="max-width:14rem"
                   value="<?= e((string)($filters['search'] ?? '')) ?>">
            <button class="btn btn--secondary btn--sm" type="submit">Search</button>
        </form>
        <a href="/reorders?who=mine" class="btn btn--sm <?= $mine ? 'btn--primary' : 'btn--secondary' ?>">My accounts</a>
        <a href="/reorders?who=all"  class="btn btn--sm <?= $mine ? 'btn--secondary' : 'btn--primary' ?>">Everyone</a>
    </div>
</div>

<?php if ($mine && ($no_rep_record ?? false)): ?>
    <?php /* An empty list with no explanation reads as "nothing to do". This login is
             not linked to a sales rep record, so "my accounts" can never match
             anything — which is a setup problem, not a quiet day. */ ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;margin-bottom:1rem">
        Your login is not linked to a sales rep record, so <strong>My accounts</strong> has
        nothing to match on. Ask an admin to link it, or use <strong>Everyone</strong>.
    </div>
<?php endif; ?>

<?php if (!empty($counts['lapsed'])): ?>
    <?php /* Reported, not hidden. These accounts are a whole buying cycle past their
             expected date, which means they stopped rather than forgot - a different
             problem with a different answer. Listing them as "due" would bury the
             handful that genuinely are. */ ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;margin-bottom:1rem">
        <strong><?= (int)$counts['lapsed'] ?></strong> account<?= $counts['lapsed'] === 1 ? ' is' : 's are' ?>
        more than a full buying cycle past their expected reorder. Those have stopped buying
        rather than forgotten to, so they are not listed here — they belong with the at-risk
        accounts, not in a reminder queue.
    </div>
<?php endif; ?>


<?php
/* Seasons ahead.
   Grouped by the month the season lands in, because "you have 14 accounts that buy in
   March" is a plan for February, and a flat list sorted by date is not. */
$seasonGroups = $seasonal ?? [];
if (!empty($seasonGroups)):
?>
<div class="card" style="padding:0;overflow:hidden;margin-bottom:1rem">
    <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;gap:.6rem">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Seasons ahead</h3>
        <span class="badge badge--warning"><?= array_sum(array_map(fn($g) => count($g['items']), $seasonGroups)) ?></span>
        <span style="font-size:.8rem;color:#6b7280;margin-left:auto">
            Accounts that buy at the same time each year. Next <?= \App\Services\ReorderService::SEASON_HORIZON_MONTHS ?> months.
        </span>
    </div>

    <div style="padding:.9rem 1.25rem;display:flex;flex-direction:column;gap:.75rem">
        <?php foreach ($seasonGroups as $group):
            $soonest = $group['items'][0]['days_away'] ?? 999;
            $within  = $soonest <= \App\Services\ReorderService::SEASON_LEAD_DAYS;
        ?>
        <div style="border:1px solid <?= $within ? '#fde68a' : '#e5e7eb' ?>;border-radius:7px;background:<?= $within ? '#fffbeb' : '#fff' ?>">
            <div style="padding:.6rem .9rem;display:flex;align-items:center;gap:.6rem;flex-wrap:wrap">
                <strong style="color:#111"><?= e($group['label']) ?></strong>
                <span style="font-size:.85rem;color:#6b7280">
                    <?= count($group['items']) ?> account<?= count($group['items']) === 1 ? '' : 's' ?>
                </span>
                <?php if ($within): ?>
                    <?php /* The whole point of a lead time: on the day itself the order
                             has already been placed, somewhere. */ ?>
                    <span class="badge badge--warning">Start calling</span>
                <?php endif; ?>
                <span style="font-size:.82rem;color:#9ca3af;margin-left:auto">
                    <?= $soonest <= 0 ? 'now' : 'in ' . (int)$soonest . ' days' ?>
                </span>
            </div>
            <div style="padding:0 .9rem .7rem;display:flex;flex-wrap:wrap;gap:.3rem .9rem">
                <?php foreach ($group['items'] as $seasonItem): ?>
                    <a href="/customers/<?= (int)$seasonItem['customer_id'] ?>" style="font-size:.86rem">
                        <?= e($seasonItem['company_name']) ?>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<div class="card" style="padding:0;overflow:hidden;margin-bottom:1rem">
    <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;gap:.6rem">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Due now</h3>
        <span class="badge <?= count($due) ? 'badge--danger' : 'badge--neutral' ?>"><?= count($due) ?></span>
    </div>

    <?php if (empty($due)): ?>
        <div style="padding:2rem;text-align:center;color:#9ca3af;font-size:.9rem">
            Nobody is overdue to reorder<?= $mine ? ' on your accounts' : '' ?>.
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Customer</th><th>Last order</th><th>Buys</th>
                    <th>Expected</th><th>Where that came from</th><th></th>
                </tr>
            </thead>
            <tbody><?php foreach ($due as $item) { reorder_row($item); } ?></tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="card" style="padding:0;overflow:hidden">
    <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;gap:.6rem">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Coming up</h3>
        <span class="badge badge--neutral"><?= count($soon) ?></span>
        <span style="font-size:.8rem;color:#6b7280;margin-left:auto">Next <?= ReorderService::HORIZON_DAYS ?> days</span>
    </div>

    <?php if (empty($soon)): ?>
        <div style="padding:1.75rem;text-align:center;color:#9ca3af;font-size:.9rem">Nothing expected in the next month.</div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Customer</th><th>Last order</th><th>Buys</th>
                    <th>Expected</th><th>Where that came from</th><th></th>
                </tr>
            </thead>
            <tbody><?php foreach ($soon as $item) { reorder_row($item); } ?></tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
