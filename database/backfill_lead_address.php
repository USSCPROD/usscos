<?php
/**
 * Fill leads.address_* from the stored submissions (migrations 134-136).
 *
 * The address columns are new; every lead that predates them has its address only
 * in the notes paragraph and in lead_submissions.payload. The payload is the
 * better source: it is already parsed into fields, so this copies rather than
 * guesses. A lead with no submission is left alone.
 *
 * Only writes a column that is currently NULL. Anything somebody has typed into
 * the lead since wins over a payload written before they typed it.
 *
 * Usage (from the USSCOS root on the server):
 *
 *   php database/backfill_lead_address.php            # dry run, writes nothing
 *   php database/backfill_lead_address.php --commit
 *
 * Safe to re-run.
 */

declare(strict_types=1);

define('BASE_PATH', dirname(__DIR__));

require BASE_PATH . '/vendor/autoload.php';

$commit = in_array('--commit', $argv ?? [], true);

$dotenv = Dotenv\Dotenv::createImmutable(BASE_PATH);
$dotenv->load();

$pdo = new PDO(
    sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4',
        trim($_ENV['DB_HOST'] ?? 'localhost'), trim($_ENV['DB_DATABASE'])),
    trim($_ENV['DB_USERNAME']), trim($_ENV['DB_PASSWORD']),
    [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
);

function say(string $m = ''): void { echo $m . PHP_EOL; }

say();
say(str_repeat('-', 72));
say('  LEAD ADDRESS BACKFILL' . ($commit ? '  [COMMIT]' : '  [DRY RUN — nothing will be written]'));
say(str_repeat('-', 72));
say();

$cols = ['address_line1', 'address_line2', 'city', 'state', 'postal_code'];

$rows = $pdo->query(
    'SELECT l.id, l.company_name, l.address_line1, l.address_line2, l.city, l.state,
            l.postal_code, s.payload
       FROM leads l
       JOIN lead_submissions s ON s.lead_id = l.id
      ORDER BY l.id'
)->fetchAll();

$plan = [];

foreach ($rows as $row) {
    $payload = json_decode((string)$row['payload'], true);
    if (!is_array($payload)) {
        continue;
    }

    $set = [];

    foreach ($cols as $col) {
        // Only a column nobody has filled in. Never overwrite a typed correction.
        if (trim((string)($row[$col] ?? '')) !== '') {
            continue;
        }
        $value = trim((string)($payload[$col] ?? ''));
        if ($value !== '') {
            $set[$col] = $value;
        }
    }

    /*
     * A reconstructed submission has one 'address' block rather than separate
     * fields, because that is all the notes held. Its first line is the street;
     * the rest was "City, ST ZIP", which is not split back out here - inventing a
     * city boundary from a comma is exactly the kind of guess that puts "GA 30004"
     * in a city column and then gets filtered on.
     */
    if (!$set && trim((string)($payload['address'] ?? '')) !== '' && trim((string)($row['address_line1'] ?? '')) === '') {
        $lines = array_values(array_filter(array_map('trim', explode("\n", (string)$payload['address']))));
        if ($lines) {
            $set['address_line1'] = $lines[0];
            if (count($lines) > 1) {
                $set['address_line2'] = implode(', ', array_slice($lines, 1));
            }
        }
    }

    if ($set) {
        $plan[] = [$row, $set];
    }
}

foreach ($plan as [$row, $set]) {
    say(sprintf('  Lead %-5s %s', $row['id'], $row['company_name']));
    foreach ($set as $col => $value) {
        say(sprintf('    %-16s %s', $col, $value));
    }
    say();
}

say(str_repeat('-', 72));
say(sprintf('  %d lead(s) would be updated.', count($plan)));
say();

if (!$commit) {
    say('  DRY RUN — nothing written. Re-run with --commit to apply.');
    say();
    exit(0);
}

if (!$plan) {
    say('  Nothing to do.');
    exit(0);
}

$pdo->beginTransaction();

try {
    foreach ($plan as [$row, $set]) {
        $assign = implode(', ', array_map(static fn (string $c) => "$c = :$c", array_keys($set)));
        $stmt   = $pdo->prepare("UPDATE leads SET $assign, updated_at = NOW() WHERE id = :id");
        $stmt->execute($set + ['id' => (int)$row['id']]);
    }
    $pdo->commit();
    say(sprintf('  Updated %d lead(s).', count($plan)));
} catch (Throwable $e) {
    $pdo->rollBack();
    fwrite(STDERR, 'FAILED, rolled back: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}

say();
