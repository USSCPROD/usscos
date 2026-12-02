<?php
/**
 * Shortage alert and the customer's answer, shared by the sales order create and edit
 * forms.
 *
 * Two jobs, and they belong together because one causes the other: tell the sales person
 * an item is short WHILE the customer is on the phone, and capture what the customer said
 * to do about it so shipping does not have to ring them again.
 *
 * Expects (all optional, for the edit form):
 *   $shortageDecision  'split' | 'hold' | null
 *   $shortageNote      string|null
 *   $shortageForced    true when the WAREHOUSE has reported the order short
 *   $shortageOpen      true to show the panel on load without claiming a bench report
 *
 * $shortageForced exists because the two sources of truth disagree and the human one
 * wins. The stock table can say nothing is wrong — it has rows for a couple of dozen
 * products — while a picker has already stood at the shelf and found it empty. When
 * that has happened the panel opens on load and the lookup cannot close it.
 *
 * The panel is hidden until the server says something is short. It is never shown on a
 * guess: the page does not decide what "short" means, StockAvailability does, so the
 * screen and the order cannot disagree about it.
 */

$shortageDecision = $shortageDecision ?? null;
$shortageNote     = $shortageNote     ?? null;
$shortageForced   = $shortageForced   ?? false;

/*
 * Two different things, and conflating them put words in the warehouse's mouth.
 *
 * $shortageForced means a picker went to the shelf and could not fill it. $shortageOpen
 * means only "show this panel straight away" — true on an order the stock figures
 * already say is short, where nobody has been to the shelf at all. A bench report is
 * always a reason to open it; the reverse is not true.
 */
$shortageOpen     = ($shortageOpen ?? false) || $shortageForced;
?>

<?php /* data-forced is the BENCH report only: it is what stops the stock lookup
         closing the panel. Opening on load is a separate thing — a stock-short order
         shows the panel immediately but must still be allowed to close it when the
         short line is taken off. */ ?>
<div id="shortagePanel" data-forced="<?= $shortageForced ? '1' : '' ?>"
     style="display:<?= $shortageOpen ? 'block' : 'none' ?>;margin:1rem 0;border:1px solid #fca5a5;border-radius:8px;background:#fef2f2;overflow:hidden">
    <div style="padding:.8rem 1.1rem;border-bottom:1px solid #fecaca;display:flex;align-items:baseline;gap:.6rem">
        <strong style="color:#b91c1c;font-size:.95rem">
            <?= $shortageForced
                ? 'The warehouse could not fill this order'
                : 'Not everything on this order is in stock' ?>
        </strong>
        <span id="shortageItems" style="font-size:.85rem;color:#7f1d1d"></span>
    </div>

    <div style="padding:.9rem 1.1rem">
        <p style="margin:0 0 .7rem;font-size:.88rem;color:#7f1d1d">
            Ask the customer what they want to do. Shipping will do what you record here.
        </p>

        <?php /* Radios, not a dropdown: both choices cost the customer something and
                 should be read side by side, not found one at a time. */ ?>
        <label style="display:block;padding:.5rem .6rem;border:1px solid #fecaca;border-radius:6px;background:#fff;margin-bottom:.45rem;cursor:pointer">
            <input type="radio" name="shortage_decision" value="split"
                   <?= $shortageDecision === 'split' ? 'checked' : '' ?>>
            <strong style="font-size:.9rem">Split the shipment</strong>
            <div style="font-size:.84rem;color:#6b7280;margin-left:1.4rem">
                Send what we have now, the rest when it arrives. The customer pays freight twice.
            </div>
        </label>

        <label style="display:block;padding:.5rem .6rem;border:1px solid #fecaca;border-radius:6px;background:#fff;margin-bottom:.45rem;cursor:pointer">
            <input type="radio" name="shortage_decision" value="hold"
                   <?= $shortageDecision === 'hold' ? 'checked' : '' ?>>
            <strong style="font-size:.9rem">Hold the whole order</strong>
            <div style="font-size:.84rem;color:#6b7280;margin-left:1.4rem">
                Nothing ships until every item is in stock. One freight charge, later delivery.
            </div>
        </label>

        <input type="text" name="shortage_note" maxlength="255"
               value="<?= e((string)($shortageNote ?? '')) ?>"
               placeholder="Who agreed to it, and anything shipping needs to know"
               style="width:100%;padding:.45rem .6rem;border:1px solid #d1d5db;border-radius:6px;font-size:.88rem">

        <?php /* Said plainly, because the alternative is a sales person inventing an
                 answer to clear a red box while the customer waits. An order that nobody
                 has asked about is a real state and shipping is shown it as one. */ ?>
        <p style="margin:.6rem 0 0;font-size:.83rem;color:#6b7280">
            Haven't asked yet? Leave this blank and save. Shipping will see the order is
            short and that the customer has not been asked, and will not pick it.
        </p>
    </div>
</div>

<script>
(function(){
    /*
     * Wait for the page before looking for the lines table.
     *
     * This partial is included above the line items on the order page and below them on
     * the create and edit forms, so at the moment this script runs #lineBody may not
     * exist yet. Binding straight away threw there and took the rest of the page's
     * JavaScript with it. Waiting costs nothing and makes the include position a layout
     * decision rather than a working-or-not one.
     */
    function ready(fn) {
        if (document.readyState === 'loading') {
            document.addEventListener('DOMContentLoaded', fn);
        } else {
            fn();
        }
    }

    ready(function () {
    /*
     * Ask the server what is in stock for the lines currently on screen.
     *
     * The whole form is posted rather than a hand-built payload: it already carries the
     * line fields and the CSRF token, and it means this file works unchanged on both the
     * create and the edit form.
     *
     * Debounced, because this is wired to every keystroke in a quantity box.
     */
    var form = document.getElementById('soForm');
    if (!form) { return; }

    var panel = document.getElementById('shortagePanel');
    var items = document.getElementById('shortageItems');
    var timer = null;
    var seq   = 0;

    function badge(tr, info) {
        var cell = tr.querySelector('.f-stock');
        if (!cell) { return; }

        if (!info || !info.label) { cell.innerHTML = ''; return; }

        /*
         * A negative count is read as none.
         *
         * product_stock goes below zero when more has shipped than was ever counted in,
         * which with almost nothing counted yet is routine. "-20 on hand" is not a
         * sentence anybody can use on the phone, and it makes the figure look like a
         * fault in the screen rather than in the stock record.
         */
        var onHand = parseFloat(info.on_hand);
        var hand   = !isFinite(onHand) || onHand <= 0
            ? 'none on hand'
            : (Math.round(onHand * 100) / 100) + ' on hand';

        cell.innerHTML = '<span style="font-size:.72rem;font-weight:700;color:' + info.colour + '">'
            + info.label.replace(/[<>&]/g, '')
            + (info.state === 'short' || info.state === 'last'
                ? ' <span style="font-weight:400">(' + hand + ')</span>'
                : '')
            + '</span>';
    }

    function check() {
        var rows = [].slice.call(document.querySelectorAll('#lineBody tr'));
        var mine = ++seq;

        fetch('/sales-orders/stock-check', { method: 'POST', body: new FormData(form) })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                // A slower earlier request must not overwrite a newer answer.
                if (mine !== seq) { return; }

                var short = [];

                rows.forEach(function (tr, i) {
                    var info = d.lines ? d.lines[i] : null;
                    badge(tr, info);

                    if (info && info.state === 'short') {
                        var code = tr.querySelector('.f-code');
                        short.push(code && code.value ? code.value : 'an item');
                    }
                });

                /*
                 * A warehouse report outranks the lookup. The stock table can easily say
                 * nothing is wrong about an order somebody has already failed to pick,
                 * and hiding the panel under them would take away the only place to
                 * record what the customer said.
                 */
                var forced = panel.getAttribute('data-forced') === '1';

                panel.style.display = (d.short || forced) ? 'block' : 'none';
                items.textContent = short.length ? short.join(', ') : '';

                /*
                 * Clear the answer when the shortage goes away. Leaving "hold the whole
                 * order" set on an order that is now fillable would quietly stop it
                 * shipping, and nobody would be looking at a panel that is no longer on
                 * screen.
                 */
                if (!d.short && !forced) {
                    form.querySelectorAll('input[name="shortage_decision"]').forEach(function (el) {
                        el.checked = false;
                    });
                }
            })
            .catch(function () { /* A failed lookup must never block order entry. */ });
    }

    window.checkStock = function () {
        clearTimeout(timer);
        timer = setTimeout(check, 250);
    };

    // Lines are added by JavaScript after this runs, so bind on the table, not the rows.
    var body = document.getElementById('lineBody');
    if (!body) { return; }

    body.addEventListener('input',  window.checkStock);
    body.addEventListener('change', window.checkStock);

    /*
     * And on a click inside the table, which is how a product gets CHOSEN.
     *
     * Picking from the product dropdown sets the row's fields in JavaScript. That fires
     * no input or change event, and it rewrites the cell — so the badge from the few
     * letters typed a moment earlier was wiped at the exact moment the line finally
     * said what it was. The alert looked like it worked, because typing a code that
     * matched produced a badge just before the click removed it.
     *
     * The click bubbles here from the dropdown option, so one listener covers every
     * form without each picker having to remember to announce itself.
     */
    body.addEventListener('click', window.checkStock);

    /* Belt and braces for a pick made with the keyboard. */
    body.addEventListener('focusout', window.checkStock);

    // And once on load, for an order being edited.
    setTimeout(check, 400);
    });
})();
</script>
