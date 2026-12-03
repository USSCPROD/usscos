<?php ob_start(); ?>
<?php
/**
 * The counter, as Hannah already works it.
 *
 * Chip, 3 Dec 2026: "Customer comes in, goes to Hannah, she makes them sign and takes
 * payment if needed. She prints out the receipt, grabs his stuff and that order is
 * complete."
 *
 * So this screen is those steps in that order, on one page: what is waiting, what is
 * owed, who is taking it, and then one button that invoices it and opens the receipt to
 * print. It is deliberately not a workflow — she has a customer in front of her, and a
 * sequence of screens is a sequence of chances to be interrupted halfway.
 */

$coLbl = 'font-size:.7rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem';
$coInp = 'width:100%;padding:.7rem .75rem;font-size:1rem;font-family:inherit;background:#fff;border:1px solid #d1d5db;border-radius:6px;box-sizing:border-box';

$coDue  = (float)($balance ?? 0);
$coPaid = $coDue <= 0.005;
?>

<div class="page-header">
    <div class="page-header__left">
        <a href="/shipping" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Shipping Queue
        </a>
        <h1 class="page-title" style="margin:.25rem 0 0">
            Collection — SO #<?= e($order['so_number']) ?>
            <span style="font-weight:400;color:#6b7280"> — <?= e($order['company_name']) ?></span>
        </h1>
    </div>
</div>

<?php if (!empty($collected)): ?>
    <?php /* Already handed over. Said loudly, because the second most likely reason
             somebody is on this screen is that they are about to do it twice. */ ?>
    <div class="alert" style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;padding:1rem 1.15rem;margin-bottom:1.25rem">
        <strong>Already collected.</strong>
        Taken by <strong><?= e($order['collected_by_name']) ?></strong>
        on <?= date('M j, Y \a\t g:ia', strtotime((string)$order['collected_at'])) ?><?php
        if (!empty($order['served_first'])): ?>, handed over by <?= e(trim($order['served_first'] . ' ' . $order['served_last'])) ?><?php endif; ?>.
        <?php if (!empty($invoice)): ?>
            <div style="margin-top:.6rem">
                <a href="/invoices/<?= (int)$invoice['id'] ?>/print" target="_blank" class="btn btn--secondary btn--sm">
                    Print the receipt again
                </a>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<?php if (($blockReason ?? null) !== null): ?>
    <div class="alert" style="background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c;padding:1rem 1.15rem;margin-bottom:1.25rem">
        <strong>Not ready to hand over.</strong> <?= e($blockReason) ?>
    </div>
<?php endif; ?>

<table style="width:100%;border-collapse:collapse">
<tr>
<td style="vertical-align:top;width:58%;padding-right:1.25rem">

    <!-- What is waiting for them -->
    <div class="card" style="padding:0;margin-bottom:1.25rem">
        <div style="padding:.85rem 1.1rem;border-bottom:1px solid #e5e7eb;font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280">
            In the collection area
        </div>
        <table style="width:100%;border-collapse:collapse">
            <?php if (empty($lines)): ?>
                <tr><td style="padding:1.5rem;text-align:center;color:#9ca3af">
                    Nothing has been pulled for this order yet.
                </td></tr>
            <?php else: ?>
                <?php foreach ($lines as $li): ?>
                    <?php
                    $coPulled = max(0.0, (float)$li['qty_packed'] - (float)($li['qty_shipped'] ?? 0));
                    $coShort  = $coPulled + 0.0001 < (float)$li['qty_ordered'] - (float)($li['qty_shipped'] ?? 0);
                    ?>
                    <tr style="border-bottom:1px solid #f3f4f6">
                        <td style="padding:.7rem 1.1rem">
                            <div style="font-weight:600"><?= e($li['product_name'] ?? $li['description'] ?? 'Item') ?></div>
                            <div style="font-size:.8rem;color:#6b7280;font-family:monospace"><?= e($li['sku'] ?? $li['quickbooks_item'] ?? '') ?></div>
                        </td>
                        <td style="padding:.7rem 1.1rem;text-align:right;white-space:nowrap">
                            <span style="font-size:1.1rem;font-weight:700"><?= rtrim(rtrim(number_format($coPulled, 2), '0'), '.') ?></span>
                            <span style="font-size:.8rem;color:#6b7280"> of <?= rtrim(rtrim(number_format((float)$li['qty_ordered'], 2), '0'), '.') ?></span>
                            <?php if ($coShort): ?>
                                <div style="font-size:.75rem;color:#b45309">short — the rest stays on the order</div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
        </table>
    </div>

    <?php if (!$coPaid && empty($collected)): ?>
        <!-- Payment, because she takes it before anything leaves -->
        <div class="card" style="padding:1.25rem;margin-bottom:1.25rem;border:1px solid #fcd34d;background:#fffbeb">
            <div style="<?= $coLbl ?>;color:#92400e">Take payment first</div>
            <div style="font-size:1.4rem;font-weight:700;color:#92400e;margin-bottom:.9rem">
                <?= e(money($coDue)) ?> due
            </div>
            <form method="POST" action="/sales-orders/<?= (int)$order['id'] ?>/payment">
                <?= csrf_field() ?>
                <input type="hidden" name="return_to" value="/shipping/<?= (int)$order['id'] ?>/collect">
                <table style="width:100%;border-collapse:separate;border-spacing:0 .6rem">
                    <tr>
                        <td style="width:40%;padding-right:.6rem">
                            <div style="<?= $coLbl ?>">Method</div>
                            <select name="payment_method" style="<?= $coInp ?>">
                                <option value="credit_card">Credit card</option>
                                <option value="check">Check</option>
                                <option value="cash">Cash</option>
                                <option value="ach">ACH</option>
                                <option value="other">Other</option>
                            </select>
                        </td>
                        <td style="width:30%;padding-right:.6rem">
                            <div style="<?= $coLbl ?>">Reference</div>
                            <input type="text" name="payment_reference" maxlength="60" placeholder="Check no." style="<?= $coInp ?>">
                        </td>
                        <td style="width:30%">
                            <div style="<?= $coLbl ?>">Amount</div>
                            <input type="number" name="payment_amount" step="0.01" min="0"
                                   value="<?= number_format($coDue, 2, '.', '') ?>" style="<?= $coInp ?>">
                        </td>
                    </tr>
                </table>
                <button type="submit" class="btn btn--primary" style="margin-top:.4rem">Record payment</button>
            </form>
        </div>
    <?php endif; ?>

</td>
<td style="vertical-align:top;width:42%">

    <!-- Who is taking it -->
    <div class="card" style="padding:1.25rem">
        <div style="<?= $coLbl ?>">Who is collecting</div>

        <?php if (!empty($collected)): ?>
            <div style="font-size:1.05rem;font-weight:600"><?= e($order['collected_by_name']) ?></div>
        <?php else: ?>
            <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/collect" id="collectForm">
                <?= csrf_field() ?>
                <input type="text" name="collected_by_name" required maxlength="120" autofocus
                       placeholder="Name of the person taking it"
                       style="<?= $coInp ?>;font-size:1.05rem">

                <?php /* Said plainly. Whoever the customer sent is usually in none of
                         our tables — a driver, a foreman, a son — so this is free text
                         rather than a list she would have to pick the nearest wrong
                         answer from. */ ?>
                <p style="margin:.5rem 0 1rem;font-size:.82rem;color:#6b7280">
                    Whoever is standing there — they do not have to be on the account.
                    They still sign the printed receipt; this is so the order itself says
                    who took it.
                </p>

                <?php if (($blockReason ?? null) !== null): ?>
                    <button type="button" class="btn btn--secondary" disabled
                            style="width:100%;padding:.9rem;font-size:1.05rem;opacity:.6;cursor:not-allowed">
                        <?= e($blockLabel ?? 'Not ready') ?>
                    </button>
                <?php else: ?>
                    <button type="submit" class="btn btn--primary"
                            style="width:100%;padding:.9rem;font-size:1.05rem">
                        Hand over &amp; print receipt
                    </button>
                    <p style="margin:.6rem 0 0;font-size:.82rem;color:#6b7280">
                        Invoices what is in the collection area, records who took it, and
                        opens the receipt to print. The order is finished after this.
                    </p>
                <?php endif; ?>
            </form>
        <?php endif; ?>
    </div>

    <?php if (empty($collected) && !empty($lines)): ?>
        <?php
        $coPulledAny = 0.0;

        foreach ($lines as $li) {
            $coPulledAny += max(0.0, (float)$li['qty_packed'] - (float)($li['qty_shipped'] ?? 0));
        }
        ?>
        <?php if ($coPulledAny > 0.0001): ?>
            <?php /* The other ending. They cancelled on the phone, or simply never came
                     — and the goods are standing here counted as gone. Nothing gets
                     scanned back in: the system made those movements and reverses them
                     itself. */ ?>
            <div style="margin-top:1rem;padding:0 .25rem">
                <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/unpull">
                    <?= csrf_field() ?>
                    <button type="submit" class="btn btn--secondary btn--sm"
                            onclick="return confirm('Put this order back on the rack? The stock goes straight back into the count — nothing to scan.')">
                        Not collecting — put it back
                    </button>
                    <p style="margin:.45rem 0 0;font-size:.8rem;color:#6b7280">
                        Returns it to stock and clears the pull. The order stays open, so
                        it can be pulled again when they do come. Nothing to scan back in.
                    </p>
                </form>
            </div>
        <?php endif; ?>
    <?php endif; ?>

    <div style="margin-top:1rem;font-size:.85rem;color:#6b7280;padding:0 .25rem">
        <div><strong>Order total</strong> <?= e(money((float)($order['total_amount'] ?? 0))) ?></div>
        <div style="margin-top:.2rem">
            <strong>Balance</strong>
            <?= $coPaid ? 'paid in full' : e(money($coDue)) . ' due' ?>
        </div>
        <?php if (!empty($order['payment_term_name'])): ?>
            <div style="margin-top:.2rem"><strong>Payment type</strong> <?= e($order['payment_term_name']) ?></div>
        <?php endif; ?>
    </div>

</td>
</tr>
</table>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
