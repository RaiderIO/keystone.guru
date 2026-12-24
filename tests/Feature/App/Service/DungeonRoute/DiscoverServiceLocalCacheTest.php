<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PublishedState;
use App\Models\Season;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DiscoverService')]
#[Group(Tier::FULL)]
final class DiscoverServiceLocalCacheTest extends PublicTestCase
{
    #[Test]
    public function new_givenCacheEnabledAndTwoDifferentBuilders_returnsEachBuildersOwnRoutes(): void
    {
        // Arrange
        $firstRoute  = null;
        $secondRoute = null;

        try {
            $firstRoute  = $this->createDiscoverableRoute();
            $secondRoute = $this->createDiscoverableRoute();

            $firstResult = app(DiscoverServiceInterface::class)
                ->withBuilder(static fn(Builder $builder) => $builder->where('dungeon_routes.id', $firstRoute->id))
                ->new();

            // Act
            $secondResult = app(DiscoverServiceInterface::class)
                ->withBuilder(static fn(Builder $builder) => $builder->where('dungeon_routes.id', $secondRoute->id))
                ->new();

            // Assert
            $this->assertSame([$firstRoute->id], $firstResult->pluck('id')->all());
            $this->assertSame([$secondRoute->id], $secondResult->pluck('id')->all());
        } finally {
            $secondRoute?->delete();
            $firstRoute?->delete();
        }
    }

    private function createDiscoverableRoute(): DungeonRoute
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = Season::findOrFail(Season::SEASON_MIDNIGHT_S2)->dungeons()->active()->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null);
        $this->assertNotNull($dungeon, 'Expected an active, mapped dungeon in the seeded season');
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);

        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => Season::SEASON_MIDNIGHT_S2,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'teeming'            => false,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'expires_at'         => null,
            'published_at'       => Carbon::now(),
        ]);
    }
}
