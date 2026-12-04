<?php ob_start();

$tier = $customer['customer_type'] ?: 'Retail';

// Null, not 0: "no deal" and "0% off" are different things to show, and only one of them
// should put a green line on the page.
$accountPercent = ($customer['discount_percent'] ?? null) !== null
    ? (float)$customer['discount_percent']
    : null;
?>

<div class="page-header">
    <div class="page-header__left">
        <a href="/customers/<?= (int)$customer['id'] ?>" class="back-link">Back to <?= e($customer['company_name']) ?></a>
        <h1 class="page-title">Agreed pricing</h1>
    </div>
</div>

<p class="text-muted" style="margin:-.5rem 0 1.25rem;max-width:760px;font-size:.9rem">
    What <strong><?= e($customer['company_name']) ?></strong> pays on quotes and orders.
    Retail is the starting point; everything here is a way below it. A product with nothing
    agreed and no account discount is charged retail. Set a quantity to make a deal a volume
    break — the highest break the line qualifies for is the one that applies.
</p>

<!--
    Account-wide first, because it is the deal that covers the whole catalogue and the one
    most likely to be the whole story for an account. Chip, 4 Dec 2026: "Some people like
    BSN get a % for everything. Some are just select products."
-->
<div class="card" style="padding:1rem 1.15rem;margin-bottom:1.25rem;max-width:760px">
    <div style="font-weight:700;color:#111;margin-bottom:.2rem;font-size:.95rem">Everything</div>
    <p class="text-muted" style="margin:0 0 .7rem;font-size:.85rem">
        One percentage off retail, on every product. Leave it empty if this account has no
        across-the-board deal.
    </p>
    <form method="POST" action="/customers/<?= (int)$customer['id'] ?>/pricing/account" autocomplete="off">
        <?= csrf_field() ?>
        <table style="width:100%;border-collapse:collapse">
            <tr>
                <td style="padding:0 .6rem .6rem 0;width:22%;vertical-align:top">
                    <label class="form-label">% off retail</label>
                    <input type="number" name="account_percent" step="0.01" min="0" max="99.99"
                           value="<?= $accountPercent !== null ? e(rtrim(rtrim(number_format($accountPercent, 2, '.', ''), '0'), '.')) : '' ?>"
                           placeholder="none" class="input" style="width:100%;box-sizing:border-box">
                </td>
                <td style="padding:0 .6rem .6rem 0;vertical-align:top">
                    <label class="form-label">Why (optional)</label>
                    <input type="text" name="account_note" maxlength="255" class="input"
                           style="width:100%;box-sizing:border-box"
                           value="<?= e((string)($customer['discount_note'] ?? '')) ?>"
                           placeholder="e.g. BSN national agreement, agreed with Chip">
                </td>
                <td style="padding:0 0 .6rem 0;vertical-align:bottom;white-space:nowrap">
                    <button type="submit" class="btn btn--primary btn--sm">Save</button>
                </td>
            </tr>
        </table>
        <?php if ($accountPercent !== null): ?>
            <p style="margin:.2rem 0 0;font-size:.85rem;color:#16a34a">
                <strong><?= e(\App\Services\CustomerPricing::percent($accountPercent)) ?> off retail</strong>
                on everything. Anything agreed per product below overrides it for that product.
            </p>
        <?php endif; ?>
    </form>
</div>

<!-- Agree a price -->
<div class="card" style="padding:1rem 1.15rem;margin-bottom:1.25rem;max-width:760px">
    <div style="font-weight:700;color:#111;margin-bottom:.6rem;font-size:.95rem">Agree a price</div>
    <form method="POST" action="/customers/<?= (int)$customer['id'] ?>/pricing" autocomplete="off">
        <?= csrf_field() ?>
        <table style="width:100%;border-collapse:collapse">
            <tr>
                <td style="padding:0 .6rem .6rem 0;width:48%;vertical-align:top">
                    <label class="form-label">Product</label>
                    <input type="text" id="prodSearch" placeholder="SKU or name&hellip;" class="input"
                           style="width:100%;box-sizing:border-box" autocomplete="off">
                    <input type="hidden" name="product_id" id="prodId">
                    <div id="prodChosen" class="text-muted" style="font-size:.8rem;margin-top:.25rem"></div>
                    <div id="prodResults" style="position:relative"></div>
                </td>
                <td style="padding:0 .6rem .6rem 0;width:17%;vertical-align:top">
                    <label class="form-label">From qty</label>
                    <input type="number" name="min_qty" value="1" min="1" step="1" class="input" style="width:100%;box-sizing:border-box">
                </td>
                <td style="padding:0 .6rem .6rem 0;width:14%;vertical-align:top">
                    <label class="form-label">Deal</label>
                    <select name="deal_kind" id="dealKind" class="input" style="width:100%;box-sizing:border-box">
                        <option value="fixed">Fixed price</option>
                        <option value="percent">% off retail</option>
                    </select>
                </td>
                <td style="padding:0 .6rem .6rem 0;width:17%;vertical-align:top">
                    <!--
                        Two inputs, one shown at a time, rather than one box that means
                        different things depending on a dropdown. $12 and 12% are both
                        plausible numbers to type for the same product, and a box that
                        silently reads one as the other is a pricing error nobody sees.
                    -->
                    <div id="fixedWrap">
                        <label class="form-label">Unit price</label>
                        <input type="number" name="unit_price" step="0.01" min="0.01" class="input" style="width:100%;box-sizing:border-box">
                    </div>
                    <div id="percentWrap" style="display:none">
                        <label class="form-label">% off retail</label>
                        <input type="number" name="discount_percent" step="0.01" min="0.01" max="99.99" class="input" style="width:100%;box-sizing:border-box">
                    </div>
                </td>
                <td style="padding:0 0 .6rem 0;vertical-align:bottom">
                    <button type="submit" class="btn btn--primary btn--sm">Save</button>
                </td>
            </tr>
            <tr>
                <td colspan="5" style="padding:0">
                    <label class="form-label">Why (optional)</label>
                    <input type="text" name="note" maxlength="255" class="input" style="width:100%;box-sizing:border-box"
                           placeholder="e.g. matched Pioneer on the 18oz case, agreed with Chip, Nov 2026">
                </td>
            </tr>
        </table>
    </form>
</div>

<!-- What is agreed -->
<div class="card" style="padding:0;overflow:hidden;max-width:980px">
    <div style="padding:.85rem 1.1rem;border-bottom:1px solid #e5e7eb;background:#f8f9fb">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">
            Agreed prices<?= $prices !== [] ? ' (' . count($prices) . ')' : '' ?>
        </h3>
    </div>

    <?php if ($prices === []): ?>
        <div style="padding:1.5rem 1.1rem;color:#6b7280;font-size:.9rem">
            Nothing agreed per product.
            <?= $accountPercent !== null
                ? 'This account gets ' . e(\App\Services\CustomerPricing::percent($accountPercent)) . ' off retail on everything.'
                : 'This account pays retail.' ?>
        </div>
    <?php else: ?>
        <table style="width:100%;border-collapse:collapse">
            <thead>
                <tr style="background:#fafafa;border-bottom:1px solid #e5e7eb">
                    <th style="text-align:left;padding:.55rem 1.1rem;font-size:.75rem;color:#6b7280;text-transform:uppercase">Product</th>
                    <th style="text-align:right;padding:.55rem .5rem;font-size:.75rem;color:#6b7280;text-transform:uppercase">From qty</th>
                    <th style="text-align:right;padding:.55rem .5rem;font-size:.75rem;color:#6b7280;text-transform:uppercase">Agreed</th>
                    <th style="text-align:right;padding:.55rem .5rem;font-size:.75rem;color:#6b7280;text-transform:uppercase">List</th>
                    <th style="text-align:right;padding:.55rem 1.1rem;font-size:.75rem;color:#6b7280;text-transform:uppercase"></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($prices as $row):
                $listPrice  = (float)$row['list_price'];
                $isPercent  = $row['unit_price'] === null;
                /* A percentage row has no stored figure on purpose: the whole point of
                   agreeing a percentage is that it follows the list price. What is shown
                   is what it comes to today. */
                $agreedPrice = $isPercent
                    ? round($listPrice * (1 - (float)$row['discount_percent'] / 100), 2)
                    : (float)$row['unit_price'];
                /* An agreed price ABOVE list is the one nobody notices. It happens whenever a
                   list price is cut and the deals underneath it are not revisited, and the
                   customer is the one who finds out. Flagged rather than left to be spotted.
                   A percentage can never be above list, so it is never flagged. */
                $aboveList   = !$isPercent && $listPrice > 0 && $agreedPrice > $listPrice;
            ?>
                <tr style="border-bottom:1px solid #f1f2f5">
                    <td style="padding:.6rem 1.1rem">
                        <strong style="font-size:.88rem"><?= e($row['sku']) ?></strong>
                        <div class="text-muted" style="font-size:.8rem"><?= e(str_limit((string)$row['product_name'], 70)) ?></div>
                        <?php if (!empty($row['note'])): ?>
                            <div style="font-size:.8rem;color:#374151;margin-top:.15rem"><?= e($row['note']) ?></div>
                        <?php endif; ?>
                        <?php if (!empty($row['agreed_by'])): ?>
                            <div class="text-muted" style="font-size:.76rem;margin-top:.1rem">
                                set by <?= e($row['agreed_by']) ?>, <?= date('M j, Y', strtotime((string)$row['created_at'])) ?>
                            </div>
                        <?php endif; ?>
                    </td>
                    <td style="padding:.6rem .5rem;text-align:right;white-space:nowrap;font-size:.88rem">
                        <?= (float)$row['min_qty'] > 1 ? number_format((float)$row['min_qty']) . '+' : 'any' ?>
                    </td>
                    <td style="padding:.6rem .5rem;text-align:right;white-space:nowrap">
                        <strong style="color:<?= $aboveList ? '#b91c1c' : '#111' ?>"><?= money($agreedPrice) ?></strong>
                        <?php if ($isPercent): ?>
                            <div style="font-size:.74rem;color:#6b7280">
                                <?= e(\App\Services\CustomerPricing::percent((float)$row['discount_percent'])) ?> off, follows list
                            </div>
                        <?php endif; ?>
                        <?php if ($aboveList): ?>
                            <div style="font-size:.74rem;color:#b91c1c;font-weight:600">above list</div>
                        <?php endif; ?>
                    </td>
                    <td style="padding:.6rem .5rem;text-align:right;white-space:nowrap;color:#6b7280;font-size:.88rem">
                        <?= money($listPrice) ?>
                        <?php if ($listPrice > 0 && !$aboveList): ?>
                            <div style="font-size:.74rem;color:#16a34a">
                                &minus;<?= number_format((1 - ($agreedPrice / $listPrice)) * 100, 1) ?>%
                            </div>
                        <?php endif; ?>
                    </td>
                    <td style="padding:.6rem 1.1rem;text-align:right">
                        <form method="POST" action="/customers/<?= (int)$customer['id'] ?>/pricing/<?= (int)$row['id'] ?>/delete"
                              onsubmit="return confirm('Remove this agreed price for <?= e($row['sku']) ?>?');">
                            <?= csrf_field() ?>
                            <button type="submit" class="btn btn--secondary btn--sm">Remove</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    <?php endif; ?>
</div>

<script>
/* Product picker. Reuses the quote builder's own autocomplete endpoint so there is one
   definition of what counts as a sellable product - a second search that disagreed about
   raw materials or inactive items would offer prices on things nobody can order. */
(function () {
    const search  = document.getElementById('prodSearch');
    const hidden  = document.getElementById('prodId');
    const chosen  = document.getElementById('prodChosen');
    const results = document.getElementById('prodResults');
    let timer = null;

    const esc = s => String(s == null ? '' : s).replace(/[&<>"']/g,
        c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    function clearList() { results.innerHTML = ''; }

    search.addEventListener('input', function () {
        hidden.value = '';
        chosen.textContent = '';
        clearTimeout(timer);

        const q = search.value.trim();
        if (q.length < 2) { clearList(); return; }

        timer = setTimeout(async () => {
            try {
                const res  = await fetch('/products/autocomplete?q=' + encodeURIComponent(q));
                const rows = await res.json();
                clearList();
                if (!rows.length) { return; }

                const box = document.createElement('div');
                box.style.cssText = 'position:absolute;z-index:20;background:#fff;border:1px solid #d1d5db;'
                    + 'border-radius:6px;box-shadow:0 4px 14px rgba(0,0,0,.09);max-height:16rem;overflow:auto;width:100%';

                rows.forEach(p => {
                    const item = document.createElement('div');
                    item.style.cssText = 'padding:.45rem .6rem;cursor:pointer;font-size:.85rem;border-bottom:1px solid #f1f2f5';
                    item.innerHTML = '<strong>' + esc(p.sku) + '</strong> — ' + esc(p.name)
                        + ' <span style="color:#6b7280">list $' + Number(p.price).toFixed(2) + '</span>';
                    item.addEventListener('mousedown', () => {
                        hidden.value = p.id;
                        search.value = p.sku;
                        chosen.textContent = p.name + ' — list $' + Number(p.price).toFixed(2);
                        clearList();
                    });
                    box.appendChild(item);
                });
                results.appendChild(box);
            } catch (e) { clearList(); }
        }, 220);
    });

    search.addEventListener('blur', () => setTimeout(clearList, 150));
})();
</script>

<script>
(function(){
    var kind=document.getElementById('dealKind');
    if(!kind) return;
    var fixed=document.getElementById('fixedWrap'), pct=document.getElementById('percentWrap');
    function sync(){
        var isPct = kind.value==='percent';
        fixed.style.display = isPct ? 'none' : '';
        pct.style.display   = isPct ? '' : 'none';
        // required follows what is visible, or the browser refuses to submit a form
        // over a box nobody can see and says nothing about which one.
        fixed.querySelector('input').required = !isPct;
        pct.querySelector('input').required   = isPct;
    }
    kind.addEventListener('change', sync);
    sync();
})();
</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
