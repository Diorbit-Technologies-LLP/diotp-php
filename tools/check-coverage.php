<?php

/**
 * Fails when line coverage in a Clover report is below a minimum.
 *
 * Usage: php tools/check-coverage.php build/clover.xml 90
 */

declare(strict_types=1);

$file = $argv[1] ?? 'build/clover.xml';
$minimum = (float) ($argv[2] ?? 90);

if (!is_file($file)) {
    fwrite(STDERR, "Coverage report not found: {$file}\n");
    exit(1);
}

$xml = simplexml_load_file($file);
if ($xml === false || !isset($xml->project->metrics)) {
    fwrite(STDERR, "Could not read project metrics from {$file}\n");
    exit(1);
}

$metrics = $xml->project->metrics;
$statements = (int) $metrics['statements'];
$covered = (int) $metrics['coveredstatements'];
$percent = $statements === 0 ? 0.0 : $covered / $statements * 100;

printf("Line coverage: %.2f%% (%d of %d lines), minimum %.2f%%\n", $percent, $covered, $statements, $minimum);

if ($percent < $minimum) {
    fwrite(STDERR, "Coverage is below the minimum.\n");
    exit(1);
}
