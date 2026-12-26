<?php

namespace Tests\Unit\Tests\Budget;

use Illuminate\Filesystem\Filesystem;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Symfony\Component\Process\Process;
use Tests\Budget\OverBudgetFiles;
use Tests\Budget\TestUsage;
use Tests\Fixtures\Budget\BudgetFixture;
use Tests\TestCase;
use Tests\Tier\Tier;

/**
 * Runs scripts/ci/test-budgets.php in a git repository of its own, the way php-tests.yml runs it.
 */
#[Group('TestBudget')]
final class TestBudgetsScriptTest extends TestCase
{
    private const string TEST_CLASS = '<?php final class %s { public function light(): void { %s } }';

    private string $directory;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sprintf('%s/test-budgets-%s', sys_get_temp_dir(), bin2hex(random_bytes(8)));
        $this->write('tests/Unit/OldTest.php', sprintf(self::TEST_CLASS, 'OldTest', str_repeat('$this->fixture(); ', 20)));
        $this->write('tests/Unit/ListedTest.php', sprintf(self::TEST_CLASS, 'ListedTest', str_repeat('$this->fixture(); ', 20)));
        $this->write(OverBudgetFiles::LIST_PATH, "tests/Unit/ListedTest.php\n");
        $this->git(['init', '--quiet']);
        $this->git(['add', '.']);
        $this->git(['-c', 'user.name=test', '-c', 'user.email=test@example.com', '-c', 'commit.gpgsign=false', 'commit', '--quiet', '--message=test']);
    }

    #[\Override]
    protected function tearDown(): void
    {
        new Filesystem()->deleteDirectory($this->directory);

        parent::tearDown();
    }

    #[Test]
    public function script_givenAnUntouchedHeavyTestAndAFixture_countsTheTestAndSucceeds(): void
    {
        // Arrange
        $this->recordUsage('tests/Unit/OldTest.php', queries: 5000);
        $this->write('usage/2.jsonl', $this->usageLine('tests/Fixtures/Tier/OverTierFixture.php', queries: 0));

        // Act
        $process = $this->runScript(['--changed-since=HEAD', '--selection', '--summary=summary.md']);

        // Assert
        $this->assertSame(0, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString("| Added by this pull request | 0 | 0 |\n| In this run, a selection | 0 | 1 |\n", (string)file_get_contents(sprintf('%s/summary.md', $this->directory)));
    }

    #[Test]
    public function script_givenANewTestOverTheLimitOnEveryRun_failsWithTheLowestNumber(): void
    {
        // Arrange
        $this->write('tests/Unit/NewTest.php', sprintf(self::TEST_CLASS, 'NewTest', ''));
        $this->git(['add', '.']);
        $this->recordUsage('tests/Unit/NewTest.php', queries: 5000);
        $this->replacePhpunit('tests/Unit/NewTest.php', [900, 800, 850]);

        // Act
        $process = $this->runScript(['--changed-since=HEAD']);

        // Assert
        $this->assertSame(1, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('::error file=tests/Unit/NewTest.php,', $process->getOutput());
        $this->assertStringContainsString('made 800 database queries', $process->getOutput());
        $this->assertStringContainsString('the lowest numbers of 4 runs', $process->getOutput());
        $this->assertStringContainsString("| Added by this pull request | 0 | 1 |\n| Whole suite | 0 | 1 |\n", $process->getOutput());
    }

    #[Test]
    public function script_givenLimitsThatAreNotEnforced_warnsAndSucceeds(): void
    {
        // Arrange
        $this->write('tests/Unit/NewTest.php', sprintf(self::TEST_CLASS, 'NewTest', ''));
        $this->git(['add', '.']);
        $this->write(OverBudgetFiles::LIST_PATH, "tests/Unit/ListedTest.php\ntests/Unit/OldTest.php\n");
        $this->recordUsage('tests/Unit/NewTest.php', queries: 5000);
        $this->replacePhpunit('tests/Unit/NewTest.php', [900, 800, 850]);

        // Act
        $process = $this->runScript(['--changed-since=HEAD'], isEnforced: false);

        // Assert
        $this->assertSame(0, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('::warning file=tests/Unit/NewTest.php,title=Test over its limit::', $process->getOutput());
        $this->assertStringContainsString('Remove tests/Unit/OldTest.php from the list', $process->getOutput());
        $this->assertStringNotContainsString('::error', $process->getOutput());
    }

    #[Test]
    #[TestWith([false, 1])]
    #[TestWith([true, 255])]
    public function script_givenRerunsWithoutAResult_keepsTheFirstNumberAndSaysSo(bool $hasPassed, int $exitCode): void
    {
        // Arrange
        $this->write('tests/Unit/NewTest.php', sprintf(self::TEST_CLASS, 'NewTest', ''));
        $this->git(['add', '.']);
        $this->recordUsage('tests/Unit/NewTest.php', queries: 5000);
        $this->replacePhpunit('tests/Unit/NewTest.php', [10, 10, 10], $hasPassed, $exitCode);

        // Act
        $process = $this->runScript(['--changed-since=HEAD']);

        // Assert
        $this->assertSame(1, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('made 5,000 database queries', $process->getOutput());
        $this->assertStringContainsString('running it again gave no result', $process->getOutput());
        $this->assertStringNotContainsString('lowest numbers', $process->getOutput());
    }

    #[Test]
    public function script_givenANewTestUnderTheLimitWhenItRunsAgain_warns(): void
    {
        // Arrange
        $this->write('tests/Unit/NewTest.php', sprintf(self::TEST_CLASS, 'NewTest', ''));
        $this->git(['add', '.']);
        $this->recordUsage('tests/Unit/NewTest.php', queries: 5000);
        $this->replacePhpunit('tests/Unit/NewTest.php', [900, 900, 300]);

        // Act
        $process = $this->runScript(['--changed-since=HEAD']);

        // Assert
        $this->assertSame(0, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('::warning file=tests/Unit/NewTest.php,', $process->getOutput());
    }

    #[Test]
    public function script_givenAListedFileThatWasRenamedAndChanged_warns(): void
    {
        // Arrange
        $this->git(['mv', 'tests/Unit/ListedTest.php', 'tests/Unit/MovedTest.php']);
        $this->write('tests/Unit/MovedTest.php', sprintf(self::TEST_CLASS, 'ListedTest', str_repeat('$this->fixture(); ', 21)));
        $this->write(OverBudgetFiles::LIST_PATH, "tests/Unit/MovedTest.php\n");
        $this->recordUsage('tests/Unit/MovedTest.php', queries: 5000);

        // Act
        $process = $this->runScript(['--changed-since=HEAD']);

        // Assert
        $this->assertSame(0, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('::warning file=tests/Unit/MovedTest.php,title=Heavy test::', $process->getOutput());
        $this->assertStringNotContainsString('was renamed to', $process->getOutput());
    }

    #[Test]
    public function script_givenAListedFileThatWasOnlyRenamed_asksToRenameItsLine(): void
    {
        // Arrange
        $this->git(['mv', 'tests/Unit/ListedTest.php', 'tests/Unit/MovedTest.php']);
        $this->recordUsage('tests/Unit/MovedTest.php', queries: 5000);

        // Act
        $process = $this->runScript(['--changed-since=HEAD', '--summary=summary.md']);

        // Assert
        $message = 'tests/Unit/ListedTest.php was renamed to tests/Unit/MovedTest.php. Change its line';
        $this->assertSame(0, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString(sprintf('::warning file=tests/Unit/MovedTest.php,title=Rename its line in the list too::%s', $message), $process->getOutput());
        $this->assertStringContainsString($message, (string)file_get_contents(sprintf('%s/summary.md', $this->directory)));
    }

    #[Test]
    public function script_givenANewLineInTheList_failsAndNamesIt(): void
    {
        // Arrange
        $this->write(OverBudgetFiles::LIST_PATH, "tests/Unit/ListedTest.php\ntests/Unit/OldTest.php\n");
        $this->recordUsage('tests/Unit/OldTest.php', queries: 5000);

        // Act
        $process = $this->runScript(['--changed-since=HEAD']);

        // Assert
        $this->assertSame(1, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString('Remove tests/Unit/OldTest.php from the list', $process->getOutput());
        $this->assertStringNotContainsString('Remove tests/Unit/ListedTest.php', $process->getOutput());
    }

    #[Test]
    public function script_givenTestsToMeasure_printsThemAndSaysThatTheNumbersInCiCount(): void
    {
        // Arrange
        $this->replacePhpunit('tests/Unit/NewTest.php', [312]);

        // Act
        $process = new Process(['php', base_path('scripts/ci/test-budgets.php'), '--run', '--filter=/::(light)\b/', 'tests/Unit/NewTest.php'], $this->directory);
        $process->run();

        // Assert
        $this->assertSame(0, $process->getExitCode(), $process->getOutput());
        $this->assertStringContainsString(sprintf('    312     0.10  %s::light', BudgetFixture::class), $process->getOutput());
        $this->assertStringContainsString('The numbers in CI count', $process->getOutput());
    }

    /**
     * Names the list, so that a pull request which only shortens it runs this class and not the whole suite
     * (scripts/ci/select-php-tests.mjs).
     */
    #[Test]
    public function list_givenTheCommittedFile_isSortedWithoutDuplicates(): void
    {
        // Act
        $paths = new OverBudgetFiles((string)file_get_contents(base_path('tests/Budget/over-query-budget.txt')))->paths();

        // Assert
        $sorted = array_unique($paths);
        sort($sorted);
        $this->assertSame($sorted, $paths);
    }

    private function recordUsage(string $file, int $queries): void
    {
        $this->write('usage/1.jsonl', $this->usageLine($file, $queries));
    }

    private function usageLine(string $file, int $queries, bool $hasPassed = true): string
    {
        $usage = new TestUsage(BudgetFixture::class, 'light', sprintf('%s::light', BudgetFixture::class), $file, Tier::FULL, $queries, 0.1, $hasPassed);

        return sprintf("%s\n", $usage->toJson());
    }

    /**
     * A stand-in that records the next number of queries each time it is started for the file.
     *
     * @param array<int, int> $queriesPerRun
     */
    private function replacePhpunit(string $file, array $queriesPerRun, bool $hasPassed = true, int $exitCode = 0): void
    {
        foreach ($queriesPerRun as $run => $queries) {
            $this->write(sprintf('runs/%d.jsonl', $run), $this->usageLine($file, $queries, $hasPassed));
        }
        $this->write('vendor/bin/phpunit', sprintf(<<<'PHP'
<?php
mkdir(getenv('TEST_USAGE_DIR'));
if (array_slice($argv, 1) === ['--filter=/::(light)\b/', 'tests/Unit/NewTest.php']) {
    rename(glob('runs/*')[0], getenv('TEST_USAGE_DIR') . '/1.jsonl');
}
exit(%d);
PHP, $exitCode));
    }

    /**
     * @param array<int, string> $options
     */
    private function runScript(array $options, bool $isEnforced = true): Process
    {
        $process = new Process(
            ['php', base_path('scripts/ci/test-budgets.php'), ...$options, 'usage'],
            $this->directory,
            ['ENFORCE_TEST_BUDGETS' => $isEnforced ? 'true' : 'false'],
        );
        $process->run();

        return $process;
    }

    private function write(string $path, string $content): void
    {
        new Filesystem()->ensureDirectoryExists(dirname(sprintf('%s/%s', $this->directory, $path)));
        file_put_contents(sprintf('%s/%s', $this->directory, $path), $content);
    }

    /**
     * @param array<int, string> $arguments
     */
    private function git(array $arguments): void
    {
        new Process(['git', ...$arguments], $this->directory)->mustRun();
    }
}
