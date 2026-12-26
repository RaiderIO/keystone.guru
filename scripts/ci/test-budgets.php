<?php

/**
 * Holds the tests a branch adds or changes against the budget of one test, and reports the tests per tier
 * (Tests\Budget\BudgetReport). With ENFORCE_TEST_BUDGETS=true it exits 1 when a test is over its limit, also when it runs
 * again, or when the list of old heavy files grew; without it these are warnings.
 *
 *     TEST_USAGE_DIR=<directory> vendor/bin/phpunit ...
 *     php scripts/ci/test-budgets.php [--changed-since=<commit>] [--selection] [--summary=<file>] <directory>
 *
 * Run it from the root of the checkout. To measure tests locally, heaviest first:
 *
 *     php scripts/ci/test-budgets.php --run <phpunit argument>...
 */

use Tests\Budget\BudgetReport;
use Tests\Budget\ChangedTests;
use Tests\Budget\OverBudgetFiles;
use Tests\Budget\PhpunitRun;
use Tests\Budget\Repository;
use Tests\Budget\TestUsage;

require sprintf('%s/vendor/autoload.php', dirname(__DIR__, 2));

const RERUNS = 3;

const RERUN_TIMEOUT_SECONDS = 120.0;

if (($argv[1] ?? null) === '--run') {
    $run    = PhpunitRun::of((string)getcwd(), array_slice($argv, 2), onOutput: static fn(string $type, string $output) => print $output);
    $usages = $run->usages;
    usort($usages, static fn(TestUsage $a, TestUsage $b): int => [$b->queries, $b->seconds] <=> [$a->queries, $a->seconds]);

    echo "\nqueries  seconds  test (the 20 heaviest)\n";
    foreach (array_slice($usages, 0, 20) as $usage) {
        printf("%7d  %7.2f  %s\n", $usage->queries, $usage->seconds, $usage->name);
    }

    echo "\nThe numbers in CI count: a local database can hold more rows, and then a test makes more queries here.\n";

    exit($run->exitCode);
}

$options = getopt('', ['changed-since:', 'selection', 'summary:'], $restIndex) ?: [];
// A test that starts a PHPUnit of its own has the fixtures it runs recorded as well
$usages = array_filter(TestUsage::readFrom($argv[$restIndex] ?? ''), static fn(TestUsage $usage): bool => str_ends_with($usage->file, 'Test.php'));
if ($usages === []) {
    echo "::warning::No test recorded what it used, so no budget was checked (Tests\\Budget\\TestUsageExtension).\n";

    exit(0);
}

$repository      = new Repository((string)getcwd());
$overBudgetFiles = new OverBudgetFiles($repository->file(OverBudgetFiles::LIST_PATH));
$changedTests    = null;
$addedToList     = [];
$commit          = $options['changed-since'] ?? null;
if (is_string($commit)) {
    $changedTests = ChangedTests::since($commit, $repository);
    $olderList    = $repository->fileAt($commit, OverBudgetFiles::LIST_PATH);
    if ($olderList !== null) {
        $addedToList = $overBudgetFiles->addedSince(new OverBudgetFiles($olderList), $changedTests);
    }
}

$isEnforced = getenv('ENFORCE_TEST_BUDGETS') === 'true';
$report     = new BudgetReport($usages, $changedTests, $overBudgetFiles, $addedToList, $isEnforced);

// A test that picks a random dungeon makes many queries on one run and few on the next: it is over the limit when no
// run stays under it
for ($run = 1; $run <= RERUNS && $report->overLimit() !== []; $run++) {
    $overLimit = $report->overLimit();
    $rerun     = PhpunitRun::of((string)getcwd(), [
        sprintf('--filter=/::(%s)\b/', implode('|', array_unique(array_column($overLimit, 'method')))),
        ...array_values(array_unique(array_column($overLimit, 'file'))),
    ], RERUN_TIMEOUT_SECONDS);

    if (!$rerun->hasFinished) {
        break;
    }

    $usages = TestUsage::lowest($usages, $rerun->usages);
    $report = new BudgetReport($usages, $changedTests, $overBudgetFiles, $addedToList, $isEnforced);
}

$summary = $report->summary(isset($options['selection']));

echo $summary, "\n", $report->log();
if (isset($options['summary'])) {
    file_put_contents($options['summary'], $summary, FILE_APPEND);
}

exit($report->failed() ? 1 : 0);
