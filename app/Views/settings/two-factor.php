<?php ob_start(); ?>
<?php
$inp = 'width:100%;padding:.5rem .65rem;font-size:.9rem;font-family:inherit;border:1px solid #d1d5db;'
     . 'border-radius:5px;box-sizing:border-box;background:#fff;color:#111';
$mono = 'font-family:ui-monospace,SFMono-Regular,Menlo,monospace';

$error   = \App\Core\Session::getFlash('error');
$success = \App\Core\Session::getFlash('success');
$uri     = $secret ? \App\Controllers\TwoFactorController::uriFor($user, $secret) : '';
// Rendered here rather than in the controller only because it is presentation; the
// library itself is wrapped in QrSvg so this is the one line that would change.
$qr      = $uri !== '' ? \App\Services\QrSvg::render($uri) : '';
?>

<div class="page-header">
    <div class="page-header__left">
        <h1 class="page-title" style="margin:0">Two-step sign-in</h1>
        <p class="page-subtitle" style="margin:.25rem 0 0">
            A six-digit code from your phone, on top of your password. It is the only thing
            that still helps if your password turns up in somebody else's breach.
        </p>
    </div>
</div>

<?php if ($error): ?>
    <div class="alert alert--error" style="max-width:620px"><?= e($error) ?></div>
<?php endif; ?>
<?php if ($success): ?>
    <div class="alert alert--success" style="max-width:620px"><?= e($success) ?></div>
<?php endif; ?>

<?php if (!empty($codes)): ?>
    <!--
        Shown exactly once. They are stored hashed, so this page is the only place they
        will ever exist in readable form - there is no "show them again" to build.
    -->
    <div class="card" style="max-width:620px;padding:1.5rem;margin-bottom:1rem;border:2px solid #b45309">
        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#b45309;margin-bottom:.6rem">
            Recovery codes — written down now, or not at all
        </div>
        <p style="margin:0 0 .9rem;font-size:.9rem;color:#374151">
            Each works once, in place of the code from your phone. Print this or write them
            somewhere that is not the phone. You will not be shown them again.
        </p>
        <table style="width:100%;border-collapse:collapse">
            <?php foreach (array_chunk($codes, 2) as $pair): ?>
                <tr>
                    <?php foreach ($pair as $code): ?>
                        <td style="padding:.3rem 0;<?= $mono ?>;font-size:1rem;letter-spacing:.06em"><?= e($code) ?></td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </table>
    </div>
<?php endif; ?>

<?php if ($secret && !$enabled): ?>
    <div class="card" style="max-width:620px;padding:1.5rem">
        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.9rem">
            Step 1 — add the account to your phone
        </div>
        <p style="margin:0 0 1rem;font-size:.9rem;color:#374151">
            In Microsoft Authenticator choose <strong>Other account</strong>; in Google
            Authenticator, <strong>Scan a QR code</strong>. Then point the phone at this:
        </p>

        <table style="border-collapse:collapse"><tr>
            <!--
                White background forced, and not inherited. A QR is read as dark-on-light;
                under a dark theme an inherited background would invert it and a phone
                would simply never see it. Same reason there is no CSS filter on it.
            -->
            <td style="background:#fff;padding:10px;border:1px solid #e5e7eb;border-radius:8px;vertical-align:top">
                <?php if ($qr !== ''): ?>
                    <?= $qr ?>
                <?php else: ?>
                    <div style="width:210px;height:210px;display:table-cell;vertical-align:middle;text-align:center;color:#6b7280;font-size:.85rem">
                        The code could not be drawn.<br>Type the key instead.
                    </div>
                <?php endif; ?>
            </td>
            <td style="padding-left:1.1rem;vertical-align:top">
                <p style="margin:0 0 .4rem;font-size:.85rem;color:#6b7280">
                    Nothing to scan with? Choose <strong>enter a key manually</strong> in the
                    app and type this instead:
                </p>
                <div style="padding:.6rem .7rem;background:#f9fafb;border:1px solid #e5e7eb;border-radius:5px;<?= $mono ?>;font-size:1rem;letter-spacing:.08em;word-break:break-all">
                    <?= e(\App\Services\Totp::spaced($secret)) ?>
                </div>
                <p style="margin:.6rem 0 0;font-size:.85rem;color:#6b7280">
                    Account name <strong><?= e($user['email']) ?></strong>, type
                    <strong>time based</strong>. Reading this page on the phone itself?
                    <a href="<?= e($uri) ?>" style="color:#0A3D91">This link</a> fills it in
                    without any typing.
                </p>
            </td>
        </tr></table>

        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin:1.4rem 0 .9rem">
            Step 2 — prove it works
        </div>
        <form method="POST" action="/settings/two-factor/confirm">
            <?= csrf_field() ?>
            <p style="margin:0 0 .6rem;font-size:.9rem;color:#374151">
                Type the six digits the app is showing now. Nothing changes about your sign-in
                until this works.
            </p>
            <input type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                   autocapitalize="off" autocorrect="off" spellcheck="false" required autofocus
                   style="<?= $inp ?>;<?= $mono ?>;letter-spacing:.2em;max-width:200px">
            <div style="margin-top:.9rem">
                <button type="submit" class="btn btn--primary">Turn it on</button>
                <a href="/settings/profile" class="btn btn--secondary">Cancel</a>
            </div>
        </form>

        <!--
            Starting again throws the key above away. It is a button of its own, with a
            warning, because doing it silently on a page refresh is what made "the code
            doesn't work" impossible to diagnose the first time round.
        -->
        <div style="border-top:1px solid #e5e7eb;margin-top:1.4rem;padding-top:1rem">
            <p style="margin:0 0 .6rem;font-size:.85rem;color:#6b7280">
                Phone showing a code that keeps being refused? The entry on your phone and
                the key above may have drifted apart. Start again, delete the old USSCOS
                entry from your phone, and add the new key.
            </p>
            <form method="POST" action="/settings/two-factor/begin"
                  onsubmit="return confirm('Start again with a new key? The entry already on your phone will stop working.')">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn--secondary btn--sm">Start again with a new key</button>
            </form>
        </div>
    </div>

<?php elseif ($enabled): ?>
    <div class="card" style="max-width:620px;padding:1.5rem">
        <p style="margin:0 0 1rem;font-size:.95rem">
            <span class="badge badge--success">On</span>
            Signing in asks for a code after your password.
        </p>
        <p style="margin:0 0 1.2rem;font-size:.9rem;color:<?= $left <= 2 ? '#b45309' : '#6b7280' ?>">
            <?= (int)$left ?> recovery <?= $left === 1 ? 'code' : 'codes' ?> left.
            <?php if ($left <= 2): ?>
                That is close enough to none to be worth replacing.
            <?php endif; ?>
        </p>

        <form method="POST" action="/settings/two-factor/codes" style="margin-bottom:1.4rem">
            <?= csrf_field() ?>
            <label style="display:block;font-size:.85rem;color:#6b7280;margin-bottom:.3rem">Your password</label>
            <input type="password" name="password" autocomplete="current-password" required
                   style="<?= $inp ?>;max-width:280px">
            <div style="margin-top:.7rem">
                <button type="submit" class="btn btn--secondary btn--sm">New recovery codes</button>
            </div>
        </form>

        <form method="POST" action="/settings/two-factor/disable"
              onsubmit="return confirm('Turn two-step sign-in off? Your password becomes the only thing protecting this account.')"
              style="border-top:1px solid #e5e7eb;padding-top:1.2rem">
            <?= csrf_field() ?>
            <label style="display:block;font-size:.85rem;color:#6b7280;margin-bottom:.3rem">Your password</label>
            <input type="password" name="password" autocomplete="current-password" required
                   style="<?= $inp ?>;max-width:280px">
            <div style="margin-top:.7rem">
                <button type="submit" class="btn btn--sm" style="background:#b91c1c;color:#fff">Turn it off</button>
            </div>
        </form>
    </div>

<?php else: ?>
    <div class="card" style="max-width:620px;padding:1.5rem">
        <p style="margin:0 0 1rem;font-size:.95rem">
            <span class="badge badge--neutral">Off</span>
            Your password is the only thing protecting this account.
        </p>
        <p style="margin:0 0 1.2rem;font-size:.9rem;color:#374151">
            You will need a phone with an authenticator app on it, and somewhere to write
            down ten recovery codes for the day that phone is lost or wiped.
        </p>
        <form method="POST" action="/settings/two-factor/begin">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn--primary">Set it up</button>
        </form>
    </div>
<?php endif; ?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
