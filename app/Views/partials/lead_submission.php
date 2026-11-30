<?php
/**
 * What the visitor actually filled in.
 *
 * Expects $submissions (from LeadSubmissionRepository::forLead).
 *
 * This sits in the MAIN column, above opportunities and quotes, because on a web
 * lead it is the only thing on the page nobody can reconstruct: the opportunities
 * and quotes panels start empty, and the enquiry is why the record exists.
 *
 * Guarded and uniquely named per the convention — two views defining one function
 * in a request is fatal, and the symptom is a page that stops halfway.
 */
if (!function_exists('lead_submission_rows')) {
    function lead_submission_rows(array $fields): void
    {
        foreach ($fields as $f) {
            if ($f['long']) {
                echo '<tr><td colspan="2" style="padding:.6rem 1.25rem;border-top:1px solid #f1f3f5">'
                    . '<div style="font-size:.72rem;text-transform:uppercase;letter-spacing:.04em;color:#6b7280;font-weight:700;margin-bottom:.25rem">'
                    . e($f['label']) . '</div>'
                    . '<div style="font-size:.9rem;color:#111;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere">'
                    . e($f['value']) . '</div></td></tr>';
                continue;
            }

            echo '<tr>'
                . '<td style="padding:.5rem 1rem .5rem 1.25rem;border-top:1px solid #f1f3f5;'
                . 'font-size:.82rem;color:#6b7280;vertical-align:top;width:190px">'
                . e($f['label']) . '</td>'
                . '<td style="padding:.5rem 1.25rem .5rem 0;border-top:1px solid #f1f3f5;'
                . 'font-size:.9rem;color:#111;overflow-wrap:anywhere">';

            // Live where it helps, plain where it does not: an email and a phone
            // number on a lead exist to be used, and making them clickable here
            // saves the copy-paste the left-hand panel already saves.
            if ($f['key'] === 'email') {
                echo '<a href="mailto:' . e($f['value']) . '">' . e($f['value']) . '</a>';
            } elseif ($f['key'] === 'phone') {
                echo '<a href="tel:' . e($f['value']) . '">' . e($f['value']) . '</a>';
            } else {
                echo e($f['value']);
            }

            echo '</td></tr>';
        }
    }
}
?>

<?php foreach ($submissions as $sub):
    $fields = \App\Services\Web\LeadForm::fields($sub['form_type'], $sub['payload']);
    if (!$fields) continue;
?>
<div class="card" style="padding:0;overflow:hidden">
    <div style="display:flex;align-items:center;justify-content:space-between;gap:1rem;padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">
            <?= e(\App\Services\Web\LeadForm::title($sub['form_type'], $sub['form_label'])) ?>
        </h3>
        <span style="font-size:.8rem;color:#6b7280;text-align:right">
            <?php if (!empty($sub['is_reconstructed'])): ?>
                <?php /* Said plainly, not hidden in a tooltip: these fields were parsed
                         back out of the notes long after the fact, and anyone reading a
                         figure off them should know the questions were inferred. */ ?>
                <span class="badge badge--neutral" style="margin-right:.4rem"
                      title="Parsed from the lead's notes, not captured when the form was sent">Reconstructed</span>
            <?php endif; ?>
            <?= date('M j, Y g:i a', strtotime((string)$sub['submitted_at'])) ?>
            <?php if (!empty($sub['source_site'])): ?>
                &middot; <?= e($sub['source_site']) ?>
            <?php endif; ?>
        </span>
    </div>
    <?php /* table-layout:fixed is what keeps a long unbroken value - an email at a
       long domain - from stretching the table past the card. It also means a
       width:1% label column collapses to nothing and the labels print on top of
       the values, so the label column is given a real width. */ ?>
    <table style="width:100%;border-collapse:collapse;table-layout:fixed">
        <?php lead_submission_rows($fields); ?>
    </table>
</div>
<?php endforeach; ?>
