<?php

declare(strict_types=1);

/**
 * A short order says so, even after picking has started.
 *
 * blockedOrders() exempts an order the moment somebody begins picking it - work already
 * underway is never stopped. The side effect was that the shipping queue warned about a
 * shortage right up to the point of picking and then fell completely silent, with the
 * shortage still there. Chip, 4 Dec 2026, looking at two such orders: "many have out of
 * stock products that should ask, or at least put a note that out of stock."
 *
 * shortages() is a database query and is covered on the server. What is asserted here is
 * the sentence, because a note nobody can act on is the same as no note: it has to name
 * the SKUs, and it has to read differently once the customer has answered.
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

$note = static fn (array $skus, bool $answered): string =>
    App\Services\StockAvailability::shortageNote([
        'lines'    => count($skus),
        'skus'     => $skus,
        'answered' => $answered,
    ]);

$one = $note(['UESHB'], false);
$check(str_contains($one, 'UESHB'), 'the note names the SKU rather than counting it');

/*
 * "2 items short" sends somebody to open the order to find out which. The queue already
 * knows, so it says.
 */
$two = $note(['UESHB', 'UESPNK'], false);
$check(str_contains($two, 'UESHB') && str_contains($two, 'UESPNK'), 'both short SKUs are named');

$many = $note(['A', 'B', 'C', 'D', 'E'], false);
$check(str_contains($many, 'and 2 more'), 'a long list is cut short rather than filling the row');
$check(!str_contains($many, 'D'), 'the SKUs past the cut are not listed');

/*
 * Answered and unanswered must not read the same. One of them is a question still owed
 * to the customer; the other is a decision already made, and treating it as outstanding
 * is how somebody ends up ringing a customer twice.
 */
$asked = $note(['UESHB'], true);
$check($asked !== $one, 'an answered shortage does not read like an unanswered one');
$check(str_contains($asked, 'answered'), 'the note says the customer has already answered');

echo "\nShortageNoteTest: all good.\n";
