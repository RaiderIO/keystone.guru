<?php

namespace Tests\Budget;

use ReflectionClass;
use ReflectionMethod;
use Tests\Attributes\SlowTest;

/**
 * Holds what the tests of a run used against the budget of one test, and counts the tests per tier.
 *
 * Only a test the branch adds is held to the limit; one it changes gets a warning. Queries decide, because their number
 * does not depend on the machine; hosted runners differ about 2x in speed, so the time limit is far above what a slow
 * one can cause.
 */
final readonly class BudgetReport
{
    /** From here on a new or changed test gets a warning, which never fails the job. */
    public const int QUERY_BUDGET = 200;

    public const int QUERY_LIMIT = 400;

    public const float SECONDS_BUDGET = 2.0;

    public const float SECONDS_LIMIT = 30.0;

    private const int MAX_WARNINGS = 10;

    private const string SHORT_ADVICE = 'Create fewer rows, or say why the test needs them: #[SlowTest(\'<reason>\')]. More in the job summary.';

    private const string ADVICE = <<<'TEXT'
What to do, in this order:
1. Create less: the few rows the assertion reads, a small dungeon and not a random one, many rows with one insert([...]).
2. If the queries come from the code under test (a query inside a loop), fix them there.
3. If the test has to be this heavy, say why on the test (Tests\Attributes\SlowTest). Doing the same work a few times to
   show that the number of queries does not grow is a good reason:
   #[SlowTest('Renders the page twice to compare the number of queries')]
Measure it again, from the checkout: docker compose exec -T app php scripts/ci/test-budgets.php --run <test file>
TEXT;

    /** @var array<int, TestUsage> The heaviest data set of every added or changed test method over a budget, heaviest first */
    private array $overBudget;

    /**
     * @param array<int, TestUsage> $usages
     * @param array<int, string>    $addedToList
     */
    public function __construct(
        private array           $usages,
        private ?ChangedTests   $changedTests,
        private OverBudgetFiles $overBudgetFiles,
        private array           $addedToList = [],
        private bool            $isEnforced = false,
    ) {
        $overBudget = [];
        foreach ($usages as $usage) {
            if ($changedTests === null || !$changedTests->isAddedOrChanged($usage) || self::excess($usage) <= 1 || self::statesAReason($usage)) {
                continue;
            }

            $method = sprintf('%s::%s', $usage->class, $usage->method);
            if (!isset($overBudget[$method]) || self::excess($usage) > self::excess($overBudget[$method])) {
                $overBudget[$method] = $usage;
            }
        }

        usort($overBudget, static fn(TestUsage $a, TestUsage $b): int => self::excess($b) <=> self::excess($a));
        $this->overBudget = $overBudget;
    }

    /**
     * The heaviest data set of every test method that fails the job once the limits are enforced: only of added ones. A
     * changed one can be heavy for years, and whoever fixes its comment would pay for that.
     *
     * @return array<int, TestUsage>
     */
    public function overLimit(): array
    {
        return array_values(array_filter(
            $this->overBudget,
            fn(TestUsage $usage): bool => $this->changedTests?->isAdded($usage) === true
                && ($usage->queries > self::QUERY_LIMIT || $usage->seconds > self::SECONDS_LIMIT)
                && !$this->overBudgetFiles->contains($usage->file, $this->changedTests),
        ));
    }

    public function failed(): bool
    {
        return $this->isEnforced && ($this->overLimit() !== [] || $this->addedToList !== []);
    }

    /**
     * The output of the step. GitHub turns the lines that start with "::" into annotations.
     */
    public function log(): string
    {
        $level     = $this->isEnforced ? 'error' : 'warning';
        $overLimit = $this->overLimit();
        $lines     = [
            ...array_map(static fn(TestUsage $usage): string => sprintf('::%s file=%s,title=Test over its limit::%s %s', $level, $usage->file, self::describeOverLimit($usage), self::SHORT_ADVICE), $overLimit),
            ...array_map(static fn(TestUsage $usage): string => sprintf('::warning file=%s,title=Heavy test::%s %s', $usage->file, self::describe($usage), self::SHORT_ADVICE), $this->warnings()),
        ];
        if ($overLimit !== []) {
            $lines[] = '';
            $lines[] = self::ADVICE;
        }
        foreach ($this->addedToList as $path) {
            $lines[] = sprintf(
                '::%s file=%s,title=The list only shrinks::Remove %s from the list: it holds test files from before the budget. A new heavy test states its reason with #[SlowTest(\'<reason>\')].',
                $level,
                OverBudgetFiles::LIST_PATH,
                $path,
            );
        }
        foreach ($this->renamesMissingInList() as $path => $message) {
            $lines[] = sprintf('::warning file=%s,title=Rename its line in the list too::%s', $path, $message);
        }
        foreach ($this->listedWithinBudget() as $path) {
            $lines[] = sprintf('%s is within the budget now: you can delete its line from %s.', $path, OverBudgetFiles::LIST_PATH);
        }

        return $lines === [] ? '' : sprintf("%s\n", implode("\n", $lines));
    }

    public function summary(bool $isSelection): string
    {
        $lines = ['### Test tiers and budgets', '', '| Tests | Light | Full |', '|---|---|---|'];
        if ($this->changedTests !== null) {
            $lines[] = self::tierRow('Added by this pull request', array_filter($this->usages, $this->changedTests->isAdded(...)));
        }
        $lines[] = self::tierRow($isSelection ? 'In this run, a selection' : 'Whole suite', $this->usages);

        if ($this->changedTests === null) {
            $lines = [...$lines, '', 'The budgets were not checked: this run is not for a pull request, so there is no base to tell which tests are new.'];
        }

        $overLimit = $this->overLimit();
        if ($overLimit !== []) {
            $heading = $this->isEnforced ? '**Over the limit, this fails the job**' : '**Over the limit, a warning for now: this will fail the job later**';
            $lines   = [...$lines, '', $heading, '', ...array_map(static fn(TestUsage $usage): string => sprintf('- %s', self::describeOverLimit($usage)), $overLimit), '', '```', self::ADVICE, '```'];
        }

        $warnings = $this->warnings();
        if ($warnings !== []) {
            $lines = [...$lines, '', 'Heavy tests this pull request adds or changes. They do not fail the job:', '', ...array_map(static fn(TestUsage $usage): string => sprintf('- %s', self::describe($usage)), $warnings)];
        }

        foreach ($this->renamesMissingInList() as $message) {
            $lines = [...$lines, '', $message];
        }

        return sprintf("%s\n", implode("\n", $lines));
    }

    /**
     * Only this run still knows the old name.
     *
     * @return array<string, string> New path => what to do
     */
    private function renamesMissingInList(): array
    {
        $messages = [];
        foreach ($this->changedTests === null ? [] : $this->overBudgetFiles->listedUnderOldName($this->changedTests) as $path => $oldPath) {
            $messages[$path] = sprintf(
                '%s was renamed to %s. Change its line in %s as well, or the next heavy test in it is over the limit.',
                $oldPath,
                $path,
                OverBudgetFiles::LIST_PATH,
            );
        }

        return $messages;
    }

    /**
     * @return array<int, TestUsage>
     */
    private function warnings(): array
    {
        $overLimit = $this->overLimit();

        return array_slice(
            array_values(array_filter($this->overBudget, static fn(TestUsage $usage): bool => !in_array($usage, $overLimit, true))),
            0,
            self::MAX_WARNINGS,
        );
    }

    /**
     * How often the test uses up its budget, by the worse of the two measures.
     */
    private static function excess(TestUsage $usage): float
    {
        return max($usage->queries / self::QUERY_BUDGET, $usage->seconds / self::SECONDS_BUDGET);
    }

    private static function statesAReason(TestUsage $usage): bool
    {
        if (!method_exists($usage->class, $usage->method)) {
            return false;
        }

        $attributes = [
            ...new ReflectionClass($usage->class)->getAttributes(SlowTest::class),
            ...new ReflectionMethod($usage->class, $usage->method)->getAttributes(SlowTest::class),
        ];
        foreach ($attributes as $attribute) {
            if (trim($attribute->newInstance()->reason) !== '') {
                return true;
            }
        }

        return false;
    }

    private static function describe(TestUsage $usage): string
    {
        $measured = [];
        if ($usage->queries > self::QUERY_BUDGET) {
            $measured[] = sprintf('made %s database queries (the limit is %d, aim for %d or less)', number_format($usage->queries), self::QUERY_LIMIT, self::QUERY_BUDGET);
        }
        if ($usage->seconds > self::SECONDS_BUDGET) {
            $measured[] = sprintf('took %.1f s (the limit is %d s, aim for %d s or less)', $usage->seconds, self::SECONDS_LIMIT, self::SECONDS_BUDGET);
        }

        return sprintf('%s %s.', substr($usage->name, (int)strrpos($usage->class, '\\') + 1), implode(' and ', $measured));
    }

    private static function describeOverLimit(TestUsage $usage): string
    {
        return sprintf('%s %s', self::describe($usage), $usage->runs > 1
            ? sprintf('These are the lowest numbers of %d runs.', $usage->runs)
            : 'This is one run: running it again gave no result, because the test did not pass or PHPUnit did not finish.');
    }

    /**
     * @param array<int, TestUsage> $usages
     */
    private static function tierRow(string $label, array $usages): string
    {
        $light = count(array_filter($usages, static fn(TestUsage $usage): bool => $usage->isLight()));

        return sprintf('| %s | %s | %s |', $label, number_format($light), number_format(count($usages) - $light));
    }

    /**
     * @return array<int, string>
     */
    private function listedWithinBudget(): array
    {
        if ($this->changedTests === null) {
            return [];
        }

        $queries = [];
        foreach ($this->usages as $usage) {
            $queries[$usage->file] = max($queries[$usage->file] ?? 0, $usage->queries);
        }

        return array_values(array_filter(
            $this->changedTests->files(),
            fn(string $file): bool => isset($queries[$file]) && $queries[$file] <= self::QUERY_BUDGET
                && in_array($file, $this->overBudgetFiles->paths(), true),
        ));
    }
}
