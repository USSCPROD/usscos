<?php ob_start();

/*
 * A distributor login with no customer record behind it.
 *
 * Shown as the misconfiguration it is. An empty order list would read as "you have never
 * ordered from us" - which an outside company might well believe, and then ring up
 * about.
 */
?>

<div class="page-header">
    <h1 class="page-title">My Orders</h1>
</div>

<div class="alert" style="border:1px solid #fcd34d;background:#fffbeb;color:#92400e">
    <strong>This login isn't linked to an account yet.</strong>
    <p style="margin:.4rem 0 0">
        Your orders are here, but nobody has told the system which account this sign-in
        belongs to — so it can't show them. Ring us and we'll put it right in a minute.
    </p>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
