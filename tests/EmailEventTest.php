<?php

declare(strict_types=1);

/**
 * What the mail provider tells us, and what we are allowed to conclude from it.
 *
 * See docs/EMAIL_EVENTS.md. SMTP2GO signs nothing, publishes no sample payload, and the
 * body format is a dropdown on their side — so the risk here is not the database, it is
 * reading a POST that does not look the way the documentation says. Everything below is
 * about not losing an event:
 *
 *   - form-encoded is their DEFAULT, so it must work without anyone setting anything;
 *   - a batch is undocumented either way, so one event and a list of them both work;
 *   - an unfamiliar event type is stored as the word that arrived, not rejected;
 *   - a timestamp that cannot be read leaves a NULL rather than a guess.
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

use App\Repositories\EmailEventRepository;
use App\Services\EmailEventIntake;

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
(new ReflectionProperty(App\Core\Database::class, 'connection'))->setValue(null, $pdo);

$pdo->exec("
CREATE TABLE email_events(id INTEGER PRIMARY KEY AUTOINCREMENT, email_id TEXT, event TEXT,
    bounce_type TEXT, recipient TEXT, subject TEXT, reason TEXT, remote_host TEXT,
    occurred_at TEXT, payload TEXT, created_at TEXT DEFAULT '2026-12-03 12:00:00');
");

$intake = new EmailEventIntake();
$events = new EmailEventRepository();

// ---------------------------------------------------------------- reading the body

$json = json_encode([
    'event'    => 'bounce',
    'bounce'   => 'hard',
    'rcpt'     => 'dave@acme.test',
    'email_id' => '1u0SwL-B9zBpi9ffUq-JAB2',
    'message'  => '550 5.1.1 User unknown',
    'host'     => 'mx.acme.test',
    'subject'  => 'Please check your proof',
    'time'     => '2026-12-03 11:59:00',
]);

$one = $intake->parse($json);
$check(count($one) === 1, 'a single JSON event is one event');

$row = $intake->normalise($one[0]);
$check($row['event'] === 'bounce' && $row['bounce_type'] === 'hard', 'a hard bounce is read as one');
$check($row['recipient'] === 'dave@acme.test', 'with the address it was addressed to');
$check($row['email_id'] === '1u0SwL-B9zBpi9ffUq-JAB2',
    'and the send id, which is the only thing tying it back to what we sent');
$check($row['reason'] === '550 5.1.1 User unknown',
    "the provider's own words are kept, not paraphrased into ours");
$check($row['remote_host'] === 'mx.acme.test', 'along with the server that rejected it');
$check(str_contains((string)$row['payload'], 'mx.acme.test'),
    'and the whole payload, because there is no signature and no sample to check it against');

// Form-encoded is their DEFAULT. If this ever stopped working, bounce recording would
// go silent the moment somebody changed a dropdown in their dashboard.
$form = $intake->parse('event=bounce&bounce=soft&rcpt=sam%40acme.test&email_id=abc123&message=mailbox+full');
$check(count($form) === 1, 'a form-encoded body is read too — it is their default, not ours');
$formRow = $intake->normalise($form[0]);
$check($formRow['bounce_type'] === 'soft' && $formRow['recipient'] === 'sam@acme.test',
    'and says the same thing the JSON would have');

// Whether a POST ever carries several events is not documented either way.
$batch = $intake->parse(json_encode([
    ['event' => 'delivered', 'rcpt' => 'a@b.test'],
    ['event' => 'bounce', 'rcpt' => 'c@d.test'],
]));
$check(count($batch) === 2, 'a list of events is handled, since nothing promises there is only one');

$wrapped = $intake->parse(json_encode(['events' => [['event' => 'open', 'rcpt' => 'e@f.test']]]));
$check(count($wrapped) === 1, 'and so is a batch wrapped in a key');

$check($intake->parse('') === [] && $intake->parse('not json at all') === [],
    'an empty or meaningless body is nothing, not an error');

// ---------------------------------------------------------------- not losing the odd one

$odd = $intake->normalise(['event' => 'DeferredSomething', 'rcpt' => 'x@y.test']);
$check($odd['event'] === 'deferredsomething',
    'an event type nobody wrote code for is kept as the word that arrived');

$check($intake->normalise(['event' => 'bounce', 'time' => 1764763140])['occurred_at'] !== null,
    'an epoch timestamp is read');
$check($intake->normalise(['event' => 'bounce', 'time' => 'who knows'])['occurred_at'] === null,
    'an unreadable one leaves a gap rather than a guess');
$check($intake->normalise(['event' => 'bounce'])['recipient'] === '',
    'and a missing field is missing, not invented');

$check($intake->intake(json_encode(['rcpt' => 'nobody@nowhere.test'])) === 0,
    'an event with no type is dropped — it says nothing');

// ---------------------------------------------------------------- what it means

$check(EmailEventIntake::isFailure('bounce') && EmailEventIntake::isFailure('spam')
    && EmailEventIntake::isFailure('reject'),
    'bounce, spam and reject all mean it did not reach the person');
$check(!EmailEventIntake::isFailure('delivered') && !EmailEventIntake::isFailure('open'),
    'delivered and open do not');

// A wrong address and a full mailbox need opposite responses, so they must not read the
// same on screen.
$hard = EmailEventIntake::words(['event' => 'bounce', 'bounce_type' => 'hard']);
$soft = EmailEventIntake::words(['event' => 'bounce', 'bounce_type' => 'soft']);
$check($hard !== $soft, 'a wrong address and a full mailbox do not read the same');
$check(str_contains($soft, 'Temporarily'), 'and the one that may clear on its own says so');
$check(EmailEventIntake::words(['event' => 'something-new']) !== '',
    'an event we have never seen still has words, rather than an empty box');

// ---------------------------------------------------------------- storing and finding

$check($intake->intake($json) === 1, 'an event is stored');
$intake->intake(json_encode(['event' => 'delivered', 'email_id' => 'delivered-ok', 'rcpt' => 'g@h.test']));
$intake->intake(json_encode(['event' => 'bounce', 'bounce' => 'soft', 'email_id' => 'twice', 'message' => 'full']));
$intake->intake(json_encode(['event' => 'bounce', 'bounce' => 'hard', 'email_id' => 'twice', 'message' => 'gone']));

$found = $events->failuresByEmailId(['1u0SwL-B9zBpi9ffUq-JAB2', 'delivered-ok', 'twice', '']);
$check(isset($found['1u0SwL-B9zBpi9ffUq-JAB2']), 'and found again by the id of the send it belongs to');
$check(!isset($found['delivered-ok']),
    'a delivered message is not a failure and does not appear on a screen about chasing');
$check($found['twice']['bounce_type'] === 'hard',
    'when one send fails twice, the later word is the one that still holds');
$check($events->failuresByEmailId([]) === [] && $events->failuresByEmailId(['', ''])  === [],
    'and a link with no send id asks nothing rather than matching everything');

// ---------------------------------------------------------------- the only protection
//
// SMTP2GO signs nothing — no HMAC, no signature header, checked against their developer
// documentation on 3 Dec 2026. A static Authorization header we choose and configure on
// their side is the whole of the authentication available, so these assertions are the
// difference between an endpoint and an open hole that writes rows.

$authorised = (new ReflectionMethod(App\Controllers\MailEventController::class, 'authorised'));
$authorised->setAccessible(true);
$gate = static function (string $header, string $expected) use ($authorised): bool {
    $controller = (new ReflectionClass(App\Controllers\MailEventController::class))->newInstanceWithoutConstructor();
    $_SERVER['HTTP_AUTHORIZATION'] = $header;
    $ok = (bool)$authorised->invoke($controller, $expected);
    unset($_SERVER['HTTP_AUTHORIZATION']);
    return $ok;
};

$secret = 'a-long-random-token';

$check($gate('Bearer ' . $secret, $secret), 'a bearer token that matches is let in');
$check($gate('Basic ' . $secret, $secret),
    'and so is basic, because which one is in use is a dropdown on their side');
$check($gate($secret, $secret), 'a bare token works too, rather than failing on a missing word');
$check(!$gate('Bearer wrong-token', $secret), 'a token that does not match is refused');
$check(!$gate('', $secret), 'and so is no header at all — this endpoint fails closed');
$check(!$gate('Bearer ', $secret), 'an empty token is not a token');
$check(!$gate('Bearer ' . $secret, ''),
    'with nothing configured on our side, nothing is accepted at all');

// ---------------------------------------------------------------- which bucket, and why
//
// This is the judgement on the screen. Getting it wrong means somebody chases the wrong
// customer, or does not chase the right one.

$link = static fn (array $over): array => array_merge([
    'email_id' => '', 'sent_at' => '2026-12-01 09:00:00', 'opened_at' => null, 'response_count' => 0,
], $over);

$bounce = ['event' => 'bounce', 'bounce_type' => 'hard'];

$sorted = App\Controllers\ProofDeskController::sort([
    $link(['id' => 1, 'email_id' => 'bad']),                                   // bounced
    $link(['id' => 2]),                                                        // never opened
    $link(['id' => 3, 'opened_at' => '2026-12-02 10:00:00']),                  // opened, silent
    $link(['id' => 4, 'response_count' => 1, 'opened_at' => '2026-12-02 10:00:00']),
    $link(['id' => 5, 'email_id' => 'bad', 'response_count' => 1]),            // bounced BUT answered
], ['bad' => $bounce]);

$ids = static fn (array $rows): array => array_map(static fn (array $r): int => (int)$r['id'], $rows);

$check($ids($sorted['bounced']) === [1], 'a link whose email bounced is one to act on');
$check($ids($sorted['unseen'])  === [2], 'an unopened one is waiting');
$check($ids($sorted['silent'])  === [3], 'an opened one with no answer is a nudge');
$check($ids($sorted['done'])    === [4, 5], 'and an answered one is a record');

// They got it some other way. Chasing a bounce that was already answered is worse than
// not showing it: it sends somebody after a customer who has already replied.
$check(!in_array(5, $ids($sorted['bounced']), true),
    'a bounce that was answered anyway is history, not something to chase');

$check($sorted['bounced'][0]['failure'] === $bounce,
    "each row carries the provider's own words, so the screen never has to invent them");
$check($sorted['unseen'][0]['failure'] === null,
    'and a link with nothing against it says nothing');

// Oldest first is the order you ring people in.
$order = App\Controllers\ProofDeskController::sort([
    $link(['id' => 1, 'sent_at' => '2026-12-02 09:00:00']),
    $link(['id' => 2, 'sent_at' => '2026-11-20 09:00:00']),
]);
$check($ids($order['unseen']) === [2, 1], 'the one waiting longest is at the top of the chase list');

// ---------------------------------------------------------------- naming the person
//
// A failure that says only "hpi@usscproducts.com" is a string. A failure that says
// "Herman Irani, owner" is something somebody does about it today.

$pdo->exec("
CREATE TABLE users(id INTEGER, first_name TEXT, last_name TEXT, email TEXT, role TEXT);
CREATE TABLE customers(id INTEGER, company_name TEXT, email TEXT);
CREATE TABLE leads(id INTEGER, company_name TEXT, email TEXT, status TEXT);
INSERT INTO users(id, first_name, last_name, email, role) VALUES (5, 'Herman', 'Irani', 'hpi@usscproducts.com', 'owner');
INSERT INTO customers(id, company_name, email) VALUES (10, 'Acme Paving', 'dave@acme.test'),
    (11, 'Double Up Ltd', 'hpi@usscproducts.com');
INSERT INTO leads(id, company_name, email, status) VALUES (3, 'Someone New', 'sam@newco.test', 'qualified');
");

$whose = $events->whoseAddresses(['hpi@usscproducts.com', 'dave@acme.test', 'sam@newco.test', 'nobody@nowhere.test']);

$check(($whose['hpi@usscproducts.com']['name'] ?? '') === 'Herman Irani',
    'a failing address is matched to the person it belongs to');
$check(($whose['hpi@usscproducts.com']['kind'] ?? '') === 'user',
    'and when an address is both a login and a customer contact, the login wins — it is the one somebody can fix');
$check(($whose['dave@acme.test']['kind'] ?? '') === 'customer'
    && ($whose['sam@newco.test']['kind'] ?? '') === 'lead',
    'customers and leads are matched too');
$check(!isset($whose['nobody@nowhere.test']),
    'and an address nobody recognises is simply unmatched, not hidden');
$check($events->whoseAddresses([]) === [], 'asking about nothing asks nothing of the database');

echo "\nAll email event assertions passed.\n";
