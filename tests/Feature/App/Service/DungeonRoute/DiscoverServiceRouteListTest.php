<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesFavoritedRoutes;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * What the lists hold: every column of a route, its favorites and its place in the list.
 */
#[Group('DiscoverService')]
#[Group(Tier::FULL)]
final class DiscoverServiceRouteListTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesFavoritedRoutes;
    use CreatesSeason;

    #[Test]
    public function new_givenFavoritedRoute_returnsTheWholeRouteWithItsFavoritesCount(): void
    {
        // Arrange
        $dungeon = $this->createDungeon(['active' => true]);
        $season  = $this->createSeason([], [$dungeon->id]);
        $route   = $this->createRoute($season, $dungeon, favorites: 2);

        // Act
        $routes = $this->discoverService($season, [$route])->new();

        // Assert
        $this->assertSame([$route->id], $routes->pluck('id')->all());
        $this->assertSame($route->title, $routes->first()?->title);
        $this->assertSame(2, $routes->first()->favorites_count);
    }

    #[Test]
    public function popularByDungeonPaginated_givenMoreRoutesThanOnePage_returnsEachPageByPopularityWithTheTotal(): void
    {
        // Arrange - the order of the popularity is not that of the ids, in either direction
        $dungeon = $this->createDungeon(['active' => true]);
        $season  = $this->createSeason([], [$dungeon->id]);
        $fourth  = $this->createRoute($season, $dungeon, popularity: 10);
        $first   = $this->createRoute($season, $dungeon, popularity: 40);
        $third   = $this->createRoute($season, $dungeon, popularity: 20);
        $second  = $this->createRoute($season, $dungeon, popularity: 30);
        $service = $this->discoverService($season, [$first, $second, $third, $fourth]);

        // Act
        $firstPage = $service->popularByDungeonPaginated($dungeon, 3);
        Paginator::currentPageResolver(static fn(): int => 2);
        $secondPage = $service->popularByDungeonPaginated($dungeon, 3);

        // Assert
        $this->assertSame([$first->id, $second->id, $third->id], $firstPage->pluck('id')->all());
        $this->assertSame([$fourth->id], $secondPage->pluck('id')->all());
        $this->assertSame(4, $firstPage->total());
    }

    #[Test]
    public function popularByDungeonPaginated_givenSeasonThatListsTheDungeonTwice_returnsAndCountsItsRouteOnce(): void
    {
        // Arrange
        $dungeon                = $this->createDungeon(['active' => true]);
        $season                 = $this->createSeason([], [$dungeon->id]);
        $duplicateSeasonDungeon = null;

        try {
            $duplicateSeasonDungeon = SeasonDungeon::create(['season_id' => $season->id, 'dungeon_id' => $dungeon->id]);
            $route                  = $this->createRoute($season, $dungeon);

            // Act
            $page = $this->discoverService($season, [$route])->popularByDungeonPaginated($dungeon, 3);

            // Assert
            $this->assertSame([$route->id], $page->pluck('id')->all());
            $this->assertSame(1, $page->total());
        } finally {
            $duplicateSeasonDungeon?->delete();
        }
    }

    #[Test]
    public function popularGroupedByDungeon_givenANumberOfRoutesPerDungeon_cachesThatListApartFromTheDefaultOne(): void
    {
        // Arrange - the cache service of the local and testing environments never writes
        $this->app->bind(CacheServiceInterface::class, CacheService::class);
        $dungeon      = $this->createDungeon(['active' => true, 'name' => 'Route list test']);
        $otherDungeon = $this->createDungeon(['active' => true, 'name' => 'Route list test, other']);
        $season       = $this->createSeason([], [$dungeon->id, $otherDungeon->id]);
        $second       = $this->createRoute($season, $dungeon, popularity: 10);
        $first        = $this->createRoute($season, $dungeon, popularity: 20);
        $other        = $this->createRoute($season, $otherDungeon);
        $newService    = static fn(): DiscoverServiceInterface => app(DiscoverServiceInterface::class)->withSeason($season)->withGameVersion(GameVersion::getDefaultGameVersion());

        // Act
        $onePerDungeon = $newService()->popularGroupedByDungeon(1);
        $default       = $newService()->popularGroupedByDungeon();

        // Assert
        $this->assertSame([$first->id, $other->id], $onePerDungeon->flatten(1)->pluck('id')->all());
        $this->assertSame([$first->id, $second->id, $other->id], $default->flatten(1)->pluck('id')->all());
    }

    private function createRoute(Season $season, Dungeon $dungeon, int $popularity = 1, int $favorites = 0): DungeonRoute
    {
        $mappingVersion = $dungeon->mappingVersions()->sole();
        $favoriters     = [];
        for ($i = 0; $i < $favorites; $i++) {
            $favoriters[] = $this->createFavoritedRouteUser();
        }

        return $this->createFavoritedRoute($this->createFavoritedRouteUser(), $favoriters, [
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => $season->id,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'teeming'            => false,
            'popularity'         => $popularity,
        ]);
    }

    /**
     * @param array<int, DungeonRoute> $routes
     */
    private function discoverService(Season $season, array $routes): DiscoverServiceInterface
    {
        $routeIds = array_map(static fn(DungeonRoute $route): int => $route->id, $routes);

        return app(DiscoverServiceInterface::class)
            ->withCache(false)
            ->withSeason($season)
            ->withGameVersion(GameVersion::getDefaultGameVersion())
            ->withBuilder(static fn(Builder $builder) => $builder->whereIn('dungeon_routes.id', $routeIds));
    }
}
