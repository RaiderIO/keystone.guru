<?php

namespace Tests\Feature\App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Jobs\RefreshCharacterBestRuns;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use App\Service\UserCharacter\UserCharacterBestRunsServiceInterface;
use Illuminate\Support\Facades\Queue;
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
        Queue::assertPushed(static fn(RefreshCharacterBestRuns $job): bool => $job->pass === $nextPass);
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
    public function command_givenTheDailyRun_queuesOneJobForEveryone(): void
    {
        // Arrange
        Queue::fake();

        // Act
        $this->artisan('raiderio:refreshbestruns')->assertSuccessful()->run();

        // Assert
        Queue::assertPushed(RefreshCharacterBestRuns::class, 1);
        Queue::assertPushed(static fn(RefreshCharacterBestRuns $job): bool => $job->pass->userId === null);
    }
}
