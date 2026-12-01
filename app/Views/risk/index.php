<?php ob_start();

use App\Services\AccountRiskService;

$counts = $counts ?? [];
?>

<div class="page-header">
    <div>
        <h1 class="page-title">Accounts at Risk</h1>
        <p class="text-muted" style="margin:.25rem 0 0;font-size:.88rem">
            <?php /* The anchor is said out loud. Measuring the last 12 months against
                     today would show the whole book as having stopped buying, because
                     the invoice history is a partial import that stops short of the
                     present — true of the data and false of the business. */ ?>
            Comparing the 12 months to <strong><?= e(date('M j, Y', strtotime((string)$anchor))) ?></strong>
            — the most recent invoice we hold — against the 12 months before it.
        </p>
    </div>
    <div style="display:flex;gap:.4rem;align-items:center">
        <form method="GET" action="/at-risk" style="display:flex;gap:.4rem">
            <input type="hidden" name="who" value="<?= $mine ? 'mine' : 'all' ?>">
            <input type="hidden" name="reason" value="<?= e($only) ?>">
            <input class="form-input" name="q" placeholder="Find a customer…" style="max-width:14rem" value="<?= e($search) ?>">
            <button class="btn btn--secondary btn--sm" type="submit">Search</button>
        </form>
        <a href="/at-risk?who=mine" class="btn btn--sm <?= $mine ? 'btn--primary' : 'btn--secondary' ?>">My accounts</a>
        <a href="/at-risk?who=all"  class="btn btn--sm <?= $mine ? 'btn--secondary' : 'btn--primary' ?>">Everyone</a>
    </div>
</div>

<?php if ($mine && ($no_rep_record ?? false)): ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;margin-bottom:1rem">
        Your login is not linked to a sales rep record, so <strong>My accounts</strong> has
        nothing to match on. Ask an admin to link it, or use <strong>Everyone</strong>.
    </div>
<?php endif; ?>

<?php /* Three different problems wanting three different conversations, so they are
         counted separately rather than totalled into one "at risk" number. */ ?>
<div class="card" style="padding:1rem 1.25rem;margin-bottom:1rem;display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
    <?php
    $chips = [
        'all'       => 'Everything',
        'quiet'     => 'Gone quiet (' . (int)($counts['quiet'] ?? 0) . ')',
        'slowing'   => 'Slowing down (' . (int)($counts['slowing'] ?? 0) . ')',
        'shrinking' => 'Spending less (' . (int)($counts['shrinking'] ?? 0) . ')',
    ];
    foreach ($chips as $chipKey => $chipLabel):
    ?>
        <a href="/at-risk?who=<?= $mine ? 'mine' : 'all' ?>&reason=<?= e($chipKey) ?><?= $search !== '' ? '&q=' . rawurlencode($search) : '' ?>"
           class="btn btn--sm <?= $only === $chipKey ? 'btn--primary' : 'btn--secondary' ?>"><?= e($chipLabel) ?></a>
    <?php endforeach; ?>

    <span style="margin-left:auto;font-size:.9rem;color:#111">
        <?php /* The number that makes the page worth opening. */ ?>
        <strong><?= money((float)($counts['revenue'] ?? 0)) ?></strong>
        <span style="color:#6b7280">of last year's revenue not repeating</span>
    </span>
</div>

<div class="card" style="padding:0;overflow:hidden">
    <?php if (empty($items)): ?>
        <div style="padding:2.5rem;text-align:center;color:#9ca3af;font-size:.92rem">
            Nothing here<?= $mine ? ' on your accounts' : '' ?>. Everyone is buying about as
            often, and for about as much, as they were.
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>Customer</th>
                    <th>Rep</th>
                    <th>Last order</th>
                    <th>Normally</th>
                    <th class="text-right">Year before</th>
                    <th class="text-right">This year</th>
                    <th class="text-right">At risk</th>
                    <th>What is happening</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($items as $item): ?>
                <tr onclick="window.location='/customers/<?= (int)$item['customer_id'] ?>'" style="cursor:pointer">
                    <td class="text-sm"><?= e($item['company_name']) ?></td>
                    <td class="text-sm text-muted"><?= $item['rep_name'] !== '' ? e($item['rep_name']) : '—' ?></td>
                    <td class="text-sm text-muted">
                        <?= e(date('M j, Y', strtotime((string)$item['last_order_date']))) ?>
                        <div style="font-size:.78rem;color:#9ca3af"><?= (int)$item['silent_days'] ?> days ago</div>
                    </td>
                    <td class="text-sm text-muted">
                        <?php /* An account with thousands of orders computes a gap of
                                 zero days. "every 0 days" is not an answer; say what it
                                 actually is. */ ?>
                        <?= $item['interval_days'] === null ? '—'
                            : ((int)$item['interval_days'] < 1 ? 'continuously' : 'every ' . (int)$item['interval_days'] . ' days') ?>
                    </td>
                    <td class="text-sm text-right text-muted"><?= money((float)$item['revenue_prior']) ?></td>
                    <td class="text-sm text-right">
                        <?= money((float)$item['revenue_recent']) ?>
                        <?php if ($item['change_pct'] !== null): ?>
                            <div style="font-size:.78rem;color:<?= $item['change_pct'] < 0 ? '#b91c1c' : '#16a34a' ?>">
                                <?= $item['change_pct'] >= 0 ? '+' : '' ?><?= number_format((float)$item['change_pct'], 0) ?>%
                            </div>
                        <?php endif; ?>
                    </td>
                    <td class="text-sm text-right" style="font-weight:600"><?= money((float)$item['revenue_at_risk']) ?></td>
                    <td class="text-sm">
                        <?php foreach ($item['reasons'] as $reason):
                            [$label, $badge, $why] = AccountRiskService::reasonLabel($reason);
                        ?>
                            <span class="badge <?= e($badge) ?>" title="<?= e($why) ?>" style="margin-right:.2rem"><?= e($label) ?></span>
                        <?php endforeach; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
