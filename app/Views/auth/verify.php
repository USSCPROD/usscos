<?php
ob_start();
$errors = \App\Core\Session::getFlash('errors', []);
?>
<div class="auth-card">
    <div class="auth-card__header">
        <div class="auth-logo">
            <span class="auth-logo__text">USSCOS</span>
        </div>
        <h1 class="auth-card__title">One more step</h1>
        <p class="auth-card__subtitle">Open your authenticator app and type the six digits it shows.</p>
    </div>

    <?php if (!empty($errors)): ?>
        <div class="alert alert--error">
            <?php foreach ($errors as $fieldErrors): ?>
                <?php foreach ((array) $fieldErrors as $error): ?>
                    <p><?= e($error) ?></p>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <form method="POST" action="/login/verify" class="auth-form" novalidate>
        <?= csrf_field() ?>

        <div class="form-group">
            <label for="code" class="form-label">Code</label>
            <!--
                inputmode numeric but type text: a recovery code goes in this same box,
                and a number keypad that refuses letters would strand anyone using one.
                one-time-code lets a phone offer the code it just received.
            -->
            <input
                type="text"
                id="code"
                name="code"
                class="form-input"
                inputmode="numeric"
                autocomplete="one-time-code"
                autocapitalize="characters"
                autocorrect="off"
                spellcheck="false"
                style="letter-spacing:.18em;font-size:1.15rem"
                autofocus
                required
            >
            <p class="text-muted" style="margin-top:.4rem;font-size:.85rem">
                Phone lost or wiped? Type one of your recovery codes instead.
            </p>
        </div>

        <button type="submit" class="btn btn--primary" style="width:100%">Sign in</button>
    </form>

    <p style="text-align:center;margin-top:1rem">
        <a href="/login" style="color:#0A3D91">Start again</a>
    </p>
</div>
<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/auth.php';
