<?php ob_start();
$editing = !empty($item);
?>

<div class="page-header">
    <div class="page-header__left">
        <a href="/admin/payment-terms" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Payment Type
        </a>
        <h1 class="page-title"><?= $editing ? 'Edit Payment Type' : 'Add Payment Type' ?></h1>
    </div>
</div>

<div class="card" style="max-width:520px;padding:1.5rem">
    <form method="post" action="<?= $editing ? '/admin/payment-terms/' . (int)$item['id'] . '/edit' : '/admin/payment-terms' ?>">
    <?= csrf_field() ?>
        <div style="margin-bottom:1rem">
            <?= admLbl('Name') ?>
            <input type="text" name="name" required maxlength="50"
                value="<?= e($item['name'] ?? '') ?>"
                style="<?= admInp() ?>">
        </div>
        <div style="margin-bottom:1rem">
            <?= admLbl('Days Due') ?>
            <input type="number" name="days_due" min="0" max="365"
                value="<?= (int)($item['days_due'] ?? 0) ?>"
                style="<?= admInp() ?>;width:120px">
            <div style="font-size:.8rem;color:#6b7280;margin-top:.3rem">How long the customer has to pay. Use 0 for anything paid up front or on receipt &mdash; Cash, Prepaid, Samples, a card.</div>
        </div>
        <div style="margin-bottom:1rem">
            <?= admLbl('Must be paid before shipping') ?>
            <select name="is_credit_card" style="<?= admInp() ?>;width:auto">
                <option value="0" <?= !($item['is_credit_card'] ?? 0) ? 'selected' : '' ?>>No</option>
                <option value="1" <?= ($item['is_credit_card'] ?? 0) ? 'selected' : '' ?>>Yes</option>
            </select>
            <div style="font-size:.8rem;color:#6b7280;margin-top:.3rem">
                Yes means an order on this payment type cannot be released to the warehouse
                until the money is in. That is the credit card rule; leave it No for anything
                billed after the goods leave.
            </div>
        </div>
        <?php if ($editing): ?>
        <div style="margin-bottom:1.5rem">
            <?= admLbl('Status') ?>
            <select name="is_active" style="<?= admInp() ?>;width:auto">
                <option value="1" <?= ($item['is_active'] ?? 1) ? 'selected' : '' ?>>Active</option>
                <option value="0" <?= !($item['is_active'] ?? 1) ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <?php endif; ?>
        <div style="display:flex;gap:.75rem">
            <button type="submit" class="btn btn--primary">Save</button>
            <a href="/admin/payment-terms" class="btn btn--secondary">Cancel</a>
        </div>
    </form>
</div>

<?php
function admInp(): string {
    return 'width:100%;padding:.75rem .75rem;font-size:.95rem;font-family:inherit;background:#fff;border:1px solid #d1d5db;border-radius:6px;box-sizing:border-box';
}
function admLbl(string $label): string {
    return '<div style="font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem">' . $label . '</div>';
}
?>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
