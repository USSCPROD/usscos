<?php
/**
 * What the customer sees. One page, no navigation, no sign-in.
 *
 * Built to work one-handed on a phone with no instructions, because the customers this
 * exists for are the ones who could not send a signed proof back in the first place.
 * Nothing here assumes a desktop, a PDF reader, or a second attempt.
 */

$pfErr = $problem ?? null;

// Only the drawings still waiting. An approved one is shown below, settled and without
// buttons — seeing it there is reassurance; being able to press it again is a trap.
$pfWaiting = [];
$pfSettled = [];

foreach ($proofs as $pfItem) {
    $pfLatest = $pfItem['latest'] ?? null;

    if ($pfLatest === null) {
        continue;
    }

    if ($pfLatest['status'] === 'approved') {
        $pfSettled[] = $pfItem;
    } else {
        $pfWaiting[] = $pfItem;
    }
}

/*
 * Whether to offer "approve and place the order" at all.
 *
 * Three conditions, and all three are about not placing an order nobody meant to place:
 *
 *   - the quote is complete enough to BE an order (customer, priced, terms, lines, not
 *     already converted) - ProofApprovalService::orderReadiness() decides that, and
 *     checks it again when the button is actually pressed;
 *   - EXACTLY ONE drawing is still waiting. With two, approving one and ordering would
 *     commit a job whose other drawing nobody has agreed to - and the customer would
 *     have no way of knowing that is what they did;
 *   - nothing has just been submitted, so the button is not sitting under a message
 *     saying the order is already placed.
 */
$pfOrder    = ($ordering ?? ['ready' => false, 'quote' => null])['quote'];
$pfCanOrder = ($ordering['ready'] ?? false)
    && count($pfWaiting) === 1
    && ($flash ?? null) === null
    && $pfOrder !== null;

$pfIsImage = static function (array $rev): bool {
    $mime = (string)($rev['mime_type'] ?? '');
    if (str_starts_with($mime, 'image/')) {
        return true;
    }
    return in_array(strtolower(pathinfo((string)$rev['file_path'], PATHINFO_EXTENSION)),
        ['png', 'jpg', 'jpeg', 'gif', 'webp'], true);
};
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title) ?></title>
<style>
    :root { --navy:#222b59; --blue:#0A3D91; }
    * { box-sizing:border-box }
    body { margin:0; background:#f3f4f6; color:#111827;
           font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;
           line-height:1.5; -webkit-text-size-adjust:100% }
    .wrap { max-width:720px; margin:0 auto; padding:0 16px 48px }
    .bar { background:var(--navy); color:#fff; padding:14px 0; margin-bottom:20px }
    .bar .wrap { padding-bottom:0 }
    .card { background:#fff; border:1px solid #e5e7eb; border-radius:10px; padding:18px; margin-bottom:16px }
    h1 { font-size:1.25rem; margin:0 0 4px }
    h2 { font-size:1.05rem; margin:0 0 10px }
    .muted { color:#6b7280; font-size:.9rem }
    .proof img { width:100%; height:auto; border:1px solid #e5e7eb; border-radius:8px; background:#fff }
    .proof embed, .proof iframe { width:100%; height:60vh; min-height:360px; border:1px solid #e5e7eb; border-radius:8px; background:#fff }
    .btn { display:inline-block; width:100%; padding:14px 16px; font-size:1rem; font-weight:600;
           border-radius:8px; border:1px solid transparent; cursor:pointer; text-align:center;
           font-family:inherit; margin-top:10px }
    .btn--approve { background:#166534; color:#fff }
    .btn--change  { background:#fff; color:var(--blue); border-color:#cbd5e1 }
    .btn--file    { background:#fff; color:var(--blue); border-color:#cbd5e1; text-decoration:none }
    input[type=text], textarea { width:100%; padding:12px; font-size:1rem; font-family:inherit;
           border:1px solid #d1d5db; border-radius:8px; background:#fff }
    textarea { min-height:96px; resize:vertical }
    label { display:block; font-size:.85rem; font-weight:600; margin:14px 0 5px }
    table { width:100%; border-collapse:collapse; font-size:.92rem }
    td, th { padding:7px 0; text-align:left; vertical-align:top }
    .r { text-align:right; white-space:nowrap }
    .note { padding:12px 14px; border-radius:8px; margin-bottom:16px; font-size:.95rem }
    .note--bad  { background:#fef2f2; border:1px solid #fca5a5; color:#991b1b }
    .note--good { background:#f0fdf4; border:1px solid #bbf7d0; color:#166534 }
    .note--info { background:#eff6ff; border:1px solid #bfdbfe; color:#1e40af }
    @media print { .bar, .btn, form, .noprint { display:none !important } body { background:#fff } }
</style>
</head>
<body>

<div class="bar"><div class="wrap">
    <strong>US Specialty Coatings</strong>
    <span style="opacity:.75"> · Proof for approval</span>
</div></div>

<div class="wrap">

<?php if (($error ?? null) === 'withdrawn'): ?>
    <div class="note note--bad">
        <strong>This link has been withdrawn.</strong>
        Please contact us and we will send you a new one.
    </div>
<?php else: ?>

    <?php if ($pfErr): ?>
        <div class="note note--bad"><?= e($pfErr) ?></div>
    <?php endif; ?>

    <?php if (($flash ?? null) === 'approved'): ?>
        <div class="note note--good">
            <strong>Thank you — your approval is recorded.</strong>
            We have told <?= e($link['author_name'] ?: 'your contact at USSC') ?>, and nothing
            else is needed from you.
        </div>
    <?php elseif (($flash ?? null) === 'approved_ordered'): ?>
        <div class="note note--good">
            <strong>Thank you — your approval is recorded and your order is placed.</strong>
            <?= e($link['author_name'] ?: 'Your contact at USSC') ?> has been told and will
            confirm the details with you. Nothing else is needed from you.
        </div>
    <?php elseif (($flash ?? null) === 'change_requested'): ?>
        <div class="note note--info">
            <strong>Thank you — we have your message.</strong>
            <?= e($link['author_name'] ?: 'Your contact at USSC') ?> will be in touch with a
            new version. This link will show it when it is ready.
        </div>
    <?php endif; ?>

    <div class="card">
        <h1>Quote <?= e($link['quote_number']) ?></h1>
        <div class="muted"><?= e($link['company_name'] ?? '') ?></div>
        <p style="margin:12px 0 0">
            Please check the <?= count($pfWaiting) === 1 ? 'drawing' : 'drawings' ?> below.
            If it is right, approve it and we will make it exactly as shown. If anything is
            wrong — a size, a word, the spacing — tell us and we will send a new version.
        </p>
    </div>

    <?php if ($pfWaiting === [] && $pfSettled === []): ?>
        <div class="card">
            <h2>Nothing to approve just yet</h2>
            <p class="muted" style="margin:0">
                There is no proof on this quote at the moment. If you were expecting one,
                please contact <?= e($link['author_name'] ?: 'us') ?>.
            </p>
        </div>
    <?php endif; ?>

    <?php foreach ($pfWaiting as $pfItem): ?>
        <?php $pfRev = $pfItem['latest']; ?>
        <div class="card">
            <h2><?= e($pfItem['title']) ?></h2>
            <?php if ((int)$pfRev['revision_no'] > 1): ?>
                <div class="muted" style="margin-bottom:10px">
                    Version <?= (int)$pfRev['revision_no'] ?> — this replaces the one we sent before.
                </div>
            <?php endif; ?>

            <div class="proof">
                <?php if ($pfIsImage($pfRev)): ?>
                    <img src="<?= e($pfRev['file_path']) ?>" alt="<?= e($pfItem['title']) ?>">
                <?php else: ?>
                    <iframe src="<?= e($pfRev['file_path']) ?>" title="<?= e($pfItem['title']) ?>"></iframe>
                <?php endif; ?>
            </div>

            <a class="btn btn--file" href="<?= e($pfRev['file_path']) ?>" download>
                Download or print this proof
            </a>

            <form method="POST" action="/proof/<?= e($link['token']) ?>/respond" class="noprint">
                <input type="hidden" name="revision_id" value="<?= (int)$pfRev['id'] ?>">

                <label for="name<?= (int)$pfRev['id'] ?>">Your name</label>
                <input type="text" id="name<?= (int)$pfRev['id'] ?>" name="respondent_name"
                       maxlength="150" required autocomplete="name" placeholder="Who is approving this">

                <button class="btn btn--approve" type="submit" name="action" value="approve">
                    Approve this proof
                </button>

                <label for="body<?= (int)$pfRev['id'] ?>">Or tell us what needs changing</label>
                <textarea id="body<?= (int)$pfRev['id'] ?>" name="body" maxlength="2000"
                          placeholder="What is wrong, in your own words. If you would rather go back to an earlier version, say so here."></textarea>

                <button class="btn btn--change" type="submit" name="action" value="change"
                        formnovalidate onclick="return pfNeedsReason(this.form)">
                    Request a change
                </button>
                <p class="muted" style="margin:8px 0 0">
                    A change request needs your name and a few words about what is wrong —
                    otherwise we have to ring you to find out.
                </p>
            </form>
        </div>
    <?php endforeach; ?>

    <?php foreach ($pfSettled as $pfItem): ?>
        <?php $pfRev = $pfItem['latest']; ?>
        <div class="card" style="background:#f8fafc">
            <h2><?= e($pfItem['title']) ?> — approved</h2>
            <div class="muted">
                Approved<?= $pfRev['decided_name'] ? ' by ' . e($pfRev['decided_name']) : '' ?>
                on <?= date('j F Y', strtotime((string)$pfRev['decided_at'])) ?>.
                Nothing further is needed.
            </div>
            <a class="btn btn--file" style="margin-top:12px" href="<?= e($pfRev['file_path']) ?>" download>
                Download a copy
            </a>
        </div>
    <?php endforeach; ?>

    <?php if (!empty($lines)): ?>
        <div class="card">
            <h2>What is on this quote</h2>
            <table>
                <?php foreach ($lines as $pfLine): ?>
                    <tr style="border-bottom:1px solid #f3f4f6">
                        <td><?= e($pfLine['description']) ?></td>
                        <td class="r muted"><?= rtrim(rtrim(number_format((float)$pfLine['qty'], 2), '0'), '.') ?></td>
                        <td class="r"><?= e(money((float)$pfLine['line_total'])) ?></td>
                    </tr>
                <?php endforeach; ?>
                <tr>
                    <td colspan="2" style="padding-top:10px"><strong>Total</strong></td>
                    <td class="r" style="padding-top:10px"><strong><?= e(money((float)$link['total_amount'])) ?></strong></td>
                </tr>
            </table>
            <?php if (!$pfCanOrder): ?>
                <p class="muted" style="margin:12px 0 0">
                    Approving the drawing does not place the order — <?= e($link['author_name'] ?: 'your contact at USSC') ?>
                    will confirm everything else with you.
                </p>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <?php if ($pfCanOrder): ?>
        <?php
        /*
         * "Approve and place the order" - phase 3, under the conditions written in
         * docs/PROOF_APPROVAL.md before any of it was built. A SECOND, explicit button
         * well below the first one, with the figures it commits to shown above it.
         *
         * Wiring this into the Approve button instead was the thing the design
         * deliberately refused: the first person to open the link a second time to look
         * at the drawing again would have placed an order nobody placed.
         */
        $pfOrderRev = $pfWaiting[0]['latest'];
        $pfShip     = array_filter([
            (string)($pfOrder['ship_name'] ?? ''),
            (string)($pfOrder['ship_address_1'] ?? ''),
            (string)($pfOrder['ship_address_2'] ?? ''),
            trim(((string)($pfOrder['ship_city'] ?? '')) . ' ' . ((string)($pfOrder['ship_state'] ?? '')) . ' ' . ((string)($pfOrder['ship_zip'] ?? ''))),
        ], static fn (string $l): bool => trim($l) !== '');
        ?>
        <div class="card noprint">
            <h2>Happy for us to make a start?</h2>
            <p>
                If the drawing is right and you want us to go ahead, you can approve it and
                place the order in one step. You do not have to — approving on its own is
                fine, and we will ring you about the rest.
            </p>

            <table style="margin-top:12px">
                <tr>
                    <td class="muted">Total</td>
                    <td class="r"><strong><?= e(money((float)$pfOrder['total_amount'])) ?></strong></td>
                </tr>
                <tr>
                    <td class="muted">Payment terms</td>
                    <td class="r"><?= e((string)$pfOrder['terms_name']) ?></td>
                </tr>
                <?php if ($pfShip !== []): ?>
                    <tr>
                        <td class="muted" style="vertical-align:top">Shipping to</td>
                        <td class="r">
                            <?php foreach ($pfShip as $pfLineText): ?>
                                <div><?= e($pfLineText) ?></div>
                            <?php endforeach; ?>
                        </td>
                    </tr>
                <?php endif; ?>
                <?php if (!empty($pfOrder['po_number'])): ?>
                    <tr>
                        <td class="muted">Your PO</td>
                        <td class="r"><?= e((string)$pfOrder['po_number']) ?></td>
                    </tr>
                <?php endif; ?>
            </table>

            <form method="POST" action="/proof/<?= e($link['token']) ?>/respond">
                <input type="hidden" name="revision_id" value="<?= (int)$pfOrderRev['id'] ?>">

                <label for="ordername">Your name</label>
                <input type="text" id="ordername" name="respondent_name" maxlength="150"
                       required autocomplete="name" placeholder="Who is placing this order">

                <button class="btn btn--approve" type="submit" name="action" value="approve_order"
                        onclick="return pfConfirmOrder(this.form)">
                    Approve and place the order
                </button>
                <p class="muted" style="margin:8px 0 0">
                    This approves the drawing above and places the order for the amount shown.
                    <?= e($link['author_name'] ?: 'Your contact at USSC') ?> will confirm the
                    delivery date with you.
                </p>
            </form>
        </div>
    <?php endif; ?>

<?php endif; ?>

    <p class="muted" style="text-align:center;margin:24px 0 0">
        Sent to <?= e($link['sent_to']) ?>.
        Questions? Reply to the email this link came in.
    </p>
</div>

<script>
/* A change request with no words in it is a phone call we are trying to avoid, so the
   button says so rather than submitting and failing on the server. */
/* The one button on this page that commits money. A customer who meant to look at the
   drawing again should not place an order by mis-tapping on a phone. */
function pfConfirmOrder(form) {
    var name = form.querySelector('[name=respondent_name]');

    if (!name.value.trim()) { name.focus(); alert('Please enter your name.'); return false; }

    return confirm('Place the order for this quote?');
}

function pfNeedsReason(form) {
    var name = form.querySelector('[name=respondent_name]');
    var body = form.querySelector('[name=body]');

    if (!name.value.trim()) { name.focus(); alert('Please enter your name.'); return false; }
    if (!body.value.trim()) { body.focus(); alert('Please tell us what needs changing.'); return false; }

    return true;
}
</script>
</body>
</html>
