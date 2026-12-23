<?php

namespace Tests\Feature\App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Jobs\RefreshCharacterBestRuns;
use App\Service\BattleNet\BattleNetBestRunsServiceInterface;
use App\Service\BattleNet\Dtos\BestRunsContinuation;
use App\Service\BattleNet\Dtos\BestRunsPass;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('BattleNet')]
final class RefreshCharacterBestRunsTest extends PublicTestCase
{
    #[Test]
    public function handle_givenMoreToRead_queuesTheNextBatchWithTheDelay(): void
    {
        // Arrange
        Queue::fake();
        $pass    = BestRunsPass::forUser(12);
        $next    = new BestRunsPass(12, $pass->startedAt, pauses: 2, answered: 34);
        $service = $this->createMock(BattleNetBestRunsServiceInterface::class);
        $service->expects($this->once())->method('refreshBestRuns')->with($pass)->willReturn(new BestRunsContinuation($next, 120));

        // Act
        new RefreshCharacterBestRuns($pass)->handle($service);

        // Assert
        Queue::assertPushed(RefreshCharacterBestRuns::class, 1);
        Queue::assertPushed(static fn(RefreshCharacterBestRuns $job): bool => $job->pass === $next && $job->delay === 120);
    }

    #[Test]
    public function handle_givenNothingLeft_queuesNothing(): void
    {
        // Arrange
        Queue::fake();
        $service = $this->createMock(BattleNetBestRunsServiceInterface::class);
        $service->expects($this->once())->method('refreshBestRuns')->willReturn(null);

        // Act
        new RefreshCharacterBestRuns(BestRunsPass::forEveryone())->handle($service);

        // Assert
        Queue::assertNothingPushed();
    }

    #[Test]
    public function dispatch_givenAPass_staysOffTheQueueOfLiveMapEditsAndWaitsBetweenTries(): void
    {
        // Arrange
        Queue::fake();

        // Act
        RefreshCharacterBestRuns::dispatch(BestRunsPass::forEveryone());

        // Assert
        Queue::assertPushedOn(QueueName::LongRunning->queueName(), RefreshCharacterBestRuns::class);
        $job = Queue::pushed(RefreshCharacterBestRuns::class)->sole();
        $this->assertSame([3, [60, 600]], [$job->tries, $job->backoff]);
        $this->assertLessThan(config('queue.connections.redis.retry_after'), $job->timeout);
    }

    #[Test]
    public function command_givenCharactersToRefresh_queuesOneJobForEveryone(): void
    {
        // Arrange
        Queue::fake();
        $this->fakeHasCharactersToRefresh(true);

        // Act
        $this->artisan('battlenet:refreshbestruns')->assertSuccessful()->run();

        // Assert
        Queue::assertPushed(RefreshCharacterBestRuns::class, 1);
        Queue::assertPushed(static fn(RefreshCharacterBestRuns $job): bool => $job->pass->userId === null);
    }

    #[Test]
    public function command_givenNoCharactersToRefresh_queuesNothing(): void
    {
        // Arrange
        Queue::fake();
        $this->fakeHasCharactersToRefresh(false);

        // Act
        $this->artisan('battlenet:refreshbestruns')->assertSuccessful()->run();

        // Assert
        Queue::assertNothingPushed();
    }

    private function fakeHasCharactersToRefresh(bool $hasCharactersToRefresh): void
    {
        $service = $this->createStub(BattleNetBestRunsServiceInterface::class);
        $service->method('hasCharactersToRefresh')->willReturn($hasCharactersToRefresh);
        app()->instance(BattleNetBestRunsServiceInterface::class, $service);
    }
}
