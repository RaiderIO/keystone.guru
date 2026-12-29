<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\DataProvider;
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
        $newService   = static fn(): DiscoverServiceInterface => app(DiscoverServiceInterface::class)->withSeason($season)->withGameVersion(GameVersion::getDefaultGameVersion());

        // Act
        $onePerDungeon = $newService()->popularGroupedByDungeon(1);
        $default       = $newService()->popularGroupedByDungeon();

        // Assert
        $this->assertSame([$first->id, $other->id], $onePerDungeon->flatten(1)->pluck('id')->all());
        $this->assertSame([$first->id, $second->id, $other->id], $default->flatten(1)->pluck('id')->all());
    }

    #[Test]
    public function overview_givenRoutesEditedAfterTheListsWereCached_returnsThemAsTheyAreNow(): void
    {
        // Arrange
        $dungeon      = $this->createDungeon(['active' => true, 'name' => 'Route list test']);
        $otherDungeon = $this->createDungeon(['active' => true, 'name' => 'Route list test, other']);
        $season       = $this->createSeason([], [$dungeon->id, $otherDungeon->id]);
        $route        = $this->createRoute($season, $dungeon);
        $otherRoute   = $this->createRoute($season, $otherDungeon);
        $this->cachingDiscoverService($season)->overview();
        $route->update(['title' => 'Edited', 'enemy_forces' => 1]);
        $otherRoute->update(['title' => 'Edited too']);

        // Act
        $overview = $this->cachingDiscoverService($season)->overview();

        // Assert
        $expected = [$route->id => 'Edited', $otherRoute->id => 'Edited too'];
        $this->assertEqualsCanonicalizing($expected, $overview['new']->pluck('title', 'id')->all());
        $this->assertSame($expected, $overview['popular']->flatten(1)->pluck('title', 'id')->all());
        $this->assertSame(1, $overview['popular']->flatten(1)->first()->enemy_forces);
    }

    #[Test]
    public function overview_givenCachedLists_readsTheRoutesOfBothListsInOneQuery(): void
    {
        // Arrange
        $dungeon = $this->createDungeon(['active' => true]);
        $season  = $this->createSeason([], [$dungeon->id]);
        $this->createRoute($season, $dungeon);
        $this->createRoute($season, $dungeon);
        $this->cachingDiscoverService($season)->overview();
        $service = $this->cachingDiscoverService($season);
        $queries = [];
        DB::listen(static function (QueryExecuted $query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        // Act
        $overview = $service->overview();

        // Assert
        $this->assertCount(2, $overview['new']);
        $this->assertCount(2, $overview['popular']->flatten(1));
        $this->assertCount(1, $queries, implode(PHP_EOL, $queries));
    }

    /**
     * @param array<string, mixed>|null $attributes What the route is updated with, or null when it is deleted.
     */
    #[Test]
    #[DataProvider('noLongerListedProvider')]
    public function popularByDungeon_givenCachedRouteThatMayNoLongerBeListed_returnsAFullListWithoutIt(?array $attributes): void
    {
        // Arrange - the order of the popularity is not that of the ids
        $dungeon = $this->createDungeon(['active' => true]);
        $season  = $this->createSeason([], [$dungeon->id]);
        $third   = $this->createRoute($season, $dungeon, popularity: 10);
        $first   = $this->createRoute($season, $dungeon, popularity: 30);
        $second  = $this->createRoute($season, $dungeon, popularity: 20);
        $cached  = $this->cachingDiscoverService($season)->withLimit(2)->popularByDungeon($dungeon);
        $attributes === null ? $first->delete() : $first->update($attributes);

        // Act
        $routes = $this->cachingDiscoverService($season)->withLimit(2)->popularByDungeon($dungeon);

        // Assert
        $this->assertSame([$first->id, $second->id], $cached->pluck('id')->all());
        $this->assertSame([$second->id, $third->id], $routes->pluck('id')->all());
    }

    /**
     * @return array<string, array{array<string, mixed>|null}>
     */
    public static function noLongerListedProvider(): array
    {
        return [
            'deleted'     => [null],
            'unpublished' => [['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]],
            'expiring'    => [['expires_at' => '2020-01-01 00:00:00']],
        ];
    }

    #[Test]
    public function popularGroupedByDungeon_givenListCachedInAnotherLocale_returnsTheDungeonNamesInTheCurrentOne(): void
    {
        // Arrange
        $dungeon = $this->createDungeon(['active' => true, 'name' => 'route_list_test.name']);
        $season  = $this->createSeason([], [$dungeon->id]);
        $route   = $this->createRoute($season, $dungeon);
        Lang::addLines(['route_list_test.name' => 'English name'], 'en_US');
        Lang::addLines(['route_list_test.name' => 'German name'], 'de_DE');
        App::setLocale('en_US');
        $english = $this->cachingDiscoverService($season)->popularGroupedByDungeon();
        App::setLocale('de_DE');

        // Act
        $german = $this->cachingDiscoverService($season)->popularGroupedByDungeon();

        // Assert
        $this->assertSame(['English name'], $english->keys()->all());
        $this->assertSame(['German name'], $german->keys()->all());
        $this->assertSame([$route->id], $german->flatten(1)->pluck('id')->all());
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
     * A new one per page view. The cache service of the local and testing environments never writes.
     */
    private function cachingDiscoverService(Season $season): DiscoverServiceInterface
    {
        $this->app->bind(CacheServiceInterface::class, CacheService::class);

        return app(DiscoverServiceInterface::class)
            ->withSeason($season)
            ->withGameVersion(GameVersion::getDefaultGameVersion());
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
