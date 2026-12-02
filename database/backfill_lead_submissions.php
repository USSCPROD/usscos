<?php
/**
 * Backfill lead_submissions from leads.notes.
 *
 * Every website lead before 30 Nov 2026 kept its answers only as prose: the
 * values survived, the field names did not. This parses them back out so the
 * lead page can show them as a form instead of a paragraph.
 *
 * WHAT THIS WRITES IS A RECONSTRUCTION. Rows get is_reconstructed = 1, the lead
 * page labels them, and leads.notes is NEVER modified - it stays the source of
 * truth, so a bad parse costs nothing but a row that can be deleted.
 *
 * Usage (from the USSCOS root on the server):
 *
 *   # 1. See exactly what would be written, field by field. Writes nothing.
 *   php database/backfill_lead_submissions.php
 *
 *   # 2. Apply it.
 *   php database/backfill_lead_submissions.php --commit
 *
 *   # Show the full parsed value of every field rather than a first line:
 *   php database/backfill_lead_submissions.php --verbose
 *
 * Safe to re-run: a lead that already has a submission is skipped, so this
 * never duplicates and never overwrites a genuine captured submission.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

use App\Services\Web\LeadForm;
use App\Services\Web\LeadNoteParser;

$argvList = $argv ?? [];
$commit   = in_array('--commit', $argvList, true);
$verbose  = in_array('--verbose', $argvList, true);

$dotenv = Dotenv\Dotenv::createImmutable(BASE_PATH);
$dotenv->load();

$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4',
        trim($_ENV['DB_HOST'] ?? 'localhost'),
        trim($_ENV['DB_DATABASE'])
    ),
    trim($_ENV['DB_USERNAME']),
    trim($_ENV['DB_PASSWORD']),
    [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]
);

function say(string $msg = ''): void { echo $msg . PHP_EOL; }
function rule(): void { say(str_repeat('-', 72)); }

say();
rule();
say('  LEAD SUBMISSION BACKFILL' . ($commit ? '  [COMMIT]' : '  [DRY RUN — nothing will be written]'));
rule();
say('  leads.notes is read only and is never modified by this script.');
say();

$leads = $pdo->query(
    'SELECT l.id, l.company_name, l.source_detail, l.source_site, l.notes, l.created_at
       FROM leads l
       LEFT JOIN lead_submissions s ON s.lead_id = l.id
      WHERE s.id IS NULL
        AND l.notes IS NOT NULL
        AND TRIM(l.notes) <> ""
      ORDER BY l.id'
)->fetchAll();

$planned   = [];
$noForm    = [];
$noFields  = [];
$lossy     = [];

foreach ($leads as $lead) {
    $formType = LeadNoteParser::formType($lead['source_detail']);

    if ($formType === null) {
        // No record of which form it was, so no labels to apply. Guessing from
        // the prose would invent the one thing this is supposed to recover.
        $noForm[] = $lead;
        continue;
    }

    $parsed = LeadNoteParser::parse($formType, (string)$lead['notes']);

    if (!$parsed) {
        $noFields[] = $lead;
        continue;
    }

    $dropped = LeadNoteParser::dropped((string)$lead['notes'], $parsed);
    if ($dropped) {
        $lossy[$lead['id']] = $dropped;
    }

    $planned[] = [$lead, $formType, $parsed, $dropped];
}

// ---------------------------------------------------------------------------
// The plan
// ---------------------------------------------------------------------------

foreach ($planned as [$lead, $formType, $parsed, $dropped]) {
    say(sprintf('  Lead %-5s %s', $lead['id'], $lead['company_name']));
    say(sprintf('           %s%s',
        LeadForm::title($formType),
        $lead['source_site'] ? '  via ' . $lead['source_site'] : ''));

    foreach (LeadForm::fields($formType, $parsed) as $f) {
        $value = preg_replace('/\s+/', ' ', $f['value']);
        if (!$verbose && mb_strlen($value) > 64) {
            $value = mb_substr($value, 0, 61) . '...';
        }
        say(sprintf('    %-30s %s', $f['label'], $value));
    }

    if ($dropped) {
        say('    ' . str_repeat('!', 30) . ' LINES NOT CARRIED OVER:');
        foreach ($dropped as $line) {
            say('      ! ' . $line);
        }
    }

    say();
}

rule();
say(sprintf('  %d lead(s) would get a reconstructed submission.', count($planned)));

if ($lossy) {
    say(sprintf('  %d of them drop at least one line — listed above, and the', count($lossy)));
    say('  notes keep every one of them either way.');
}

if ($noForm) {
    say(sprintf('  %d skipped: no source_detail, so the form is unknown (%s)',
        count($noForm), implode(', ', array_column($noForm, 'id'))));
}

if ($noFields) {
    say(sprintf('  %d skipped: nothing recognisable parsed out (%s)',
        count($noFields), implode(', ', array_column($noFields, 'id'))));
}

say();

if (!$commit) {
    say('  DRY RUN — nothing written. Re-run with --commit to apply.');
    say();
    exit(0);
}

if (!$planned) {
    say('  Nothing to do.');
    say();
    exit(0);
}

// ---------------------------------------------------------------------------
// Apply
// ---------------------------------------------------------------------------

$pdo->beginTransaction();

try {
    $stmt = $pdo->prepare(
        'INSERT INTO lead_submissions
             (lead_id, form_type, form_label, source_site, payload, is_reconstructed, submitted_at)
         VALUES (?, ?, ?, ?, ?, 1, ?)'
    );

    foreach ($planned as [$lead, $formType, $parsed, $dropped]) {
        $stmt->execute([
            (int)$lead['id'],
            $formType,
            LeadForm::title($formType),
            $lead['source_site'],
            json_encode($parsed, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            // The lead's own creation time: the nearest thing there is to when
            // the form was sent, and inventing "now" would date every recovered
            // inquiry to the day of the backfill.
            $lead['created_at'],
        ]);
    }

    $pdo->commit();
    say(sprintf('  Wrote %d reconstructed submission(s).', count($planned)));
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'FAILED, rolled back: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

say();
