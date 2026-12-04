<?php
/**
 * The printable approval. Phase 2 of docs/PROOF_APPROVAL.md.
 *
 * Standalone on purpose: this is a document, not a screen. It goes in the job binder and
 * it is what gets sent back to a customer who asks "what did I approve?".
 *
 * The live proof link cannot answer that question — it always shows the CURRENT drawing,
 * so a later revision silently changes what it shows. This sheet names one revision and
 * freezes it.
 *
 * It states exactly what is known and not one word more. The link proves possession of
 * the address it was sent to; the name is what somebody typed. There is no signature
 * here and the sheet says so, because a record that overclaims is worth nothing the
 * first time it is tested.
 */

/*
 * 'approved_ordered' is an approval too - and the sheet that goes in the binder has to
 * say which of the two happened, because "they approved the drawing" and "they approved
 * the drawing and placed the order" are different things to be holding in a dispute.
 */
$shOrdered = $r['action'] === 'approved_ordered';
$shOk      = $shOrdered || $r['action'] === 'approved';
$shImage = (bool)preg_match('/\.(png|jpe?g|gif|webp)$/i', (string)$r['file_name']);
$shWhen  = static fn (?string $v): string => $v ? date('j F Y, g:ia', strtotime($v)) : '—';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?> — US Specialty Coatings</title>
<style>
    body { font-family: Inter, Arial, Helvetica, sans-serif; color:#111827; margin:0;
           padding:2rem; background:#f3f4f6; }
    .sheet { max-width:7.9in; margin:0 auto; background:#fff; padding:2.2rem 2.4rem;
             box-shadow:0 2px 12px rgba(0,0,0,.08); }
    h1 { font-size:1.25rem; margin:0; color:#222b59; }
    th { text-align:left; font-size:.72rem; text-transform:uppercase; letter-spacing:.05em;
         color:#6b7280; font-weight:700; padding:.45rem .9rem .45rem 0; vertical-align:top;
         width:11rem; }
    td { font-size:.92rem; padding:.45rem 0; vertical-align:top; }
    .noprint { margin:0 auto 1rem; max-width:7.9in; }

    /* The sheet is the document; the button that printed it is not part of it. */
    @media print {
        body { background:#fff; padding:0; }
        .sheet { box-shadow:none; max-width:none; padding:0; }
        .noprint { display:none; }
    }
</style>
</head>
<body>

<div class="noprint">
    <button onclick="window.print()"
            style="background:#0A3D91;color:#fff;border:none;padding:.55rem 1.1rem;border-radius:6px;
                   font-size:.9rem;font-weight:600;cursor:pointer">Print this sheet</button>
    <a href="/quotes/<?= (int)$r['quote_id'] ?>"
       style="margin-left:.8rem;color:#0A3D91;font-size:.9rem">&larr; Back to the quote</a>
</div>

<div class="sheet">

    <table style="width:100%;border-collapse:collapse;border-bottom:3px solid #222b59;padding-bottom:1rem">
        <tr>
            <td style="padding:0 0 1rem">
                <h1>Proof <?= $shOk ? 'approval' : 'change request' ?></h1>
                <div style="font-size:.85rem;color:#6b7280;margin-top:.25rem">
                    US Specialty Coatings
                </div>
            </td>
            <td style="padding:0 0 1rem;text-align:right;font-size:.85rem;color:#6b7280">
                Quote <strong style="color:#111827"><?= e($r['quote_number']) ?></strong>
                <?php if (!empty($r['so_number'])): ?>
                    <div>Sales order <strong style="color:#111827"><?= e($r['so_number']) ?></strong></div>
                <?php endif; ?>
                <div>Printed <?= date('j F Y') ?></div>
            </td>
        </tr>
    </table>

    <div style="margin:1.3rem 0;padding:.9rem 1.1rem;border-left:4px solid <?= $shOk ? '#16a34a' : '#d97706' ?>;
                background:<?= $shOk ? '#f0fdf4' : '#fffbeb' ?>">
        <div style="font-size:1.02rem">
            <strong><?= e($r['respondent_name']) ?></strong>
            <?= $shOrdered ? 'approved, and placed the order for,' : ($shOk ? 'approved' : 'asked for a change to') ?>
            <strong><?= e($r['artwork_title']) ?></strong>, revision <?= (int)$r['revision_no'] ?>,
            on <?= e($shWhen((string)$r['created_at'])) ?>.
        </div>
        <?php if (!empty($r['body'])): ?>
            <div style="margin-top:.7rem;font-size:.92rem;white-space:pre-wrap;
                        border-top:1px solid <?= $shOk ? '#bbf7d0' : '#fde68a' ?>;padding-top:.6rem">
                <?= e($r['body']) ?>
            </div>
        <?php endif; ?>
    </div>

    <table style="width:100%;border-collapse:collapse;margin-bottom:1.3rem">
        <tr><th>Customer</th><td><?= e($r['company_name'] ?: 'No company on file') ?></td></tr>
        <tr><th>Drawing</th>
            <td>
                <?= e($r['artwork_title']) ?> — revision <?= (int)$r['revision_no'] ?>
                <div style="font-size:.8rem;color:#6b7280"><?= e($r['file_name']) ?></div>
                <?php if (!empty($r['revision_notes'])): ?>
                    <div style="font-size:.84rem;color:#6b7280;margin-top:.2rem"><?= e($r['revision_notes']) ?></div>
                <?php endif; ?>
            </td></tr>
        <tr><th>Link sent to</th><td><?= e($r['sent_to']) ?></td></tr>
        <tr><th>Sent</th><td><?= e($shWhen((string)$r['sent_at'])) ?><?= $r['author_name'] ? ' · quote written by ' . e($r['author_name']) : '' ?></td></tr>
        <tr><th>First opened</th><td><?= e($shWhen($r['opened_at'])) ?></td></tr>
        <tr><th>Answered</th><td><?= e($shWhen((string)$r['created_at'])) ?></td></tr>
        <tr><th>Name given</th><td><?= e($r['respondent_name']) ?></td></tr>
        <?php if (!empty($r['respondent_ip'])): ?>
            <tr><th>From</th><td style="font-family:monospace;font-size:.85rem"><?= e($r['respondent_ip']) ?></td></tr>
        <?php endif; ?>
    </table>

    <?php /* The drawing itself, so the sheet stands on its own in a binder years later. */ ?>
    <div style="border:1px solid #e5e7eb;padding:1rem;text-align:center;margin-bottom:1.3rem">
        <?php if ($shImage): ?>
            <img src="<?= e($r['file_path']) ?>" alt="<?= e($r['artwork_title']) ?>"
                 style="max-width:100%;max-height:7in">
        <?php else: ?>
            <div style="font-size:.9rem;color:#6b7280;padding:1.5rem 0">
                The drawing is a <?= e(strtoupper(pathinfo((string)$r['file_name'], PATHINFO_EXTENSION) ?: 'file')) ?> and
                is not shown here.
                <div style="margin-top:.5rem">
                    <a href="<?= e($r['file_path']) ?>" style="color:#0A3D91"><?= e($r['file_name']) ?></a>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <?php
    /*
     * The honest paragraph. It is the whole reason this sheet is worth printing: a
     * document that claims a signature it does not have is worse than no document, and
     * this one has to survive somebody reading it closely in a disagreement.
     */
    ?>
    <div style="font-size:.78rem;color:#6b7280;line-height:1.55;border-top:1px solid #e5e7eb;padding-top:.9rem">
        This record was made when someone opened the proof link emailed to
        <strong><?= e($r['sent_to']) ?></strong> and typed the name above. It shows that the
        drawing was <?= $shOk ? 'approved' : 'queried' ?> by a person with access to that
        mailbox, together with the time it happened. It is not a signature and USSCOS did
        not verify who typed it.
        <?php if ($shOk): ?>
            Revision <?= (int)$r['revision_no'] ?> is the version that was approved;
            any later revision of this drawing was not.
        <?php endif; ?>
    </div>

</div>

</body>
</html>
