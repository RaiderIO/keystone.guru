<?php

namespace Tests\Feature\App\Service\Controller\Api\V1;

use App\Jobs\ProcessRouteFloorThumbnailCustom;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Service\Controller\Api\V1\APIDungeonRouteControllerServiceInterface;
use Illuminate\Support\Facades\Bus;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('APIDungeonRouteControllerService')]
final class APIDungeonRouteControllerServiceTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function createThumbnails_givenCustomDimensions_returnsQueuedJobsCarryingThem(): void
    {
        // Arrange
        Bus::fake();
        $dungeon      = $this->getDungeonWithNonFacadeFloor();
        $dungeonRoute = $this->createDungeonRoute($dungeon);
        $otherRoute   = $this->createDungeonRoute($dungeon);

        try {
            // Act
            $result = app(APIDungeonRouteControllerServiceInterface::class)->createThumbnails(
                $dungeonRoute,
                1200,
                800,
                600,
                400,
                2.5,
                70,
            );

            // Assert
            $activeFloorCount = $dungeon->floors()->active()->count();
            $this->assertCount($activeFloorCount, $result);
            $this->assertSame(
                $activeFloorCount,
                DungeonRouteThumbnailJob::query()
                    ->where('dungeon_route_id', $dungeonRoute->id)
                    ->where('status', DungeonRouteThumbnailJobStatus::Queued)
                    ->where('viewport_width', 1200)
                    ->where('viewport_height', 800)
                    ->where('image_width', 600)
                    ->where('image_height', 400)
                    ->where('zoom_level', 2.5)
                    ->where('quality', 70)
                    ->count(),
            );
            $this->assertSame(0, DungeonRouteThumbnailJob::query()->where('dungeon_route_id', $otherRoute->id)->count());
            Bus::assertDispatchedTimes(ProcessRouteFloorThumbnailCustom::class, $activeFloorCount);
        } finally {
            DungeonRouteThumbnailJob::query()->whereIn('dungeon_route_id', [$dungeonRoute->id, $otherRoute->id])->delete();
            $dungeonRoute->delete();
            $otherRoute->delete();
        }
    }

    private function createDungeonRoute(Dungeon $dungeon): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
        ]);
    }
}
