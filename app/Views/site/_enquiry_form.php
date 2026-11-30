<?php
/**
 * The enquiry form: contact page, quote page, and every quote-only listing.
 *
 * $about  what it is about (a listing's name), carried into the lead
 * $back   where to come back to, with ?sent=1 or ?error=… appended
 * $sent   '1' once it has gone
 * $error  a message to show, if it was refused
 * $quote  true when it is a quote request, which changes the wording only
 * $form   'contact' (the default), 'paint_quote' or 'stencil_quote'. The three forms
 *         usscos.com carried, now served from here. They differ only by the questions
 *         in the middle: one endpoint, one honeypot, one validation path, because
 *         three copies of a form is three places for a spam check to go stale.
 *
 * Posts to /enquire as multipart, so artwork travels with it. The 'website' field is a
 * honeypot: hidden from people, filled in by bots.
 */
$about = (string)($about ?? '');
$sent  = (string)($sent ?? '');
$error = (string)($error ?? '');
$quote = (bool)($quote ?? false);
$form  = (string)($form ?? 'contact');
$old   = (array)($old ?? []);
$co    = config('site.company');

/* Uniquely named and guarded: two views defining one function in a request is a
   fatal error, and the symptom is a page that renders halfway and stops. */
if (!function_exists('enq_old')) {
    function enq_old(array $old, string $key, string $fallback = ''): string
    {
        $v = $old[$key] ?? $fallback;
        return is_scalar($v) ? (string)$v : $fallback;
    }
}

$paint   = $form === 'paint_quote';
$stencil = $form === 'stencil_quote';
?>
<div id="enquiry" style="border:1px solid var(--line);border-radius:10px;padding:1.5rem;background:#fff;max-width:40rem">
  <?php if ($sent === '1'): ?>
    <h2 style="margin:0 0 .5rem;font-size:1.25rem">Thank you</h2>
    <p style="margin:0;color:#374151">
      We have your message<?= $about !== '' ? ' about <strong>' . e($about) . '</strong>' : '' ?>
      and will get back to you soon (<?= e($co['hours']) ?>).
      Need us sooner? Call <a href="tel:<?= e(preg_replace('/\D/', '', $co['phone'])) ?>"><?= e($co['phone']) ?></a>.
    </p>
  <?php else: ?>
    <h2 style="margin:0 0 .35rem;font-size:1.25rem"><?=
        $paint ? 'Request a quote'
      : ($stencil ? 'Request a stencil quote'
      : ($quote ? 'Request a quote' : 'Send us a message')) ?></h2>
    <p style="margin:0 0 1.1rem;color:var(--mut);font-size:.9rem">
      <?=
        $paint ? 'Tell us what you are marking and how much you need. We will come back with pricing and a recommendation.'
      : ($stencil ? 'Tell us what you need cut, the size, and send your artwork or a sketch. We quote it and send a proof before anything is cut.'
      : ($quote
          ? 'Tell us what you need, the size, and send your artwork or a sketch. We will quote it and send a proof before anything is cut.'
          : 'Questions about sizing, materials, volume pricing or stencils for your chain? We are happy to help.')) ?>
    </p>

    <?php if ($error !== ''): ?>
      <div class="note" style="border-color:#fca5a5;background:#fef2f2;color:#991b1b;margin-bottom:1rem"><?= e($error) ?></div>
    <?php endif; ?>

    <?php if ($about !== ''): ?>
      <div style="font-size:.85rem;margin-bottom:1rem">About: <strong><?= e($about) ?></strong></div>
    <?php endif; ?>

    <form method="POST" action="/enquire" enctype="multipart/form-data">
      <input type="hidden" name="about" value="<?= e($about) ?>">
      <input type="hidden" name="form_type" value="<?= e($form) ?>">
      <input type="hidden" name="back" value="<?= e($back) ?>">
      <input type="hidden" name="started" value="<?= time() ?>">
      <input type="text" name="website" tabindex="-1" autocomplete="off" aria-hidden="true"
             style="position:absolute;left:-10000px;width:1px;height:1px;opacity:0">

      <table style="width:100%;border-collapse:separate;border-spacing:0 .7rem">
        <tr>
          <td style="width:50%;padding-right:.5rem;vertical-align:top">
            <label class="fl" for="enq-name">Your name</label>
            <input class="fi" id="enq-name" name="name" autocomplete="name" required>
          </td>
          <td style="width:50%;padding-left:.5rem;vertical-align:top">
            <label class="fl" for="enq-email">Email</label>
            <input class="fi" id="enq-email" name="email" type="email" autocomplete="email" required>
          </td>
        </tr>
        <tr>
          <td style="padding-right:.5rem;vertical-align:top">
            <label class="fl" for="enq-phone">Phone <span style="font-weight:400;color:var(--mut)">(optional)</span></label>
            <input class="fi" id="enq-phone" name="phone" type="tel" autocomplete="tel">
          </td>
          <td style="padding-left:.5rem;vertical-align:top">
            <label class="fl" for="enq-org">School, team or company <span style="font-weight:400;color:var(--mut)">(optional)</span></label>
            <input class="fi" id="enq-org" name="org" autocomplete="organization">
          </td>
        </tr>
        <?php if ($paint || $stencil): ?>
        <tr>
          <td colspan="2">
            <label class="fl" for="enq-addr">Where is the work? <span style="font-weight:400;color:var(--mut)">(optional — helps us quote shipping)</span></label>
            <input class="fi" id="enq-addr" name="address_line1" autocomplete="address-line1" value="<?= e(enq_old($old, 'address_line1')) ?>">
          </td>
        </tr>
        <tr>
          <td style="padding-right:.5rem;vertical-align:top">
            <label class="fl" for="enq-city">City <span style="font-weight:400;color:var(--mut)">(optional)</span></label>
            <input class="fi" id="enq-city" name="city" autocomplete="address-level2" value="<?= e(enq_old($old, 'city')) ?>">
          </td>
          <td style="padding-left:.5rem;vertical-align:top">
            <table style="width:100%;border-collapse:separate;border-spacing:0"><tr>
              <td style="width:50%;padding-right:.35rem">
                <label class="fl" for="enq-state">State</label>
                <?php /* A datalist, not a <select>: the 50 states are suggested and
                         typed entry still works. A real enquiry came from Brisbane,
                         and a closed dropdown would have had nothing for it. */ ?>
                <input class="fi" id="enq-state" name="state" list="enq-states"
                       autocomplete="address-level1" value="<?= e(enq_old($old, 'state')) ?>">
                <datalist id="enq-states">
                  <?php foreach ([
                      'Alabama','Alaska','Arizona','Arkansas','California','Colorado','Connecticut',
                      'Delaware','Washington DC','Florida','Georgia','Hawaii','Idaho','Illinois',
                      'Indiana','Iowa','Kansas','Kentucky','Louisiana','Maine','Maryland',
                      'Massachusetts','Michigan','Minnesota','Mississippi','Missouri','Montana',
                      'Nebraska','Nevada','New Hampshire','New Jersey','New Mexico','New York',
                      'North Carolina','North Dakota','Ohio','Oklahoma','Oregon','Pennsylvania',
                      'Rhode Island','South Carolina','South Dakota','Tennessee','Texas','Utah',
                      'Vermont','Virginia','Washington','West Virginia','Wisconsin','Wyoming',
                  ] as $stateName): ?>
                    <option value="<?= e($stateName) ?>"></option>
                  <?php endforeach; ?>
                </datalist>
              </td>
              <td style="width:50%;padding-left:.35rem">
                <?php /* Free text, never a 5-digit check: enquiries come from Canada
                         and further afield, and a US-shaped validator turns them away. */ ?>
                <label class="fl" for="enq-zip">ZIP / postcode</label>
                <input class="fi" id="enq-zip" name="postal_code" autocomplete="postal-code" value="<?= e(enq_old($old, 'postal_code')) ?>">
              </td>
            </tr></table>
          </td>
        </tr>
        <tr>
          <td colspan="2">
            <?php /* Asked, because without it an overseas enquiry has to put its
                     answer in the State box: the Brisbane lead on record reads
                     "St Lucia, AL 4067", where AL is Alabama. Blank means US,
                     which is the common case and needs no typing. */ ?>
            <label class="fl" for="enq-country">Country <span style="font-weight:400;color:var(--mut)">(leave blank if US)</span></label>
            <input class="fi" id="enq-country" name="country" list="enq-countries" style="max-width:24rem"
                   autocomplete="country-name" value="<?= e(enq_old($old, 'country')) ?>">
            <datalist id="enq-countries">
              <?php foreach (['Canada', 'Mexico', 'United Kingdom', 'Australia', 'New Zealand', 'Ireland'] as $countryName): ?>
                <option value="<?= e($countryName) ?>"></option>
              <?php endforeach; ?>
            </datalist>
          </td>
        </tr>
        <?php endif; ?>

        <?php if ($stencil): ?>
        <tr>
          <td style="padding-right:.5rem;vertical-align:top">
            <label class="fl" for="enq-needed">Needed by <span style="font-weight:400;color:var(--mut)">(optional)</span></label>
            <input class="fi" id="enq-needed" name="needed_by" type="date" value="<?= e(enq_old($old, 'needed_by')) ?>">
          </td>
          <td style="padding-left:.5rem;vertical-align:top">
            <label class="fl" for="enq-needspaint">Do you need paint as well?</label>
            <select class="fi" id="enq-needspaint" name="needs_paint">
              <?php foreach (['', 'Yes', 'No'] as $np): ?>
                <option value="<?= e($np) ?>" <?= enq_old($old, 'needs_paint') === $np ? 'selected' : '' ?>><?= $np === '' ? '— Select —' : e($np) ?></option>
              <?php endforeach; ?>
            </select>
          </td>
        </tr>
        <tr>
          <td colspan="2">
            <label class="fl" for="enq-gallons">Roughly how many gallons? <span style="font-weight:400;color:var(--mut)">(only if you need paint)</span></label>
            <input class="fi" id="enq-gallons" name="paint_gallons" type="number" min="0" step="1" style="max-width:12rem"
                   value="<?= e(enq_old($old, 'paint_gallons')) ?>">
          </td>
        </tr>
        <?php endif; ?>

        <?php if ($paint || $stencil): ?>
        <tr>
          <td style="padding-right:.5rem;vertical-align:top">
            <label class="fl" for="enq-uses">Do you currently use marking paint?</label>
            <select class="fi" id="enq-uses" name="uses_paint">
              <?php foreach (['', 'Yes', 'No'] as $u): ?>
                <option value="<?= e($u) ?>" <?= enq_old($old, 'uses_paint') === $u ? 'selected' : '' ?>><?= $u === '' ? '— Select —' : e($u) ?></option>
              <?php endforeach; ?>
            </select>
          </td>
          <td style="padding-left:.5rem;vertical-align:top">
            <label class="fl" for="enq-brand">Current brand <span style="font-weight:400;color:var(--mut)">(if any)</span></label>
            <input class="fi" id="enq-brand" name="current_brand" value="<?= e(enq_old($old, 'current_brand')) ?>">
          </td>
        </tr>
        <tr>
          <td colspan="2">
            <label class="fl" for="enq-color">Which color do you need?</label>
            <input class="fi" id="enq-color" name="paint_color" style="max-width:24rem"
                   value="<?= e(enq_old($old, 'paint_color')) ?>">
          </td>
        </tr>
        <tr>
          <td colspan="2">
            <label class="fl">Products needed <span style="font-weight:400;color:var(--mut)">(select all that apply)</span></label>
            <div style="display:flex;flex-wrap:wrap;gap:.35rem .9rem;font-size:.9rem">
              <?php
              /* $prodKey/$prodLabel, never $val: a foreach key that shadows a helper
                 closure's name is the fault recorded in CLAUDE.md. */
              $chosen = (array)($old['products'] ?? []);
              foreach (['Aerosol', 'Bulk Paint', 'Robot Paint', 'Other'] as $prodLabel): ?>
                <label style="display:inline-flex;align-items:center;gap:.3rem">
                  <input type="checkbox" name="products[]" value="<?= e($prodLabel) ?>"
                         <?= in_array($prodLabel, $chosen, true) ? 'checked' : '' ?>>
                  <?= e($prodLabel) ?>
                </label>
              <?php endforeach; ?>
            </div>
            <input class="fi" name="products_other" style="margin-top:.5rem"
                   placeholder="Anything else you need — product, colour or quantity"
                   value="<?= e(enq_old($old, 'products_other')) ?>">
          </td>
        </tr>
        <?php endif; ?>

        <?php if (!$quote && $about === ''): ?>
        <tr>
          <td colspan="2">
            <?php /* A subject line people write, not a list they pick from. The five
                     options here before ("A question", "A quote"...) told whoever
                     opened the lead nothing a glance at the message would not, and
                     every enquiry arrived labelled with one of five words.
                     Named `subject` so it reads as "Subject: ..." in the notes, which
                     is the shape LeadNoteParser knows and contactNotes writes. */ ?>
            <label class="fl" for="enq-subject">Subject</label>
            <input class="fi" id="enq-subject" name="subject" maxlength="150"
                   placeholder="What is this about?" value="<?= e(enq_old($old, 'subject')) ?>">
          </td>
        </tr>
        <?php endif; ?>
        <tr>
          <td colspan="2">
            <label class="fl" for="enq-message"><?=
              $paint ? 'What products do you need a quote on?'
            : ($stencil ? 'What do you need cut?' : 'Message') ?></label>
            <textarea class="fi" id="enq-message" name="message" rows="6" maxlength="5000" required
                      placeholder="<?=
                        $paint ? 'Surface, area, and how much you expect to use.'
                      : ($stencil ? 'Wording or artwork, letter height, material and how many pieces.'
                      : ($about !== '' ? 'Tell us about your field or site, the size you need and your artwork.' : 'How can we help?')) ?>"></textarea>
          </td>
        </tr>
        <?php if ($paint || $stencil): ?>
        <tr>
          <td colspan="2">
            <label class="fl" for="enq-heard">How did you hear about us? <span style="font-weight:400;color:var(--mut)">(optional)</span></label>
            <select class="fi" id="enq-heard" name="hear_about_us" style="max-width:24rem">
              <option value="">— Select —</option>
              <?php foreach (['Google Search', 'Social Media', 'Referral from a friend or colleague', 'Trade show or event', 'Existing customer', 'Other'] as $src): ?>
                <option value="<?= e($src) ?>" <?= enq_old($old, 'hear_about_us') === $src ? 'selected' : '' ?>><?= e($src) ?></option>
              <?php endforeach; ?>
            </select>
          </td>
        </tr>
        <?php endif; ?>
        <tr>
          <td colspan="2">
            <label class="fl" for="enq-file">Attach artwork or a sketch
              <span style="font-weight:400;color:var(--mut)">(optional: PDF, AI, EPS, SVG, PNG or JPG, up to 25 MB)</span></label>
            <input id="enq-file" name="artwork" type="file" accept=".pdf,.ai,.eps,.svg,.png,.jpg,.jpeg,.gif,.webp"
                   style="font:inherit;font-size:.88rem">
          </td>
        </tr>
      </table>

      <button class="b b-p" type="submit" style="margin-top:.5rem"><?= ($paint || $stencil) ? 'Request a quote' : 'Send' ?></button>
    </form>
  <?php endif; ?>
</div>
<style>
.fl{display:block;font-size:.8rem;font-weight:600;margin-bottom:.3rem;color:var(--ink)}
.fi{width:100%;box-sizing:border-box;padding:.6rem .7rem;border:1px solid var(--line);border-radius:6px;font:inherit;font-size:.92rem;background:#fff}
.fi:focus{outline:2px solid var(--blue);outline-offset:-1px;border-color:var(--blue)}
@media (max-width:560px){#enquiry td{display:block;width:auto!important;padding:0!important}}
</style>
