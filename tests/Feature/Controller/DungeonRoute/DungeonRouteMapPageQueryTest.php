<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\MapIcon;
use App\Models\Path;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The pages that show a route on the map read the dungeon once and its floors once: every pull, enemy, icon, drawing,
 * floor switch and floor union of the page is on one of those floors.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteMapPageQueryTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const string MAP_ICON_COMMENT = 'map-page-query-test-icon';

    #[Test]
    public function viewFloor_givenRouteWithPullsAndDrawings_returnsPageThatReadsTheDungeonAndItsFloorsOnce(): void
    {
        $this->assertMapPageReadsTheDungeonAndItsFloorsOnce('dungeonroute.view.floor', true);
    }

    #[Test]
    public function embed_givenRouteWithPullsAndDrawings_returnsPageThatReadsTheDungeonAndItsFloorsOnce(): void
    {
        $this->assertMapPageReadsTheDungeonAndItsFloorsOnce('dungeonroute.embed.floor', true);
    }

    #[Test]
    public function presentFloor_givenRouteWithPullsAndDrawings_returnsPageThatReadsTheDungeonAndItsFloorsOnce(): void
    {
        $this->assertMapPageReadsTheDungeonAndItsFloorsOnce('dungeonroute.present.floor', true, withChallengeModeRun: true);
    }

    #[Test]
    public function editFloor_givenRouteWithPullsAndDrawings_returnsPageThatReadsTheDungeonAndItsFloorsOnce(): void
    {
        $this->assertMapPageReadsTheDungeonAndItsFloorsOnce('dungeonroute.edit.floor', true, asOwner: true);
    }

    #[Test]
    public function viewFloor_givenRouteOnADungeonWithoutFacade_returnsPageThatReadsTheDungeonAndItsFloorsOnce(): void
    {
        $this->assertMapPageReadsTheDungeonAndItsFloorsOnce('dungeonroute.view.floor', false);
    }

    #[Test]
    public function viewFloor_givenPublicKeyInTheUrl_returnsPageThatLooksTheRouteUpOnce(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = null;

        try {
            $route   = $this->createRouteWithPullsAndDrawings($owner, false);
            $url     = $this->floorUrl('dungeonroute.view.floor', $route);
            $queries = $this->recordQueries();

            // Act
            $response = $this->get($url);

            // Assert
            $response->assertOk();
            $response->assertViewHas('dungeonroute', static fn(DungeonRoute $viewRoute) => $viewRoute->id === $route->id);
            $this->assertCount(1, $queries->filter(
                static fn(string $sql) => str_contains($sql, 'from `dungeon_routes`') && (str_contains($sql, '`vanity_key` = ') || str_contains($sql, '`public_key` = ')),
            ));
        } finally {
            $this->deleteRoute($route);
            $owner->delete();
        }
    }

    private function assertMapPageReadsTheDungeonAndItsFloorsOnce(string $routeName, bool $facadeEnabled, bool $asOwner = false, bool $withChallengeModeRun = false): void
    {
        // Arrange
        $owner            = User::factory()->create();
        $route            = null;
        $challengeModeRun = null;

        try {
            $route = $this->createRouteWithPullsAndDrawings($owner, $facadeEnabled);
            if ($withChallengeModeRun) {
                $challengeModeRun = ChallengeModeRun::factory()->create([
                    'dungeon_id'       => $route->dungeon_id,
                    'dungeon_route_id' => $route->id,
                ]);
            }

            if ($asOwner) {
                $this->be($owner);
            }

            $enemyIds = KillZoneEnemy::query()->whereIn('kill_zone_id', $route->killZones()->pluck('id'))->orderBy('enemy_id')->pluck('enemy_id');
            $url      = $this->floorUrl($routeName, $route);
            $queries  = $this->recordQueries();

            // Act
            $response = $this->get($url);

            // Assert
            $response->assertOk();
            // The page did build the map: the pull with its enemies as ids, and the icon
            $this->assertPullIsOnThePage($response, $enemyIds);
            $response->assertSee(self::MAP_ICON_COMMENT, false);

            // What the route, its mapping version and its map objects read through their own relation; the layout's
            // header resolves the visitor's dungeon by key and by `id in (...)`, which is not this page's doing
            $dungeonQueries       = $queries->filter(static fn(string $sql) => str_contains($sql, 'from `dungeons` where `dungeons`.`id` = '));
            $dungeonFloorsQueries = $queries->filter(static fn(string $sql) => preg_match(
                sprintf('/from `floors` where `floors`\.`dungeon_id` (= %1$d\b|in \(%1$d\))/', $route->dungeon_id),
                $sql,
            ) === 1);
            $floorsByIdQueries = $queries->filter(static fn(string $sql) => str_contains($sql, 'from `floors` where `floors`.`id`'));
            $this->assertSame([], $dungeonQueries->values()->all(), 'The dungeon of the URL is the route\'s dungeon: it is not read again');
            $this->assertCount(1, $dungeonFloorsQueries, 'The floors of the dungeon are read once');
            $this->assertSame([], $floorsByIdQueries->values()->all(), 'No map object reads its floor on its own');
        } finally {
            $challengeModeRun?->delete();
            $this->deleteRoute($route);
            $owner->delete();
        }
    }

    /**
     * @param TestResponse<Response> $response
     * @param Collection<int, int>   $enemyIds
     */
    private function assertPullIsOnThePage(TestResponse $response, Collection $enemyIds): void
    {
        $this->assertGreaterThanOrEqual(2, $enemyIds->count());

        $response->assertViewHas('mapContext');
        $killZones = new Collection(json_decode((string)json_encode($response->viewData('mapContext')->toArray()['killZones']), true));
        $this->assertCount(1, $killZones);
        $this->assertSame($enemyIds->all(), (new Collection($killZones->first()['enemies']))->sort()->values()->all());
    }

    /**
     * @return Collection<int, string> The SQL of every query from now on, with its values filled in
     */
    private function recordQueries(): Collection
    {
        /** @var Collection<int, string> $queries */
        $queries = new Collection();
        DB::listen(static function (QueryExecuted $query) use ($queries): void {
            $queries->push($query->toRawSql());
        });

        return $queries;
    }

    /**
     * A published, non-sandbox route with one pull of two enemies, a map icon, a path, a brushline and an arrow, each
     * on a floor of the route's dungeon.
     */
    private function createRouteWithPullsAndDrawings(User $owner, bool $facadeEnabled): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled: $facadeEnabled,
            facadeNavigation: $facadeEnabled ? false : null,
            minActiveFloors: 1,
            requireDefaultFloor: true,
            minEnemies: 2,
        );

        $route = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);

        $enemies = Enemy::query()->where('mapping_version_id', $mappingVersion->id)->orderBy('id')->limit(2)->get();
        /** @var Enemy $firstEnemy */
        $firstEnemy = $enemies->firstOrFail();

        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => $firstEnemy->floor_id,
            'lat'              => $firstEnemy->lat,
            'lng'              => $firstEnemy->lng,
            'index'            => 1,
        ]);
        foreach ($enemies as $enemy) {
            KillZoneEnemy::create([
                'kill_zone_id' => $killZone->id,
                'enemy_id'     => $enemy->id,
                'npc_id'       => $enemy->npc_id,
                'mdt_id'       => $enemy->mdt_id,
            ]);
        }

        MapIcon::factory()->create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => $firstEnemy->floor_id,
            'comment'          => self::MAP_ICON_COMMENT,
        ]);
        Path::create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => $firstEnemy->floor_id,
            'polyline_id'      => -1,
        ]);
        Brushline::create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => $firstEnemy->floor_id,
            'polyline_id'      => -1,
        ]);
        Arrow::create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => $firstEnemy->floor_id,
            'polyline_id'      => -1,
        ]);

        return $route;
    }

    private function deleteRoute(?DungeonRoute $route): void
    {
        if ($route === null) {
            return;
        }

        KillZoneEnemy::query()->whereIn('kill_zone_id', $route->killZones()->pluck('id'))->delete();
        $route->delete();
    }

    private function floorUrl(string $routeName, DungeonRoute $route): string
    {
        /** @var Floor $floor */
        $floor = Floor::where('dungeon_id', $route->dungeon_id)->defaultOrFacade($route->getMappingVersionOrFail(), User::DEFAULT_MAP_FACADE_STYLE)->firstOrFail();

        return route($routeName, [
            'dungeon'      => $route->dungeon,
            'dungeonroute' => $route,
            'title'        => $route->getTitleSlug(),
            'floorIndex'   => $floor->index,
        ]);
    }
}
