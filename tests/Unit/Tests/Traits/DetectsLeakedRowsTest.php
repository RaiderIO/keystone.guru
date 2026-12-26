<?php

namespace Tests\Unit\Tests\Traits;

use App\Models\Tags\TagCategory;
use Closure;
use Illuminate\Container\Container;
use Illuminate\Database\Connectors\MySqlConnector;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Facade;
use Mockery;
use Mockery\Exception\InvalidCountException;
use PDO;
use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Depends;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use RuntimeException;
use Tests\TestCase;
use Tests\Tier\Tier;
use Throwable;

/**
 * Each test plays several: tearDown() followed by setUp() ends one test of the process and starts the next.
 */
#[Group('LeakGuard')]
#[Group(Tier::FULL)]
final class DetectsLeakedRowsTest extends TestCase
{
    private const string KEY = 'detects-leaked-rows-test';

    private const string SEPARATE_PROCESS_KEY = 'detects-leaked-rows-separate-process';

    private const string LEAKED_ROW = 'phpunit.tag_categories +1';

    private static ?PDO $heldPdo = null;

    #[Test]
    #[RunInSeparateProcess]
    public function reportLeakedRows_givenALeakInTheFirstTestOfAProcess_failsThatTest(): void
    {
        // Arrange
        $this->leakRow();

        // Act
        $failure = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertLeakReported($failure);
    }

    #[Test]
    public function reportLeakedRows_givenALeakAfterATestThatQueried_failsTheLeakingTest(): void
    {
        // Arrange
        $this->startNextTest();
        TagCategory::query()->count();
        $failureBefore = $this->failureOfTearDown();
        $this->setUp();
        $this->leakRow();

        // Act
        $failure = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertNull($failureBefore);
        $this->assertLeakReported($failure);
    }

    #[Test]
    public function reportLeakedRows_givenALeakAfterATestThatDidNotQuery_failsTheLeakingTest(): void
    {
        // Arrange
        $this->startNextTest();
        $failureBefore = $this->failureOfTearDown();
        $this->setUp();
        $this->leakRow();

        // Act
        $failure = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertNull($failureBefore);
        $this->assertLeakReported($failure);
    }

    #[Test]
    public function reportLeakedRows_givenALeakThatWasReported_doesNotReportItForTheNextTest(): void
    {
        // Arrange
        $this->leakRow();
        $failure = $this->failureOfTearDown();
        $this->setUp();
        TagCategory::query()->count();

        // Act
        $failureAfter = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertLeakReported($failure);
        $this->assertNull($failureAfter);
    }

    /**
     * In a process of its own: a connection that an earlier test still holds makes the guard count every test.
     */
    #[Test]
    #[RunInSeparateProcess]
    public function reportLeakedRows_givenALeakOutsideLaravelsConnections_failsTheNextTestThatQueries(): void
    {
        // Arrange
        $this->startNextTest();
        $this->leakRowOutsideLaravel();

        // Act
        $failureOfLeakingTest = $this->failureOfTearDown();
        $this->setUp();
        TagCategory::query()->count();
        $failureOfNextTest = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertNull($failureOfLeakingTest, 'A test that opened no connection is not counted');
        $this->assertLeakReported($failureOfNextTest);
    }

    /**
     * @param Closure(self): mixed $touchDatabase
     */
    #[Test]
    #[DataProvider('touchedDatabaseProvider')]
    public function reportLeakedRows_givenAConnectionThatIsGoneByTheEnd_stillCounts(Closure $touchDatabase): void
    {
        // Arrange
        $this->startNextTest();
        $touchDatabase($this);
        $this->leakRowOutsideLaravel();

        // Act
        $failure = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertLeakReported($failure);
    }

    /**
     * @return array<string, array{Closure(self): mixed}>
     */
    public static function touchedDatabaseProvider(): array
    {
        return [
            'disconnected' => [static function (): void {
                DB::select('select 1');
                DB::disconnect();
            }],
            'reconnected without another query' => [static function (): void {
                DB::select('select 1');
                DB::reconnect();
            }],
            'purged' => [static function (): void {
                DB::select('select 1');
                DB::purge();
            }],
            'on a connection built for the occasion' => [static function (): void {
                DB::connectUsing('leak_guard_test', config('database.connections.phpunit'))->select('select 1');
                DB::purge('leak_guard_test');
            }],
            'by an application that was swapped out' => [static function (self $test): void {
                $database = config('database');
                DB::select('select 1');
                DB::disconnect();
                $test->refreshApplication();
                config(['database' => $database]);
            }],
            'by an application that was flushed' => [static function (self $test): void {
                $database = config('database');
                $other    = $test->createApplication();

                try {
                    config(['database' => $database]);
                    DB::select('select 1');
                    DB::disconnect();
                    $other->flush();
                } finally {
                    Container::setInstance($test->app);
                    Facade::clearResolvedInstances();
                    Facade::setFacadeApplication($test->app);
                }
            }],
        ];
    }

    #[Test]
    public function reportLeakedRows_givenALeakThroughAConnectionAnEarlierTestOpened_failsTheLeakingTest(): void
    {
        // Arrange
        $this->startNextTest();
        self::$heldPdo = DB::connection('phpunit')->getPdo();
        $failureBefore = $this->failureOfTearDown();
        $this->setUp();

        try {
            self::$heldPdo->exec($this->insertStatement());

            // Act
            $failure = $this->failureOfTearDown();
        } finally {
            self::$heldPdo = null;
        }

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertNull($failureBefore);
        $this->assertLeakReported($failure);
    }

    #[Test]
    public function takeChainedRowCounts_givenATestWhoseTearDownThrew_doesNotReportItsRowsForTheNextTest(): void
    {
        // Arrange
        $this->leakRow();
        Mockery::mock(TagCategory::class)->shouldReceive('fresh')->once();
        $failureOfLeakingTest = $this->failureOfTearDown();
        $this->setUp();
        TagCategory::query()->count();

        // Act
        $failureOfNextTest = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertInstanceOf(InvalidCountException::class, $failureOfLeakingTest);
        $this->assertNull($failureOfNextTest);
    }

    #[Test]
    public function takeChainedRowCounts_givenATestWhoseSetUpThrew_doesNotReportItsRowsForTheNextTest(): void
    {
        // Arrange
        // The callback runs before setUp() points the connection at the schema of this paratest worker
        $config = config('database.connections.phpunit');
        $this->tearDown();
        $this->afterApplicationCreatedCallbacks[] = function () use ($config): void {
            $this->leakRowOutsideLaravel($config);

            throw new RuntimeException('setUp() failed');
        };
        $failureOfSetUp    = $this->thrownBy(fn() => $this->setUp());
        $failureOfTearDown = $this->failureOfTearDown();
        $this->setUp();
        TagCategory::query()->count();

        // Act
        $failureOfNextTest = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertSame('setUp() failed', $failureOfSetUp?->getMessage());
        $this->assertNull($failureOfTearDown);
        $this->assertNull($failureOfNextTest);
    }

    /**
     * Leaves a row to the process that started it. A test that leaks fails, so its own guard is switched off.
     */
    #[Test]
    #[RunInSeparateProcess]
    public function takeChainedRowCounts_givenASeparateProcess_leavesARowBehind(): void
    {
        // Arrange
        TagCategory::query()->where('key', self::SEPARATE_PROCESS_KEY)->delete();

        // Act
        $this->leakRow(self::SEPARATE_PROCESS_KEY);

        // Assert
        $this->assertSame(1, TagCategory::query()->where('key', self::SEPARATE_PROCESS_KEY)->count());

        $_SERVER['TEST_LEAK_GUARD'] = 'off';
        $this->snapshotRowCountsForLeakGuard();
    }

    #[Test]
    #[Depends('takeChainedRowCounts_givenASeparateProcess_leavesARowBehind')]
    public function takeChainedRowCounts_givenARowLeftByASeparateProcess_doesNotReportIt(): void
    {
        // Arrange
        $rows = TagCategory::query()->where('key', self::SEPARATE_PROCESS_KEY)->count();

        // Act
        $failure = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers(self::SEPARATE_PROCESS_KEY);
        $this->assertSame(1, $rows);
        $this->assertNull($failure);
    }

    #[Test]
    public function reportLeakedRows_givenAGuardConnectionTheServerClosed_reconnectsAndReportsTheLeak(): void
    {
        // Arrange
        $this->leakRow();
        $guardPdo  = $this->guardPdo();
        $statement = $guardPdo->query('select connection_id()');
        $this->assertNotFalse($statement);
        DB::connection('phpunit')->statement(sprintf('kill %d', (int)$statement->fetchColumn()));

        // Act
        $failure = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertLeakReported($failure);
        $this->assertNotSame($guardPdo, $this->guardPdo());
    }

    #[Test]
    public function reportLeakedRows_givenATestThatLeavesASnapshotOpen_countsTheRowsCommittedAfterIt(): void
    {
        // Arrange
        $this->startNextTest();
        $connection = DB::connection('phpunit');
        $connection->statement('set session transaction isolation level repeatable read');
        $connection->beginTransaction();
        $rowsInSnapshot = $connection->table('tag_categories')->where('key', self::KEY)->count();
        $this->leakRowOutsideLaravel();
        $rowsInSnapshotAfter = $connection->table('tag_categories')->where('key', self::KEY)->count();

        // Act
        $failure = $this->failureOfTearDown();

        // Assert
        $this->startNextTestWithoutLeftovers();
        $this->assertSame([0, 0], [$rowsInSnapshot, $rowsInSnapshotAfter]);
        $this->assertLeakReported($failure);
    }

    private function assertLeakReported(?Throwable $failure): void
    {
        $this->assertInstanceOf(AssertionFailedError::class, $failure);
        $this->assertStringContainsString(self::LEAKED_ROW, $failure->getMessage());
    }

    private function startNextTest(): void
    {
        $this->tearDown();
        $this->setUp();
    }

    /**
     * PHPUnit tears this test down once more; the row is gone and the counts are read again before that.
     */
    private function startNextTestWithoutLeftovers(string $key = self::KEY): void
    {
        $this->setUp();
        TagCategory::query()->where('key', $key)->delete();
        $this->snapshotRowCountsForLeakGuard();
    }

    private function failureOfTearDown(): ?Throwable
    {
        return $this->thrownBy(fn() => $this->tearDown());
    }

    /**
     * @param Closure(): mixed $act
     */
    private function thrownBy(Closure $act): ?Throwable
    {
        try {
            $act();
        } catch (Throwable $e) {
            return $e;
        }

        return null;
    }

    private function leakRow(string $key = self::KEY): void
    {
        TagCategory::query()->insert(['key' => $key, 'model_class' => self::class]);
    }

    /**
     * @param array<string, mixed>|null $config
     */
    private function leakRowOutsideLaravel(?array $config = null): void
    {
        new MySqlConnector()->connect($config ?? config('database.connections.phpunit'))->exec($this->insertStatement());
    }

    private function insertStatement(): string
    {
        return sprintf("insert into `tag_categories` (`key`, `model_class`) values ('%s', 'test')", self::KEY);
    }

    private function guardPdo(): PDO
    {
        return new ReflectionProperty(TestCase::class, 'leakGuardPdos')->getValue()['phpunit'];
    }
}
