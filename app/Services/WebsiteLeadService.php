<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\LeadRepository;
use App\Repositories\LeadSubmissionRepository;
use App\Services\Web\LeadForm;

/**
 * Turning a website inquiry into a lead, for every door one comes in by.
 *
 * Two doors today: the webhook the old public site posts to, and the storefront's own
 * forms, which call straight in - they are inside this application, so posting to its
 * own webhook over HTTP would be indirection that can fail without being noticed. They used to be one private method on
 * WebhookController, which meant the storefront could only reach it by posting to
 * itself over HTTP. One service, so a lead from either looks the same in the list.
 */
class WebsiteLeadService
{
    /** Artwork a customer may attach. Vector formats included: that is what a logo arrives as. */
    public const FILE_TYPES = ['pdf', 'ai', 'eps', 'svg', 'png', 'jpg', 'jpeg', 'gif', 'webp'];
    public const FILE_MAX   = 25 * 1024 * 1024;

    private LeadRepository $leads;

    public function __construct()
    {
        $this->leads = new LeadRepository();
    }

    /**
     * The storefront form. Returns the lead id.
     *
     * $d: name, email, phone, org, topic, message, about (the product or page it was sent
     * from). $file: one entry of $_FILES, or null.
     *
     * Artwork goes to storage/, OUTSIDE the web root, and is reached only through the
     * signed-in /leads/artwork?f={name} route. A customer's SVG or PDF is not ours: served
     * from os.usscos.com an SVG would run with the staff application's origin.
     */
    /**
     * The paint and stencil quote forms, served from the storefront.
     *
     * Deliberately the same shape the webhook produces for the same form: the same
     * notes builder, the same routing settings, the same stored payload keys. A lead
     * must not be readable as "came through the new site" or "came through the old
     * one" - the whole point of moving the forms here is that nothing downstream
     * notices which door it came in by.
     */
    private function siteQuote(string $formType, array $d, ?array $file): int
    {
        $name    = trim((string)($d['name'] ?? ''));
        $parts   = preg_split('/\s+/', $name, 2) ?: [''];
        $stencil = $formType === 'stencil_quote';
        $routing = $this->routing();

        $payload = array_filter([
            /*
             * Which listing it was sent from. These forms are embedded on the stencil
             * listings as well as standing on their own page, and without this a quote
             * raised from the endzone listing arrives saying only "stencil quote" -
             * the one thing the person answering most needs to know.
             */
            'about'         => trim((string)($d['about'] ?? '')),
            'first_name'    => $parts[0] ?? '',
            'last_name'     => $parts[1] ?? '',
            'company'       => trim((string)($d['org'] ?? '')),
            'email'         => trim((string)($d['email'] ?? '')),
            'phone'         => trim((string)($d['phone'] ?? '')),
            'address_line1' => (string)($d['address_line1'] ?? ''),
            'city'          => (string)($d['city'] ?? ''),
            'state'         => (string)($d['state'] ?? ''),
            'postal_code'   => (string)($d['postal_code'] ?? ''),
            'country'       => (string)($d['country'] ?? ''),
            'hear_about_us' => (string)($d['hear_about_us'] ?? ''),
            /*
             * The paint questions are on BOTH forms. A stencil job that also needs
             * paint is the common case, and asking what they use today on the stencil
             * form is the difference between a quote and a second phone call.
             */
            'uses_paint'    => (string)($d['uses_paint'] ?? ''),
            'current_brand' => (string)($d['current_brand'] ?? ''),
            'paint_color'   => (string)($d['paint_color'] ?? ''),
        ] + ($stencil ? [
            'project_description' => trim((string)($d['message'] ?? '')),
            'needed_by'           => (string)($d['needed_by'] ?? ''),
            'needs_paint'         => (string)($d['needs_paint'] ?? ''),
            'paint_gallons'       => (string)($d['paint_gallons'] ?? ''),
        ] : [
            'notes'         => trim((string)($d['message'] ?? '')),
        ]), static fn ($v) => $v !== '' && $v !== []);

        // Checkbox group: kept as an array, which is what the stored record and the
        // notes builder both expect. array_filter above would drop it if empty.
        if (!empty($d['products'])) {
            $payload['products'] = (array)$d['products'];
        }

        $attachment = $file !== null ? $this->storeArtwork($file) : null;
        if ($attachment !== null) {
            $payload['attachment'] = $attachment;
        }

        /*
         * Stencil quotes have a fixed owner and are not territorial — Chip takes them all
         * and hands them on if needed. Paint goes by territory first, then the rota.
         */
        $assignedTo = $stencil
            ? ($routing['stencil_user_id'] ?? null)
            : $this->assigneeFor($routing, $payload['state'] ?? null);

        $id = $this->createLead([
            'first_name'    => $payload['first_name'] ?? '',
            'last_name'     => $payload['last_name'] ?? '',
            'company'       => $payload['company'] ?? null,
            'email'         => $payload['email'] ?? '',
            'phone'         => $payload['phone'] ?? null,
            'address_line1' => $payload['address_line1'] ?? null,
            'city'          => $payload['city'] ?? null,
            'state'         => $payload['state'] ?? null,
            'postal_code'   => $payload['postal_code'] ?? null,
            'country'       => $payload['country'] ?? null,
            'source'        => $stencil ? 'Website — Stencil Quote Request' : 'Website — Paint Quote Request',
            /*
             * A quote request writes NO notes, paint or stencil. Every answer is in
             * the submission record above it, printed as the form asked it, so
             * copying it into the notes said the same thing twice and left no empty
             * space for the one thing notes are for: what somebody here learns
             * afterwards. null, not '', so createLead leaves the field alone
             * entirely (the address block included) rather than opening it with a
             * paragraph nobody typed.
             */
            'notes'         => null,
            'assigned_to'   => $assignedTo,
            'attachment'    => $attachment,
            // Not detected: this form IS on this host, so the host is the answer.
            'source_site'   => self::thisHost(),
        ]);

        $this->recordSubmission($id, $formType, $payload, self::thisHost());

        if ($stencil && strcasecmp((string)($payload['needs_paint'] ?? ''), 'yes') === 0) {
            $gallons = !empty($payload['paint_gallons'])
                ? ' (~' . (int)$payload['paint_gallons'] . ' gal)'
                : '';
            $this->paintFollowUpTask($id, $name, $gallons, $routing);
        }

        $notifyEmail = $stencil ? $routing['stencil_email'] : $routing['paint_email'];
        if (!$stencil && $assignedTo) {
            $rep = \App\Core\Database::selectOne('SELECT email FROM users WHERE id = ?', [$assignedTo]);
            if ($rep) $notifyEmail = $rep['email'];
        }

        $rows = '<table style="width:100%;border-collapse:collapse">';
        foreach (\App\Services\Web\LeadForm::fields($formType, $payload) as $f) {
            $rows .= $this->row($f['label'], $f['value']);
        }
        $rows .= '</table>';

        $this->notify(
            $notifyEmail,
            ($stencil ? 'New Stencil Quote Request — ' : 'New Paint Quote Request — ') . $name,
            $rows
        );

        return $id;
    }

    /**
     * A stencil quote that also needs paint has a second thing to sell, and it is
     * forgotten unless somebody is told. The task goes to whoever owns the lead —
     * the stencil assignee — NOT to the paint round robin: one lead has one owner,
     * and they transfer it if the paint side should go to someone else. Putting a
     * second rep on the lead was the earlier behaviour and was wrong.
     * On the service so BOTH doors raise it: it was on WebhookController, so the
     * storefront's stencil form created the lead and silently dropped the paint half.
     */
    public function paintFollowUpTask(int $leadId, string $contactName, string $gallons, array $routing): void
    {
        \App\Core\Database::insert(
            'INSERT INTO tasks
                (title, description, lead_id, assigned_to, priority, status, created_by, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, NOW(), NOW())',
            [
                'Follow up on paint interest — ' . $contactName,
                'This stencil quote request includes a paint need' . $gallons . '. Follow up to discuss paint options.',
                $leadId,
                $routing['stencil_user_id'] ?? null,
                'high',
                'open',
                1,
            ]
        );
    }

    /**
     * Who gets this lead: the state's owner if it has one, otherwise the next in the rota.
     *
     * Chip, 2 Dec 2026: "if it is Michigan, it will go to Chris Danis. If no state, round
     * robin." So territory is a layer IN FRONT of the rota, not a replacement for it.
     *
     * The order matters twice over. Obviously a Michigan lead has to reach Chris. Less
     * obviously, the rota's index must NOT advance when territory answered — nextPaintRep
     * advances it as a side effect of being called, so calling it first "just to see" and
     * then discarding the answer would push every other rep down the list every time a
     * Michigan lead arrived. The rota is only consulted when it is actually used.
     *
     * A null state is not a problem to be solved here. Leads with no state are the common
     * case — most of the ones in the system have none, because the public form rightly
     * does not demand one from a customer in Ontario — and they fall through to the rota,
     * which is what it is for.
     */
    public function assigneeFor(array $routing, ?string $state): ?int
    {
        $owner = self::repForState($state);

        return $owner ?? $this->nextPaintRep($routing);
    }

    /**
     * The user who owns this state's leads, or null.
     *
     * Static and dependency-free so the webhook, the storefront form and the check
     * script all ask the same question of the same table.
     */
    public static function repForState(?string $state): ?int
    {
        $code = UsStates::code($state);

        if ($code === null) {
            return null;
        }

        /*
         * Joined to users and filtered on is_active: a territory pointing at somebody
         * who has left would route leads into a login nobody opens, which is worse than
         * no territory at all. The rota picks those up instead.
         */
        $row = \App\Core\Database::selectOne(
            'SELECT t.user_id
               FROM lead_territories t
               JOIN users u ON u.id = t.user_id AND u.is_active = 1
              WHERE t.state_code = ?',
            [$code]
        );

        return $row === false ? null : (int)$row['user_id'];
    }

    /**
     * The next paint rep in the round robin, advancing the stored index.
     *
     * Moved off WebhookController so the storefront's paint quote form shares ONE
     * counter with the webhook. Two copies reading the same setting would each
     * advance it, and the rota would skip reps depending on which door a lead
     * happened to come in by.
     */
    public function nextPaintRep(array $routing): ?int
    {
        $pool = array_filter(explode(',', $routing['paint_pool'] ?? ''));
        if (empty($pool)) {
            return null;
        }

        $pool  = array_values($pool);
        $index = (int)($routing['paint_next_index'] ?? 0);
        if ($index >= count($pool)) $index = 0;

        $userId = (int)$pool[$index];

        // Advance the index
        $next = ($index + 1) % count($pool);
        \App\Core\Database::update(
            "UPDATE settings SET setting_value = ? WHERE setting_key = 'lead_routing_paint_next_index'",
            [(string)$next]
        );

        return $userId;
    }

    /**
     * Record the form as it arrived, beside the lead it made (migration 134).
     *
     * Never fatal: the lead and its notification have already happened, and losing
     * the inquiry because the record of it would not save is the worse outcome.
     */
    public function recordSubmission(int $leadId, string $formType, array $payload, ?string $site): void
    {
        try {
            (new LeadSubmissionRepository())->create(
                $leadId,
                $formType,
                LeadForm::title($formType),
                $site,
                $payload
            );
        } catch (\Throwable $e) {
            \error_log('Lead submission not recorded for lead ' . $leadId . ': ' . $e->getMessage());
        }
    }

    // -------------------------------------------------------------------------
    // Notes builders
    //
    // One copy, used by the storefront forms and by the webhook. They were private
    // to WebhookController, so the storefront could only have matched them by
    // copying them - and two copies of a format drift the first time one is edited.
    // -------------------------------------------------------------------------

    /**
     * No longer called when a form arrives — no website form writes notes any more.
     * Kept because it is the shape the reconstructed leads' notes are written in,
     * and LeadNoteParser reads that shape back.
     */
    public static function contactNotes(array $d): string
    {
        $lines = ['Subject: ' . ($d['subject'] ?? '')];
        if (!empty($d['message'])) $lines[] = "\n" . $d['message'];
        return implode("\n", $lines);
    }

    /**
     * No longer called when a quote arrives — see contactNotes() above. Kept for the
     * same reason: it is the shape the reconstructed leads' notes are written in.
     */
    public static function paintNotes(array $d): string
    {
        $lines = [];
        // The listing it came from, when it came from one. First, because it is the
        // subject the rest of the answers are about.
        if (!empty($d['about'])) $lines[] = 'About: ' . $d['about'];
        if (!empty($d['uses_paint']))    $lines[] = 'Currently uses marking paint: ' . $d['uses_paint'];
        if (!empty($d['current_brand'])) $lines[] = 'Current brand: ' . $d['current_brand'];
        if (!empty($d['paint_color']))   $lines[] = 'Color needed: ' . $d['paint_color'];
        if (!empty($d['products']))      $lines[] = 'Products needed: ' . implode(', ', (array)$d['products']);
        if (!empty($d['hear_about_us'])) $lines[] = 'Lead source: ' . $d['hear_about_us'];
        if (!empty($d['notes']))         $lines[] = "\nNotes: " . $d['notes'];
        return implode("\n", $lines);
    }

    /**
     * No longer called when a stencil quote arrives — web leads keep their notes
     * empty for staff to write in. Kept because it is the shape the 14 reconstructed
     * leads' notes are in, and LeadNoteParser reads it back.
     */
    public static function stencilNotes(array $d): string
    {
        $lines = [];
        if (!empty($d['about'])) $lines[] = 'About: ' . $d['about'];
        if (!empty($d['project_description'])) $lines[] = $d['project_description'];
        if (!empty($d['needed_by']))           $lines[] = 'Needed by: ' . $d['needed_by'];
        if (!empty($d['needs_paint']))         $lines[] = 'Needs paint: ' . $d['needs_paint'];
        if (!empty($d['paint_gallons']))       $lines[] = 'Est. paint gallons: ' . $d['paint_gallons'];
        if (!empty($d['hear_about_us']))       $lines[] = 'Lead source: ' . $d['hear_about_us'];
        return implode("\n", $lines);
    }

    public function siteInquiry(array $d, ?array $file): int
    {
        $formType = (string)($d['form_type'] ?? 'contact');

        if ($formType === 'paint_quote' || $formType === 'stencil_quote') {
            return $this->siteQuote($formType, $d, $file);
        }

        $name  = trim((string)($d['name'] ?? ''));
        $parts = preg_split('/\s+/', $name, 2) ?: [''];
        $about = trim((string)($d['about'] ?? ''));
        $topic = trim((string)($d['topic'] ?? ''));
        $isStencil = stripos($about . ' ' . $topic, 'stencil') !== false;

        $attachment = $file !== null ? $this->storeArtwork($file) : null;

        $routing = $this->routing();

        $id = $this->createLead([
            'first_name'  => $parts[0] ?? '',
            'last_name'   => $parts[1] ?? '',
            'company'     => trim((string)($d['org'] ?? '')) ?: null,
            'email'       => trim((string)($d['email'] ?? '')),
            'phone'       => trim((string)($d['phone'] ?? '')) ?: null,
            'source'      => $isStencil ? 'Website — Stencil Quote Request' : 'Website — Contact Form',
            /*
             * No notes, contact form included. Every answer is in the submission
             * row below it, so the notes stay empty for whatever somebody here
             * learns afterwards.
             */
            'notes'       => null,
            'assigned_to' => $isStencil ? ($routing['stencil_user_id'] ?? null) : ($routing['general_user_id'] ?? null),
            'attachment'  => $attachment,
            // Not detected: this form IS on this host, so the host is the answer.
            'source_site' => self::thisHost(),
        ]);

        /*
         * The general inquiry is a captured form like any other, so it gets a
         * submission row. Without this the only storefront leads with one would be
         * the three dedicated forms, and the lead page would show a record for some
         * web leads and a paragraph for others with nothing explaining why.
         */
        $this->recordSubmission(
            $id,
            $isStencil ? 'stencil_quote' : 'contact',
            array_filter([
                'first_name'  => $parts[0] ?? '',
                'last_name'   => $parts[1] ?? '',
                'company'     => trim((string)($d['org'] ?? '')),
                'email'       => trim((string)($d['email'] ?? '')),
                'phone'       => trim((string)($d['phone'] ?? '')),
                'subject'     => $topic,
                'about'       => $about,
                'message'     => trim((string)($d['message'] ?? '')),
                'attachment'  => $attachment ?? '',
            ], static fn ($v) => (string)$v !== ''),
            self::thisHost()
        );

        $this->notify(
            $isStencil ? $routing['stencil_email'] : $routing['general_email'],
            ($isStencil ? 'New Stencil Quote Request — ' : 'New Website Inquiry — ') . $name,
            '<table style="width:100%;border-collapse:collapse">'
            . $this->row('Name', $name)
            . $this->row('Organization', (string)($d['org'] ?? ''))
            . $this->row('Email', (string)($d['email'] ?? ''))
            . $this->row('Phone', (string)($d['phone'] ?? ''))
            . $this->row('About', $about)
            . $this->row('Subject', $topic)
            . $this->row('Message', (string)($d['message'] ?? ''))
            . $this->row('Artwork', $attachment !== null ? 'Attached — open the lead in USSCOS' : '')
            . '</table>'
        );

        return $id;
    }

    /**
     * A design from the online designers, sent as a quote request.
     *
     * $notes is the design, priced, with the proof's address. $logo, for a midfield logo:
     * ['tmp' => the stored original, 'name' => its file name]. It is copied into the lead
     * files, so the lead keeps it whatever happens to the designer's own upload folder.
     */
    public function designerRequest(array $d, string $about, string $notes, ?array $logo): int
    {
        $name  = trim((string)($d['name'] ?? ''));
        $parts = preg_split('/\s+/', $name, 2) ?: [''];
        $attachment = null;

        if ($logo !== null && is_file($logo['tmp'])) {
            $dir = BASE_PATH . '/storage/uploads/lead-files';
            $ext = strtolower(pathinfo((string)$logo['name'], PATHINFO_EXTENSION));

            if ((is_dir($dir) || mkdir($dir, 0775, true)) && in_array($ext, self::FILE_TYPES, true)) {
                $stored = bin2hex(random_bytes(16)) . '.' . $ext;

                if (copy($logo['tmp'], $dir . '/' . $stored)) {
                    $attachment = '/leads/files/' . $stored . '  (their logo, as uploaded)';
                }
            }
        }

        $routing = $this->routing();

        $id = $this->createLead([
            'first_name'  => $parts[0] ?? '',
            'last_name'   => $parts[1] ?? '',
            'company'     => trim((string)($d['org'] ?? '')) ?: null,
            'email'       => trim((string)($d['email'] ?? '')),
            'phone'       => trim((string)($d['phone'] ?? '')) ?: null,
            'source'      => 'Website — Stencil Designer',
            'notes'       => "About: {$about}\n\n{$notes}",
            'assigned_to' => $routing['stencil_user_id'] ?? null,
            'attachment'  => $attachment,
            'source_site' => self::thisHost(),
        ]);

        $this->notify(
            $routing['stencil_email'],
            'New Stencil Design — ' . $about . ' — ' . $name,
            '<table style="width:100%;border-collapse:collapse">'
            . $this->row('Name', $name)
            . $this->row('Organization', (string)($d['org'] ?? ''))
            . $this->row('Email', (string)($d['email'] ?? ''))
            . $this->row('Phone', (string)($d['phone'] ?? ''))
            . $this->row('Design', (string)preg_replace('#\n*Proof: /custom/proof\?\S+#', '', $notes))
            . $this->linkRow('Proof', preg_match('#Proof: (/custom/proof\?\S+)#', $notes, $m) ? $m[1] : '', 'View proof')
            . $this->linkRow('Lead', '/leads/' . $id, 'Open the lead in USSCOS')
            . $this->row('Logo', $attachment !== null ? 'Attached — open the lead in USSCOS' : '')
            . '</table>'
        );

        return $id;
    }

    /** Null when the upload is acceptable; otherwise what to tell the customer. */
    public static function fileProblem(?array $file): ?string
    {
        if ($file === null || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            return null;
        }

        if (($file['error'] ?? 0) !== UPLOAD_ERR_OK) {
            return 'The file did not upload. Please try again, or email it to us.';
        }

        if ((int)$file['size'] > self::FILE_MAX) {
            return 'Please attach a file under 25 MB.';
        }

        $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));

        return in_array($ext, self::FILE_TYPES, true) ? null
            : 'That kind of file can’t be attached. Please send a PDF, AI, EPS, SVG, PNG or JPG.';
    }

    /** Where staff fetch a stored artwork file from. */
    public static function filePath(string $name): ?string
    {
        if (!preg_match('/^[0-9a-f]{32}\.[a-z0-9]{2,4}$/', $name)) {
            return null;
        }

        $path = BASE_PATH . '/storage/uploads/lead-files/' . $name;

        return is_file($path) ? $path : null;
    }

    private function storeArtwork(array $file): ?string
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || self::fileProblem($file) !== null) {
            return null;
        }

        $dir = BASE_PATH . '/storage/uploads/lead-files';

        if (!is_dir($dir) && !mkdir($dir, 0775, true)) {
            error_log('Lead artwork: cannot create ' . $dir);
            return null;
        }

        // Named here, never by the customer: the name they sent is kept only as text.
        $ext    = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
        $stored = bin2hex(random_bytes(16)) . '.' . $ext;

        if (!move_uploaded_file((string)$file['tmp_name'], $dir . '/' . $stored)) {
            error_log('Lead artwork: move failed for ' . $stored);
            return null;
        }

        // Noted as /leads/files/{name}; the lead page turns that into its download link.
        return '/leads/files/' . $stored . '  (sent as "' . basename((string)$file['name']) . '")';
    }

    // ── Shared with the webhook ─────────────────────────────────────────────

    public function createLead(array $d): int
    {
        /*
         * notes => null means "leave the notes empty": the caller has a submission
         * record that holds every answer, so there is nothing to write here. Any
         * other value builds the block as before. Checked with array_key_exists so
         * a caller that simply omits notes still gets the address block it used to.
         */
        if (array_key_exists('notes', $d) && $d['notes'] === null) {
            return $this->insertLead($d, '');
        }

        // Build notes — prepend address block if present, then content notes
        $notes = '';

        /*
         * The city line is assembled before it is tested, so an empty address produced
         * a bare "," — truthy, kept by array_filter, and printed at the top of every
         * contact-form lead. Build the line, then keep it only if there is something in it.
         */
        $cityLine = trim(trim(
            ($d['city'] ?? '') . ', ' . ($d['state'] ?? '') . ' ' . ($d['postal_code'] ?? '')
        ), " ,");

        $addressParts = array_filter([
            trim((string)($d['address_line1'] ?? '')),
            trim((string)($d['address_line2'] ?? '')),
            $cityLine,
            // Last line, as an address is written. Blank for a US inquiry, which is
            // most of them, so the block looks exactly as it always has.
            trim((string)($d['country'] ?? '')),
        ], static fn ($part) => $part !== '');

        if ($addressParts) {
            $notes .= implode("\n", $addressParts) . "\n\n";
        }

        $notes .= $d['notes'] ?? '';

        if (!empty($d['attachment'])) {
            $notes .= "\n\nAttachment: " . $d['attachment'];
        }

        return $this->insertLead($d, $notes);
    }

    /** The row and its activity line, for a notes block already decided on. */
    private function insertLead(array $d, string $notes): int
    {
        // source stays the enum the channel filters are built on; source_detail
        // carries which form it was, so a contact inquiry and a quote request differ.
        $company = ($d['company'] ?? '') ?: trim($d['first_name'] . ' ' . $d['last_name']);

        $id = $this->leads->insertWebsiteLead([
            'first_name'    => $d['first_name'],
            'last_name'     => $d['last_name'],
            // leads.company_name is NOT NULL.
            'company_name'  => $company,
            'email'         => $d['email'],
            'phone'         => $d['phone'] ?? null,
            // Now real columns (migration 136), not just prose in the notes. Still
            // written into the notes above as well: that block is what every existing
            // lead has, and dropping it would make old and new leads read differently.
            'address_line1' => $d['address_line1'] ?? null,
            'address_line2' => $d['address_line2'] ?? null,
            'city'          => $d['city'] ?? null,
            'state'         => $d['state'] ?? null,
            'postal_code'   => $d['postal_code'] ?? null,
            'country'       => $d['country'] ?? null,
            'source_detail' => ($d['source'] ?? '') ?: null,
            'source_site'   => $d['source_site'] ?? null,
            'notes'         => trim($notes) ?: null,
            'rep_id'        => $d['assigned_to'] ?? null,
        ]);

        // No signed-in user: this runs for a visitor on the public site, so user_id stays
        // null and the timeline shows the event with no name against it. That is the
        // honest answer - nobody here did this, the website did.
        Activity::log(
            'lead.created',
            'Inquiry received from ' . ($d['source_site'] ?? 'the website')
                . (($d['source'] ?? '') !== '' ? ' (' . $d['source'] . ')' : '')
                . ' for ' . $company . '.'
                . (!empty($d['attachment']) ? ' Artwork attached.' : ''),
            ['subject_type' => 'Lead', 'subject_id' => $id, 'lead_id' => $id]
        );

        return $id;
    }

    /**
     * The host this request arrived on, for a form served by this application rather
     * than posted in from elsewhere. Run through the same allowlist as a declared host,
     * so a spoofed Host header cannot put arbitrary text on a staff page.
     */
    private static function thisHost(): ?string
    {
        return \App\Services\Web\LeadOrigin::detect(
            ['site' => (string)($_SERVER['HTTP_HOST'] ?? '')],
            []
        );
    }

    public function routing(): array
    {
        $map = $this->leads->routingSettings();

        return [
            'stencil_email'    => $map['lead_routing_stencil_email']       ?? 'chip@usscproducts.com',
            'stencil_user_id'  => !empty($map['lead_routing_stencil_user_id'])  ? (int)$map['lead_routing_stencil_user_id']  : null,
            'paint_email'      => $map['lead_routing_paint_email']         ?? 'sales@usscproducts.com',
            'paint_pool'       => $map['lead_routing_paint_pool']          ?? '',
            'paint_next_index' => $map['lead_routing_paint_next_index']    ?? '0',
            'general_email'    => $map['lead_routing_general_email']       ?? 'sales@usscproducts.com',
            'general_user_id'  => !empty($map['lead_routing_general_user_id']) ? (int)$map['lead_routing_general_user_id'] : null,
        ];
    }

    /**
     * An email to staff. Through App\Core\Mailer (SMTP2GO): the server has no local mail
     * program, so PHP's mail() - which this used to call - accepted every message and
     * delivered none of them.
     */
    public function notify(string $to, string $subject, string $body): void
    {
        $mailer = new \App\Core\Mailer();

        /*
         * An address we know is dead gets its mail sent somewhere a person reads, with a
         * line saying who it was for. Not skipped: skipping swaps a silent loss for a
         * quieter one. See App\Services\MailReachability — built because the owner's own
         * mailbox has been refusing lead notifications since 26 Nov 2026 and nothing said
         * so.
         */
        $route = (new \App\Services\MailReachability())->route($to);

        if ($route['redirected']) {
            error_log('staff email "' . $subject . '" for ' . $to
                . ' sent to ' . $route['to'] . ' instead: that address is marked unreachable');
            $body = (new \App\Services\MailReachability())->notice($route) . $body;
            $subject .= ' [for ' . $route['intended'] . ']';
        }

        if (!$mailer->send($route['to'], $subject, $this->wrapEmail($subject, $body), 'USSCOS')) {
            error_log('staff email "' . $subject . '" to ' . $route['to'] . ' failed: ' . $mailer->getLastError());
        }
    }

    public function row(string $label, string $value): string
    {
        if ($value === '') return '';
        return '<tr><td style="padding:6px 12px 6px 0;font-weight:600;color:#374151;white-space:nowrap;vertical-align:top">' . htmlspecialchars($label) . '</td>'
             . '<td style="padding:6px 0;color:#111827">' . nl2br(htmlspecialchars($value)) . '</td></tr>';
    }

    /** A row whose value is a link to a page on this site ($path starts with /). */
    private function linkRow(string $label, string $path, string $text): string
    {
        if ($path === '') return '';
        $url = rtrim((string)config('app.url'), '/') . $path;
        return '<tr><td style="padding:6px 12px 6px 0;font-weight:600;color:#374151;white-space:nowrap;vertical-align:top">' . htmlspecialchars($label) . '</td>'
             . '<td style="padding:6px 0"><a href="' . htmlspecialchars($url) . '" style="color:#0A3D91">' . htmlspecialchars($text) . '</a></td></tr>';
    }

    private function wrapEmail(string $title, string $body): string
    {
        return '<!DOCTYPE html><html><body style="font-family:Arial,sans-serif;color:#111827;max-width:600px;margin:0 auto;padding:20px">
            <div style="background:#222b59;padding:16px 20px;border-radius:8px 8px 0 0">
                <h2 style="color:#fff;margin:0;font-size:1.1rem">' . htmlspecialchars($title) . '</h2>
            </div>
            <div style="border:1px solid #d1d5db;border-top:none;padding:20px;border-radius:0 0 8px 8px">
                ' . $body . '
                <p style="margin-top:24px;font-size:.8rem;color:#9ca3af">Sent automatically by USSCOS from the website. Log in to USSCOS to act on it.</p>
            </div>
        </body></html>';
    }
}
