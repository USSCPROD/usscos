<?php declare(strict_types=1); ob_start(); ?>
<?php
// Deliberately larger type and targets than the rest of the app: this is a shared
// tablet at a bench, used standing up, sometimes with gloves on.
$cell   = 'padding:.9rem .8rem;font-size:1rem;vertical-align:middle';
$head   = 'padding:.6rem .8rem;font-size:.75rem;font-weight:700;text-transform:uppercase;'
        . 'letter-spacing:.04em;color:#6b7280;background:#f8f9fb;border-bottom:1px solid #e5e7eb;text-align:left';

/*
 * Progress on what is still owed, not on the whole order.
 *
 * Anything already shipped is out of the building and off this job. Counting it
 * here made a part-shipped order read "9 of 30 picked" while the list below showed
 * 21 to find — the 9 being a shipment that went last week. The two numbers on the
 * same screen have to be about the same work.
 */
$totalOrdered = array_sum(array_map(
    fn ($l) => max(0.0, (float)$l['qty_ordered'] - (float)($l['qty_shipped'] ?? 0)),
    $lines
));
$totalPicked  = array_sum(array_map(
    fn ($l) => max(0.0, (float)$l['qty_picked'] - (float)($l['qty_shipped'] ?? 0)),
    $lines
));
$alreadyGone  = array_sum(array_map(fn ($l) => (float)($l['qty_shipped'] ?? 0), $lines));
$pctDone      = $totalOrdered > 0 ? min(100, round($totalPicked / $totalOrdered * 100)) : 0;

// Whole units. USSC does not sell partial cases, and a stepper that moved in
// hundredths made the arrow keys useless - twenty presses to reach 0.20.
$qty = fn($n) => (string)(int)round((float)$n);
?>

<div class="page-header">
    <div class="page-header__left">
        <a href="/shipping" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Shipping Queue
        </a>
        <h1 class="page-title" style="margin:.25rem 0 0">
            SO #<?= e($order['so_number']) ?>
            <span style="font-weight:400;color:#6b7280">, <?= e($order['company_name']) ?></span>
        </h1>
    </div>
</div>

<!-- Scan box: always focused, so a keyboard-mode scanner just works -->
<div class="card" style="padding:1.25rem;margin-bottom:1.25rem;background:#f8fafc">
    <label for="scanInput" style="display:block;font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">
        Scan item
    </label>
    <input type="text" id="scanInput" autocomplete="off" autocapitalize="off" autocorrect="off"
           placeholder="Scan a barcode, or type a SKU and press Enter"
           style="width:100%;padding:1rem 1.1rem;font-size:1.2rem;font-family:monospace;
                  border:2px solid #cbd5e1;border-radius:8px;box-sizing:border-box">

    <div id="scanResult" style="margin-top:.9rem;padding:.9rem 1rem;border-radius:8px;display:none;font-size:1.05rem;font-weight:600"></div>

    <div style="margin-top:.8rem;font-size:.8rem;color:#9ca3af">
        Scanning a case barcode counts the whole case. If a label won't scan, type the SKU
        or use <strong>Set</strong> on the line.
    </div>
</div>

<!-- Progress -->
<div style="margin-bottom:1rem">
    <div style="display:flex;justify-content:space-between;font-size:.85rem;color:#6b7280;margin-bottom:.35rem">
        <span id="progressText"><?= $qty($totalPicked) ?> of <?= $qty($totalOrdered) ?> picked</span>
        <?php if ($alreadyGone > 0): ?>
            <span style="color:#6b7280;font-size:.85rem">
                (<?= $qty($alreadyGone) ?> already shipped on an earlier run)
            </span>
        <?php endif; ?>
        <span id="progressPct"><?= $pctDone ?>%</span>
    </div>
    <div style="height:10px;background:#e5e7eb;border-radius:5px;overflow:hidden">
        <div id="progressBar" style="height:100%;width:<?= $pctDone ?>%;background:#16a34a;transition:width .2s"></div>
    </div>
</div>

<?php
/* What the customer agreed about the items we are short of. On this screen because the
   picker is the last person who can act on it, and because a split order looks exactly
   like a normal one from the shelf. */
$shortage  = $shortage  ?? null;
$shortNote = $shortNote ?? null;
?>
<?php if ($shortage !== null): ?>
    <div style="margin:0 0 1rem;padding:.8rem 1.1rem;border-radius:8px;
                border:1px solid <?= $shortage === 'hold' ? '#fcd34d' : '#bfdbfe' ?>;
                background:<?= $shortage === 'hold' ? '#fffbeb' : '#eff6ff' ?>;
                color:<?= $shortage === 'hold' ? '#92400e' : '#1e3a5f' ?>">
        <?php if ($shortage === 'hold'): ?>
            <strong>The customer wants this order held.</strong>
            You can pull and stage it, but <strong>nothing leaves</strong> until every
            item is in stock.
        <?php else: ?>
            <strong>The customer agreed to split this shipment.</strong>
            Pick what is here and send it; the rest follows when it arrives.
        <?php endif; ?>
        <?php if (!empty($shortNote)): ?>
            <div style="font-size:.86rem;margin-top:.35rem;padding:.35rem .55rem;background:rgba(255,255,255,.7);border-radius:5px">
                <?= e((string)$shortNote) ?>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>

<p>Only items still to pick appear below. Picking does not mark goods shipped or handed over.</p>
<label><input type="checkbox" id="showPicked"> Show completed picks for review or correction</label>
<p id="nothingToPick" hidden>Nothing left to pick. Review the picked items before packing or handoff.</p>

<!-- Lines -->
<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;margin-bottom:1.25rem">
    <table style="width:100%;border-collapse:collapse">
        <thead>
            <tr>
                <th style="<?= $head ?>">Item</th>
                <th style="<?= $head ?>;text-align:right">Ordered</th>
                <th style="<?= $head ?>;text-align:right">Picked</th>
                <th style="<?= $head ?>;text-align:right">Still to pick</th>
                <th style="<?= $head ?>"></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($lines as $l):
            $ordered = (float)$l['qty_ordered'];
            $picked  = (float)$l['qty_picked'];
            $done    = $picked >= $ordered && $ordered > 0;
            $over    = $picked > $ordered;
        ?>
            <tr data-pick-line data-ordered="<?= e((string)$ordered) ?>" data-picked="<?= e((string)$picked) ?>" id="line-<?= (int)$l['id'] ?>" style="border-bottom:1px solid #f3f4f6;background:<?= $over ? '#fef2f2' : ($done ? '#f0fdf4' : '#fff') ?>">
                <td style="<?= $cell ?>">
                    <div style="font-weight:600"><?= e($l['product_name'] ?? $l['description'] ?? 'Item') ?></div>
                    <div style="font-size:.8rem;color:#6b7280;font-family:monospace">
                        <?= e($l['sku'] ?? $l['quickbooks_item'] ?? '') ?>
                    </div>
                    <div style="font-size:.8rem;color:#6b7280">
                        counted in <strong><?= e(\App\Services\PackUnit::label($l, (float)($l['qty_ordered'] ?? 1))) ?></strong>
                    </div>
                    <?php if (!empty($l['pick_note'])): ?>
                        <div style="font-size:.8rem;color:#b91c1c;margin-top:.2rem"><?= e($l['pick_note']) ?></div>
                    <?php endif; ?>
                </td>
                <td style="<?= $cell ?>;text-align:right;font-size:1.1rem"><?= $qty($ordered) ?></td>
                <td style="<?= $cell ?>;text-align:right;font-size:1.25rem;font-weight:700;color:<?= $over ? '#dc2626' : ($done ? '#16a34a' : '#111') ?>"
                    id="picked-<?= (int)$l['id'] ?>"><?= $qty($picked) ?></td>
                <td style="<?= $cell ?>;text-align:right" data-remaining><?= $qty(max(0, $ordered - $picked)) ?></td>
                <td style="<?= $cell ?>;text-align:right;white-space:nowrap">
                    <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/pick/line" style="display:inline-flex;gap:.4rem;align-items:center">
                        <?= csrf_field() ?>
                        <input type="hidden" name="line_id" value="<?= (int)$l['id'] ?>">
                        <input type="number" name="qty" step="1" min="0" value="<?= $qty($picked) ?>"
                               style="width:5.5rem;padding:.6rem;font-size:1rem;border:1px solid #d1d5db;border-radius:6px;text-align:right">
                        <button type="submit" class="btn btn--secondary" style="padding:.6rem 1rem;font-size:.95rem">Set</button>
                    </form>
                </td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</div>

<div id="pickComplete" hidden style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:8px;padding:1rem 1.1rem;margin-bottom:1.25rem">
        <strong style="color:#166534">Everything picked.</strong>
        <span style="color:#166534">Now verify the box against the pick before it is sealed.</span>
        <a href="/shipping/<?= (int)$order['id'] ?>/pack" class="btn btn--primary"
           style="margin-left:.6rem;padding:.5rem 1.1rem">Pack &amp; Verify</a>
        <?php /* Only once the box has been checked. A label needs an invoice, an
                 invoice needs the packing gate, and the gate refuses an unpacked
                 order — so this was a shortcut to being told no, sitting next to
                 the button that actually does the work. */ ?>
        <?php if (($pack_block ?? null) === null): ?>
            <a href="/shipping/<?= (int)$order['id'] ?>/label" class="btn btn--secondary"
               style="margin-left:.5rem">Label &amp; ship</a>
        <?php endif; ?>
    </div>

<!-- Short stock -->
<div class="card" style="padding:1.25rem;max-width:100%">
    <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.6rem">
        Can't complete this order?
    </div>
    <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/short">
        <?= csrf_field() ?>
        <textarea name="pick_note" rows="2" placeholder="What's missing? e.g. only 4 cases of white in stock, need 10"
                  style="width:100%;padding:.8rem;font-size:1rem;border:1px solid #d1d5db;border-radius:8px;box-sizing:border-box;resize:vertical"><?= e($order['pick_note'] ?? '') ?></textarea>
        <div style="text-align:right;margin-top:.7rem">
            <button type="submit" class="btn" style="padding:.7rem 1.4rem;font-size:1rem;background:#fff;color:#b45309;border:1px solid #fcd34d">
                Report Short Stock
            </button>
        </div>
    </form>
</div>

<div style="height:2rem"></div>

<script>
(function () {
    var input  = document.getElementById('scanInput');
    var result = document.getElementById('scanResult');

    // A shared station: keep focus on the scan box so a scanner always lands somewhere
    // useful, but never steal it while someone is typing in another field.
    function refocus() {
        var a = document.activeElement;
        if (!a || a === document.body || a === input) { input.focus(); }
    }
    refocus();
    setInterval(refocus, 1500);
    document.addEventListener('click', function (e) {
        if (!e.target.closest('input, textarea, button, a')) { refocus(); }
    });

    function show(kind, message) {
        var colors = {
            ok:    ['#f0fdf4', '#bbf7d0', '#166534'],
            over:  ['#fffbeb', '#fcd34d', '#92400e'],
            bad:   ['#fef2f2', '#fca5a5', '#b91c1c']
        }[kind];
        result.style.display      = 'block';
        result.style.background   = colors[0];
        result.style.border       = '1px solid ' + colors[1];
        result.style.color        = colors[2];
        result.textContent        = message;
    }

    function fmt(n) { return String(parseFloat(n)); }

    var showPicked = document.getElementById('showPicked');
    function refreshPicking() {
        var orderedTotal = 0, pickedTotal = 0, outstanding = 0, overpicked = false;
        document.querySelectorAll('[data-pick-line]').forEach(function (row) {
            var ordered = Number(row.dataset.ordered), picked = Number(row.dataset.picked);
            var remaining = Math.max(0, ordered - picked);
            orderedTotal += ordered;
            pickedTotal += Math.min(ordered, picked);
            outstanding += remaining;
            overpicked = overpicked || picked > ordered;
            // Overpicks stay visible until corrected.
            row.hidden = !showPicked.checked && picked === ordered;
            row.querySelector('[data-remaining]').textContent = fmt(remaining);
        });
        var pct = orderedTotal > 0 ? Math.min(100, Math.round(pickedTotal / orderedTotal * 100)) : 0;
        document.getElementById('progressText').textContent = fmt(pickedTotal) + ' of ' + fmt(orderedTotal) + ' picked';
        document.getElementById('progressPct').textContent = pct + '%';
        document.getElementById('progressBar').style.width = pct + '%';
        document.getElementById('nothingToPick').hidden = outstanding > 0 || overpicked;
        document.getElementById('pickComplete').hidden = orderedTotal <= 0 || outstanding > 0 || overpicked;
    }
    showPicked.addEventListener('change', refreshPicking);
    refreshPicking();

    input.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') { return; }
        e.preventDefault();

        var code = input.value.trim();
        input.value = '';
        if (!code) { return; }

        var body = new URLSearchParams();
        body.set('code', code);

        fetch(window.location.pathname.replace(/\/pick$/, '') + '/pick/scan', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').getAttribute('content'),
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: body.toString()
        })
        .then(function (r) { return r.json(); })
        .then(function (d) {
            if (d.status === 'ok' || d.status === 'over') {
                var cell = document.getElementById('picked-' + d.line_id);
                if (cell) {
                    cell.textContent = fmt(d.qty_picked);
                    var row  = document.getElementById('line-' + d.line_id);
                    row.dataset.picked = String(d.qty_picked);
                    row.querySelector('input[name=qty]').value = d.qty_picked;
                    refreshPicking();
                    var done = parseFloat(d.qty_picked) >= parseFloat(d.qty_ordered);
                    var over = d.status === 'over';
                    row.style.background = over ? '#fef2f2' : (done ? '#f0fdf4' : '#fff');
                    cell.style.color     = over ? '#dc2626' : (done ? '#16a34a' : '#111');
                }
                show(d.status === 'over' ? 'over' : 'ok',
                     d.message +
                     (d.step > 1 ? '  (+' + fmt(d.step) + ')' : ''));
            } else {
                show('bad', d.message);
            }
        })
        .catch(function () { show('bad', 'Could not reach the server, check the connection.'); });
    });
})();
</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
