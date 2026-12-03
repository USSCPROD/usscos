<?php

declare(strict_types=1);

/**
 * A quote can hold files, and they go with it when it becomes an order.
 *
 * Chip, 3 Dec 2026: "Can we let quotes hold files too? Like customer proofs."
 *
 * The thing worth testing is not the upload — that is the same JobFileStore it always
 * was — but the OWNERSHIP. A binder row belongs to a quote or to an order, never both
 * and never neither, and on conversion it moves. Get that wrong and the proof the shop
 * works from either disappears at the moment of conversion or exists twice with no way
 * to tell which one was signed off.
 */

$root = dirname(__DIR__);

spl_autoload_register(static function (string $class) use ($root): void {
    if (!str_starts_with($class, 'App\\')) {
        return;
    }
    $file = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
    if (is_file($file)) {
        require $file;
    }
});

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        echo "FAIL: $message\n";
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};

use App\Repositories\ArtworkRepository;
use App\Repositories\JobDocumentRepository;
use App\Services\BinderOwner;

// ---------------------------------------------------------------- the owner itself

$order = BinderOwner::order(72);
$quote = BinderOwner::quote(5);

$check($order->column() === 'sales_order_id', 'an order owns through sales_order_id');
$check($quote->column() === 'quote_id',       'a quote owns through quote_id');
$check($quote->isQuote() && !$order->isQuote(), 'each knows which it is');

$check($order->folder() === 'jobs/72',    'an order\'s files land under uploads/jobs');
$check($quote->folder() === 'quotes/5',   'a quote\'s files land under uploads/quotes');

$check($order->urlBase() === '/sales-orders/72', 'the order\'s forms post to the order');
$check($quote->urlBase() === '/quotes/5',        'the quote\'s forms post to the quote');

$check(BinderOwner::fromType('quotes', 9)->isQuote(), 'a route segment resolves to an owner');

$rejected = false;
try {
    BinderOwner::fromType('leads', 9);
} catch (\RuntimeException) {
    $rejected = true;
}
$check($rejected, 'anything else is refused rather than guessed at');

// ---------------------------------------------------------------- against a database

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->sqliteCreateFunction('concat', static function (...$parts): ?string {
    foreach ($parts as $part) {
        if ($part === null) {
            return null;
        }
    }
    return implode('', array_map(static fn ($p) => (string)$p, $parts));
});

// The CHECK is the same rule migration 157 puts on MySQL: exactly one owner.
$pdo->exec("
CREATE TABLE users(id INTEGER, first_name TEXT, last_name TEXT);
CREATE TABLE job_artwork(
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sales_order_id INTEGER NULL, quote_id INTEGER NULL,
    title TEXT, notes TEXT, is_active INTEGER DEFAULT 1,
    created_by INTEGER, created_at TEXT DEFAULT '2026-12-03 10:00:00',
    CHECK ((sales_order_id IS NOT NULL AND quote_id IS NULL)
        OR (sales_order_id IS NULL AND quote_id IS NOT NULL))
);
CREATE TABLE job_artwork_revisions(
    id INTEGER PRIMARY KEY AUTOINCREMENT, artwork_id INTEGER, revision_no INTEGER,
    file_path TEXT, file_name TEXT, file_size INTEGER, mime_type TEXT, notes TEXT,
    status TEXT DEFAULT 'pending', decision_source TEXT, decided_by INTEGER,
    decided_name TEXT, decided_at TEXT, decision_note TEXT,
    uploaded_by INTEGER, created_at TEXT DEFAULT '2026-12-03 10:00:00'
);
CREATE TABLE job_documents(
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    sales_order_id INTEGER NULL, quote_id INTEGER NULL,
    doc_type TEXT, title TEXT, reference_num TEXT,
    file_path TEXT, file_name TEXT, file_size INTEGER, mime_type TEXT, notes TEXT,
    is_active INTEGER DEFAULT 1, uploaded_by INTEGER,
    created_at TEXT DEFAULT '2026-12-03 10:00:00',
    CHECK ((sales_order_id IS NOT NULL AND quote_id IS NULL)
        OR (sales_order_id IS NULL AND quote_id IS NOT NULL))
);
INSERT INTO users(id, first_name, last_name) VALUES (1, 'Hannah', 'R');
");

$art  = new ArtworkRepository();
$docs = new JobDocumentRepository();

// A proof arrives with the enquiry, before any order exists.
$artworkId = $art->createArtwork($quote, 'Walking Man 48in', null, 1);
$art->addRevision($artworkId, 1, [
    'path' => '/uploads/quotes/5/walking-man-ab12.pdf',
    'name' => 'Walking Man 48in.pdf',
    'size' => 2100000,
    'mime' => 'application/pdf',
], null, 1);

$docs->create($quote, [
    'doc_type'  => 'correspondence',
    'file_path' => '/uploads/quotes/5/email-cd34.eml',
    'file_name' => 'Re: stencil sizes.eml',
]);

$onQuote = $art->forOwner($quote);
$check(count($onQuote) === 1, 'the quote holds its artwork');
$check($onQuote[0]['title'] === 'Walking Man 48in', 'and it is the proof that was sent');
$check(count($onQuote[0]['revisions']) === 1, 'with its first revision');
$check(count($docs->forOwner($quote)) === 1, 'the quote holds its paperwork');

// Nobody else's. An unconverted quote must not pick up another's files.
$check($art->forOwner(BinderOwner::quote(6)) === [], 'another quote sees nothing');
$check($art->forOwner($order) === [], 'and the order has nothing on it yet');

// The database refuses a row with no owner, and a row with two.
foreach ([
    ['NULL, NULL', 'a file with no owner is refused'],
    ['72, 5',      'a file owned by both is refused'],
] as [$values, $message]) {
    $refused = false;
    try {
        $pdo->exec("INSERT INTO job_artwork(sales_order_id, quote_id, title) VALUES ($values, 'x')");
    } catch (\PDOException) {
        $refused = true;
    }
    $check($refused, $message);
}

// ---------------------------------------------------------------- conversion

$movedArt  = $art->moveQuoteToOrder(5, 72);
$movedDocs = $docs->moveQuoteToOrder(5, 72);

$check($movedArt === 1 && $movedDocs === 1, 'conversion moves what was on the quote');
$check(count($art->forOwner($order)) === 1,  'the order now holds the approved proof');
$check(count($docs->forOwner($order)) === 1, 'and the paperwork with it');
$check($art->forOwner($quote) === [],        'the quote no longer holds it — one answer, not two');

$row = $pdo->query("SELECT quote_id, sales_order_id FROM job_artwork WHERE id = $artworkId")->fetch();
$check($row['quote_id'] === null && (int)$row['sales_order_id'] === 72,
    'the row has exactly one owner afterwards, so the CHECK still holds');

$rev = $pdo->query("SELECT file_path FROM job_artwork_revisions WHERE artwork_id = $artworkId")->fetch();
$check($rev['file_path'] === '/uploads/quotes/5/walking-man-ab12.pdf',
    'the file itself did not move — the stored path still points at the bytes');

// Converting again moves nothing, which is what a second press of the button must do.
$check($art->moveQuoteToOrder(5, 72) === 0, 'converting twice moves nothing the second time');

echo "\nAll quote binder assertions passed.\n";
