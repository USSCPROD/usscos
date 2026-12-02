<?php ob_start();
$statusBadge = ['new' => 'badge--info', 'contacted' => 'badge--warning', 'qualified' => 'badge--success', 'converted' => 'badge--success', 'dead' => 'badge--neutral'];
$sourceLabel = ['web' => 'Web', 'referral' => 'Referral', 'trade_show' => 'Trade Show', 'cold_call' => 'Cold Call', 'social' => 'Social Media', 'email_campaign' => 'Email Campaign', 'other' => 'Other'];
$stageBadge  = ['prospecting' => 'badge--neutral', 'proposal' => 'badge--info', 'negotiation' => 'badge--warning', 'closed_won' => 'badge--success', 'closed_lost' => 'badge--neutral'];
$submissions = $submissions ?? [];
$stageLabel  = ['prospecting' => 'Prospecting', 'proposal' => 'Proposal', 'negotiation' => 'Negotiation', 'closed_won' => 'Closed Won', 'closed_lost' => 'Closed Lost'];
?>

<div class="page-header">
    <div class="page-header__left">
        <a href="/leads" class="back-link">
            <svg width="16" height="16" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/></svg>
            Leads
        </a>
        <div style="display:flex;align-items:center;gap:.75rem;margin-top:.25rem">
            <h1 class="page-title"><?= e($lead['company_name']) ?></h1>
            <span class="badge <?= $statusBadge[$lead['status']] ?? 'badge--neutral' ?>"><?= ucfirst($lead['status']) ?></span>
        </div>
        <?php if ($lead['first_name'] || $lead['last_name']): ?>
            <p class="page-subtitle"><?= e(trim(($lead['first_name'] ?? '') . ' ' . ($lead['last_name'] ?? ''))) ?></p>
        <?php endif; ?>
    </div>
    <div class="page-header__right">
        <?php if ($lead['status'] !== 'converted' && $lead['status'] !== 'dead'): ?>
            <a href="/opportunities/create?lead_id=<?= (int)$lead['id'] ?>" class="btn btn--secondary">+ Opportunity</a>
        <?php endif; ?>
        <?php if ($lead['status'] !== 'converted'): ?>
            <form method="POST" action="/leads/<?= (int)$lead['id'] ?>/convert" style="display:inline" onsubmit="return confirm('Convert this lead to a customer?')">
            <?= csrf_field() ?>
                <button type="submit" class="btn btn--success">Convert to Customer</button>
            </form>
        <?php else: ?>
            <a href="/customers/<?= (int)$lead['customer_id'] ?>" class="btn btn--secondary">View Customer</a>
        <?php endif; ?>
        <a href="/leads/<?= (int)$lead['id'] ?>/edit" class="btn btn--secondary">Edit</a>
    </div>
</div>

<div class="detail-layout">
    <!-- Left: Lead Info -->
    <div class="detail-layout__side">
        <div class="card" style="padding:1.25rem">
            <h3 class="card__section-title">Contact Info</h3>
            <dl class="detail-list">
                <?php if ($lead['email']): ?>
                    <dt>Email</dt><dd><a href="mailto:<?= e($lead['email']) ?>"><?= e($lead['email']) ?></a></dd>
                <?php endif; ?>
                <?php if ($lead['phone']): ?>
                    <dt>Phone</dt><dd><a href="tel:<?= e($lead['phone']) ?>"><?= e($lead['phone']) ?></a></dd>
                <?php endif; ?>
                <?php if ($lead['website']): ?>
                    <dt>Website</dt><dd><a href="<?= e($lead['website']) ?>" target="_blank"><?= e($lead['website']) ?></a></dd>
                <?php endif; ?>
                <?php
                /* Real columns since migration 136. Assembled then tested, so an empty
                   address cannot print a bare comma - the fault createLead had. */
                $leadCityLine = trim(trim(
                    ($lead['city'] ?? '') . ', ' . ($lead['state'] ?? '') . ' ' . ($lead['postal_code'] ?? '')
                ), " ,");
                $leadAddress = array_filter([
                    trim((string)($lead['address_line1'] ?? '')),
                    trim((string)($lead['address_line2'] ?? '')),
                    $leadCityLine,
                    trim((string)($lead['country'] ?? '')),
                ], static fn ($part) => $part !== '');
                ?>
                <?php if ($leadAddress): ?>
                    <dt>Address</dt>
                    <dd><?= nl2br(e(implode("\n", $leadAddress))) ?></dd>
                <?php endif; ?>
                <dt>Source</dt>
                <dd>
                    <?= $sourceLabel[$lead['source']] ?? e($lead['source']) ?>
                    <?php if (!empty($lead['source_detail'])): ?>
                        <div style="font-size:.82rem;color:#6b7280"><?= e($lead['source_detail']) ?></div>
                    <?php endif; ?>
                    <?php
                    /* Which site, for a web lead. Shown only for source 'web': on a trade
                       show badge or a cold call the question does not arise, and a row
                       saying "not recorded" there would read as missing data rather than
                       as not applicable. */
                    if (($lead['source'] ?? '') === 'web'):
                    ?>
                        <div style="font-size:.82rem;color:#6b7280">
                            <?php if (!empty($lead['source_site'])): ?>
                                via <?= e($lead['source_site']) ?>
                            <?php else: ?>
                                <span class="text-muted">site not recorded</span>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </dd>
                <dt>Rep</dt><dd><?= $lead['rep_first'] ? e($lead['rep_first'] . ' ' . $lead['rep_last']) : '<span class="text-muted">Unassigned</span>' ?></dd>
                <dt>Created</dt><dd><?= date('M j, Y', strtotime($lead['created_at'])) ?></dd>
            </dl>

            <?php if ($lead['notes']): ?>
                <?php
                /* When the submission itself is on the page the notes are a lossy copy
                   of it - the same answers run together as prose. Still shown, because
                   anyone may have edited them since, but folded away so the record and
                   its summary do not compete for the same glance. A lead with no stored
                   submission (anything before migration 134, and every lead typed in by
                   hand) has nothing else, so there the notes stay open. */
                /* A RECONSTRUCTED submission came out of these very notes and may have
                   dropped something, so there the notes stay open - they are the
                   original. Only a genuine captured submission earns the fold. */
                $notesFolded = (bool)array_filter($submissions, fn($s) => empty($s['is_reconstructed']));
                ?>
                <?php if ($notesFolded): ?><details style="margin-top:1.25rem"><summary style="cursor:pointer;font-size:.8rem;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:#6b7280">Notes</summary><?php else: ?>
                <h3 class="card__section-title" style="margin-top:1.25rem">Notes</h3>
                <?php endif; ?>
                <p style="font-size:.9rem;color:#374151;line-height:1.6;white-space:pre-wrap;overflow-wrap:anywhere"><?php
                    // A website inquiry's artwork is noted as /leads/files/{name}: make
                    // that a download link. Escaped first, so nothing else in the notes is
                    // trusted. The link goes through /leads/artwork - see routes/web.php.
                    // A designer request's proof is noted as "Proof: /custom/proof?...": a
                    // View proof link instead of the long address (still escaped, so the
                    // &amp;s are right inside the href).
                    // A stencil quote's file is noted as "Attachment: ...", and the file
                    // itself lives on the WEBSITE, not in USSCOS - the form keeps it on its
                    // own server and sends us only where it put it. Two shapes arrive:
                    // WordPress (usscproducts.com) sends a full https:// address, while
                    // website/stencil-quote.php sends a path relative to its own document
                    // root. The relative one needs the site in front of it or it is dead
                    // text on screen, which is exactly how it read before this.
                    $siteUrl = rtrim((string)env('WEBSITE_URL', 'https://usscos.com'), '/');
                    echo preg_replace(
                        [
                            '#/leads/files/([0-9a-f]{32}\.[a-z0-9]{2,4})#',
                            '#Proof: (/custom/proof\?[^\s<]+)#',
                            '#Attachment:\s+(https?://[^\s<]+)#',
                            '#Attachment:\s+/?(uploads/[A-Za-z0-9_./-]+\.[A-Za-z0-9]{2,4})#',
                        ],
                        [
                            '<a href="/leads/artwork?f=$1">Download artwork ($1)</a>',
                            'Proof: <a href="$1" target="_blank" rel="noopener">View proof</a>',
                            'Attachment: <a href="$1" target="_blank" rel="noopener">Click to view</a>',
                            'Attachment: <a href="' . e($siteUrl) . '/$1" target="_blank" rel="noopener">Click to view</a>',
                        ],
                        e($lead['notes']));
                ?></p>
                <?php if ($notesFolded): ?></details><?php endif; ?>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right: Opportunities + Quotes -->
    <div class="detail-layout__main" style="display:flex;flex-direction:column;gap:1rem">
        <?php
        /* The inquiry first. Opportunities and quotes start empty on a new web lead,
           so leading with them put three empty boxes above the only thing on the page
           with anything in it. */
        if (!empty($submissions)) {
            include BASE_PATH . '/app/Views/partials/lead_submission.php';
        }
        ?>

<?php
/* Scoring and qualification.
   Two panels, one above the other, and the division is the point: the top one is what
   we WORKED OUT, the bottom is what somebody CONFIRMED. A screen that blends them gets
   trusted for the wrong half.

   $qKey/$qLabel below, never $val: a foreach key that shadows a helper closure's name
   is the fault recorded in CLAUDE.md. */
use App\Repositories\LeadQualificationRepository as Qual;
use App\Services\LeadScoreService;

$fit    = $scores['fit']    ?? null;
$intent = $scores['intent'] ?? null;
$qual   = $qualification ?? null;
?>
<div class="card" style="padding:0;overflow:hidden;margin-bottom:1rem">
    <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">What we can tell from the inquiry</h3>
        <p class="text-muted" style="margin:.2rem 0 0;font-size:.78rem">
            Worked out from what they sent us. Nobody has confirmed any of it.
        </p>
    </div>

    <table style="width:100%;border-collapse:collapse">
        <tr>
            <?php foreach ([$fit, $intent] as $s): if ($s === null) continue; ?>
            <td style="width:50%;padding:.9rem 1.25rem;vertical-align:top;border-right:1px solid #f1f3f5">
                <div style="display:flex;align-items:center;gap:.5rem">
                    <span style="font-size:.72rem;text-transform:uppercase;letter-spacing:.05em;color:#6b7280;font-weight:700">
                        <?= $s['kind'] === 'fit' ? 'Fit' : 'Intent' ?>
                    </span>
                    <span class="badge <?= e($s['badge']) ?>"><?= e($s['label']) ?></span>
                </div>
                <p class="text-muted" style="margin:.2rem 0 .5rem;font-size:.76rem">
                    <?= $s['kind'] === 'fit'
                        ? 'Are they the kind of customer we sell to?'
                        : 'Are they going to buy something?' ?>
                </p>
                <?php /* The reasons are the feature. A number with no explanation is
                         one nobody can argue with, and an unarguable number gets
                         believed. */ ?>
                <ul style="margin:0;padding-left:1.1rem;font-size:.82rem;color:#374151;line-height:1.55">
                    <?php foreach ($s['reasons'] as $r): ?>
                        <li style="<?= $r['points'] < 0 ? 'color:#b91c1c' : ($r['points'] === 0 ? 'color:#9ca3af' : '') ?>">
                            <?= e($r['why']) ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </td>
            <?php endforeach; ?>
        </tr>
    </table>

    <?php if ($fit !== null && $intent !== null): ?>
    <div style="padding:.75rem 1.25rem;background:#f8f9fb;border-top:1px solid #e5e7eb;font-size:.88rem;color:#111">
        <?= e(LeadScoreService::advice((int)$fit['score'], (int)$intent['score'])) ?>
    </div>
    <?php endif; ?>
</div>

<div class="card" id="qualify" style="padding:0;overflow:hidden;margin-bottom:1rem">
    <div style="padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb;display:flex;align-items:center;gap:.6rem">
        <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">What we have confirmed</h3>
        <?php if ($qual !== null && !empty($qual['qualified_at'])): ?>
            <span style="font-size:.78rem;color:#6b7280;margin-left:auto">
                <?= e(date('M j, Y', strtotime((string)$qual['qualified_at']))) ?>
                <?php $qWho = trim(($qual['first_name'] ?? '') . ' ' . ($qual['last_name'] ?? '')); ?>
                <?= $qWho !== '' ? ' · ' . e($qWho) : '' ?>
            </span>
        <?php else: ?>
            <span class="badge badge--neutral" style="margin-left:auto">Nobody has spoken to them yet</span>
        <?php endif; ?>
    </div>

    <form method="POST" action="/leads/<?= (int)$lead['id'] ?>/qualify" style="padding:1rem 1.25rem">
        <?= csrf_field() ?>
        <p class="text-muted" style="margin:0 0 .75rem;font-size:.78rem">
            A web form cannot ask these. Fill them in after the call.
        </p>

        <table style="width:100%;border-collapse:collapse">
            <?php
            $fields = [
                'authority' => ['Can they decide?', Qual::AUTHORITY],
                'need'      => ['How real is the need?', Qual::NEED],
                'timeline'  => ['When?', Qual::TIMELINE],
                'budget'    => ['Budget?', Qual::BUDGET],
            ];
            $pairs = array_chunk($fields, 2, true);
            foreach ($pairs as $pair): ?>
            <tr>
                <?php foreach ($pair as $fieldKey => [$fieldLabel, $options]): ?>
                <td style="width:50%;padding:.25rem .4rem .25rem 0;vertical-align:top">
                    <label class="form-label" style="font-size:.78rem"><?= e($fieldLabel) ?></label>
                    <select class="form-input" name="<?= e($fieldKey) ?>">
                        <option value="">— Not established —</option>
                        <?php foreach ($options as $qKey => $qLabel): ?>
                            <option value="<?= e($qKey) ?>" <?= ($qual[$fieldKey] ?? '') === $qKey ? 'selected' : '' ?>>
                                <?= e($qLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
            <tr>
                <td colspan="2" style="padding:.5rem 0 0">
                    <label class="form-label" style="font-size:.78rem">What they said</label>
                    <textarea class="form-input" name="notes" rows="2" style="resize:vertical"
                              placeholder="In their words — this is what the next person reads."><?= e((string)($qual['notes'] ?? '')) ?></textarea>
                </td>
            </tr>
        </table>

        <div style="display:flex;justify-content:flex-end;margin-top:.6rem">
            <button type="submit" class="btn btn--primary btn--sm">Save qualification</button>
        </div>
    </form>
</div>

        <div class="card" style="padding:0;overflow:hidden">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb">
                <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Opportunities</h3>
                <a href="/opportunities/create?lead_id=<?= (int)$lead['id'] ?>" class="btn btn--xs btn--primary">+ Add</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Name</th>
                            <th class="text-center">Stage</th>
                            <th class="text-right">Value</th>
                            <th class="text-center">Probability</th>
                            <th>Close Date</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($opps)): ?>
                            <tr><td colspan="6" class="table__empty">No opportunities yet.</td></tr>
                        <?php else: ?>
                            <?php
                            $qBadgeOpp = ['draft'=>'badge--secondary','sent'=>'badge--info','accepted'=>'badge--success','declined'=>'badge--danger','expired'=>'badge--warning'];
                            foreach ($opps as $opp): ?>
                                <tr style="border-bottom:<?= empty($opp['quotes']) ? '1px solid #f3f4f6' : 'none' ?>">
                                    <td style="font-weight:600"><a href="/opportunities/<?= (int)$opp['id'] ?>" style="color:#222b59"><?= e($opp['name']) ?></a></td>
                                    <td class="text-center">
                                        <span class="badge <?= $stageBadge[$opp['stage']] ?? 'badge--neutral' ?>"><?= $stageLabel[$opp['stage']] ?? e($opp['stage']) ?></span>
                                    </td>
                                    <td class="text-right font-mono">$<?= number_format((float)$opp['expected_value'], 0) ?></td>
                                    <td class="text-center text-sm text-muted"><?= (int)$opp['probability'] ?>%</td>
                                    <td class="text-sm text-muted"><?= $opp['expected_close'] ? date('M j, Y', strtotime($opp['expected_close'])) : '—' ?></td>
                                    <td class="text-right">
                                        <?php if ($lead['customer_id']): ?>
                                            <a href="/quotes/create?customer_id=<?= (int)$lead['customer_id'] ?>&opportunity_id=<?= (int)$opp['id'] ?>" class="btn btn--xs btn--secondary" style="margin-right:.25rem">+ Quote</a>
                                        <?php else: ?>
                                            <a href="/quotes/create?lead_id=<?= (int)$lead['id'] ?>&opportunity_id=<?= (int)$opp['id'] ?>" class="btn btn--xs btn--secondary" style="margin-right:.25rem">+ Quote</a>
                                        <?php endif; ?>
                                        <a href="/opportunities/<?= (int)$opp['id'] ?>" class="btn btn--xs btn--secondary">View</a>
                                    </td>
                                </tr>
                                <?php foreach ($opp['quotes'] ?? [] as $qt): ?>
                                <tr style="background:#f8f9fb;border-bottom:1px solid #f3f4f6">
                                    <td style="padding:.4rem .75rem .4rem 2rem;font-size:.85rem;color:#374151" colspan="2">
                                        <a href="/quotes/<?= (int)$qt['id'] ?>" class="link" style="font-family:monospace;font-weight:600"><?= e($qt['quote_number']) ?></a>
                                        — <?= date('M j, Y', strtotime($qt['quote_date'])) ?>
                                    </td>
                                    <td class="text-right font-mono" style="font-size:.85rem;padding:.4rem .75rem">$<?= number_format((float)$qt['total_amount'], 0) ?></td>
                                    <td colspan="3" style="padding:.4rem .75rem">
                                        <span class="badge <?= $qBadgeOpp[$qt['status']] ?? 'badge--secondary' ?>" style="font-size:.75rem"><?= ucfirst($qt['status']) ?></span>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Quotes -->
        <div class="card" style="padding:0;overflow:hidden">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb">
                <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Quotes</h3>
                <?php if ($lead['customer_id']): ?>
                    <a href="/quotes/create?customer_id=<?= (int)$lead['customer_id'] ?>" class="btn btn--xs btn--primary">+ New Quote</a>
                <?php else: ?>
                    <a href="/quotes/create?lead_id=<?= (int)$lead['id'] ?>" class="btn btn--xs btn--primary">+ New Quote</a>
                <?php endif; ?>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th>Quote #</th><th>Date</th><th>Expires</th>
                            <th class="text-right">Total</th><th class="text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($quotes)): ?>
                            <tr><td colspan="5" class="table__empty">No quotes yet.</td></tr>
                        <?php else: ?>
                            <?php
                            $qBadge = ['draft'=>'badge--secondary','sent'=>'badge--info','accepted'=>'badge--success','declined'=>'badge--danger','expired'=>'badge--warning'];
                            $qLabel = ['draft'=>'Draft','sent'=>'Sent','accepted'=>'Accepted','declined'=>'Declined','expired'=>'Expired'];
                            foreach ($quotes as $qt): ?>
                                <tr class="table__row--clickable" onclick="window.location='/quotes/<?= (int)$qt['id'] ?>'" style="cursor:pointer">
                                    <td class="font-mono"><a href="/quotes/<?= (int)$qt['id'] ?>" class="link" style="font-weight:600"><?= e($qt['quote_number']) ?></a></td>
                                    <td><?= date('M j, Y', strtotime($qt['quote_date'])) ?></td>
                                    <td class="text-sm text-muted"><?= !empty($qt['expiry_date']) ? date('M j, Y', strtotime($qt['expiry_date'])) : '—' ?></td>
                                    <td class="text-right font-mono">$<?= number_format((float)$qt['total_amount'], 2) ?></td>
                                    <td class="text-center">
                                        <span class="badge <?= $qBadge[$qt['status']] ?? 'badge--secondary' ?>"><?= $qLabel[$qt['status']] ?? ucfirst($qt['status']) ?></span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Tasks -->
        <div class="card" style="padding:0;overflow:hidden">
            <div style="display:flex;align-items:center;justify-content:space-between;padding:1rem 1.25rem;border-bottom:1px solid #e5e7eb">
                <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">
                    Tasks
                    <?php $openTasks = array_filter($tasks ?? [], fn($t) => !in_array($t['status'],['completed','cancelled'])); ?>
                    <?php if (count($openTasks)): ?>
                        <span style="background:#ef4444;color:white;border-radius:10px;padding:.1rem .45rem;font-size:.7rem;margin-left:.4rem"><?= count($openTasks) ?></span>
                    <?php endif; ?>
                </h3>
                <a href="/tasks/create?lead_id=<?= (int)$lead['id'] ?>" class="btn btn--xs btn--primary">+ Add Task</a>
            </div>
            <div class="table-wrap">
                <table class="table">
                    <thead>
                        <tr>
                            <th style="width:36px"></th>
                            <th>Task</th><th>Assigned</th><th>Due</th><th>Priority</th><th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($tasks)): ?>
                        <tr><td colspan="6" class="table__empty">No tasks yet. <a href="/tasks/create?lead_id=<?= (int)$lead['id'] ?>" class="link">Add one</a></td></tr>
                    <?php else:
                        $tPriBadge = ['low'=>'badge--secondary','medium'=>'badge--info','high'=>'badge--warning','urgent'=>'badge--danger'];
                        $tStsBadge = ['open'=>'badge--secondary','in_progress'=>'badge--info','completed'=>'badge--success','cancelled'=>'badge--secondary'];
                        foreach ($tasks as $t):
                            $isOverdue = !empty($t['due_date']) && $t['due_date'] < date('Y-m-d') && !in_array($t['status'],['completed','cancelled']);
                    ?>
                        <tr class="table__row--clickable" onclick="window.location='/tasks/<?= (int)$t['id'] ?>/edit'" style="cursor:pointer">
                            <td onclick="event.stopPropagation()">
                                <form method="POST" action="/tasks/<?= (int)$t['id'] ?>/status">
                                <?= csrf_field() ?>
                                    <input type="hidden" name="status" value="<?= $t['status']==='completed' ? 'open' : 'completed' ?>">
                                    <input type="hidden" name="redirect" value="/leads/<?= (int)$lead['id'] ?>">
                                    <button type="submit" style="width:20px;height:20px;border-radius:50%;border:2px solid <?= $t['status']==='completed' ? '#10b981' : '#d1d5db' ?>;background:<?= $t['status']==='completed' ? '#10b981' : 'white' ?>;cursor:pointer;padding:0;display:flex;align-items:center;justify-content:center">
                                        <?php if ($t['status']==='completed'): ?>
                                        <svg width="10" height="10" viewBox="0 0 10 10" fill="none"><path d="M2 5l2.5 2.5L8 3" stroke="white" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                        <?php endif; ?>
                                    </button>
                                </form>
                            </td>
                            <td>
                                <div style="font-weight:600;<?= $t['status']==='completed' ? 'color:#9ca3af;text-decoration:line-through' : '' ?>"><?= e($t['title']) ?></div>
                                <?php if (!empty($t['description'])): ?>
                                    <div style="font-size:.8rem;color:#6b7280"><?= e(mb_strimwidth($t['description'], 0, 80, '…')) ?></div>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:.875rem"><?= !empty($t['assigned_first']) ? e($t['assigned_first'].' '.$t['assigned_last']) : '<span style="color:#9ca3af">—</span>' ?></td>
                            <td style="font-size:.875rem;color:<?= $isOverdue ? '#ef4444' : '#374151' ?>;font-weight:<?= $isOverdue ? '600' : '400' ?>">
                                <?= !empty($t['due_date']) ? date('M j, Y', strtotime($t['due_date'])) : '—' ?>
                            </td>
                            <td><span class="badge <?= $tPriBadge[$t['priority']] ?? 'badge--secondary' ?>"><?= ucfirst($t['priority']) ?></span></td>
                            <td><span class="badge <?= $tStsBadge[$t['status']] ?? 'badge--secondary' ?>"><?= ucfirst(str_replace('_',' ',$t['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Activity -->
        <div class="card" id="activity" style="padding:0;overflow:hidden">
            <div style="padding:.9rem 1.25rem;border-bottom:1px solid #e5e7eb;background:#f8f9fb">
                <h3 style="margin:0;font-size:.95rem;font-weight:700;color:#111">Activity</h3>
            </div>
            <?= view('partials.log_interaction', [
                'logAction' => '/leads/' . (int)$lead['id'] . '/log',
            ]) ?>
            <?= view('partials.activity_feed', [
                'events' => $activity ?? [],
                'total'  => $activity_total ?? 0,
            ]) ?>
        </div>

    </div>
</div>

<?php
$content = ob_get_clean();
include BASE_PATH . '/app/Views/layouts/app.php';
