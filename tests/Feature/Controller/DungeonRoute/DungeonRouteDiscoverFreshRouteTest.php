<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\GameVersion\GameVersion;
use App\Models\KillZone\KillZone;
use App\Models\Season;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use App\Service\KillZone\KillZoneServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesFavoritedRoutes;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Discover')]
#[Group(Tier::FULL)]
final class DungeonRouteDiscoverFreshRouteTest extends PublicTestCase
{
    use CreatesFavoritedRoutes;

    #[Test]
    #[DataProvider('routeNameProvider')]
    public function page_givenPullDeletedAfterTheListWasCached_showsTheEnemyForcesOfTheRouteAsItIsNow(string $routeName): void
    {
        // Arrange - the cache service of the local and testing environments never writes
        $this->app->bind(CacheServiceInterface::class, CacheService::class);
        Cache::store('tmp_file')->flush();
        $this->mock(ThumbnailServiceInterface::class, static function (MockInterface $mock) {
            $mock->shouldReceive('dungeonRoutesDisplayed')->andReturn(false);
        });
        $season = Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
        $url    = route($routeName, ['gameVersion' => GameVersion::getDefaultGameVersion(), 'season' => $season->index]);
        $route  = $this->createCompleteRoute($season);

        try {
            $killZone = KillZone::factory()->create(['dungeon_route_id' => $route->id, 'floor_id' => $route->dungeon->floors()->firstOrFail()->id]);
            $this->get($url)->assertOk()->assertSeeInOrder([$route->title, '100%']);
            app(KillZoneServiceInterface::class)->deleteKillZone($route, $killZone, null);
            // The list is what is tested here, not when the card itself is dropped
            DungeonRoute::dropCaches($route->id);

            // Act
            $response = $this->get($url);

            // Assert
            $response->assertOk();
            $this->assertSame('0%', $this->getShownEnemyForces((string)$response->getContent(), $route));
        } finally {
            DungeonRoute::dropCaches($route->id);
            Cache::store('tmp_file')->flush();
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function routeNameProvider(): array
    {
        return [
            'overview' => ['dungeonroutes.season'],
            'popular'  => ['dungeonroutes.season.popular'],
            'new'      => ['dungeonroutes.season.new'],
        ];
    }

    private function getShownEnemyForces(string $html, DungeonRoute $route): ?string
    {
        $this->assertStringContainsString($route->title, $html);
        $card = substr($html, (int)strrpos($html, $route->title));

        return preg_match('/poster_enemy_forces">.*?(\d+%)/s', $card, $matches) === 1 ? $matches[1] : null;
    }

    /**
     * That is the first of every list.
     */
    private function createCompleteRoute(Season $season): DungeonRoute
    {
        /** @var Dungeon|null $dungeon */
        $dungeon = $season->dungeons()->active()->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null);
        $this->assertNotNull($dungeon, 'Expected an active, mapped dungeon in the seeded season');
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);

        return $this->createFavoritedRoute($this->createFavoritedRouteUser(), [], [
            'title'              => sprintf('Fresh route %s', uniqid()),
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'season_id'          => $season->id,
            'teeming'            => false,
            'enemy_forces'       => $mappingVersion->enemy_forces_required,
            'popularity'         => 1_500_000_000,
            'published_at'       => Carbon::now()->addYears(5),
        ]);
    }
}
