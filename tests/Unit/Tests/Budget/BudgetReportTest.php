<?php

namespace Tests\Unit\Tests\Budget;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Budget\BudgetReport;
use Tests\Budget\ChangedTests;
use Tests\Budget\OverBudgetFiles;
use Tests\Budget\TestUsage;
use Tests\Fixtures\Budget\BudgetFixture;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('TestBudget')]
final class BudgetReportTest extends TestCase
{
    private const string FILE = 'tests/Feature/FooTest.php';

    #[Test]
    #[DataProvider('log_givenAnAddedTest_failsOnlyOverTheLimit_dataProvider')]
    public function log_givenAnAddedTest_failsOnlyOverTheLimit(int $queries, float $seconds, bool $fails, string $message): void
    {
        // Arrange
        $report = $this->report([$this->usage(queries: $queries, seconds: $seconds)]);

        // Act
        $log = $report->log();

        // Assert
        $this->assertSame($fails, $report->failed());
        $this->assertSame($fails, str_contains($log, 'What to do, in this order:'), $log);
        $this->assertSame($message, explode("\n", $log)[0]);
    }

    /**
     * @return array<string, array{int, float, bool, string}>
     */
    public static function log_givenAnAddedTest_failsOnlyOverTheLimit_dataProvider(): array
    {
        $annotation = '::%s file=tests/Feature/FooTest.php,title=%s::BudgetFixture::light %s.%s Create fewer rows, or say why the test needs them: #[SlowTest(\'<reason>\')]. More in the job summary.';
        $lowest     = ' These are the lowest numbers of 4 runs.';

        return [
            'within both budgets'       => [BudgetReport::QUERY_BUDGET, BudgetReport::SECONDS_BUDGET, false, ''],
            'over the query budget'     => [BudgetReport::QUERY_BUDGET + 1, 0.1, false, sprintf($annotation, 'warning', 'Heavy test', 'made 201 database queries (the limit is 400, aim for 200 or less)', '')],
            'at the query limit'        => [BudgetReport::QUERY_LIMIT, 0.1, false, sprintf($annotation, 'warning', 'Heavy test', 'made 400 database queries (the limit is 400, aim for 200 or less)', '')],
            'over the query limit'      => [1812, 0.1, true, sprintf($annotation, 'error', 'Test over its limit', 'made 1,812 database queries (the limit is 400, aim for 200 or less)', $lowest)],
            'slow, as on a slow runner' => [3, 13.0, false, sprintf($annotation, 'warning', 'Heavy test', 'took 13.0 s (the limit is 30 s, aim for 2 s or less)', '')],
            'far over the time limit'   => [3, 31.0, true, sprintf($annotation, 'error', 'Test over its limit', 'took 31.0 s (the limit is 30 s, aim for 2 s or less)', $lowest)],
        ];
    }

    #[Test]
    public function log_givenLimitsThatAreNotEnforced_warnsWithTheSameAdvice(): void
    {
        // Arrange
        $usage = $this->usage(queries: 1812);

        // Act
        $report = $this->report([$usage], isEnforced: false);

        // Assert
        $this->assertFalse($report->failed());
        $this->assertStringStartsWith('::warning file=tests/Feature/FooTest.php,title=Test over its limit::', $report->log());
        $this->assertStringContainsString('What to do, in this order:', $report->log());
        $this->assertStringContainsString("#[SlowTest('Renders the page twice to compare the number of queries')]", $report->log());
        $this->assertStringContainsString('a warning for now', $report->summary(isSelection: false));
        $this->assertStringNotContainsString('a warning for now', $this->report([$usage])->summary(isSelection: false));
    }

    #[Test]
    public function log_givenATestTheBranchDoesNotTouch_saysNothing(): void
    {
        // Arrange
        $usage = $this->usage(queries: 5000, method: 'full');

        // Act
        $unchanged       = $this->report([$usage]);
        $notAPullRequest = new BudgetReport([$usage], null, new OverBudgetFiles(''), isEnforced: true);

        // Assert
        $this->assertSame(['', false], [$unchanged->log(), $unchanged->failed()]);
        $this->assertSame(['', false], [$notAPullRequest->log(), $notAPullRequest->failed()]);
    }

    #[Test]
    public function log_givenAChangedTestOverTheLimit_onlyWarns(): void
    {
        // Act
        $report = $this->report([$this->usage(queries: 5000)], ['light' => ChangedTests::CHANGED]);

        // Assert
        $this->assertFalse($report->failed());
        $this->assertStringStartsWith('::warning file=tests/Feature/FooTest.php,title=Heavy test::BudgetFixture::light made 5,000 ', $report->log());
        $this->assertStringNotContainsString('What to do', $report->log());
    }

    #[Test]
    public function log_givenAnAddedTestInAListedFile_warns(): void
    {
        // Arrange
        $usage   = $this->usage(queries: 5000);
        $renamed = new ChangedTests([self::FILE => ['light' => ChangedTests::ADDED]], [self::FILE => 'tests/Feature/OldTest.php']);

        // Act
        $listed        = $this->report([$usage], list: self::FILE);
        $listedRenamed = new BudgetReport([$usage], $renamed, new OverBudgetFiles('tests/Feature/OldTest.php'), isEnforced: true);

        // Assert
        $this->assertFalse($listed->failed());
        $this->assertStringStartsWith('::warning ', $listed->log());
        $this->assertFalse($listedRenamed->failed());
        $this->assertStringStartsWith('::warning ', $listedRenamed->log());
    }

    #[Test]
    public function failed_givenASlowTestAttribute_countsItOnlyWithAReason(): void
    {
        // Act
        $withReason    = $this->report([$this->usage(queries: 5000, method: 'statesAReason')], ['statesAReason' => ChangedTests::ADDED]);
        $withoutReason = $this->report([$this->usage(queries: 5000, method: 'statesNoReason')], ['statesNoReason' => ChangedTests::ADDED]);

        // Assert
        $this->assertSame(['', false], [$withReason->log(), $withReason->failed()]);
        $this->assertTrue($withoutReason->failed());
    }

    #[Test]
    public function log_givenDataSetsOverTheLimit_namesTheHeaviestOnce(): void
    {
        // Arrange
        $report = $this->report([
            $this->usage(queries: 450, dataSet: ' with data set "a"'),
            $this->usage(queries: 900, dataSet: ' with data set "b"'),
            $this->usage(queries: 500, dataSet: ' with data set "c"'),
        ]);

        // Act
        $log = $report->log();

        // Assert
        $this->assertSame(1, substr_count($log, '::error '));
        $this->assertStringContainsString('with data set "b" made 900 database queries', $log);
    }

    #[Test]
    public function log_givenManyHeavyTests_warnsAboutTheTenHeaviest(): void
    {
        // Arrange
        $usages  = [];
        $changes = [];
        foreach (range(1, 12) as $number) {
            $method           = sprintf('test%d', $number);
            $changes[$method] = ChangedTests::ADDED;
            $usages[]         = $this->usage(queries: 200 + $number, method: $method);
        }

        // Act
        $log = $this->report($usages, $changes)->log();

        // Assert
        $this->assertSame(10, substr_count($log, '::warning '));
        $this->assertStringContainsString('BudgetFixture::test12 made 212 ', explode("\n", $log)[0]);
    }

    #[Test]
    public function log_givenAListedFileThatIsWithinBudget_saysTheLineCanGo(): void
    {
        // Act
        $within = $this->report([$this->usage(queries: 10)], list: self::FILE);
        $over   = $this->report([$this->usage(queries: 10), $this->usage(queries: 201, method: 'full')], list: self::FILE);

        // Assert
        $this->assertStringContainsString('tests/Feature/FooTest.php is within the budget now', $within->log());
        $this->assertFalse($within->failed());
        $this->assertStringNotContainsString('is within the budget now', $over->log());
    }

    #[Test]
    public function summary_givenLightAndFullTests_countsThoseAddedAndAll(): void
    {
        // Arrange
        $usages = [
            $this->usage(queries: 401, tier: Tier::FULL),
            $this->usage(method: 'full', tier: Tier::FULL),
            $this->usage(method: 'statesAReason'),
            $this->usage(method: 'statesNoReason'),
        ];
        $report = $this->report($usages, ['light' => ChangedTests::ADDED, 'full' => ChangedTests::CHANGED, 'statesAReason' => ChangedTests::ADDED]);

        // Act
        $selection  = $report->summary(isSelection: true);
        $wholeSuite = new BudgetReport($usages, null, new OverBudgetFiles(''))->summary(isSelection: false);

        // Assert
        $this->assertStringContainsString("| Added by this pull request | 1 | 1 |\n| In this run, a selection | 2 | 2 |\n", $selection);
        $this->assertStringContainsString('light made 401 database queries', $selection);
        $this->assertStringContainsString("|---|---|---|\n| Whole suite | 2 | 2 |\n", $wholeSuite);
        $this->assertStringNotContainsString('database queries', $wholeSuite);
        $this->assertStringContainsString('The budgets were not checked', $wholeSuite);
        $this->assertStringNotContainsString('The budgets were not checked', $selection);
    }

    /**
     * @param array<int, TestUsage> $usages
     * @param array<string, string> $changes
     */
    private function report(array $usages, array $changes = ['light' => ChangedTests::ADDED], string $list = '', bool $isEnforced = true): BudgetReport
    {
        return new BudgetReport($usages, new ChangedTests([self::FILE => $changes]), new OverBudgetFiles($list), isEnforced: $isEnforced);
    }

    private function usage(int $queries = 0, float $seconds = 0.1, string $method = 'light', string $dataSet = '', string $tier = Tier::LIGHT, int $runs = 4): TestUsage
    {
        return new TestUsage(BudgetFixture::class, $method, sprintf('%s::%s%s', BudgetFixture::class, $method, $dataSet), self::FILE, $tier, $queries, $seconds, hasPassed: true, runs: $runs);
    }
}
