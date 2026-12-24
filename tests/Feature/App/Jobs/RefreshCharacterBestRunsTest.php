<?php

namespace Tests\Feature\App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Jobs\RefreshCharacterBestRuns;
use App\Models\UserCharacter;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use App\Service\UserCharacter\UserCharacterBestRunsServiceInterface;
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
    public function dispatch_givenAPassThatWaitsAlready_queuesOnePerUserAndOneForEveryone(): void
    {
        // Arrange
        Queue::fake();

        // Act
        foreach ([12, 12, 13, null, null] as $userId) {
            RefreshCharacterBestRuns::dispatch(new BestRunsPass($userId));
        }

        // Assert
        $this->assertSame([12, 13, null], Queue::pushed(RefreshCharacterBestRuns::class)
            ->map(static fn(RefreshCharacterBestRuns $job): ?int => $job->pass->userId)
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
    #[DataProvider('command_givenTheDailyRun_dataProvider')]
    public function command_givenTheDailyRun_queuesOneJobForEveryoneIfThereAreCharacters(bool $hasCharacters, int $expectedJobs): void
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
            $this->artisan('raiderio:refreshbestruns')->assertSuccessful()->run();

            // Assert
            $jobs = Queue::pushed(RefreshCharacterBestRuns::class);
            $this->assertCount($expectedJobs, $jobs);
            $this->assertCount($expectedJobs, $jobs->filter(static fn(RefreshCharacterBestRuns $job): bool => $job->pass->userId === null));
        } finally {
            DB::rollBack();
        }
    }

    /**
     * @return array<string, array{bool, int}>
     */
    public static function command_givenTheDailyRun_dataProvider(): array
    {
        return [
            'linked characters'    => [true, 1],
            'no linked characters' => [false, 0],
        ];
    }
}
