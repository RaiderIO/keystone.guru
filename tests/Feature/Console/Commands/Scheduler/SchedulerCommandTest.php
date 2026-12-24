<?php

namespace Tests\Feature\Console\Commands\Scheduler;

use App\Models\Telemetry\TelemetryMetric;
use App\Repositories\Interfaces\Telemetry\TelemetryMetricRepositoryInterface;
use App\Service\Telemetry\Logging\TelemetryServiceLoggingInterface;
use Illuminate\Console\Command;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Context;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Feature\Console\Commands\Scheduler\Fixtures\SchedulerCommandStub;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use TypeError;

#[Group('Console')]
#[Group('Scheduler')]
#[Group(Tier::FULL)]
final class SchedulerCommandTest extends PublicTestCase
{
    private const int CALLABLE_DURATION_MS = 20;

    protected function tearDown(): void
    {
        // Every trackTime() call - including the failing ones above - records a telemetry row for the stub
        TelemetryMetric::query()
            ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
            ->where('name', 'test:schedulercommandstub')
            ->delete();

        parent::tearDown();
    }

    #[Test]
    public function trackTime_givenSuccessfulCallable_recordsSuccessfulCommandRun(): void
    {
        // Arrange
        SchedulerCommandStub::$callable = static function (): int {
            usleep(self::CALLABLE_DURATION_MS * 1000);

            return Command::SUCCESS;
        };
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::SUCCESS);

        // Assert
        /** @var TelemetryMetric|null $telemetryMetric */
        $telemetryMetric = TelemetryMetric::query()
            ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
            ->where('name', 'test:schedulercommandstub')
            ->first();

        $this->assertNotNull($telemetryMetric);
        $this->assertTrue($telemetryMetric->success);
        $this->assertGreaterThanOrEqual(self::CALLABLE_DURATION_MS, $telemetryMetric->value);
        $this->assertLessThan(self::CALLABLE_DURATION_MS * 100, $telemetryMetric->value, 'The run time is recorded in milliseconds');
    }

    #[Test]
    public function trackTime_givenCallableThrows_recordsFailedCommandRun(): void
    {
        // Arrange
        SchedulerCommandStub::$callable = static function (): int {
            throw new RuntimeException('Something went wrong');
        };
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::FAILURE);

        // Assert
        /** @var TelemetryMetric|null $telemetryMetric */
        $telemetryMetric = TelemetryMetric::query()
            ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
            ->where('name', 'test:schedulercommandstub')
            ->first();

        $this->assertNotNull($telemetryMetric);
        $this->assertFalse($telemetryMetric->success);
    }

    #[Test]
    public function trackTime_givenCallableReturnsFailure_recordsFailedCommandRun(): void
    {
        // Arrange
        SchedulerCommandStub::$callable = static fn(): int => Command::FAILURE;
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::FAILURE);

        // Assert - a non-zero exit code without a throw must still count as a failed run
        /** @var TelemetryMetric|null $telemetryMetric */
        $telemetryMetric = TelemetryMetric::query()
            ->where('measurement', TelemetryMetric::MEASUREMENT_SCHEDULER)
            ->where('name', 'test:schedulercommandstub')
            ->first();

        $this->assertNotNull($telemetryMetric);
        $this->assertFalse($telemetryMetric->success);
    }

    #[Test]
    public function trackTime_givenCallableThrows_reportsThrowableAndReturnsFailure(): void
    {
        // Arrange
        $exception = new RuntimeException('Something went wrong');

        $exceptionHandler = $this->createMockPublic(ExceptionHandler::class);
        $exceptionHandler->expects($this->once())
            ->method('report')
            ->with($exception);
        $this->app->instance(ExceptionHandler::class, $exceptionHandler);

        SchedulerCommandStub::$callable = static function () use ($exception): int {
            throw $exception;
        };
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act & Assert
        $this->artisan('test:schedulercommandstub')
            ->expectsOutputToContain('Something went wrong')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function trackTime_givenCallableThrowsError_reportsThrowableAndReturnsFailure(): void
    {
        // Arrange
        $error = new TypeError('Not an Exception');

        $exceptionHandler = $this->createMockPublic(ExceptionHandler::class);
        $exceptionHandler->expects($this->once())
            ->method('report')
            ->with($error);
        $this->app->instance(ExceptionHandler::class, $exceptionHandler);

        // An Error is not an Exception - it used to escape trackTime() entirely and must now be reported like one
        SchedulerCommandStub::$callable = static function () use ($error): int {
            throw $error;
        };
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act & Assert
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function trackTime_givenCallableThrows_reportsWithTheCommandNameInContextAndForgetsItAfterwards(): void
    {
        // Arrange
        $commandInContext = null;

        $exceptionHandler = $this->createMockPublic(ExceptionHandler::class);
        $exceptionHandler->expects($this->once())
            ->method('report')
            ->willReturnCallback(static function () use (&$commandInContext): void {
                $commandInContext = Context::get('command');
            });
        $this->app->instance(ExceptionHandler::class, $exceptionHandler);

        SchedulerCommandStub::$callable = static function (): int {
            throw new RuntimeException('Something went wrong');
        };
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::FAILURE);

        // Assert
        $this->assertSame('test:schedulercommandstub', $commandInContext);
        $this->assertFalse(Context::has('command'));
    }

    #[Test]
    public function trackTime_givenCallableReturnsFailure_returnsFailure(): void
    {
        // Arrange
        SchedulerCommandStub::$callable = static fn(): int => Command::FAILURE;
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act & Assert
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::FAILURE);
    }

    #[Test]
    public function trackTime_givenCallableReturnsNothing_returnsSuccess(): void
    {
        // Arrange
        SchedulerCommandStub::$callable = static function (): void {
        };
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act & Assert
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::SUCCESS);
    }

    #[Test]
    public function trackTime_givenSlowRunCheckThrows_returnsSuccess(): void
    {
        // Arrange
        config()->set('keystoneguru.telemetry.slow_run_alert.min_duration_ms', 0);

        $telemetryMetricRepository = $this->createMockPublic(TelemetryMetricRepositoryInterface::class);
        $telemetryMetricRepository->method('insertBatch')->willReturn(true);
        $telemetryMetricRepository->expects($this->once())
            ->method('getSchedulerCommandRunMedian')
            ->willThrowException(new RuntimeException('Database is down'));
        $this->app->instance(TelemetryMetricRepositoryInterface::class, $telemetryMetricRepository);

        $log    = $this->createStubPublic(TelemetryServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        $this->app->instance(TelemetryServiceLoggingInterface::class, $log);

        SchedulerCommandStub::$callable = static fn(): int => Command::SUCCESS;
        Artisan::registerCommand(new SchedulerCommandStub());

        // Act & Assert
        $this->artisan('test:schedulercommandstub')
            ->assertExitCode(Command::SUCCESS)
            ->run();

        $this->assertSame(1, $events->count('checkCommandRunDurationFailed'));
        $this->assertSame(['commandName' => 'test:schedulercommandstub', 'exception' => 'Database is down'], $events->context('checkCommandRunDurationFailed'));
    }
}
