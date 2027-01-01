<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesFavoritedRoutes;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The queries of a page with route cards must not grow with the number of cards.
 */
#[Group('Controller')]
#[Group('Discover')]
#[Group(Tier::FULL)]
final class DungeonRouteDiscoverQueryCountTest extends PublicTestCase
{
    use CreatesFavoritedRoutes;

    /** @var array<int, string> */
    private array $queries = [];

    /** @var array<int, int> The routes that the lists are limited to. */
    private array $routeIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // A list with a builder of its own is never cached, and leaves the card cache on, which withCache(false) does not
        app()->instance(DiscoverServiceInterface::class, app(DiscoverServiceInterface::class)
            ->withBuilder(fn(Builder $builder) => $builder->whereIn('dungeon_routes.id', $this->routeIds)));
        $this->mock(ThumbnailServiceInterface::class, static function (MockInterface $mock) {
            $mock->shouldReceive('dungeonRoutesDisplayed')->andReturn(false);
        });
        DB::listen(function (QueryExecuted $query): void {
            // How many ids a query is given depends on the number of routes, whether they are bound or not
            $this->queries[] = (string)preg_replace('/ in \([\d?, ]+\)/', ' in (..)', $query->sql);
        });
    }

    #[Test]
    #[DataProvider('pageProvider')]
    public function page_givenMoreCardsToRender_runsNoMoreQueries(string $routeName, bool $season): void
    {
        // Arrange - the first page view fills the caches that hold no card
        $url = $this->getUrl($routeName, $season);
        $this->getPageQueries($url, $this->createRoutes(1));
        $queriesOfTwoCards = $this->getPageQueries($url, $this->createRoutes(2));

        // Act
        $queriesOfFiveCards = $this->getPageQueries($url, $this->createRoutes(5));

        // Assert
        $this->assertNotSame([], $this->getCardQueries($queriesOfTwoCards), 'The cards read nothing of their routes');
        $this->assertSame($queriesOfTwoCards, $queriesOfFiveCards);
    }

    #[Test]
    #[DataProvider('pageProvider')]
    public function page_givenCardsInTheCardCache_readsNoRelationOfTheirRoutes(string $routeName, bool $season): void
    {
        // Arrange - the cache service of the local and testing environments never writes
        $this->app->bind(CacheServiceInterface::class, CacheService::class);
        $url                  = $this->getUrl($routeName, $season);
        $routes               = $this->createRoutes(3);
        $queriesOfFirstRender = $this->getPageQueries($url, $routes);

        // Act
        $queriesOfCachedCards = $this->getPageQueries($url, $routes);

        // Assert
        $this->assertNotSame([], $this->getCardQueries($queriesOfFirstRender), 'The cards read nothing of their routes');
        $this->assertSame([], $this->getCardQueries($queriesOfCachedCards));
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function pageProvider(): array
    {
        return [
            'dungeon'         => ['dungeonroutes.discoverdungeon', false],
            'season overview' => ['dungeonroutes.season', true],
            'new of season'   => ['dungeonroutes.season.new', true],
        ];
    }

    #[Test]
    public function home_givenCardsInTheCardCache_doesNotReadTheDungeonsOfTheirRoutes(): void
    {
        // Arrange - the cache service of the local and testing environments never writes
        $this->app->bind(CacheServiceInterface::class, CacheService::class);
        $routes               = $this->createRoutes(1);
        $isDungeonQuery       = static fn(string $sql): bool => str_contains($sql, 'from `dungeons` where `dungeons`.`id` in');
        $queriesOfFirstRender = $this->getPageQueries(route('home'), $routes);

        // Act
        $queriesOfCachedCards = $this->getPageQueries(route('home'), $routes);

        // Assert
        $this->assertNotSame([], array_filter($queriesOfFirstRender, $isDungeonQuery), 'The card did not read its dungeon');
        $this->assertSame([], array_filter($queriesOfCachedCards, $isDungeonQuery));
    }

    private function getUrl(string $routeName, bool $season): string
    {
        $parameters = ['gameVersion' => GameVersion::getDefaultGameVersion()];

        return route($routeName, $season
            ? [...$parameters, 'season' => $this->getSeason()->index]
            : [...$parameters, 'dungeon' => $this->getDungeon()]);
    }

    /**
     * @param  array<int, DungeonRoute> $routes That must be on the page.
     * @return array<int, string>
     */
    private function getPageQueries(string $url, array $routes): array
    {
        $this->routeIds = array_map(static fn(DungeonRoute $route): int => $route->id, $routes);
        $this->queries  = [];
        $response       = $this->get($url);
        $response->assertOk();
        foreach ($routes as $route) {
            $response->assertSee($route->title);
        }

        return $this->queries;
    }

    /**
     * @param  array<int, string> $queries
     * @return array<int, string> Those that load the authors and the thumbnails of the routes.
     */
    private function getCardQueries(array $queries): array
    {
        return array_values(array_filter(
            $queries,
            static fn(string $sql): bool => str_contains($sql, 'from `users`') || str_contains($sql, '`dungeon_route_thumbnails` on '),
        ));
    }

    /**
     * @return array<int, DungeonRoute> By different authors.
     */
    private function createRoutes(int $count): array
    {
        $dungeon        = $this->getDungeon();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);

        $routes = [];
        for ($i = 0; $i < $count; $i++) {
            $routes[] = $this->createFavoritedRoute($this->createFavoritedRouteUser(), [], [
                'title'              => sprintf('Query count %s', uniqid()),
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
                'season_id'          => $this->getSeason()->id,
                'teeming'            => false,
                'enemy_forces'       => $mappingVersion->enemy_forces_required,
                'popularity'         => 1_500_000_000,
                'published_at'       => Carbon::now()->addYears(5),
            ]);
        }

        return $routes;
    }

    private function getSeason(): Season
    {
        return Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
    }

    private function getDungeon(): Dungeon
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = $this->getSeason()->dungeons()->active()->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null);
        $this->assertNotNull($dungeon, 'Expected an active, mapped dungeon in the seeded season');

        return $dungeon;
    }
}
