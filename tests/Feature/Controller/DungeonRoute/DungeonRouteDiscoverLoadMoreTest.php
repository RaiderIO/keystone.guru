<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\PublishedState;
use App\Models\Season;
use App\Models\Team;
use App\Service\DungeonRoute\DiscoverServiceInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Fixtures\Traits\CreatesExpansion;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * What a discover category page loads on scroll, with the parameters that page itself passes to its script.
 */
#[Group('Controller')]
#[Group('Discover')]
#[Group(Tier::FULL)]
final class DungeonRouteDiscoverLoadMoreTest extends PublicTestCase
{
    use CreatesExpansion;
    use CreatesSeason;

    private const int ROUTES_ON_PAGE = 2;

    private const array AJAX_HEADERS = ['X-Requested-With' => 'XMLHttpRequest'];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.discover.limits.category' => self::ROUTES_ON_PAGE]);
        app()->instance(DiscoverServiceInterface::class, app(DiscoverServiceInterface::class)->withCache(false));
        $this->mock(ThumbnailServiceInterface::class, static function (MockInterface $mock) {
            $mock->shouldReceive('dungeonRoutesDisplayed')->andReturn(false);
        });
    }

    /**
     * @param array<int, string> $expected
     */
    #[Test]
    #[DataProvider('categoryPageProvider')]
    public function htmlsearchcategory_givenTheParametersOfAPage_continuesTheListOfThatPage(string $category, bool $season, array $expected): void
    {
        // Arrange - all of them rank the same, so that only a fixed order between equals gives this result
        $raiderIOTeam = $this->createRaiderIOTeam();
        $routes       = [];

        try {
            foreach (['first', 'raiderIO', 'outsideSeason', 'second', 'third', 'fourth'] as $name) {
                $routes[$name] = $this->createRoute($name === 'outsideSeason' ? $this->getDungeonOutsideSeason() : $this->getSeasonDungeon(), [
                    'team_id' => $name === 'raiderIO' ? $raiderIOTeam->id : null,
                ]);
            }

            // Act
            $page     = $this->getPage($category, $season);
            $loadMore = $this->getLoadMore($category, $page, count($expected) - self::ROUTES_ON_PAGE);

            // Assert
            $page->assertOk();
            $loadMore->assertOk();
            $this->assertSame($expected, $this->getRouteNames($routes, [
                ...$this->getPublicKeys((string)$page->getContent()),
                ...$this->getPublicKeys((string)$loadMore->getContent()),
            ]));
        } finally {
            $this->deleteRoutes($routes);
            $raiderIOTeam->delete();
        }
    }

    /**
     * @return array<string, array{string, bool, array<int, string>}>
     */
    public static function categoryPageProvider(): array
    {
        return [
            'popular'           => ['popular', false, ['fourth', 'third', 'second', 'outsideSeason', 'first']],
            'new'               => ['new', false, ['fourth', 'third', 'second', 'outsideSeason', 'raiderIO', 'first']],
            'popular of season' => ['popular', true, ['fourth', 'third', 'second', 'raiderIO', 'first']],
            'new of season'     => ['new', true, ['fourth', 'third', 'second', 'raiderIO', 'first']],
        ];
    }

    #[Test]
    public function htmlsearchcategory_givenARoutePublishedAfterThePageWasBuilt_repeatsNoneAndSkipsNone(): void
    {
        // Arrange
        $routes = [];

        try {
            foreach (['first', 'second', 'third', 'fourth'] as $name) {
                $routes[$name] = $this->createRoute($this->getSeasonDungeon(), []);
            }
            $page                = $this->getPage('new', false);
            $routes['published'] = $this->createRoute($this->getSeasonDungeon(), ['published_at' => Carbon::now()->addYears(6)]);

            // Act
            $loadMore = $this->getLoadMore('new', $page, 3);

            // Assert
            $this->assertSame(['fourth', 'third'], $this->getRouteNames($routes, $this->getPublicKeys((string)$page->getContent())));
            $this->assertSame(['published', 'second', 'first'], $this->getRouteNames($routes, $this->getPublicKeys((string)$loadMore->getContent())));
        } finally {
            $this->deleteRoutes($routes);
        }
    }

    #[Test]
    public function htmlsearchcategory_givenAnUnknownSeason_returnsUnprocessable(): void
    {
        // Act
        $response = $this->withHeaders(self::AJAX_HEADERS)->getJson(sprintf('/ajax/search/new?season=%d', (int)Season::query()->max('id') + 1000));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors('season');
    }

    #[Test]
    public function htmlsearchcategory_givenASeasonOfAnInactiveExpansion_returnsNotFound(): void
    {
        // Arrange
        $season = $this->createSeason(['expansion_id' => $this->createExpansion(['active' => false])->id]);

        // Act
        $response = $this->withHeaders(self::AJAX_HEADERS)->getJson(sprintf('/ajax/search/new?season=%d', $season->id));

        // Assert
        $response->assertNotFound();
    }

    /**
     * @return TestResponse<Response>
     */
    private function getPage(string $category, bool $season): TestResponse
    {
        $gameVersion = GameVersion::getDefaultGameVersion();

        return $this->get($season
            ? route(sprintf('dungeonroutes.season.%s', $category), ['gameVersion' => $gameVersion, 'season' => $this->getSeason()->index])
            : route(sprintf('dungeonroutes.%s', $category), ['gameVersion' => $gameVersion]));
    }

    /**
     * @param  TestResponse<Response> $page
     * @return TestResponse<Response>
     */
    private function getLoadMore(string $category, TestResponse $page, int $limit): TestResponse
    {
        if (preg_match('/"seasonId":(null|\d+),"shownPublicKeys":(\[[^]]*])/', (string)$page->getContent(), $options) !== 1) {
            self::fail('The page passes no load more options');
        }

        return $this->withHeaders(self::AJAX_HEADERS)->get(sprintf('/ajax/search/%s?%s', $category, http_build_query([
            'offset'      => 0,
            'limit'       => $limit,
            'gameVersion' => GameVersion::getDefaultGameVersion()->id,
            'season'      => json_decode($options[1]),
            'exclude'     => json_decode($options[2]),
        ])));
    }

    /**
     * @return array<int, string> In the order of the cards.
     */
    private function getPublicKeys(string $html): array
    {
        preg_match_all('/id="route_menu_button_(\w+)"/', $html, $matches);

        return $matches[1];
    }

    /**
     * @param  array<string, DungeonRoute> $routes
     * @param  array<int, string>          $publicKeys
     * @return array<int, string>
     */
    private function getRouteNames(array $routes, array $publicKeys): array
    {
        $names = [];
        foreach ($routes as $name => $route) {
            $names[$route->public_key] = $name;
        }

        return array_map(static fn(string $publicKey): string => $names[$publicKey] ?? $publicKey, $publicKeys);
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

    private function createRaiderIOTeam(): Team
    {
        $team = Team::create([
            'public_key'  => Team::generateRandomPublicKey(),
            'name'        => 'Load more test Raider.IO team',
            'description' => 'Load more test Raider.IO team',
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
        ]);
        config(['keystoneguru.raider_io.team_id' => $team->id]);

        return $team;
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
            'popularity'         => 1_500_000_000,
            'expires_at'         => null,
            'published_at'       => Carbon::now()->startOfDay()->addYears(5),
        ], $attributes));
    }

    /**
     * @param array<string, DungeonRoute> $routes
     */
    private function deleteRoutes(array $routes): void
    {
        foreach ($routes as $route) {
            $route->delete();
        }
    }
}
