<?php

/**
 * Usage: php scripts/ci/build-test-impact-map.php <coverage.php> <map.json>
 *
 * Turns a `phpunit --coverage-php` report of the whole suite into the source file => test classes map
 * that scripts/ci/select-php-tests.mjs reads.
 */

use SebastianBergmann\CodeCoverage\CodeCoverage;
use Tests\Ci\TestImpactMapBuilder;

require __DIR__ . '/../../vendor/autoload.php';

if ($argc !== 3) {
    fwrite(STDERR, "Usage: php scripts/ci/build-test-impact-map.php <coverage.php> <map.json>\n");
    exit(2);
}

$coverage = require $argv[1];
if (!$coverage instanceof CodeCoverage) {
    fwrite(STDERR, sprintf("%s is not a --coverage-php report\n", $argv[1]));
    exit(1);
}

$commit = getenv('GITHUB_SHA') ?: trim((string)shell_exec('git rev-parse HEAD'));
$map    = new TestImpactMapBuilder()->build(
    $coverage->getData()->lineCoverage(),
    dirname(__DIR__, 2),
    $commit,
    new DateTimeImmutable(),
);

file_put_contents($argv[2], json_encode($map, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT));

$testClasses = array_unique(array_merge(...array_values($map['files'])));
printf(
    "Test impact map: %d files (%d executed by no test), %d test classes, commit %s\n",
    count($map['files']),
    count(array_filter($map['files'], static fn(array $classes) => $classes === [])),
    count($testClasses),
    $commit,
);
