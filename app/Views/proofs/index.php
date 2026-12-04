<?php ob_start(); ?>
<?php
/**
 * The chase list. Phase 2 of docs/PROOF_APPROVAL.md.
 *
 * Ordered by what needs a call first, not by what happened most recently. A proof link
 * that was never opened is the dangerous one: it looks identical to a customer taking
 * their time, and the difference only shows up when the job is late.
 */

if (!function_exists('pqAge')) {
    /** How long it has been waiting, said the way somebody would say it out loud. */
    function pqAge(string $when): string
    {
        $days = (int)floor((time() - strtotime($when)) / 86400);

        if ($days <= 0)  { return 'today'; }
        if ($days === 1) { return 'yesterday'; }
        if ($days < 14)  { return $days . ' days ago'; }

        return floor($days / 7) . ' weeks ago';
    }
}

if (!function_exists('pqRows')) {
    /**
     * One bucket of the list.
     *
     * $tone colours the waiting time, because the waiting time is the only number on
     * this screen anybody acts on.
     */
    function pqRows(array $rows, string $tone, bool $answered): void
    {
        $td = 'padding:.65rem .5rem;border-bottom:1px solid #f3f4f6;vertical-align:top';

        foreach ($rows as $row) {
            ?>
            <tr>
                <td style="<?= $td ?>;width:9rem">
                    <a href="/quotes/<?= (int)$row['quote_id'] ?>"
                       style="color:#0A3D91;font-weight:600;text-decoration:none"><?= e($row['quote_number']) ?></a>
                    <?php if (!empty($row['sales_order_id'])): ?>
                        <div style="font-size:.74rem;color:#9ca3af">now an order</div>
                    <?php endif; ?>
                </td>
                <td style="<?= $td ?>">
                    <div style="font-weight:600;font-size:.92rem"><?= e($row['company_name'] ?: 'No company on file') ?></div>
                    <div style="font-size:.78rem;color:#9ca3af">
                        sent to <?= e($row['sent_to']) ?><?= $row['author_name'] ? ' · ' . e($row['author_name']) . '\'s quote' : '' ?>
                    </div>
                </td>
                <td style="<?= $td ?>;width:8rem;text-align:right;font-size:.9rem">
                    <?= money((float)$row['total_amount']) ?>
                </td>
                <td style="<?= $td ?>;width:13rem;font-size:.82rem;color:<?= $tone ?>">
                    <?php if (!empty($row['failure'])): ?>
                        <?php /* The provider's own words, not ours. A bounce paraphrased
                                 is one nobody can search for or quote to a customer. */ ?>
                        <?= e(\App\Services\EmailEventIntake::words($row['failure'])) ?>
                        <?php if (!empty($row['failure']['reason'])): ?>
                            <div style="color:#6b7280;font-size:.76rem;margin-top:.2rem">
                                <?= e(str_limit((string)$row['failure']['reason'], 90)) ?>
                            </div>
                        <?php endif; ?>
                        <div style="color:#9ca3af;font-size:.78rem">
                            sent <?= e(pqAge((string)$row['sent_at'])) ?>
                        </div>
                    <?php elseif ($answered): ?>
                        <?php
                        $bits = [];
                        if ((int)$row['approved_count']) { $bits[] = (int)$row['approved_count'] . ' approved'; }
                        /* Named separately: an order went in without anybody here keying
                           it, and that is worth a glance today rather than at leisure. */
                        if ((int)($row['ordered_count'] ?? 0)) { $bits[] = 'ORDER PLACED'; }
                        if ((int)$row['change_count'])   { $bits[] = (int)$row['change_count'] . ' change requested'; }
                        ?>
                        <?= e(implode(', ', $bits)) ?>
                        <div style="color:#9ca3af;font-size:.78rem">
                            <?= e(pqAge((string)$row['answered_at'])) ?>
                        </div>
                    <?php else: ?>
                        Sent <?= e(pqAge((string)$row['sent_at'])) ?>
                        <div style="font-size:.78rem">
                            <?php if ($row['opened_at'] === null): ?>
                                never opened
                            <?php else: ?>
                                opened <?= e(pqAge((string)$row['opened_at'])) ?><?php
                                if ((int)$row['opened_count'] > 1): ?>, <?= (int)$row['opened_count'] ?> times<?php endif; ?>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </td>
            </tr>
            <?php
        }
    }
}

if (!function_exists('pqPanel')) {
    function pqPanel(string $heading, string $blurb, array $rows, string $tone, bool $answered): void
    {
        ?>
        <div class="card" style="padding:1.1rem 1.25rem;margin-bottom:1.25rem">
            <div style="border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:.4rem">
                <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
                    <?= e($heading) ?>
                </span>
                <span style="font-size:.78rem;color:#9ca3af">&nbsp;— <?= count($rows) ?></span>
            </div>
            <p style="font-size:.84rem;color:#6b7280;margin:.4rem 0 .8rem"><?= e($blurb) ?></p>
            <?php if ($rows === []): ?>
                <p style="color:#9ca3af;font-size:.88rem;margin:0">Nothing here.</p>
            <?php else: ?>
                <table style="width:100%;border-collapse:collapse">
                    <?php pqRows($rows, $tone, $answered); ?>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }
}
?>

<div class="page-header">
    <h1 class="page-title">Proofs out for approval</h1>
    <p class="text-muted" style="margin:.3rem 0 0;font-size:.9rem">
        Every live proof link<?= $mine ? ' on a quote you wrote' : '' ?>, and where it has got to.
        A link is sent from the quote it belongs to.
    </p>
</div>

<?php
/*
 * Never opened comes first on purpose. Until DKIM is in place for usscproducts.com this
 * list is the only warning that a proof email never arrived, and an email in a spam
 * folder is indistinguishable from a customer thinking it over.
 */
/*
 * Bounced is above never-opened because it is the only bucket with a fact in it. The
 * others are an absence of news: this one is the provider saying the message did not
 * arrive, which needs a different address or a phone call today, not a nudge next week.
 */
pqPanel(
    'Did not arrive',
    'The mail provider told us these did not get through. Fix the address and send it again — nobody is looking at a proof they never received.',
    $bounced,
    '#b91c1c',
    false
);

pqPanel(
    'Never opened',
    'Sent, but nobody has opened the link. If it stays that way for a day or two, ring them — it is usually a spam folder, not a slow decision.',
    $unseen,
    '#b45309',
    false
);

pqPanel(
    'Opened, no answer',
    'They have seen it. A nudge is fair game; the email arrived, so the drawing is the thing holding it up.',
    $silent,
    '#92400e',
    false
);

pqPanel(
    'Answered',
    'What came back. Open the quote to print the approval for the job binder.',
    $done,
    '#166534',
    true
);
?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
