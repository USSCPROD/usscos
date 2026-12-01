<?php

declare(strict_types=1);

/**
 * Run every test and say plainly which passed.
 *
 * There was no single command, so the suite was run a file at a time or not at all —
 * and two of the four had been broken for long enough that nobody noticed the shipping
 * path had no cover.
 *
 *   php tests/run.php
 *
 * Exits non-zero if anything fails, so it can gate a deploy.
 */

$dir   = __DIR__;
$files = array_values(array_filter(
    scandir($dir) ?: [],
    static fn (string $f) => str_ends_with($f, 'Test.php')
));

sort($files);

$failed = [];

foreach ($files as $file) {
    $label = substr($file, 0, -4);

    exec('php ' . escapeshellarg($dir . '/' . $file) . ' 2>&1', $out, $code);

    $text    = implode("\n", $out);
    $passes  = preg_match_all('/^\[?PASS\]?/m', $text);
    $fails   = preg_match_all('/^\[?FAIL\]?/m', $text);

    // A test can exit 0 and still have printed failures, and it can die before
    // printing anything at all. Both count as failure.
    $broken = $code !== 0 || $fails > 0 || $passes === 0;

    printf("  %-26s %s  (%d passed%s)\n",
        $label,
        $broken ? 'FAIL' : ' ok ',
        $passes,
        $fails > 0 ? ', ' . $fails . ' failed' : ''
    );

    if ($broken) {
        $failed[$label] = $text;
    }

    $out = [];
}

if ($failed === []) {
    echo "\nAll tests passed.\n";
    exit(0);
}

echo "\n" . count($failed) . " failed:\n\n";

foreach ($failed as $label => $text) {
    echo "── " . $label . " ──\n";
    echo trim(implode("\n", array_slice(explode("\n", $text), -12))) . "\n\n";
}

exit(1);
