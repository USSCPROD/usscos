<?php ob_start();

use App\Services\AttentionService;

/* Guarded and uniquely named per the convention — two views defining one function in a
   request is fatal, and the symptom is a page that stops halfway. */
if (!function_exists('attention_row')) {
    function attention_row(array $item): void
    {
        $colour = AttentionService::kindColour((string)$item['kind']);
        ?>
        <a href="<?= e((string)$item['href']) ?>" style="text-decoration:none;color:inherit;display:block">
            <div style="display:flex;gap:1rem;align-items:flex-start;padding:.85rem 1.25rem;border-bottom:1px solid #f1f3f5">
                <?php /* The chip says which kind of thing this is without a column of
                         icons to decode. */ ?>
                <span style="flex:0 0 auto;font-size:.68rem;font-weight:700;text-transform:uppercase;letter-spacing:.04em;
                             color:<?= $colour ?>;border:1px solid <?= $colour ?>33;background:<?= $colour ?>0d;
                             border-radius:4px;padding:.2rem .45rem;min-width:5.5rem;text-align:center">
                    <?= e((string)$item['label']) ?>
                </span>

                <div style="flex:1;min-width:0">
                    <div style="font-weight:600;color:#111;font-size:.92rem"><?= e((string)$item['who']) ?></div>
                    <div style="font-size:.88rem;color:#374151;margin-top:.1rem"><?= e((string)$item['what']) ?></div>
                    <?php /* The reason, always. A list that says what to do without
                             saying why gets ignored the first week somebody disagrees
                             with it. */ ?>
                    <div style="font-size:.8rem;color:<?= $item['days'] < 0 ? '#b91c1c' : '#6b7280' ?>;margin-top:.15rem">
                        <?= e((string)$item['why']) ?>
                    </div>
                </div>

                <?php if (!empty($item['snooze_customer_id'])): ?>
                    <?php /* Only shown where the underlying feature really supports it.
                             A snooze that quietly does nothing is worse than none. */ ?>
                    <form method="POST" action="/reorders/<?= (int)$item['snooze_customer_id'] ?>/snooze"
                          style="flex:0 0 auto" onclick="event.stopPropagation()">
                        <?= csrf_field() ?>
                        <input type="hidden" name="back" value="/today">
                        <input type="hidden" name="days" value="14">
                        <button type="submit" class="btn btn--secondary btn--xs">Snooze</button>
                    </form>
                <?php endif; ?>
            </div>
        </a>
        <?php
    }
}

$bands = [
    'overdue' => ['Overdue',    '#b91c1c', 'Waiting on us, and late.'],
    'today'   => ['Today',      '#0A3D91', 'Due today.'],
    'soon'    => ['This week',  '#6b7280', 'Coming up, or worth a call before it does.'],
];

$byBand = ['overdue' => [], 'today' => [], 'soon' => []];

foreach ($items as $item) {
    $byBand[$item['band']][] = $item;
}

$name  = trim((string)($user['first_name'] ?? ''));
$total = count($items);
?>

<div class="page-header">
    <div>
        <h1 class="page-title"><?= $name !== '' ? e($name) . "'s day" : 'My day' ?></h1>
        <p class="text-muted" style="margin:.25rem 0 0;font-size:.88rem">
            <?php /* The count is the headline. "You have nine things" is the answer to
                     the question somebody opened this page to ask. */ ?>
            <?php if (!empty($reorders_hidden)): ?>
    <?php /* Said plainly rather than silently truncating. The cap keeps one source from
             flooding the list; hiding the fact would make the page quietly wrong about
             how much is waiting. */ ?>
    <p class="text-muted" style="margin:-.25rem 0 1rem;font-size:.85rem">
        Showing the <?= count(array_filter($items, fn($i) => $i['kind'] === 'reorder')) ?> most valuable accounts due to reorder.
        <a href="/reorders">See all <?= (int)$reorders_hidden + count(array_filter($items, fn($i) => $i['kind'] === 'reorder')) ?></a>.
    </p>
<?php endif; ?>

<?php if ($total === 0): ?>
                Nothing waiting on you.
            <?php else: ?>
                <strong><?= $total ?></strong> thing<?= $total === 1 ? '' : 's' ?> waiting on you<?php
                    if ($counts['overdue'] > 0): ?>, <span style="color:#b91c1c;font-weight:600"><?= (int)$counts['overdue'] ?> overdue</span><?php
                    endif; ?>.
            <?php endif; ?>
        </p>
    </div>
</div>

<?php if (!empty($no_rep)): ?>
    <?php /* Reorders and at-risk hang off customer ownership, which this login has no
             link to — so those two sources are silently missing. Say it rather than
             quietly showing a shorter list. */ ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;margin-bottom:1rem">
        Your login is not linked to a sales rep record, so reorders and at-risk accounts
        are not included below. Tasks, promises, quotes and leads assigned to you still are.
    </div>
<?php endif; ?>

<?php if ($total === 0): ?>
    <div class="card" style="padding:3rem 2rem;text-align:center">
        <div style="font-size:1.05rem;color:#111;font-weight:600">Nothing needs you right now.</div>
        <p class="text-muted" style="margin:.5rem 0 0;font-size:.9rem">
            No overdue promises, no quotes waiting on an answer, no unanswered leads, and
            nothing due this week. Have a look at
            <a href="/reorders">reorders</a> or <a href="/at-risk">accounts at risk</a> if you
            want something to chase.
        </p>
    </div>
<?php else: ?>
    <?php foreach ($bands as $bandKey => [$bandLabel, $bandColour, $bandNote]):
        $rows = $byBand[$bandKey];
        if (!$rows) continue;
    ?>
    <div class="card" style="padding:0;overflow:hidden;margin-bottom:1rem">
        <div style="padding:.85rem 1.25rem;border-bottom:1px solid #e5e7eb;display:flex;align-items:baseline;gap:.6rem">
            <h3 style="margin:0;font-size:.95rem;font-weight:700;color:<?= $bandColour ?>"><?= e($bandLabel) ?></h3>
            <span style="font-size:.8rem;color:#9ca3af"><?= count($rows) ?></span>
            <span style="font-size:.8rem;color:#9ca3af;margin-left:auto"><?= e($bandNote) ?></span>
        </div>
        <?php foreach ($rows as $row) { attention_row($row); } ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
