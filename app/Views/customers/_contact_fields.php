<?php
/**
 * The fields of one contact, shared by the add form and every edit form on the page.
 *
 * Expects $ct (the contact row, or [] when adding) and $roleLabels.
 *
 * One copy because this view is rendered many times in a single request — once per
 * contact plus once for the add form — and a second copy would be a second place to
 * forget a field. The helper is guarded and uniquely named per the convention: two
 * views defining one function name in a request is fatal, and the page stops halfway.
 */
if (!function_exists('cfield')) {
    function cfield(array $ct, string $key): string
    {
        return e((string)($ct[$key] ?? ''));
    }
}

$ct         = $ct ?? [];
$roleLabels = $roleLabels ?? [];
?>
<table style="width:100%;border-collapse:collapse">
    <tr>
        <td style="width:50%;padding:.25rem .4rem .25rem 0;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">First name</label>
            <input class="form-input" name="first_name" required value="<?= cfield($ct, 'first_name') ?>">
        </td>
        <td style="width:50%;padding:.25rem 0 .25rem .4rem;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Last name</label>
            <input class="form-input" name="last_name" value="<?= cfield($ct, 'last_name') ?>">
        </td>
    </tr>
    <tr>
        <td style="padding:.25rem .4rem .25rem 0;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Job title</label>
            <input class="form-input" name="job_title" placeholder="Athletic Director, Buyer…" value="<?= cfield($ct, 'job_title') ?>">
        </td>
        <td style="padding:.25rem 0 .25rem .4rem;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Role here</label>
            <select class="form-input" name="contact_role">
                <option value="">— Select —</option>
                <?php
                /* $roleKey/$roleLabel, never $val: see CLAUDE.md on foreach keys that
                   shadow a helper's name. */
                foreach ($roleLabels as $roleKey => $roleLabel): ?>
                    <option value="<?= e($roleKey) ?>" <?= ($ct['contact_role'] ?? '') === $roleKey ? 'selected' : '' ?>>
                        <?= e($roleLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </td>
    </tr>
    <tr>
        <td style="padding:.25rem .4rem .25rem 0;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Email</label>
            <input class="form-input" name="email" type="email" value="<?= cfield($ct, 'email') ?>">
        </td>
        <td style="padding:.25rem 0 .25rem .4rem;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Mobile</label>
            <input class="form-input" name="mobile" value="<?= cfield($ct, 'mobile') ?>">
        </td>
    </tr>
    <tr>
        <td style="padding:.25rem .4rem .25rem 0;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Phone</label>
            <input class="form-input" name="phone" value="<?= cfield($ct, 'phone') ?>">
        </td>
        <td style="padding:.25rem 0 .25rem .4rem;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Extension</label>
            <input class="form-input" name="phone_ext" style="max-width:8rem" value="<?= cfield($ct, 'phone_ext') ?>">
        </td>
    </tr>
    <tr>
        <td colspan="2" style="padding:.25rem 0;vertical-align:top">
            <label class="form-label" style="font-size:.78rem">Notes <span style="font-weight:400;color:#9ca3af">(how to reach them, when they order, what they care about)</span></label>
            <textarea class="form-input" name="notes" rows="2" style="resize:vertical"><?= cfield($ct, 'notes') ?></textarea>
        </td>
    </tr>
    <tr>
        <td colspan="2" style="padding:.4rem 0 0">
            <label style="display:inline-flex;align-items:center;gap:.4rem;font-size:.85rem;cursor:pointer">
                <input type="checkbox" name="is_primary" value="1" <?= !empty($ct['is_primary']) ? 'checked' : '' ?>>
                Call this person first
            </label>
        </td>
    </tr>
</table>
