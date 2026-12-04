<?php ob_start(); ?>
<?php
$editing = !empty($item);
$old     = $old ?? [];
$val     = fn(string $k) => e($item[$k] ?? $old[$k] ?? '');

/*
 * The account a distributor login belongs to, for the picker below. The id is what gets
 * saved; the name is passed in by the controller purely so whoever is editing can see
 * which of 41,000 customers is currently attached.
 */
$portalCustomerId   = (int)($item['customer_id'] ?? $old['customer_id'] ?? 0);
$portalCustomerName = (string)($portalCustomerName ?? '');
?>
<?php if (!empty($error)): ?>
<div style="background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c;padding:.85rem 1.1rem;border-radius:7px;margin-bottom:1.1rem;font-size:.95rem">
    <?= e($error) ?>
</div>
<?php endif; ?>
<?php
$roles = [
    'owner'       => 'Owner — Full access',
    'admin'       => 'Admin — Full access (no owner mgmt)',
    'bookkeeper'  => 'Bookkeeper — Invoices, payments, reports',
    'manager'     => 'Manager — Sales, customers, products',
    'employee'    => 'Employee — Create SOs and invoices',
    'shipping'    => 'Shipping — Inventory adjustments + fulfillment',
    'warehouse'   => 'Warehouse — Pull list, shipping and receiving only',
    'rep'         => 'Sales Rep — Rep portal, assigned customers',
    'distributor' => 'Distributor — Distributor portal',
    'readonly'    => 'Read Only — View only',
];
$repRoles = ['rep', 'distributor'];
?>

<div class="page-header">
    <div class="page-header__left">
        <div style="font-size:.85rem;color:var(--color-text-muted);margin-bottom:.25rem">
            <a href="/admin/users" style="color:inherit">Users</a> &rsaquo; <?= $editing ? 'Edit' : 'Add User' ?>
        </div>
        <h1 class="page-title" style="margin:0"><?= $editing ? 'Edit ' . e($item['first_name'] . ' ' . $item['last_name']) : 'Add User' ?></h1>
    </div>
</div>

<form method="POST" action="<?= $editing ? '/admin/users/' . (int)$item['id'] . '/edit' : '/admin/users' ?>"
      style="max-width:640px">
    <?= csrf_field() ?>

    <div class="card" style="padding:1.5rem;margin-bottom:1.25rem">
        <fieldset><legend>Company access</legend>
        <?php $selectedCompanies = $old['company_access'] ?? \App\Services\CompanyAccess::allowed($item ?: []); ?>
        <?php foreach (\App\Services\CompanyAccess::COMPANIES as $companyKey => $companyName): ?>
        <label style="display:block;margin:.5rem 0"><input type="checkbox" name="company_access[]" value="<?= e($companyKey) ?>" <?= in_array($companyKey, $selectedCompanies, true) ? 'checked' : '' ?>> <?= e($companyName) ?></label>
        <?php endforeach; ?>
        <p>Select one or both. Technical Coatings transaction screens are pending setup. The role below applies to all selected companies.</p>
        </fieldset>
    </div>
    <div class="card" style="padding:1.5rem;margin-bottom:1.25rem">
        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--color-text-muted);margin-bottom:1rem">Personal Info</div>

        <table style="width:100%;border-collapse:collapse">
            <tr>
                <td style="padding:0 .5rem .9rem 0;width:50%;vertical-align:top">
                    <label class="label">First Name <span style="color:var(--color-danger)">*</span></label>
                    <input type="text" name="first_name" required maxlength="100"
                           value="<?= $val('first_name') ?>" class="input" style="width:100%">
                </td>
                <td style="padding:0 0 .9rem .5rem;width:50%;vertical-align:top">
                    <label class="label">Last Name <span style="color:var(--color-danger)">*</span></label>
                    <input type="text" name="last_name" required maxlength="100"
                           value="<?= $val('last_name') ?>" class="input" style="width:100%">
                </td>
            </tr>
            <tr>
                <td style="padding:0 .5rem .9rem 0;vertical-align:top">
                    <label class="label">Email <span style="color:var(--color-danger)">*</span></label>
                    <input type="email" name="email" required maxlength="255"
                           value="<?= $val('email') ?>" class="input" style="width:100%">
                </td>
                <td style="padding:0 0 .9rem .5rem;vertical-align:top">
                    <label class="label">Phone</label>
                    <input type="text" name="phone" maxlength="30"
                           value="<?= $val('phone') ?>" class="input" style="width:100%">
                </td>
            </tr>
            <tr>
                <td colspan="2" style="padding:0 0 .9rem 0;vertical-align:top">
                    <label class="label">Job Title</label>
                    <input type="text" name="title" maxlength="100"
                           value="<?= $val('title') ?>" class="input" style="width:100%"
                           placeholder="e.g. Sales Manager, Bookkeeper">
                </td>
            </tr>
        </table>
    </div>

    <div class="card" style="padding:1.5rem;margin-bottom:1.25rem">
        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--color-text-muted);margin-bottom:1rem">Access &amp; Role</div>

        <div style="margin-bottom:.9rem">
            <label class="label">Role <span style="color:var(--color-danger)">*</span></label>
            <select name="role" id="roleSelect" class="input" style="width:100%" onchange="toggleRepFields()">
                <?php // NB: do not name the loop variable $val — it would clobber the $val() closure above.
                foreach ($roles as $roleKey => $roleLabel): ?>
                    <option value="<?= $roleKey ?>" <?= ($item['role'] ?? $old['role'] ?? 'employee') === $roleKey ? 'selected' : '' ?>>
                        <?= e($roleLabel) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <div style="margin-bottom:.9rem">
            <label class="label">Department</label>
            <select name="department_id" class="input" style="width:100%">
                <option value="">— None —</option>
                <?php foreach ($departments as $dept): ?>
                    <option value="<?= (int)$dept['id'] ?>" <?= (int)($item['department_id'] ?? $old['department_id'] ?? 0) === (int)$dept['id'] ? 'selected' : '' ?>>
                        <?= e($dept['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>

        <?php /*
            Which account a distributor login IS. Chip, 4 Dec 2026: "They only will see
            their orders." That is this field - without it the portal has no idea whose
            orders to show, and shows none.

            A search box rather than a dropdown: there are 41,000 customer records, and a
            select element with all of them is unusable and slow to render.
        */ ?>
        <div id="distributorFields" style="display:none">
            <label class="label">Their account</label>
            <input type="text" id="portalCustomerSearch"
                   value="<?= e($portalCustomerName) ?>" class="input" style="width:100%"
                   placeholder="Start typing the distributor's company name"
                   autocomplete="off">
            <input type="hidden" name="customer_id" id="portalCustomerId"
                   value="<?= $portalCustomerId ?: '' ?>">
            <div id="portalCustomerResults"
                 style="display:none;border:1px solid #cbd5e1;border-top:0;border-radius:0 0 6px 6px;
                        max-height:220px;overflow:auto;background:#fff"></div>
            <p class="text-muted" style="font-size:.8rem;margin:.35rem 0 .9rem">
                The customer record they buy under. They see the orders on this account and
                nothing else in the system.
            </p>
        </div>

        <div id="repFields" style="display:none">
            <table style="width:100%;border-collapse:collapse">
                <tr>
                    <td style="padding:0 .5rem .9rem 0;width:50%;vertical-align:top">
                        <label class="label">Rep Code</label>
                        <input type="text" name="rep_code" maxlength="20"
                               value="<?= $val('rep_code') ?>" class="input" style="width:100%"
                               placeholder="e.g. JD01">
                    </td>
                    <td style="padding:0 0 .9rem .5rem;width:50%;vertical-align:top">
                        <label class="label">Commission Rate (%)</label>
                        <input type="number" name="commission_rate" step="0.01" min="0" max="100"
                               value="<?= $val('commission_rate') ?>" class="input" style="width:100%"
                               placeholder="e.g. 5.00">
                    </td>
                </tr>
            </table>
        </div>

        <?php if ($editing): ?>
        <div>
            <label class="label">Status</label>
            <select name="is_active" class="input" style="width:auto;min-width:160px">
                <option value="1" <?= ($item['is_active'] ?? 1) ? 'selected' : '' ?>>Active</option>
                <option value="0" <?= !($item['is_active'] ?? 1) ? 'selected' : '' ?>>Inactive</option>
            </select>
        </div>
        <?php endif; ?>
    </div>

    <div class="card" style="padding:1.5rem;margin-bottom:1.25rem">
        <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--color-text-muted);margin-bottom:1rem">
            <?= $editing ? 'Change Password' : 'Set Password' ?>
        </div>

        <div style="margin-bottom:.9rem">
            <label class="label">
                Password <?= $editing ? '<span class="text-muted" style="font-weight:400">(leave blank to keep current)</span>' : '<span style="color:var(--color-danger)">*</span>' ?>
            </label>
            <input type="password" name="password" <?= $editing ? '' : 'required' ?>
                   minlength="8" autocomplete="new-password"
                   class="input" style="width:100%;max-width:360px"
                   placeholder="<?= $editing ? 'Enter new password to change' : 'Minimum 8 characters' ?>">
        </div>
        <?php if (!$editing): ?>
        <div>
            <label class="label">Confirm Password <span style="color:var(--color-danger)">*</span></label>
            <input type="password" name="password_confirm" required minlength="8" autocomplete="new-password"
                   class="input" style="width:100%;max-width:360px" placeholder="Re-enter password">
        </div>
        <?php endif; ?>
    </div>

    <div style="display:flex;gap:.75rem">
        <button type="submit" class="btn btn--primary">
            <?= $editing ? 'Save Changes' : 'Create User' ?>
        </button>
        <a href="/admin/users" class="btn btn--secondary">Cancel</a>
    </div>

</form>

<?php
/*
 * Outside the form above on purpose - a form inside a form is not valid HTML and the
 * inner one silently never submits. This is its own form with its own password field.
 */
if ($editing && !empty($item['totp_confirmed_at']) && (int)$item['id'] !== \App\Core\Auth::id()):
?>
<div class="card" style="padding:1.5rem;margin-top:1.25rem;max-width:720px;border-left:4px solid #b45309">
    <div style="font-size:.75rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:var(--color-text-muted);margin-bottom:.8rem">
        Two-step sign-in
    </div>
    <p style="margin:0 0 .9rem;font-size:.9rem">
        <span class="badge badge--success">On</span>
        since <?= e(date('j F Y', strtotime((string)$item['totp_confirmed_at']))) ?>.
    </p>
    <p style="margin:0 0 1rem;font-size:.9rem;color:var(--color-text-muted)">
        Turn it off only when you are looking at the person and they have lost the phone.
        They will sign in with their password alone until they set it up again, this is
        written to the activity log, and they are emailed that it happened.
    </p>
    <form method="POST" action="/admin/users/<?= (int)$item['id'] ?>/two-factor/off"
          onsubmit="return confirm('Turn off two-step sign-in for this person? Their password becomes the only thing protecting the account.')">
        <?= csrf_field() ?>
        <label class="label">Your own password</label>
        <input type="password" name="password" required autocomplete="current-password"
               class="input" style="width:100%;max-width:360px">
        <div style="margin-top:.8rem">
            <button type="submit" class="btn btn--sm" style="background:#b91c1c;color:#fff">
                Turn off two-step sign-in
            </button>
        </div>
    </form>
</div>
<?php elseif ($editing && empty($item['totp_confirmed_at'])): ?>
<div class="card" style="padding:1.25rem 1.5rem;margin-top:1.25rem;max-width:720px">
    <span class="badge badge--neutral">Off</span>
    <span style="font-size:.9rem;color:var(--color-text-muted);margin-left:.4rem">
        Two-step sign-in. Only they can turn it on, from their own settings — it needs the
        phone in their hand.
    </span>
</div>
<?php endif; ?>

<script>
var repRoles = <?= json_encode($repRoles) ?>;
function toggleRepFields() {
    var role = document.getElementById('roleSelect').value;
    document.getElementById('repFields').style.display = repRoles.indexOf(role) !== -1 ? '' : 'none';
    document.getElementById('distributorFields').style.display = role === 'distributor' ? '' : 'none';
}
toggleRepFields();

/*
 * The account picker for a distributor login.
 *
 * Clearing the hidden id on every keystroke is deliberate. Typing over a chosen name
 * without picking a new one would otherwise save the OLD id under the NEW name - a
 * distributor looking at another company's orders, with a form that looked right.
 */
(function () {
    var box     = document.getElementById('portalCustomerSearch');
    var hidden  = document.getElementById('portalCustomerId');
    var results = document.getElementById('portalCustomerResults');

    if (!box) { return; }

    var timer = null;

    box.addEventListener('input', function () {
        hidden.value = '';
        clearTimeout(timer);

        var q = box.value.trim();

        if (q.length < 2) { results.style.display = 'none'; return; }

        timer = setTimeout(function () {
            fetch('/customers/autocomplete?q=' + encodeURIComponent(q))
                .then(function (r) { return r.json(); })
                .then(function (rows) {
                    results.innerHTML = '';

                    (rows || []).forEach(function (c) {
                        var name = c.company_name || c.display_name || ('#' + c.id);
                        var el = document.createElement('div');
                        el.textContent = name;
                        el.style.cssText = 'padding:.45rem .6rem;cursor:pointer';
                        el.onmouseover = function () { el.style.background = '#f1f5f9'; };
                        el.onmouseout  = function () { el.style.background = ''; };
                        el.onclick = function () {
                            box.value = name;
                            hidden.value = c.id;
                            results.style.display = 'none';
                        };
                        results.appendChild(el);
                    });

                    results.style.display = results.children.length ? '' : 'none';
                });
        }, 200);
    });
})();
</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
