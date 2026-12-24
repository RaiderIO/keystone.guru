<?php

namespace Tests\Feature\Jobs;

use App\Jobs\Logging\ProcessRouteFloorThumbnailCustomLoggingInterface;
use App\Jobs\ProcessRouteFloorThumbnailCustom;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Jobs')]
#[Group('Thumbnail')]
#[Group(Tier::FULL)]
final class ProcessRouteFloorThumbnailCustomTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function handle_givenSuccessfulRender_returnsThumbnailJobCompletedWithItsFile(): void
    {
        // Arrange
        Queue::fake();
        [$dungeonRoute, $thumbnailJob, $floorIndex] = $this->createThumbnailJob();

        $thumbnail          = new DungeonRouteThumbnail();
        $thumbnail->file_id = 987654321;

        $thumbnailService = $this->createMockPublic(ThumbnailServiceInterface::class);
        $thumbnailService->expects($this->once())
            ->method('createThumbnailCustom')
            ->with($this->callback(static fn(DungeonRoute $route): bool => $route->id === $dungeonRoute->id), $floorIndex, 0, 1200, 900, 600, 450, 2.5, 80)
            ->willReturn($thumbnail);
        app()->instance(ThumbnailServiceInterface::class, $thumbnailService);

        try {
            // Act
            new ProcessRouteFloorThumbnailCustom($thumbnailJob, $dungeonRoute, $floorIndex)->handle();

            // Assert
            $fresh = DungeonRouteThumbnailJob::query()->findOrFail($thumbnailJob->id);
            $this->assertSame(DungeonRouteThumbnailJobStatus::Completed, $fresh->status);
            $this->assertSame(987654321, $fresh->file_id);
            Queue::assertNotPushed(ProcessRouteFloorThumbnailCustom::class);
        } finally {
            DungeonRouteThumbnailJob::query()->whereKey($thumbnailJob->id)->delete();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function handle_givenFailedRender_returnsRetryDispatchedWithNextAttempt(): void
    {
        // Arrange
        Queue::fake();
        [$dungeonRoute, $thumbnailJob, $floorIndex] = $this->createThumbnailJob();

        $thumbnailService = $this->createMockPublic(ThumbnailServiceInterface::class);
        $thumbnailService->expects($this->once())->method('createThumbnailCustom')->willReturn(null);
        app()->instance(ThumbnailServiceInterface::class, $thumbnailService);

        $attemptsProperty   = new ReflectionProperty(ProcessRouteFloorThumbnailCustom::class, 'attempts');
        $floorIndexProperty = new ReflectionProperty(ProcessRouteFloorThumbnailCustom::class, 'floorIndex');

        try {
            // Act
            new ProcessRouteFloorThumbnailCustom($thumbnailJob, $dungeonRoute, $floorIndex, 1)->handle();

            // Assert
            Queue::assertPushed(
                ProcessRouteFloorThumbnailCustom::class,
                static fn(ProcessRouteFloorThumbnailCustom $job): bool => $attemptsProperty->getValue($job) === 2
                    && $floorIndexProperty->getValue($job) === $floorIndex,
            );
            Queue::assertPushed(ProcessRouteFloorThumbnailCustom::class, 1);
            $this->assertSame(
                DungeonRouteThumbnailJobStatus::Queued,
                DungeonRouteThumbnailJob::query()->whereKey($thumbnailJob->id)->value('status'),
            );
        } finally {
            DungeonRouteThumbnailJob::query()->whereKey($thumbnailJob->id)->delete();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function handle_givenMaxAttemptsReached_marksThumbnailJobAsError(): void
    {
        // Arrange
        [$dungeon]    = $this->findDungeon();
        $floor        = $dungeon->floors()->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => self::currentMappingVersion($dungeon)->id,
        ]);
        $thumbnailJob = DungeonRouteThumbnailJob::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'status'           => DungeonRouteThumbnailJobStatus::Queued,
        ]);

        $thumbnailService = $this->createMockPublic(ThumbnailServiceInterface::class);
        $thumbnailService->expects($this->never())->method('createThumbnailCustom');
        app()->instance(ThumbnailServiceInterface::class, $thumbnailService);

        $log    = $this->createStubPublic(ProcessRouteFloorThumbnailCustomLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        app()->instance(ProcessRouteFloorThumbnailCustomLoggingInterface::class, $log);

        try {
            // Act
            new ProcessRouteFloorThumbnailCustom(
                $thumbnailJob,
                $dungeonRoute,
                $floor->index,
                (int)config('keystoneguru.thumbnail.max_attempts'),
            )->handle();

            // Assert
            $this->assertSame(
                DungeonRouteThumbnailJobStatus::Error,
                DungeonRouteThumbnailJob::query()->whereKey($thumbnailJob->id)->value('status'),
            );
            $this->assertSame(1, $events->count('handleMaxAttemptsReached'));
        } finally {
            DungeonRouteThumbnailJob::query()->whereKey($thumbnailJob->id)->delete();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->delete();
        }
    }

    /**
     * @return array{DungeonRoute, DungeonRouteThumbnailJob, int}
     */
    private function createThumbnailJob(): array
    {
        [$dungeon]    = $this->findDungeon();
        $floor        = $dungeon->floors()->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => self::currentMappingVersion($dungeon)->id,
        ]);
        $thumbnailJob = DungeonRouteThumbnailJob::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'status'           => DungeonRouteThumbnailJobStatus::Queued,
            'viewport_width'   => 1200,
            'viewport_height'  => 900,
            'image_width'      => 600,
            'image_height'     => 450,
            'zoom_level'       => 2.5,
            'quality'          => 80,
        ]);

        return [$dungeonRoute, $thumbnailJob, $floor->index];
    }
}
