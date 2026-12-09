<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Jobs\ProcessRouteFloorThumbnailCustom;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('ThumbnailService')]
final class ThumbnailServiceQueueThumbnailRefreshForApiTest extends PublicTestCase
{
    #[Test]
    public function queueThumbnailRefreshForApi_givenDungeonWithInactiveFloor_returnsQueuedJobPerActiveFloorOnly(): void
    {
        // Arrange
        Bus::fake();
        $dungeon        = $this->getDungeonWithActiveAndInactiveFloors();
        $activeFloorIds = $dungeon->floors()->active()->pluck('id')->sort()->values()->all();
        $dungeonRoute   = $this->createDungeonRoute($dungeon);
        $otherRoute     = $this->createDungeonRoute($dungeon);

        try {
            // Act
            $result = app(ThumbnailServiceInterface::class)->queueThumbnailRefreshForApi($dungeonRoute);

            // Assert
            $this->assertSame($activeFloorIds, $result->pluck('floor_id')->sort()->values()->all());
            $this->assertSame(
                $activeFloorIds,
                DungeonRouteThumbnailJob::query()
                    ->where('dungeon_route_id', $dungeonRoute->id)
                    ->where('status', DungeonRouteThumbnailJobStatus::Queued)
                    ->orderBy('floor_id')
                    ->pluck('floor_id')
                    ->all(),
            );
            $this->assertSame(0, DungeonRouteThumbnailJob::query()->where('dungeon_route_id', $otherRoute->id)->count());
            Bus::assertDispatchedTimes(ProcessRouteFloorThumbnailCustom::class, count($activeFloorIds));
        } finally {
            DungeonRouteThumbnailJob::query()->whereIn('dungeon_route_id', [$dungeonRoute->id, $otherRoute->id])->delete();
            $dungeonRoute->delete();
            $otherRoute->delete();
        }
    }

    #[Test]
    public function queueThumbnailRefreshForApi_givenNoDimensions_returnsJobsWithoutDimensions(): void
    {
        // Arrange
        Bus::fake();
        $dungeon      = $this->getDungeonWithActiveAndInactiveFloors();
        $dungeonRoute = $this->createDungeonRoute($dungeon);

        try {
            // Act
            $result = app(ThumbnailServiceInterface::class)->queueThumbnailRefreshForApi($dungeonRoute);

            // Assert
            $this->assertNotEmpty($result);
            $this->assertSame(
                $result->count(),
                DungeonRouteThumbnailJob::query()
                    ->where('dungeon_route_id', $dungeonRoute->id)
                    ->whereNull('viewport_width')
                    ->whereNull('viewport_height')
                    ->whereNull('image_width')
                    ->whereNull('image_height')
                    ->whereNull('zoom_level')
                    ->whereNull('quality')
                    ->count(),
            );
            Bus::assertDispatchedTimes(ProcessRouteFloorThumbnailCustom::class, $result->count());
        } finally {
            DungeonRouteThumbnailJob::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            $dungeonRoute->delete();
        }
    }

    private function getDungeonWithActiveAndInactiveFloors(): Dungeon
    {
        return Dungeon::query()
            ->whereHas('floors', static fn(Builder $query) => $query->where('active', false))
            ->whereHas('floors', static fn(Builder $query) => $query->where('active', true)->where('facade', false))
            ->whereHas('mappingVersions')
            ->firstOrFail();
    }

    private function createDungeonRoute(Dungeon $dungeon): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
        ]);
    }
}
