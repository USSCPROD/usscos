<?php ob_start();

use App\Services\Web\DamageClaim;

/**
 * A customer reporting a damaged or wrong delivery.
 *
 * Written for somebody standing next to a broken pallet with a phone in their hand, so:
 * few questions, photographs first-class, and nothing required that they would have to
 * go and look up.
 */
$orders = $orders ?? [];
?>

<div class="wrap sec" style="max-width:46rem">
    <h1 style="margin:0 0 .4rem;font-size:1.9rem;letter-spacing:-.025em">Report a problem</h1>

    <?php if (!empty($sent)): ?>
        <div style="border:1px solid #bbf7d0;background:#f0fdf4;color:#166534;border-radius:10px;padding:1.25rem;margin:1rem 0">
            <strong>Thank you — we have it.</strong>
            <p style="margin:.4rem 0 0;font-size:.92rem">
                Somebody will be in touch. If it is urgent, call
                <a href="tel:18002787473">1-800-278-7473</a> and quote your order number.
            </p>
        </div>
        <p><a href="/account">Back to my account</a></p>

    <?php elseif (empty($linked)): ?>
        <?php /* No customer record behind this sign-in means nothing to attach a claim
                 to. Say so here rather than letting the form fail on submit. */ ?>
        <div class="alert" style="background:#fffbeb;border:1px solid #fde68a;color:#92400e;margin:1rem 0">
            Your sign-in is not connected to your account with us yet, so we cannot file this
            against your orders. Please call <a href="tel:18002787473">1-800-278-7473</a> or
            email <a href="mailto:sales@usscproducts.com">sales@usscproducts.com</a> and we will
            sort it out the same day.
        </div>
        <p><a href="/account">Back to my account</a></p>

    <?php else: ?>
        <p style="margin:0 0 1.5rem;color:var(--mut);max-width:60ch">
            Damaged on arrival, something missing, or the wrong thing in the box — tell us here.
            <strong>Photographs help most</strong>, especially of the packaging and the label.
        </p>

        <?php if (!empty($error)): ?>
            <div class="alert" style="background:#fef2f2;border:1px solid #fecaca;color:#991b1b;margin-bottom:1rem">
                <?= e($error) ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="/account/problem" enctype="multipart/form-data"
              style="border:1px solid var(--line);border-radius:10px;padding:1.5rem;background:#fff">
            <?= csrf_field() ?>

            <label class="fl" for="dc-kind">What went wrong?</label>
            <select class="fi" id="dc-kind" name="kind" style="max-width:26rem">
                <?php /* $kindKey/$kindLabel, never $val — a foreach key that shadows a
                         helper's name is the fault recorded in CLAUDE.md. */ ?>
                <?php foreach (DamageClaim::KINDS as $kindKey => $kindLabel): ?>
                    <option value="<?= e($kindKey) ?>"><?= e($kindLabel) ?></option>
                <?php endforeach; ?>
            </select>

            <label class="fl" for="dc-order" style="margin-top:1rem">Which delivery?</label>
            <?php if ($orders): ?>
                <?php /* Orders AND invoices: the customer recognises the paperwork that
                         came with the delivery, not our internal record of it. */ ?>
                <select class="fi" id="dc-order" name="reference" style="max-width:26rem">
                    <option value="">— I'm not sure —</option>
                    <?php foreach ($orders as $o): ?>
                        <option value="<?= e((string)$o['kind']) ?>:<?= (int)$o['id'] ?>">
                            <?= $o['kind'] === 'invoice' ? 'Invoice ' : 'Order ' ?><?= e((string)$o['number']) ?>
                            <?= !empty($o['dated']) ? ' — ' . e(date('M j, Y', strtotime((string)$o['dated']))) : '' ?>
                            <?= isset($o['total_amount']) ? ' — ' . money((float)$o['total_amount']) : '' ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <p class="text-muted" style="margin:.2rem 0 .4rem;font-size:.86rem">
                    We cannot see any recent orders on your account, so just tell us what you can.
                </p>
            <?php endif; ?>

            <?php /* Always offered, even with the dropdown above: their PO number or
                     "the pallet that came Tuesday" is often the thing they actually
                     know, and a form that will not take it gets abandoned. */ ?>
            <input class="fi" name="order_reference" style="max-width:26rem;margin-top:.4rem"
                   placeholder="Or your PO number / when it arrived">

            <label class="fl" for="dc-detail" style="margin-top:1rem">What happened?</label>
            <textarea class="fi" id="dc-detail" name="detail" rows="5" required maxlength="4000"
                      placeholder="How many were damaged, what the packaging looked like, anything the driver said."></textarea>

            <label class="fl" for="dc-batch" style="margin-top:1rem">
                Batch or lot number <span style="font-weight:400;color:var(--mut)">(off the label, if you can see it)</span>
            </label>
            <input class="fi" id="dc-batch" name="batch_lot" style="max-width:18rem">

            <label class="fl" for="dc-photos" style="margin-top:1rem">
                Photographs
                <span style="font-weight:400;color:var(--mut)">
                    (up to <?= DamageClaim::PHOTO_COUNT ?>, straight from your phone is fine)
                </span>
            </label>
            <input id="dc-photos" name="photos[]" type="file" multiple
                   accept="image/*" capture="environment"
                   style="font:inherit;font-size:.88rem">
            <p class="text-muted" style="margin:.35rem 0 0;font-size:.82rem">
                The packaging, the label and the damage itself are the three that settle a
                freight claim fastest.
            </p>

            <button class="b b-p" type="submit" style="margin-top:1.25rem">Send this to us</button>
        </form>
    <?php endif; ?>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/site.php';
