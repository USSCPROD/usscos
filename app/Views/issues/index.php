<?php ob_start();

use App\Repositories\CustomerIssueRepository as Issues;

/* Guarded and uniquely named per the convention: two views defining one function name
   in a request is fatal, and the symptom is a page that stops halfway. */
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

if (!function_exists('issue_priority_color')) {
    function issue_priority_color(string $priority): string
    {
        return match ($priority) {
            'urgent' => '#b91c1c',
            'high'   => '#c2410c',
            'low'    => '#9ca3af',
            default  => '#6b7280',
        };
    }
}

$counts = $counts ?? [];
$filter = $filters['status'] ?? 'open';
?>

<div class="page-header">
    <h1 class="page-title">Customer Issues</h1>
</div>

<?php /* The counts are on the chips, not in a row of KPI cards: the number that matters
         is how many are waiting, and it belongs on the thing you click to see them. */ ?>
<div class="card" style="padding:1rem 1.25rem;margin-bottom:1rem">
    <form method="GET" action="/issues" style="display:flex;gap:.6rem;flex-wrap:wrap;align-items:center">
        <?php
        $chips = [
            'open' => 'Open (' . (int)($counts['open_count'] ?? 0) . ')',
            'all'  => 'All (' . (int)($counts['all_count'] ?? 0) . ')',
        ];
        foreach (Issues::STATUSES as $statusKey => $statusLabel) {
            $chips[$statusKey] = $statusLabel;
        }
        foreach ($chips as $chipKey => $chipLabel):
        ?>
            <a href="/issues?status=<?= e($chipKey) ?>"
               class="btn btn--sm <?= $filter === $chipKey ? 'btn--primary' : 'btn--secondary' ?>"><?= e($chipLabel) ?></a>
        <?php endforeach; ?>

        <input type="hidden" name="status" value="<?= e($filter) ?>">
        <input class="form-input" name="q" placeholder="Search summary or customer…" style="max-width:18rem;margin-left:auto"
               value="<?= e($filters['search'] ?? '') ?>">
        <select class="form-input" name="assigned_to" style="max-width:12rem">
            <option value="">Anyone</option>
            <?php foreach ($users as $u): ?>
                <option value="<?= (int)$u['id'] ?>" <?= (int)($filters['assigned_to'] ?? 0) === (int)$u['id'] ? 'selected' : '' ?>>
                    <?= e(trim($u['first_name'] . ' ' . $u['last_name'])) ?>
                </option>
            <?php endforeach; ?>
        </select>
        <button class="btn btn--secondary btn--sm" type="submit">Filter</button>
    </form>

    <?php if ((int)($counts['overdue_count'] ?? 0) > 0): ?>
        <?php /* A promise with a date on it that has passed is the one thing on this
                 page that should be impossible to miss. */ ?>
        <p style="margin:.75rem 0 0;font-size:.88rem;color:#b91c1c;font-weight:600">
            <?= (int)$counts['overdue_count'] ?> past what we promised the customer.
        </p>
    <?php endif; ?>
</div>

<div class="card" style="padding:0;overflow:hidden">
    <?php if (empty($issues)): ?>
        <div style="padding:2.5rem;text-align:center;color:#9ca3af;font-size:.92rem">
            Nothing here. Issues are raised from a customer's page.
        </div>
    <?php else: ?>
    <div class="table-wrap">
        <table class="table">
            <thead>
                <tr>
                    <th>#</th>
                    <th>Customer</th>
                    <th>Issue</th>
                    <th>Type</th>
                    <th>Order</th>
                    <th>Owner</th>
                    <th>Promised</th>
                    <th class="text-center">Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($issues as $row):
                    $promised = $row['promised_by_date'] ?? null;
                    $late     = $promised !== null
                                && $promised < date('Y-m-d')
                                && !in_array($row['status'], Issues::DONE, true);
                ?>
                <tr onclick="window.location='/issues/<?= (int)$row['id'] ?>'" style="cursor:pointer">
                    <td class="text-sm text-muted"><?= (int)$row['id'] ?></td>
                    <td class="text-sm"><?= e($row['company_name']) ?></td>
                    <td class="text-sm">
                        <span style="color:<?= issue_priority_color((string)$row['priority']) ?>;font-weight:600">
                            <?= $row['priority'] !== 'normal' ? e(Issues::label('priority', $row['priority'])) . ' · ' : '' ?>
                        </span>
                        <?= e($row['summary']) ?>
                    </td>
                    <td class="text-sm text-muted"><?= e(Issues::label('type', $row['issue_type'])) ?></td>
                    <td class="text-sm text-muted"><?= $row['so_number'] ? e($row['so_number']) : '—' ?></td>
                    <td class="text-sm text-muted">
                        <?= trim(($row['owner_first'] ?? '') . ' ' . ($row['owner_last'] ?? '')) !== ''
                            ? e(trim($row['owner_first'] . ' ' . $row['owner_last']))
                            : '<span style="color:#b91c1c;font-weight:600">Nobody</span>' ?>
                    </td>
                    <td class="text-sm <?= $late ? '' : 'text-muted' ?>" style="<?= $late ? 'color:#b91c1c;font-weight:600' : '' ?>">
                        <?= $promised ? e(date('M j', strtotime((string)$promised))) . ($late ? ' — late' : '') : '—' ?>
                    </td>
                    <td class="text-center">
                        <span class="badge <?= issue_badge((string)$row['status']) ?>"><?= e(Issues::label('status', $row['status'])) ?></span>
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
