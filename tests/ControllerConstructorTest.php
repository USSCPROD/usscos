<?php

declare(strict_types=1);

/**
 * Any controller with its own constructor must still call the parent one.
 *
 * Controller::__construct() is what sets $this->request and $this->response. A
 * constructor in a subclass REPLACES it rather than adding to it, so forgetting the
 * parent call leaves both uninitialised — and PHP does not complain until the first
 * view() call, which is a 500 on a page that passed every other check.
 *
 * That is exactly how /settings/two-factor shipped broken on 4 December 2026: the view
 * rendered perfectly in a harness that called the view file directly, because the fault
 * was a layer above it. One line of constructor, no test anywhere that could see it.
 *
 * This reads the source rather than instantiating anything: constructing a controller
 * needs a booted application and a database, and the point is to catch the mistake in
 * the suite that runs on a laptop.
 */

$root = dirname(__DIR__);

$check = static function (bool $ok, string $message): void {
    if (!$ok) {
        echo "FAIL: $message\n";
        throw new RuntimeException($message);
    }
    echo "PASS: $message\n";
};

$files = glob($root . '/app/Controllers/*.php') ?: [];

$check($files !== [], 'there are controllers to check');

$withConstructors = 0;

foreach ($files as $file) {
    $source = file_get_contents($file) ?: '';
    $name   = basename($file, '.php');

    // Only controllers that actually extend the base class are bound by this.
    if (!preg_match('/class\s+\w+\s+extends\s+\\\\?(App\\\\Core\\\\)?Controller\b/', $source)) {
        continue;
    }

    if (!str_contains($source, 'function __construct')) {
        continue;
    }

    $withConstructors++;

    $check(
        str_contains($source, 'parent::__construct()'),
        "$name has a constructor and calls parent::__construct()"
    );
}

$check($withConstructors > 0, 'at least one controller has a constructor, so this test is doing something');

echo "\nChecked " . count($files) . " controllers, $withConstructors with their own constructor.\n";
