<?php

namespace Tests\Feature\App\Jobs;

use App\Jobs\RefreshCharacterBestRuns;
use App\Service\BattleNet\BattleNetBestRunsServiceInterface;
use App\Service\BattleNet\Dtos\BestRunsContinuation;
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
        $service = $this->createMock(BattleNetBestRunsServiceInterface::class);
        $service->expects($this->once())->method('refreshBestRuns')->with(12, 34, 1)->willReturn(new BestRunsContinuation(56, 120, 2));

        // Act
        new RefreshCharacterBestRuns(12, 34, 1)->handle($service);

        // Assert
        Queue::assertPushed(RefreshCharacterBestRuns::class, 1);
        Queue::assertPushed(static fn(RefreshCharacterBestRuns $job): bool => [$job->userId, $job->afterCharacterId, $job->pauses, $job->delay] === [12, 56, 2, 120]);
    }

    #[Test]
    public function handle_givenNothingLeft_queuesNothing(): void
    {
        // Arrange
        Queue::fake();
        $service = $this->createMock(BattleNetBestRunsServiceInterface::class);
        $service->expects($this->once())->method('refreshBestRuns')->willReturn(null);

        // Act
        new RefreshCharacterBestRuns()->handle($service);

        // Assert
        Queue::assertNothingPushed();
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
        Queue::assertPushed(static fn(RefreshCharacterBestRuns $job): bool => $job->userId === null && $job->afterCharacterId === 0);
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
