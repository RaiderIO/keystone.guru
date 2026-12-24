<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Discover')]
#[Group(Tier::FULL)]
final class DungeonRouteDiscoverSeasonCategoryTest extends PublicTestCase
{
    #[Test]
    public function discoverSeasonPopular_givenSeasonRoutes_returnsTheSeasonsPublishedRoutesByWeightedPopularity(): void
    {
        // Arrange
        $season = $this->getSeason();
        $routes = [];

        try {
            $routes[] = $top = $this->createRoute($this->getSeasonDungeon(), ['popularity' => 1_000_000_000]);
            $routes[] = $wrongSeason = $this->createRoute($this->getSeasonDungeon(), ['popularity' => 2_000_000_000, 'season_id' => Season::SEASON_MIDNIGHT_S1]);
            $routes[] = $unpublished = $this->createRoute($this->getSeasonDungeon(), [
                'popularity'         => 1_500_000_000,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $routes[] = $outsideSeason = $this->createRoute($this->getDungeonOutsideSeason(), ['popularity' => 1_500_000_000]);
            $this->bindUncachedServices();

            // Act
            $response = $this->get(route('dungeonroutes.season.popular', ['gameVersion' => GameVersion::getDefaultGameVersion(), 'season' => $season->index]));

            // Assert
            $response->assertOk();
            $title = sprintf(__('controller.dungeonroutediscover.season.popular'), __($season->name));
            $response->assertViewHas('category', 'popular');
            $response->assertViewHas('title', $title);
            $response->assertSee($title);
            $routeIds = $this->getRenderedRouteIds($response->viewData('dungeonroutes'));
            $this->assertSame($top->id, $routeIds[0] ?? null);
            $this->assertNotContains($unpublished->id, $routeIds);
            $this->assertNotContains($outsideSeason->id, $routeIds);
            $wrongSeasonPosition = array_search($wrongSeason->id, $routeIds, true);
            $this->assertTrue($wrongSeasonPosition === false || $wrongSeasonPosition > 0, 'A route of another season must rank below the season\'s own routes');
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function discoverSeasonNew_givenSeasonRoutes_returnsTheSeasonsLiveRoutesNewestFirst(): void
    {
        // Arrange
        $season = $this->getSeason();
        $routes = [];

        try {
            $routes[] = $older = $this->createRoute($this->getSeasonDungeon(), ['published_at' => Carbon::now()->addYears(1)]);
            $routes[] = $newest = $this->createRoute($this->getSeasonDungeon(), ['published_at' => Carbon::now()->addYears(2)]);
            $routes[] = $unpublished = $this->createRoute($this->getSeasonDungeon(), [
                'published_at'       => Carbon::now()->addYears(3),
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $routes[] = $expiring = $this->createRoute($this->getSeasonDungeon(), [
                'published_at' => Carbon::now()->addYears(3),
                'expires_at'   => Carbon::now()->addDay(),
            ]);
            $routes[] = $outsideSeason = $this->createRoute($this->getDungeonOutsideSeason(), ['published_at' => Carbon::now()->addYears(3)]);
            $this->bindUncachedServices();

            // Act
            $response = $this->get(route('dungeonroutes.season.new', ['gameVersion' => GameVersion::getDefaultGameVersion(), 'season' => $season->index]));

            // Assert
            $response->assertOk();
            $title = sprintf(__('controller.dungeonroutediscover.season.new'), __($season->name));
            $response->assertViewHas('category', 'new');
            $response->assertViewHas('title', $title);
            $response->assertSee($title);
            $routeIds = $this->getRenderedRouteIds($response->viewData('dungeonroutes'));
            $this->assertSame([$newest->id, $older->id], array_slice($routeIds, 0, 2));
            $this->assertNotContains($unpublished->id, $routeIds);
            $this->assertNotContains($expiring->id, $routeIds);
            $this->assertNotContains($outsideSeason->id, $routeIds);
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    #[DataProvider('seasonCategoryRouteProvider')]
    public function discoverSeasonCategory_givenGameVersionWithoutSeasons_returnsRedirectToDiscover(string $routeName): void
    {
        // Arrange
        $gameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $this->assertFalse((bool)$gameVersion->has_seasons);

        // Act
        $response = $this->get(route($routeName, ['gameVersion' => $gameVersion, 'season' => 1]));

        // Assert
        $response->assertRedirect(route('dungeonroutes'));
    }

    #[Test]
    #[DataProvider('seasonCategoryRouteProvider')]
    public function discoverSeasonCategory_givenUnknownSeasonIndex_returnsNotFound(string $routeName): void
    {
        // Arrange
        $gameVersion = GameVersion::getDefaultGameVersion();
        $this->assertTrue((bool)$gameVersion->has_seasons);

        // Act
        $response = $this->get(route($routeName, ['gameVersion' => $gameVersion, 'season' => 999]));

        // Assert
        $response->assertNotFound();
    }

    /**
     * @return array<string, array{string}>
     */
    public static function seasonCategoryRouteProvider(): array
    {
        return [
            'popular' => ['dungeonroutes.season.popular'],
            'new'     => ['dungeonroutes.season.new'],
        ];
    }

    private function bindUncachedServices(): void
    {
        app()->instance(DiscoverServiceInterface::class, app(DiscoverServiceInterface::class)->withCache(false));
        $this->mock(ThumbnailServiceInterface::class, static function (MockInterface $mock) {
            $mock->shouldReceive('dungeonRoutesDisplayed')->andReturn(false);
        });
    }

    /**
     * @param  Collection<int, DungeonRoute> $dungeonRoutes
     * @return array<int, int>
     */
    private function getRenderedRouteIds(Collection $dungeonRoutes): array
    {
        return $dungeonRoutes->pluck('id')->values()->all();
    }

    private function getSeason(): Season
    {
        return Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
    }

    private function getSeasonDungeon(): Dungeon
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = $this->getSeason()->dungeons()->active()->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null);
        $this->assertNotNull($dungeon, 'Expected an active, mapped dungeon in the seeded season');

        return $dungeon;
    }

    private function getDungeonOutsideSeason(): Dungeon
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = Dungeon::query()
            ->active()
            ->whereNotIn('id', $this->getSeason()->dungeons()->pluck('dungeons.id'))
            ->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null);
        $this->assertNotNull($dungeon, 'Expected an active, mapped dungeon outside the seeded season');

        return $dungeon;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createRoute(Dungeon $dungeon, array $attributes): DungeonRoute
    {
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);

        return DungeonRoute::factory()->create(array_merge([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => Season::SEASON_MIDNIGHT_S2,
            'team_id'            => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'teeming'            => false,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'expires_at'         => null,
            'published_at'       => Carbon::now(),
        ], $attributes));
    }

    /**
     * @param array<int, DungeonRoute> $routes
     */
    private function deleteRoutes(array $routes): void
    {
        foreach ($routes as $route) {
            $route->delete();
        }
    }
}
