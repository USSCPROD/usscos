<?php ob_start(); ?>
<?php
/**
 * Mail that did not arrive. See docs/EMAIL_EVENTS.md.
 *
 * Addresses first, because one address failing repeatedly is one thing to fix. The list
 * of individual messages is underneath for when you need to know which ones were lost.
 */

if (!function_exists('mfWhen')) {
    function mfWhen(?string $v): string
    {
        return $v ? date('j M Y, g:ia', strtotime($v)) : '—';
    }
}

if (!function_exists('mfBadge')) {
    /** What happened, in the two words somebody acts on. */
    function mfBadge(string $event, string $bounceType = ''): string
    {
        [$label, $colour] = match (true) {
            $event === 'bounce' && $bounceType === 'hard' => ['Hard bounce', '#b91c1c'],
            $event === 'bounce' && $bounceType === 'soft' => ['Soft bounce', '#b45309'],
            $event === 'bounce'                           => ['Bounced',     '#b91c1c'],
            $event === 'spam'                             => ['Spam report', '#7c2d12'],
            $event === 'reject'                           => ['Rejected',    '#9f1239'],
            default                                       => [ucfirst($event), '#6b7280'],
        };

        return '<span style="display:inline-block;padding:.1rem .45rem;border-radius:4px;font-size:.72rem;'
             . 'font-weight:600;color:#fff;background:' . $colour . '">' . e($label) . '</span>';
    }
}
?>

<div class="page-header">
    <h1 class="page-title">Undelivered mail</h1>
    <p class="text-muted" style="margin:.3rem 0 0;font-size:.9rem">
        Everything the mail provider told us did not reach the person — bounces, rejections
        and spam complaints, across quotes, invoices, proofs and notifications alike.
    </p>
</div>

<?php if (!empty($unreachable)): ?>
    <?php /* Above the evidence, because these are the ones somebody already knows about
             and is waiting on. An address here is not silently skipped — its mail is sent
             to the fallback with a line saying who it was meant for. */ ?>
    <div class="card" style="padding:1.1rem 1.25rem;margin-bottom:1.25rem;border-left:4px solid #b45309">
        <div style="border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:.4rem">
            <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
                Known bad addresses
            </span>
            <span style="font-size:.78rem;color:#9ca3af">&nbsp;— <?= count($unreachable) ?></span>
        </div>
        <p style="font-size:.84rem;color:#6b7280;margin:.4rem 0 .9rem">
            Recorded by a person, not by the mail provider. Staff mail addressed to one of
            these is sent to <strong><?= e($fallback) ?></strong> instead, with a note at the
            top saying who it was meant for — so it is not lost while the address is fixed.
        </p>
        <table style="width:100%;border-collapse:collapse">
            <?php foreach ($unreachable as $mfU): ?>
                <?php $td = 'padding:.65rem .5rem;border-bottom:1px solid #f3f4f6;vertical-align:top'; ?>
                <tr>
                    <td style="<?= $td ?>;width:17rem">
                        <div style="font-weight:600;font-size:.92rem"><?= e($mfU['email']) ?></div>
                        <div style="font-size:.78rem;color:#9ca3af;margin-top:.15rem">
                            goes to <?= e($mfU['redirect_to'] ?: $fallback) ?>
                        </div>
                    </td>
                    <td style="<?= $td ?>;font-size:.82rem;color:#6b7280">
                        <?= e($mfU['reason']) ?>
                        <div style="font-size:.76rem;color:#9ca3af;margin-top:.25rem">
                            Source: <?= e($mfU['source']) ?><?= $mfU['noted_by_name'] ? ' · noted by ' . e($mfU['noted_by_name']) : '' ?>
                            · <?= e(mfWhen($mfU['noted_at'])) ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
<?php endif; ?>

<?php if ($addresses === [] && $recent === []): ?>
    <div class="card" style="padding:1.5rem">
        <p style="margin:0 0 .6rem;font-weight:600">Nothing has failed since recording began.</p>
        <p style="margin:0;font-size:.9rem;color:#6b7280">
            <?php /* Said plainly, because an empty screen that looks like good news while
                     nothing is being recorded is the failure this page exists to stop. */ ?>
            Recording started on 3 December 2026, so this covers mail sent since then and
            not before. If you expected something here and the page is empty, check that the
            webhook is still configured at SMTP2GO — Settings &rarr; Webhooks — before
            concluding that all is well.
        </p>
    </div>
<?php else: ?>

    <div class="card" style="padding:1.1rem 1.25rem;margin-bottom:1.25rem">
        <div style="border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:.4rem">
            <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
                Addresses we cannot reach
            </span>
            <span style="font-size:.78rem;color:#9ca3af">&nbsp;— <?= count($addresses) ?></span>
        </div>
        <p style="font-size:.84rem;color:#6b7280;margin:.4rem 0 .9rem">
            Grouped by address: one of these failing ten times is one thing to fix, not ten
            things to read. A hard bounce or a spam report usually means the address is
            suppressed at the provider and nothing more will be delivered to it until
            somebody clears it.
        </p>

        <?php if ($addresses === []): ?>
            <p style="color:#9ca3af;font-size:.88rem;margin:0">No address has failed.</p>
        <?php else: ?>
            <table style="width:100%;border-collapse:collapse">
                <?php foreach ($addresses as $mfA): ?>
                    <?php $td = 'padding:.65rem .5rem;border-bottom:1px solid #f3f4f6;vertical-align:top'; ?>
                    <tr>
                        <td style="<?= $td ?>">
                            <div style="font-weight:600;font-size:.92rem"><?= e($mfA['recipient']) ?></div>
                            <?php if (!empty($mfA['whose'])): ?>
                                <?php /* Naming the person is the difference between a row
                                         somebody reads and a row somebody acts on. */ ?>
                                <div style="font-size:.8rem;margin-top:.15rem">
                                    <a href="<?= e($mfA['whose']['link']) ?>" style="color:#0A3D91;text-decoration:none">
                                        <?= e($mfA['whose']['name'] ?: $mfA['recipient']) ?>
                                    </a>
                                    <span style="color:#9ca3af">
                                        — <?= e($mfA['whose']['kind']) ?><?= $mfA['whose']['detail'] ? ', ' . e($mfA['whose']['detail']) : '' ?>
                                    </span>
                                </div>
                            <?php else: ?>
                                <div style="font-size:.8rem;color:#9ca3af;margin-top:.15rem">
                                    Not a login, customer or lead on file
                                </div>
                            <?php endif; ?>
                        </td>
                        <td style="<?= $td ?>;width:9rem">
                            <?= mfBadge((string)$mfA['last_event'], (string)$mfA['last_bounce_type']) ?>
                            <div style="font-size:.78rem;color:#9ca3af;margin-top:.25rem">
                                <?= (int)$mfA['failures'] ?> time<?= (int)$mfA['failures'] === 1 ? '' : 's' ?>
                            </div>
                        </td>
                        <td style="<?= $td ?>;width:38%;font-size:.8rem;color:#6b7280">
                            <?php /* The provider's words, in full. This is what gets quoted
                                     to whoever has to fix it. */ ?>
                            <?= e($mfA['last_reason'] ?: 'No reason given') ?>
                        </td>
                        <td style="<?= $td ?>;width:11rem;font-size:.78rem;color:#9ca3af;text-align:right">
                            <?= e(mfWhen($mfA['last_at'])) ?>
                            <?php if ($mfA['first_at'] !== $mfA['last_at']): ?>
                                <div>since <?= e(date('j M', strtotime((string)$mfA['first_at']))) ?></div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    </div>

    <div class="card" style="padding:1.1rem 1.25rem">
        <div style="border-bottom:2px solid #d1d5db;padding-bottom:.5rem;margin-bottom:.4rem">
            <span style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:#6b7280">
                The messages themselves
            </span>
            <span style="font-size:.78rem;color:#9ca3af">&nbsp;— most recent <?= count($recent) ?></span>
        </div>
        <p style="font-size:.84rem;color:#6b7280;margin:.4rem 0 .9rem">
            For when it matters which ones were lost — a quote nobody received reads the same
            as a quote nobody answered.
        </p>
        <table style="width:100%;border-collapse:collapse">
            <?php foreach ($recent as $mfR): ?>
                <?php $td = 'padding:.55rem .5rem;border-bottom:1px solid #f3f4f6;vertical-align:top'; ?>
                <tr>
                    <td style="<?= $td ?>;width:11rem;font-size:.8rem;color:#9ca3af">
                        <?= e(mfWhen($mfR['created_at'])) ?>
                    </td>
                    <td style="<?= $td ?>;width:8rem">
                        <?= mfBadge((string)$mfR['event'], (string)($mfR['bounce_type'] ?? '')) ?>
                    </td>
                    <td style="<?= $td ?>;font-size:.88rem">
                        <?= e($mfR['subject'] ?: 'No subject recorded') ?>
                        <div style="font-size:.78rem;color:#9ca3af"><?= e($mfR['recipient'] ?: 'no address') ?></div>
                    </td>
                    <td style="<?= $td ?>;width:34%;font-size:.78rem;color:#6b7280">
                        <?= e(str_limit((string)($mfR['reason'] ?? ''), 160) ?: '—') ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>

<?php endif; ?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
