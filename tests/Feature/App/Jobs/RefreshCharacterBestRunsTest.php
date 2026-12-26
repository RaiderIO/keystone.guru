<?php

namespace Tests\Feature\App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Jobs\RefreshCharacterBestRuns;
use App\Models\UserCharacter;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use App\Service\UserCharacter\UserCharacterBestRunsServiceInterface;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('BattleNet')]
final class RefreshCharacterBestRunsTest extends PublicTestCase
{
    #[Test]
    public function handle_givenMoreToRead_queuesTheNextBatch(): void
    {
        // Arrange
        Queue::fake();
        $pass     = new BestRunsPass(12);
        $nextPass = new BestRunsPass(12, lastCharacterId: 34);
        $service  = $this->createMock(UserCharacterBestRunsServiceInterface::class);
        $service->expects($this->once())->method('refreshBestRuns')->with($pass)->willReturn($nextPass);

        // Act
        new RefreshCharacterBestRuns($pass)->handle($service);

        // Assert
        Queue::assertPushed(RefreshCharacterBestRuns::class, 1);
        $job = Queue::pushed(RefreshCharacterBestRuns::class)->sole();
        $this->assertSame($nextPass, $job->pass);
        $this->assertNull($job->delay);
    }

    #[Test]
    public function handle_givenAPause_queuesTheNextBatchForLater(): void
    {
        // Arrange
        Queue::fake();
        $this->freezeSecond();
        $service = $this->createStub(UserCharacterBestRunsServiceInterface::class);
        $service->method('refreshBestRuns')->willReturn(new BestRunsPass(12, pauses: 2));

        // Act
        new RefreshCharacterBestRuns(new BestRunsPass(12, pauses: 1))->handle($service);

        // Assert
        $this->assertEquals(now()->addMinutes(15), Queue::pushed(RefreshCharacterBestRuns::class)->sole()->delay);
    }

    #[Test]
    public function dispatch_givenAPassThatWaitsAlready_queuesOnePerUserOneForEveryoneAndOneForPatrons(): void
    {
        // Arrange
        Queue::fake();

        // Act
        foreach ([12, 12, 13, null, null] as $userId) {
            RefreshCharacterBestRuns::dispatch(new BestRunsPass($userId));
        }
        RefreshCharacterBestRuns::dispatch(new BestRunsPass(onlyPatrons: true));
        RefreshCharacterBestRuns::dispatch(new BestRunsPass(onlyPatrons: true));

        // Assert
        $this->assertSame([[12, false], [13, false], [null, false], [null, true]], Queue::pushed(RefreshCharacterBestRuns::class)
            ->map(static fn(RefreshCharacterBestRuns $job): array => [$job->pass->userId, $job->pass->onlyPatrons])
            ->all());
    }

    /**
     * The sync queue takes the lock of a unique job, and gives it back, like a worker does.
     */
    #[Test]
    public function dispatch_givenMoreToRead_isNotHeldBackByTheBatchThatRuns(): void
    {
        // Arrange
        $lastCharacterIds = [];
        $service          = $this->createStub(UserCharacterBestRunsServiceInterface::class);
        $service->method('refreshBestRuns')->willReturnCallback(static function (BestRunsPass $pass) use (&$lastCharacterIds): ?BestRunsPass {
            $lastCharacterIds[] = $pass->lastCharacterId;

            return $pass->lastCharacterId === 0 ? new BestRunsPass(12, lastCharacterId: 34) : null;
        });
        app()->instance(UserCharacterBestRunsServiceInterface::class, $service);

        // Act
        RefreshCharacterBestRuns::dispatch(new BestRunsPass(12));

        // Assert
        $this->assertSame([0, 34], $lastCharacterIds);
    }

    #[Test]
    public function handle_givenNothingLeft_queuesNothing(): void
    {
        // Arrange
        Queue::fake();
        $service = $this->createMock(UserCharacterBestRunsServiceInterface::class);
        $service->expects($this->once())->method('refreshBestRuns')->willReturn(null);

        // Act
        new RefreshCharacterBestRuns(new BestRunsPass())->handle($service);

        // Assert
        Queue::assertNothingPushed();
    }

    #[Test]
    public function dispatch_givenAPass_staysOffTheQueueOfLiveMapEditsAndWaitsBetweenTries(): void
    {
        // Arrange
        Queue::fake();

        // Act
        RefreshCharacterBestRuns::dispatch(new BestRunsPass());

        // Assert
        Queue::assertPushedOn(QueueName::LongRunning->queueName(), RefreshCharacterBestRuns::class);
        $job = Queue::pushed(RefreshCharacterBestRuns::class)->sole();
        $this->assertSame([3, [60, 600]], [$job->tries, $job->backoff]);
        $this->assertLessThan(config('queue.connections.redis.retry_after'), $job->timeout);
    }

    #[Test]
    public function schedule_givenBothPasses_refreshesPatronsEveryFourHoursAndEveryoneDaily(): void
    {
        // Arrange
        $schedule = app(Schedule::class);

        // Act
        $expressions = collect($schedule->events())
            ->filter(static fn(Event $event): bool => str_contains((string)$event->command, 'raiderio:refreshbestruns'))
            ->mapWithKeys(static fn(Event $event): array => [str_contains((string)$event->command, '--patrons') ? 'patrons' : 'everyone' => $event->expression])
            ->all();

        // Assert
        // The daily pass is the sixth of the patrons' passes
        $this->assertSame(['everyone' => '15 6 * * *', 'patrons' => '15 2,10,14,18,22 * * *'], $expressions);
    }

    #[Test]
    #[DataProvider('command_givenTheDailyRun_dataProvider')]
    public function command_givenTheDailyRun_queuesOneJobIfThereAreCharacters(bool $hasCharacters, bool $onlyPatrons, int $expectedJobs): void
    {
        // Arrange
        Queue::fake();
        DB::beginTransaction();

        try {
            UserCharacter::query()->delete();
            if ($hasCharacters) {
                UserCharacter::factory()->create();
            }

            // Act
            $this->artisan('raiderio:refreshbestruns', ['--patrons' => $onlyPatrons])->assertSuccessful()->run();

            // Assert
            $jobs = Queue::pushed(RefreshCharacterBestRuns::class);
            $this->assertCount($expectedJobs, $jobs);
            $this->assertCount($expectedJobs, $jobs->filter(static fn(RefreshCharacterBestRuns $job): bool => $job->pass->userId === null && $job->pass->onlyPatrons === $onlyPatrons));
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @return array<string, array{bool, bool, int}>
     */
    public static function command_givenTheDailyRun_dataProvider(): array
    {
        return [
            'linked characters'                  => [true, false, 1],
            'no linked characters'               => [false, false, 0],
            'linked characters, only patrons'    => [true, true, 1],
            'no linked characters, only patrons' => [false, true, 0],
        ];
    }
}
