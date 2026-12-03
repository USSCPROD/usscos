<?php ob_start(); ?>
<?php
// Same bench, same tablet, same oversized targets as the picking screen.
$cell = 'padding:.9rem .8rem;font-size:1rem;vertical-align:middle';
$head = 'padding:.6rem .8rem;font-size:.75rem;font-weight:700;text-transform:uppercase;'
      . 'letter-spacing:.04em;color:#6b7280;background:#f8f9fb;border-bottom:1px solid #e5e7eb;text-align:left';

// Whole units. USSC does not sell partial cases, and a stepper that moved in
// hundredths made the arrow keys useless - twenty presses to reach 0.20.
$qty = fn($n) => (string)(int)round((float)$n);

/*
 * This box, not every box this order has ever had.
 *
 * Quantities already shipped went out on an earlier run and are not in front of
 * anybody — but they were counted here, so a part-shipped order said "30 of 30
 * packed" when 21 were on the bench, and the line that shipped last week sat in the
 * list waiting to be scanned again.
 *
 * Everything below is therefore picked-minus-shipped: what this shipment consists of.
 */
/*
 * On a pallet there is no pick to check against: the scan IS the pick. Chip, 3 Dec 2026
 * — the freight man loads the pallet, wraps it and scans what he puts on it, so what
 * this screen counts towards is the ORDER. ShipMode::baseline() is the one place that
 * decides which, so the screen and the scan endpoint cannot disagree about it.
 */
$pallet      = $pallet ?? false;
$oneJob      = $oneJob ?? $pallet;

/*
 * Pallet or collection, the screen behaves the same and only the words differ. A man
 * putting drums in the CPU area is not loading a pallet, and a screen that tells him he
 * is, is a screen he stops reading.
 */
$verbing     = $pallet ? 'put it on the pallet' : 'put it in the collection area';
$loadedWord  = $pallet ? 'loaded' : 'pulled';
$thingWord   = $pallet ? 'pallet' : 'collection';

$outstanding = fn (array $l) => \App\Services\ShipMode::baseline($l, $oneJob);
$packedNow   = fn (array $l) => max(0.0, (float)$l['qty_packed'] - (float)($l['qty_shipped'] ?? 0));

// A line picked at zero is a deliberate short, not something to verify. A line already
// shipped in full is finished, not something to verify either. On a pallet the same test
// reads off the order, so every outstanding line is listed — which is right, because
// nothing has been pulled yet and the list is what he is about to go and fetch.
$toVerify    = array_values(array_filter($lines, fn ($l) => $outstanding($l) > 0));
$totalPicked = array_sum(array_map($outstanding, $toVerify));
$totalPacked = array_sum(array_map($packedNow, $toVerify));
$pct         = $totalPicked > 0 ? min(100, round($totalPacked / $totalPicked * 100)) : 0;

$allMatch = $toVerify !== [] && !array_filter(
    $toVerify,
    fn ($l) => abs($packedNow($l) - $outstanding($l)) > 0.0001
);

$packerName = trim(($order['packed_first'] ?? '') . ' ' . ($order['packed_last'] ?? ''));
?>

<div class="page-header">
    <div class="page-header__left">
        <a href="/shipping" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Shipping Queue
        </a>
        <h1 class="page-title" style="margin:.25rem 0 0">
            <?= $oneJob ? ($pallet ? 'Loading SO #' : 'Pulling SO #') : 'Packing SO #' ?><?= e($order['so_number']) ?>
            <span style="font-weight:400;color:#6b7280"> — <?= e($order['company_name']) ?></span>
        </h1>
        <p class="page-subtitle" style="margin:.3rem 0 0">
            <?php if ($oneJob): ?>
                Scan each item as you <?= $verbing ?>. There is no separate pick here —
                what you scan is what was picked, what left the shelf and what gets
                invoiced. The count is in the unit each line is sold in: a case counts as
                one, however many drums or boxes are in it. This checks the
                <?= $thingWord ?> against the <strong>order</strong>, so anything that is
                not on the order will be refused, and anything you cannot
                <?= $pallet ? 'load' : 'find' ?> you simply leave unscanned.
            <?php else: ?>
                Scan each item as you pack it. The count is in the unit each line is sold
                in — a case counts as one, however many boxes those cases end up in — and the
                box breakdown under each line says what to build. This checks the pick — not
                the order — so a
                short pick is not an error here.
            <?php endif; ?>
        </p>
    </div>
</div>

<?php if (!$oneJob && $order['pick_status'] === 'not_started'): ?>
    <div class="alert" style="background:#fffbeb;border:1px solid #fcd34d;color:#92400e;padding:.9rem 1.1rem;margin-bottom:1.25rem">
        Nothing has been picked on this order yet, so there is nothing to verify.
        <a href="/shipping/<?= (int)$order['id'] ?>/pick" style="color:#92400e;font-weight:600">Pick it first</a>.
    </div>
<?php endif; ?>

<!-- Scan box -->
<div class="card" style="padding:1.25rem;margin-bottom:1.25rem;background:#f8fafc">
    <label for="scanInput" style="display:block;font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.5rem">
        <?= $oneJob ? 'Scan each item as you ' . $verbing : 'Scan each item as you pack it' ?>
    </label>
    <input type="text" id="scanInput" autocomplete="off" autocapitalize="off" autocorrect="off"
           placeholder="Scan a barcode, or type a SKU and press Enter"
           style="width:100%;padding:1rem 1.1rem;font-size:1.2rem;font-family:monospace;
                  border:2px solid #cbd5e1;border-radius:8px;box-sizing:border-box">

    <div id="scanResult" style="margin-top:.9rem;padding:.9rem 1rem;border-radius:8px;display:none;font-size:1.05rem;font-weight:600"></div>

    <div style="margin-top:.8rem;font-size:.8rem;color:#9ca3af">
        Anything not on this order will be refused — that is the point. Scanning a case
        barcode counts the whole case.
        <br>
        <?php if ($oneJob): ?>
            <strong>Ordered and <?= ucfirst($loadedWord) ?> count what the line is sold
            in</strong> — cases, pails, drums — not boxes. Three cases is still three
            here, however they are stacked.
        <?php else: ?>
            <strong>Picked and Packed count what the line is sold in</strong> — cases, pails,
            gallons — not boxes. Three cases is still three here, however many boxes they go
            into; the box breakdown is under the item.
        <?php endif; ?>
    </div>
</div>

<!-- Progress -->
<div style="margin-bottom:1rem">
    <div style="display:flex;justify-content:space-between;font-size:.85rem;color:#6b7280;margin-bottom:.35rem">
        <span id="progressText"><?= $qty($totalPacked) ?> of <?= $qty($totalPicked) ?> <?= $oneJob ? $loadedWord : 'packed' ?></span>
        <span id="progressPct"><?= $pct ?>%</span>
    </div>
    <div style="height:10px;background:#e5e7eb;border-radius:5px;overflow:hidden">
        <div id="progressBar" style="height:100%;width:<?= $pct ?>%;background:<?= $allMatch ? '#16a34a' : '#0A3D91' ?>;transition:width .2s"></div>
    </div>
</div>

<?php if ($allMatch): ?>
    <?php $wasScanned = ($order['pack_status'] ?? '') === 'verified'; ?>
    <div style="background:#f0fdf4;border:1px solid #bbf7d0;color:#166534;border-radius:8px;padding:1rem 1.1rem;margin-bottom:1.25rem">
        <strong>✓ <?= $oneJob
            ? ($pallet ? 'The pallet matches the order.' : 'Everything is in the collection area.')
            : 'The box matches the pick.' ?></strong>
        <?= $oneJob
            ? ($pallet
                ? 'Ready to wrap and label with the BOL.'
                : 'Ready for the customer. Hannah takes it from here — signature, payment and the receipt.')
            : 'Ready to seal and ship.' ?>
        <div style="font-size:.85rem;margin-top:.3rem">
            <?php /* Say which of the two checks happened, in the words the queue uses
                     for it, so the badge there is not a word nobody can place. */ ?>
            Recorded as <strong><?= $wasScanned ? 'Verified' : 'Confirmed' ?></strong> —
            <?= $wasScanned
                ? ($oneJob
                    ? ($pallet ? 'every item was scanned onto the pallet.' : 'every item was scanned as it was pulled.')
                    : 'every item was scanned into the box.')
                : 'checked by a person, nothing scanned.' ?>
        </div>
        <div style="font-size:.85rem;margin-top:.3rem">
            <?= $oneJob ? ($pallet ? 'Loaded by' : 'Pulled by') : 'Packed by' ?> <?= e($packerName !== '' ? $packerName : 'not recorded') ?>
        </div>
        <div style="text-align:center;margin-top:1rem">
            <?php if ($oneJob && !$pallet): ?>
                <?php /* CPU's next step is a person, not a screen: the customer comes in
                         and Hannah works the counter. Sending the puller back to the
                         queue would mean she has to find the order herself. */ ?>
                <a href="/shipping/<?= (int)$order['id'] ?>/collect" class="btn btn--primary"
                   style="padding:.85rem 2rem;font-size:1.1rem">Open the counter screen</a>
                <a href="/shipping" class="btn btn--secondary"
                   style="padding:.85rem 1.5rem;font-size:1rem;margin-left:.5rem">Back to the queue</a>
            <?php elseif ($oneJob): ?>
                <?php /* No parcel label on a pallet — the carrier is booked outside the
                         system and the BOL comes from them, so the next step the system
                         takes is the invoice, back on the queue. Sending him to the label
                         screen would be a button that leads nowhere he needs to be. */ ?>
                <a href="/shipping" class="btn btn--primary"
                   style="padding:.85rem 2rem;font-size:1.1rem">Done — back to the queue</a>
            <?php else: ?>
                <a href="/shipping/<?= (int)$order['id'] ?>/label" class="btn btn--primary"
                   style="padding:.85rem 2rem;font-size:1.1rem">Label &amp; ship</a>
            <?php endif; ?>
        </div>
    </div>
<?php elseif (!empty($toVerify)): ?>
    <?php /* The way to finish was at the foot of the page, under a heading about not
             scanning, and people could not find it. Say up front what finishing this
             screen looks like, with the button on it. */ ?>
    <div style="background:#eff6ff;border:1px solid #bfdbfe;color:#1e40af;border-radius:8px;
                padding:1rem 1.1rem;margin-bottom:1.25rem;display:flex;gap:1rem;
                align-items:center;justify-content:space-between;flex-wrap:wrap">
        <div style="font-size:.9rem">
            <strong><?= $oneJob
                ? 'Scan each item as you ' . $verbing
                : 'Scan each item as you pack it' ?></strong>, or confirm the whole order at
            once if nothing will scan. Either way this order is not finished until one
            of those happens.
        </div>
        <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/pack/confirm" style="margin:0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn--secondary" style="white-space:nowrap"
                    onclick="return confirm(<?= $oneJob
                        ? ($pallet
                            ? "'Confirm the whole order went on the pallet, without scanning?'"
                            : "'Confirm the whole order is in the collection area, without scanning?'")
                        : "'Confirm the whole order is packed as picked, without scanning?'" ?>)">
                Confirm without scanning
            </button>
        </form>
    </div>
<?php endif; ?>

<!-- Lines -->
<div style="background:#fff;border:1px solid #e5e7eb;border-radius:8px;overflow:hidden;margin-bottom:1.25rem">
    <table style="width:100%;border-collapse:collapse">
        <thead>
            <tr>
                <th style="<?= $head ?>">Item</th>
                <th style="<?= $head ?>;text-align:right"><?= $oneJob ? 'Ordered' : 'Picked' ?></th>
                <th style="<?= $head ?>;text-align:right"><?= $oneJob ? ucfirst($loadedWord) : 'Packed' ?></th>
                <th style="<?= $head ?>"></th>
            </tr>
        </thead>
        <tbody>
        <?php if (empty($toVerify)): ?>
            <tr><td colspan="4" style="padding:2rem;text-align:center;color:#9ca3af">
                <?= $oneJob ? 'Nothing left to pull on this order.' : 'Nothing picked on this order.' ?>
            </td></tr>
        <?php else: ?>
            <?php foreach ($toVerify as $l):
                // Both on this shipment's terms, so the row agrees with the counter
                // above it rather than quietly including an earlier run.
                $picked = $outstanding($l);
                $packed = $packedNow($l);
                $match  = abs($packed - $picked) < 0.0001;
                $over   = $packed > $picked;
            ?>
                <tr id="line-<?= (int)$l['id'] ?>"
                    style="border-bottom:1px solid #f3f4f6;background:<?= $over ? '#fef2f2' : ($match ? '#f0fdf4' : '#fff') ?>">
                    <td style="<?= $cell ?>">
                        <div style="font-weight:600"><?= e($l['product_name'] ?? $l['description'] ?? 'Item') ?></div>
                        <div style="font-size:.8rem;color:#6b7280;font-family:monospace">
                            <?= e($l['sku'] ?? $l['quickbooks_item'] ?? '') ?>
                        </div>
                        <?php
                        // What the number counts. uom_code is the smallest unit the
                        // catalogue knows — '18 oz Can' — and printing it beside a
                        // quantity of cases read as nine cans rather than nine cases.
                        $unit = \App\Services\PackUnit::label($l, $picked);
                        $plan = $boxPlan[(int)$l['id']] ?? '';
                        ?>
                        <div style="font-size:.8rem;color:#6b7280">
                            counted in <strong><?= e($unit) ?></strong>
                        </div>
                        <?php if ($plan !== ''): ?>
                            <div style="font-size:.8rem;color:#0A3D91;margin-top:.15rem">
                                📦 <?= e($plan) ?>
                            </div>
                        <?php endif; ?>
                        <?php if (!empty($l['pack_note'])): ?>
                            <div style="font-size:.8rem;color:#b45309;margin-top:.2rem">⚠ <?= e($l['pack_note']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td style="<?= $cell ?>;text-align:right;font-size:1.1rem"><?= $qty($picked) ?></td>
                    <td style="<?= $cell ?>;text-align:right;font-size:1.25rem;font-weight:700;color:<?= $over ? '#dc2626' : ($match ? '#16a34a' : '#111') ?>"
                        id="packed-<?= (int)$l['id'] ?>"><?= $qty($packed) ?></td>
                    <td style="<?= $cell ?>;text-align:right;white-space:nowrap">
                        <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/pack/line" style="display:inline-flex;gap:.4rem;align-items:center">
                            <?= csrf_field() ?>
                            <input type="hidden" name="line_id" value="<?= (int)$l['id'] ?>">
                            <input type="number" name="qty" step="1" min="0" value="<?= $qty($packed) ?>"
                                   style="width:5.5rem;padding:.6rem;font-size:1rem;border:1px solid #d1d5db;border-radius:6px;text-align:right">
                            <button type="submit" class="btn btn--secondary" style="padding:.6rem 1rem;font-size:.95rem">Set</button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
    </table>
</div>

<!--
    Confirm without scanning.

    Offered plainly rather than hidden, because the alternative is not more scanning:
    it is somebody typing quantities into the per-line boxes until the screen lets them
    past, which is the same act with worse evidence and no record that it happened.
    Pallet orders and pre-made double boxes — which carry no barcode at all — are the
    cases this exists for.
-->
<div class="card" style="padding:1.25rem;margin-bottom:1rem">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;gap:1rem;flex-wrap:wrap">
        <div style="flex:1;min-width:16rem">
            <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.4rem">
                Not scanning this one?
            </div>
            <p style="margin:0;font-size:.9rem;color:#6b7280">
                <?= $oneJob
                    ? ($pallet
                        ? 'Confirms the whole order went onto the pallet.'
                        : 'Confirms the whole order is in the collection area.')
                    : 'Confirms every line as packed exactly as picked.' ?> Recorded as
                <strong>confirmed by you</strong>, not as scan-verified — so a load a person
                checked and a load a scanner read stay tellable apart afterwards.
            </p>
        </div>
        <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/pack/confirm" style="flex-shrink:0">
            <?= csrf_field() ?>
            <button type="submit" class="btn btn--secondary" style="padding:.7rem 1.3rem;font-size:1rem"
                    onclick="return confirm(<?= $oneJob
                        ? ($pallet
                            ? "'Confirm the whole order went on the pallet, without scanning?'"
                            : "'Confirm the whole order is in the collection area, without scanning?'")
                        : "'Confirm the whole order is packed as picked, without scanning?'" ?>)">
                Confirm without scanning
            </button>
        </form>
    </div>
</div>

<!-- Sealing a box that does not match -->
<?php if (!$allMatch && !empty($toVerify)): ?>
    <div class="card" style="padding:1.25rem">
        <div style="font-size:.8rem;font-weight:700;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;margin-bottom:.6rem">
            Shipping it anyway?
        </div>
        <p style="margin:0 0 .7rem;font-size:.9rem;color:#6b7280">
            Sometimes the box is right and the pick was wrong. Say what happened and it is
            recorded as a mismatch rather than a clean verification — which is the honest
            version, and the only way anyone learns where the errors come from.
        </p>
        <form method="POST" action="/shipping/<?= (int)$order['id'] ?>/pack/mismatch">
            <?= csrf_field() ?>
            <textarea name="pack_note" rows="2" placeholder="e.g. one case was damaged and swapped, pick count was wrong"
                      style="width:100%;padding:.8rem;font-size:1rem;border:1px solid #d1d5db;border-radius:8px;box-sizing:border-box;resize:vertical"><?= e($order['pack_note'] ?? '') ?></textarea>
            <div style="text-align:right;margin-top:.7rem">
                <button type="submit" class="btn" style="padding:.7rem 1.4rem;font-size:1rem;background:#fff;color:#b45309;border:1px solid #fcd34d">
                    Record Mismatch &amp; Continue
                </button>
            </div>
        </form>
    </div>
<?php endif; ?>

<div style="height:2rem"></div>

<script>
(function () {
    var input  = document.getElementById('scanInput');
    var result = document.getElementById('scanResult');

    function refocus() {
        var a = document.activeElement;
        if (!a || a === document.body || a === input) { input.focus(); }
    }
    refocus();
    setInterval(refocus, 1500);
    document.addEventListener('click', function (e) {
        if (!e.target.closest('input, textarea, button, a')) { refocus(); }
    });

    function show(kind, text) {
        var c = {
            ok:   ['#f0fdf4', '#bbf7d0', '#166534'],
            warn: ['#fffbeb', '#fcd34d', '#92400e'],
            bad:  ['#fef2f2', '#fca5a5', '#b91c1c']
        }[kind];
        result.style.display    = 'block';
        result.style.background = c[0];
        result.style.border     = '2px solid ' + c[1];
        result.style.color      = c[2];
        result.textContent      = text;
    }

    input.addEventListener('keydown', function (e) {
        if (e.key !== 'Enter') { return; }
        e.preventDefault();

        var code = input.value.trim();
        input.value = '';
        if (!code) { return; }

        var body = new URLSearchParams();
        body.set('code', code);

        fetch('/shipping/<?= (int)$order['id'] ?>/pack/scan', {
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
            if (d.status === 'not_on_order') {
                // The error worth stopping for. Loud, and it does not clear itself.
                show('bad', '✕ ' + d.message);
                return;
            }
            /*
             * The stock did not move. Said at the bench, at the moment it happens,
             * because the alternative is finding out in a count three weeks later —
             * and the scan itself IS recorded, so this is a warning, not a failure.
             */
            if (d.stock_warning) { show('warn', '⚠ ' + d.message + ' — ' + d.stock_warning); }
            else if (!d.ok)      { show(d.status === 'over' ? 'warn' : 'bad', '⚠ ' + d.message); }
            else                 { show('ok', '✓ ' + d.message); }

            var cell = document.getElementById('packed-' + d.line_id);
            if (cell) { cell.textContent = String(d.qty_packed).replace(/\.00$/, ''); }

            setTimeout(function () { window.location.reload(); }, 600);
        })
        .catch(function () { show('bad', '✕ Could not reach the server.'); });
    });
})();
</script>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
