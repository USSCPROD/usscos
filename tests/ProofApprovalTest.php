<?php

declare(strict_types=1);

/**
 * The customer approves the proof, and what that is allowed to mean.
 *
 * Designed in docs/PROOF_APPROVAL.md. The risky parts are not the upload or the email —
 * they are the rules around a public, login-free URL:
 *
 *   - a token answers for ONE quote and nothing else;
 *   - approving a superseded drawing must be impossible, because that is the one failure
 *     that produces a wrong stencil with a clean-looking approval on it;
 *   - a change request with no words in it is the phone call this feature exists to
 *     abolish, so it is refused;
 *   - what gets recorded says what is actually known — an email address and a typed
 *     name, never a signature.
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    foreach (['/app/', '/'] as $base) {
        $file = $root . $base . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($file)) {
            require $file;
            return;
        }
    }
});

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        echo "FAIL: $message\n";
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};

use App\Repositories\ProofLinkRepository;
use App\Services\ProofApprovalService;

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->sqliteCreateFunction('concat', static function (...$parts): ?string {
    foreach ($parts as $p) {
        if ($p === null) {
            return null;
        }
    }
    return implode('', array_map(static fn ($p) => (string)$p, $parts));
});
$pdo->sqliteCreateFunction('now', static fn (): string => date('Y-m-d H:i:s'), 0);

$pdo->exec("
CREATE TABLE users(id INTEGER, first_name TEXT, last_name TEXT, email TEXT);
CREATE TABLE customers(id INTEGER, company_name TEXT, email TEXT, phone TEXT);
CREATE TABLE leads(id INTEGER, company_name TEXT, email TEXT, phone TEXT);
CREATE TABLE quotes(id INTEGER, quote_number TEXT, customer_id INTEGER, lead_id INTEGER,
    sales_order_id INTEGER, created_by INTEGER, rep_id INTEGER, total_amount NUMERIC,
    subtotal NUMERIC, tax_amount NUMERIC, discount_amount NUMERIC,
    quote_date TEXT, expiry_date TEXT, status TEXT);
CREATE TABLE job_artwork(id INTEGER PRIMARY KEY AUTOINCREMENT, sales_order_id INTEGER NULL,
    quote_id INTEGER NULL, title TEXT, notes TEXT, is_active INTEGER DEFAULT 1,
    created_by INTEGER, created_at TEXT DEFAULT '2026-12-03 09:00:00');
CREATE TABLE job_artwork_revisions(id INTEGER PRIMARY KEY AUTOINCREMENT, artwork_id INTEGER,
    revision_no INTEGER, file_path TEXT, file_name TEXT, file_size INTEGER, mime_type TEXT,
    notes TEXT, status TEXT DEFAULT 'pending', decision_source TEXT, decided_by INTEGER,
    decided_name TEXT, decided_at TEXT, decision_note TEXT, uploaded_by INTEGER,
    created_at TEXT DEFAULT '2026-12-03 09:00:00');
CREATE TABLE proof_links(id INTEGER PRIMARY KEY AUTOINCREMENT, quote_id INTEGER, token TEXT,
    sent_to TEXT, sent_by INTEGER, sent_at TEXT DEFAULT '2026-12-03 09:00:00',
    opened_at TEXT, opened_count INTEGER DEFAULT 0, last_opened_ip TEXT,
    revoked_at TEXT, revoked_by INTEGER);
CREATE TABLE proof_responses(id INTEGER PRIMARY KEY AUTOINCREMENT, proof_link_id INTEGER,
    revision_id INTEGER, action TEXT, body TEXT, respondent_name TEXT, respondent_ip TEXT,
    created_at TEXT DEFAULT '2026-12-03 09:00:00');

INSERT INTO users(id, first_name, last_name, email) VALUES
    (1, 'Hannah', 'R', 'hannah@example.com'),
    (2, 'Chris',  'D', 'chris@example.com');
INSERT INTO customers(id, company_name, email) VALUES (10, 'Acme Paving', 'dave@acme.test');
-- created_by is Hannah, who wrote it. rep_id is Chris, who is credited for it. The
-- notification must follow created_by: they are different people on purpose here.
INSERT INTO quotes(id, quote_number, customer_id, created_by, rep_id, total_amount, status)
    VALUES (5, 'Q-00005', 10, 1, 2, 480.00, 'sent'),
           (6, 'Q-00006', 10, 1, 2, 120.00, 'sent');
");

$artRepo = new App\Repositories\ArtworkRepository();
$quote5  = App\Services\BinderOwner::quote(5);
$quote6  = App\Services\BinderOwner::quote(6);

$artId = $artRepo->createArtwork($quote5, '48in Walking Man', null, 1);
$rev1  = $artRepo->addRevision($artId, 1, [
    'path' => '/uploads/quotes/5/wm-1.pdf', 'name' => 'wm.pdf', 'size' => 100, 'mime' => 'application/pdf',
], null, 1);

// Somebody else's quote, for the cross-quote check further down.
$otherArt = $artRepo->createArtwork($quote6, 'Someone else\'s stencil', null, 1);
$otherRev = $artRepo->addRevision($otherArt, 1, [
    'path' => '/uploads/quotes/6/x.pdf', 'name' => 'x.pdf', 'size' => 10, 'mime' => 'application/pdf',
], null, 1);

/** A mailer that posts nothing and remembers everything. */
$mailbox = new class extends App\Core\Mailer {
    public array $sent = [];
    public function send(string $to, string $subject, string $html, string $fromName = '', string $fromEmail = ''): bool
    {
        $this->sent[] = compact('to', 'subject', 'html', 'fromName', 'fromEmail');
        return true;
    }
};

$links   = new ProofLinkRepository();
$service = new ProofApprovalService($links, $artRepo, $mailbox);

// ---------------------------------------------------------------- sending

$check($service->sendTo(5, 'dave@acme.test'), 'the invitation goes out');
$link = $links->forQuote(5);
$check($link !== null && strlen((string)$link['token']) === 64, 'with a 64-character token');
$check(str_contains($mailbox->sent[0]['html'], (string)$link['token']), 'and the link in the body');
$check($mailbox->sent[0]['fromEmail'] === 'hannah@example.com',
    'from whoever wrote the quote, not the credited rep');

$service->sendTo(5, 'dave@acme.test');
$check($links->forQuote(5)['token'] === $link['token'],
    'sending again reuses the live link rather than stranding the one they have');

$empty = false;
try {
    $service->sendTo(6, 'dave@acme.test');
    (new ProofApprovalService($links, $artRepo, $mailbox))->sendTo(99, 'x@y.test');
} catch (\RuntimeException) {
    $empty = true;
}
$check($empty, 'a quote that does not exist is refused');

// ---------------------------------------------------------------- opening

$token = (string)$link['token'];
$state = $service->open($token, '203.0.113.9');
$check($state['error'] === null && count($state['proofs']) === 1, 'the customer sees the proof');

$after = $links->forQuote(5);
$check($after['opened_at'] !== null && (int)$after['opened_count'] === 1, 'opening is recorded once');
$service->open($token, '203.0.113.9');
$check((int)$links->forQuote(5)['opened_count'] === 2, 'and counted again on a second look');
$check($links->forQuote(5)['opened_at'] === $after['opened_at'], 'while the first open keeps its time');

$gone = false;
try {
    $service->open('not-a-real-token', null);
} catch (\RuntimeException) {
    $gone = true;
}
$check($gone, 'an unknown token is not found');

// ---------------------------------------------------------------- the rules

$refused = static function (callable $fn) use (&$why): bool {
    try {
        $fn();
    } catch (\RuntimeException $e) {
        $why = $e->getMessage();
        return true;
    }
    return false;
};

$check($refused(fn () => $service->respond($token, 'approve', ['revision_id' => $rev1], null)),
    'approving without a name is refused');

$check($refused(fn () => $service->respond($token, 'change', [
    'revision_id' => $rev1, 'respondent_name' => 'Dave', 'body' => '   ',
])), 'a change request with no reason is refused');
$check(str_contains($why, 'what needs changing'), 'and says what is missing, in plain words');

$check($refused(fn () => $service->respond($token, 'approve', [
    'revision_id' => $otherRev, 'respondent_name' => 'Dave',
])), 'a token cannot approve another quote\'s proof');

// ---------------------------------------------------------------- a change, then approval

$out = $service->respond($token, 'change', [
    'revision_id' => $rev1, 'respondent_name' => 'Dave Jones', 'body' => 'Make it 36in, not 48in.',
], '203.0.113.9');
$check($out['action'] === 'change_requested', 'a change request is recorded');

$revRow = $artRepo->findRevision($rev1);
$check($revRow['status'] === 'rejected' && $revRow['decision_source'] === 'customer_portal',
    'the revision itself carries the rejection and how it arrived');
$check($revRow['decided_by'] === null, 'with nobody at USSC credited for a decision they did not make');

$stored = $pdo->query("SELECT * FROM proof_responses ORDER BY id DESC LIMIT 1")->fetch();
$check($stored['respondent_name'] === 'Dave Jones' && $stored['respondent_ip'] === '203.0.113.9',
    'and the circumstances are kept beside it');

// Rev 2 goes out. The old drawing must now be unapprovable.
$rev2 = $artRepo->addRevision($artId, 2, [
    'path' => '/uploads/quotes/5/wm-2.pdf', 'name' => 'wm2.pdf', 'size' => 120, 'mime' => 'application/pdf',
], null, 1);

$check($refused(fn () => $service->respond($token, 'approve', [
    'revision_id' => $rev1, 'respondent_name' => 'Dave Jones',
])), 'the superseded drawing can no longer be approved');
$check(str_contains($why, 'newer version'), 'and the customer is told why, not just stopped');

$ok = $service->respond($token, 'approve', [
    'revision_id' => $rev2, 'respondent_name' => 'Dave Jones',
], '203.0.113.9');
$check($ok['action'] === 'approved', 'the current drawing approves');

$rev2Row = $artRepo->findRevision($rev2);
$check($rev2Row['status'] === 'approved'
    && $rev2Row['decision_source'] === 'customer_portal'
    && $rev2Row['decided_name'] === 'Dave Jones',
    'and the binder records who approved it and how it reached us');

// ---------------------------------------------------------------- telling USSC

$notifier = new App\Services\ProofNotifier($mailbox);
$before   = count($mailbox->sent);
$notifier->tell($ok);
$told = $mailbox->sent[$before] ?? null;

$check($told !== null && $told['to'] === 'hannah@example.com',
    'the answer goes to whoever wrote the quote');
$check(!in_array('chris@example.com', array_column($mailbox->sent, 'to'), true),
    'and the credited rep is not copied');
$check(str_contains($told['html'], 'not who they are'),
    'the notification says what the link proves, rather than implying a signature');

// ---------------------------------------------------------------- withdrawing

$links->revoke((int)$link['id'], 1);
$withdrawn = $service->open($token, null);
$check($withdrawn['error'] === 'withdrawn' && $withdrawn['proofs'] === [],
    'a withdrawn link shows nothing and says so');
$check($refused(fn () => $service->respond($token, 'approve', [
    'revision_id' => $rev2, 'respondent_name' => 'Dave Jones',
])), 'and cannot be answered through');

// ---------------------------------------------------------------- the message survives

// A public page has no session to flash to, so the reason travels as a code in the URL
// and the page turns it back into words. The two must not drift apart.
foreach ([
    App\Services\ProofError::NAME,
    App\Services\ProofError::REASON,
    App\Services\ProofError::STALE,
    App\Services\ProofError::GONE,
    App\Services\ProofError::WRONG,
] as $code) {
    $check(App\Services\ProofError::words($code) !== null, "the '$code' problem has words to show");
}
$check(App\Services\ProofError::words('anything-else') === null,
    'and an unknown code says nothing rather than inventing a message');

echo "\nAll proof approval assertions passed.\n";
