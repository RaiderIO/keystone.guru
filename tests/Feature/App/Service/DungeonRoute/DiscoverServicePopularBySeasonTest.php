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
final class DiscoverServicePopularBySeasonTest extends PublicTestCase
{
    #[Test]
    public function popularBySeason_givenRouteOfAnotherSeason_returnsItRankedByAQuarterOfItsPopularity(): void
    {
        // Arrange
        config(['keystoneguru.discover.service.popular_wrong_season_penalty' => 0.25]);
        $routes = [];

        try {
            // 2000 * 0.25 = 500 sits between the season's own 1000 and 100
            $routes[] = $wrongSeason = $this->createRoute(2000, Season::SEASON_MIDNIGHT_S1);
            $routes[] = $low = $this->createRoute(100, Season::SEASON_MIDNIGHT_S2);
            $routes[] = $high = $this->createRoute(1000, Season::SEASON_MIDNIGHT_S2);
            $routeIds = collect($routes)->pluck('id')->all();

            // Act
            $result = app(DiscoverServiceInterface::class)
                ->withCache(false)
                ->withBuilder(static fn(Builder $builder) => $builder->whereIn('dungeon_routes.id', $routeIds))
                ->popularBySeason(Season::findOrFail(Season::SEASON_MIDNIGHT_S2));

            // Assert
            $this->assertSame([$high->id, $wrongSeason->id, $low->id], $result->pluck('id')->all());
        } finally {
            foreach ($routes as $route) {
                $route->delete();
            }
        }
    }

    private function createRoute(int $popularity, int $seasonId): DungeonRoute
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
            'season_id'          => $seasonId,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'teeming'            => false,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'popularity'         => $popularity,
            'expires_at'         => null,
            'published_at'       => Carbon::now(),
        ]);
    }
}
