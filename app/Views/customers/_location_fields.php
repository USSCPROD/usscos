<?php
/**
 * The fields of one ship-to location, shared by the add form and every edit form.
 *
 * Rendered many times in one request — once per location plus once for the add form —
 * so the helper is guarded and uniquely named. Two views defining one function name in
 * a request is fatal and the page stops halfway.
 */
if (!function_exists('locfield')) {
    function locfield(array $loc, string $key): string
    {
        return e((string)($loc[$key] ?? ''));
    }
}

$loc = $loc ?? [];
?>
<div style="display:flex;flex-direction:column;gap:.35rem">
    <?php /* The name first, because it is what somebody picks from the dropdown on an
             order. An address with no name is a row of numbers to choose between. */ ?>
    <input class="form-input" name="label" required placeholder="Name it: North High, Store 412…" value="<?= locfield($loc, 'label') ?>">
    <input class="form-input" name="attn" placeholder="Attn (optional)" value="<?= locfield($loc, 'attn') ?>">
    <input class="form-input" name="address_1" placeholder="Address" value="<?= locfield($loc, 'address_1') ?>">
    <input class="form-input" name="address_2" placeholder="Address 2" value="<?= locfield($loc, 'address_2') ?>">

    <div style="display:grid;grid-template-columns:1fr 60px 90px;gap:.3rem">
        <input class="form-input" name="city" placeholder="City" value="<?= locfield($loc, 'city') ?>">
        <input class="form-input" name="state" placeholder="ST" value="<?= locfield($loc, 'state') ?>">
        <input class="form-input" name="postal_code" placeholder="Zip" value="<?= locfield($loc, 'postal_code') ?>">
    </div>

    <?php /* Free text, never a US-format check: Canada and overseas deliveries are
             normal here. Blank means US. */ ?>
    <input class="form-input" name="country" placeholder="Country (blank = US)" value="<?= locfield($loc, 'country') ?>">
    <input class="form-input" name="phone" placeholder="Phone at the dock" value="<?= locfield($loc, 'phone') ?>">

    <textarea class="form-input" name="notes" rows="2" style="resize:vertical"
              placeholder="Delivery instructions: box truck only, gate code, hours"><?= locfield($loc, 'notes') ?></textarea>

    <label style="display:inline-flex;align-items:center;gap:.4rem;font-size:.84rem;cursor:pointer">
        <input type="checkbox" name="is_default" value="1" <?= !empty($loc['is_default']) ? 'checked' : '' ?>>
        Offer this one first
    </label>
</div>
