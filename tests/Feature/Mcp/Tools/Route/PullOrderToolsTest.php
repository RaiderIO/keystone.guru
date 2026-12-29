<?php

namespace Tests\Feature\Mcp\Tools\Route;

use App\Mcp\Servers\KeystoneGuruServer;
use App\Mcp\Tools\Route\GetRouteTool;
use App\Mcp\Tools\Route\RemovePullTool;
use App\Mcp\Tools\Route\ReorderPullsTool;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Mapping\MappingVersion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Exceptions;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Feature\Mcp\McpTestCase;
use Tests\Fixtures\Traits\RendersCachedRouteCards;

/**
 * reorder_pulls and remove_pull: both only ever touch the caller's own route, and keep pull numbers 1..n.
 */
#[Group('Mcp')]
#[Group('McpPullOrder')]
final class PullOrderToolsTest extends McpTestCase
{
    use RendersCachedRouteCards;

    #[Test]
    public function reorder_givenEveryPullId_savesTheNewOrder(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $packs                      = $this->getPacksWithEnemies($mappingVersion, 3);
        $pulls                      = collect($packs)->map(fn($pack, int $i) => $this->createPull($dungeonRoute, $i + 1, $pack->enemies->pluck('id')->all()));

        // Act
        $response = KeystoneGuruServer::tool(ReorderPullsTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pull_ids' => [self::itemAt($pulls, 2)->id, self::itemAt($pulls, 0)->id, self::itemAt($pulls, 1)->id],
        ]);

        // Assert
        $response->assertHasNoErrors();
        $this->assertSame(1, self::freshModel(self::itemAt($pulls, 2))->index);
        $this->assertSame(2, self::freshModel(self::itemAt($pulls, 0))->index);
        $this->assertSame(3, self::freshModel(self::itemAt($pulls, 1))->index);
        $this->assertSame([self::itemAt($pulls, 2)->id, self::itemAt($pulls, 0)->id, self::itemAt($pulls, 1)->id], array_column($this->structuredContent($response)['pulls'], 'id'));
    }

    #[Test]
    public function reorder_givenACachedCard_showsThePullsInTheNewOrder(): void
    {
        // Arrange - two pulls of different sizes, so their bars on the card differ in height
        [$dungeon, $mappingVersion, $enemies] = $this->findPackDungeon(resolve: static function (Dungeon $dungeon, MappingVersion $mappingVersion): ?Collection {
            $enemies = $mappingVersion->enemies()
                ->tap(self::alwaysPullable(...))
                ->whereNull('mdt_npc_id')
                ->whereHas('npc.npcEnemyForces', static fn(Builder $builder) => $builder
                    ->where('mapping_version_id', $mappingVersion->id)
                    ->where('enemy_forces', '>', 0))
                ->limit(4)
                ->pluck('id');

            return $enemies->count() === 4 ? $enemies : null;
        });
        $user         = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $smallPull    = $this->createPull($dungeonRoute, 1, $enemies->take(1)->all());
        $largePull    = $this->createPull($dungeonRoute, 2, $enemies->all());
        $this->enableCardCache();

        try {
            $before = $this->readBarHeights($dungeonRoute);

            // Act
            $response = KeystoneGuruServer::tool(ReorderPullsTool::class, [
                'route'    => $dungeonRoute->public_key,
                'pull_ids' => [$largePull->id, $smallPull->id],
            ]);

            // Assert
            $response->assertHasNoErrors();
            $this->assertCount(2, array_unique($before));
            $this->assertSame(array_reverse($before), $this->readBarHeights($dungeonRoute));
        } finally {
            DungeonRoute::dropCaches($dungeonRoute->id);
        }
    }

    #[Test]
    public function reorder_givenRouteAtItsPullLimit_savesTheNewOrder(): void
    {
        // Arrange - reordering creates no pull, so the route's pull cap must not refuse it
        config(['keystoneguru.dungeon_route_limits.kill_zones' => 2]);
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$firstPack, $secondPack]   = $this->getPacksWithEnemies($mappingVersion, 2);
        $firstPull                  = $this->createPull($dungeonRoute, 1, $firstPack->enemies->pluck('id')->all());
        $secondPull                 = $this->createPull($dungeonRoute, 2, $secondPack->enemies->pluck('id')->all());

        // Act
        $response = KeystoneGuruServer::tool(ReorderPullsTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pull_ids' => [$secondPull->id, $firstPull->id],
        ]);

        // Assert
        $response->assertHasNoErrors();
        $this->assertSame(1, self::freshModel($secondPull)->index);
        $this->assertSame(2, self::freshModel($firstPull)->index);
    }

    #[Test]
    public function reorder_givenMissingPullId_refusesAndKeepsTheOrder(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$firstPack, $secondPack]   = $this->getPacksWithEnemies($mappingVersion, 2);
        $firstPull                  = $this->createPull($dungeonRoute, 1, $firstPack->enemies->pluck('id')->all());
        $secondPull                 = $this->createPull($dungeonRoute, 2, $secondPack->enemies->pluck('id')->all());

        // Act
        $response = KeystoneGuruServer::tool(ReorderPullsTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pull_ids' => [$secondPull->id],
        ]);

        // Assert
        $response->assertHasErrors(['every pull id']);
        $this->assertSame(1, self::freshModel($firstPull)->index);
        $this->assertSame(2, self::freshModel($secondPull)->index);
    }

    #[Test]
    public function reorder_givenPullDeletedDuringTheSave_ordersTheOthersAndCreatesNothing(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $packs                      = $this->getPacksWithEnemies($mappingVersion, 3);
        $pulls                      = collect($packs)->map(fn($pack, int $i) => $this->createPull($dungeonRoute, $i + 1, $pack->enemies->pluck('id')->all()));
        [$first, $second, $third]   = [self::itemAt($pulls, 0), self::itemAt($pulls, 1), self::itemAt($pulls, 2)];
        KillZone::updated(static function (KillZone $killZone) use ($second, $third): void {
            if ($killZone->id === $third->id) {
                KillZone::query()->whereKey($second->id)->firstOrFail()->delete();
            }
        });

        try {
            // Act
            $response = KeystoneGuruServer::tool(ReorderPullsTool::class, [
                'route'    => $dungeonRoute->public_key,
                'pull_ids' => [$third->id, $second->id, $first->id],
            ]);
        } finally {
            Event::forget('eloquent.updated: ' . KillZone::class);
        }

        // Assert
        $response->assertHasNoErrors();
        $this->assertSame([$third->id => 1, $first->id => 3], $dungeonRoute->killZones()->orderBy('index')->pluck('index', 'id')->all());
    }

    #[Test]
    public function reorder_givenSomeoneElsesRoute_returnsRouteNotFound(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $dungeonRoute               = $this->createDungeonRoute($this->createUser(), $dungeon, $mappingVersion);
        [$firstPack, $secondPack]   = $this->getPacksWithEnemies($mappingVersion, 2);
        $firstPull                  = $this->createPull($dungeonRoute, 1, $firstPack->enemies->pluck('id')->all());
        $secondPull                 = $this->createPull($dungeonRoute, 2, $secondPack->enemies->pluck('id')->all());
        $this->actingAsMcpUser($this->createUser());

        // Act
        $response = KeystoneGuruServer::tool(ReorderPullsTool::class, [
            'route'    => $dungeonRoute->public_key,
            'pull_ids' => [$secondPull->id, $firstPull->id],
        ]);

        // Assert
        $response->assertHasErrors([__('mcp.error.route_not_found', ['route' => $dungeonRoute->public_key])]);
        $this->assertSame(1, self::freshModel($firstPull)->index);
    }

    #[Test]
    public function remove_givenMiddlePull_removesItAndRenumbersTheRest(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $packs                      = $this->getPacksWithEnemies($mappingVersion, 3);
        $pulls                      = collect($packs)->map(fn($pack, int $i) => $this->createPull($dungeonRoute, $i + 1, $pack->enemies->pluck('id')->all()));

        // Act
        $response = KeystoneGuruServer::tool(RemovePullTool::class, [
            'route'   => $dungeonRoute->public_key,
            'pull_id' => self::itemAt($pulls, 1)->id,
        ]);

        // Assert
        $response->assertHasNoErrors();
        $this->assertNull(KillZone::find(self::itemAt($pulls, 1)->id));
        $this->assertSame(1, self::freshModel(self::itemAt($pulls, 0))->index);
        $this->assertSame(2, self::freshModel(self::itemAt($pulls, 2))->index);
        $this->assertSame(2, $this->structuredContent($response)['pull_count']);
    }

    #[Test]
    public function remove_givenPullDeletedDuringTheCall_returnsPullNotFoundWithoutReportingIt(): void
    {
        // Arrange
        Exceptions::fake();
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$firstPack, $secondPack]   = $this->getPacksWithEnemies($mappingVersion, 2);
        $deletedPull                = $this->createPull($dungeonRoute, 1, $firstPack->enemies->pluck('id')->all());
        $otherPull                  = $this->createPull($dungeonRoute, 2, $secondPack->enemies->pluck('id')->all());
        // Right after the tool has found the pull
        KillZone::retrieved(static function (KillZone $killZone) use ($deletedPull): void {
            if ($killZone->id === $deletedPull->id) {
                KillZoneEnemy::query()->where('kill_zone_id', $deletedPull->id)->delete();
                KillZone::query()->whereKey($deletedPull->id)->toBase()->delete();
            }
        });

        try {
            // Act
            $response = KeystoneGuruServer::tool(RemovePullTool::class, [
                'route'   => $dungeonRoute->public_key,
                'pull_id' => $deletedPull->id,
            ]);
        } finally {
            Event::forget('eloquent.retrieved: ' . KillZone::class);
        }

        // Assert
        $response->assertHasErrors([__('mcp.error.pull_not_found', ['pull' => $deletedPull->id])]);
        Exceptions::assertNothingReported();
        $this->assertSame([$otherPull->id => 2], $dungeonRoute->killZones()->pluck('index', 'id')->all());
    }

    #[Test]
    public function remove_givenTheDeleteFails_reportsItAndKeepsThePull(): void
    {
        // Arrange
        Exceptions::fake();
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        $pull                       = $this->createPull($dungeonRoute, 1, $pack->enemies->pluck('id')->all());
        KillZone::deleted(static fn() => throw new RuntimeException('Simulated failure'));

        try {
            // Act
            $response = KeystoneGuruServer::tool(RemovePullTool::class, [
                'route'   => $dungeonRoute->public_key,
                'pull_id' => $pull->id,
            ]);
        } finally {
            Event::forget('eloquent.deleted: ' . KillZone::class);
        }

        // Assert
        $response->assertHasErrors([__('mcp.error.unable_to_delete_pull')]);
        Exceptions::assertReported(RuntimeException::class);
        $this->assertNotNull(KillZone::find($pull->id));
    }

    #[Test]
    public function remove_givenPullOfSomeoneElsesRoute_removesNothing(): void
    {
        // Arrange - the caller owns a route too, so the pull id is the only thing that points elsewhere
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $ownRoute                   = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $otherRoute                 = $this->createDungeonRoute($this->createUser(), $dungeon, $mappingVersion);
        [$pack]                     = $this->getPacksWithEnemies($mappingVersion, 1);
        $otherPull                  = $this->createPull($otherRoute, 1, $pack->enemies->pluck('id')->all());

        // Act
        $response = KeystoneGuruServer::tool(RemovePullTool::class, [
            'route'   => $ownRoute->public_key,
            'pull_id' => $otherPull->id,
        ]);

        // Assert
        $response->assertHasErrors([__('mcp.error.pull_not_found', ['pull' => $otherPull->id])]);
        $this->assertNotNull(KillZone::find($otherPull->id));
    }

    #[Test]
    public function remove_givenThePullBeforeAChainedOne_keepsTheFlagWithoutAnEffect(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);
        $packs                      = $this->getPacksWithEnemies($mappingVersion, 3);
        $pulls                      = collect($packs)->map(fn($pack, int $i) => $this->createPull($dungeonRoute, $i + 1, $pack->enemies->pluck('id')->all()));
        self::itemAt($pulls, 1)->update(['chained' => true]);

        // Act
        KeystoneGuruServer::tool(RemovePullTool::class, [
            'route'   => $dungeonRoute->public_key,
            'pull_id' => self::itemAt($pulls, 0)->id,
        ])->assertHasNoErrors();
        $response = KeystoneGuruServer::tool(GetRouteTool::class, ['route' => $dungeonRoute->public_key]);

        // Assert
        $this->assertSame([
            ['index' => 1, 'chained' => true, 'effectively_chained' => false],
            ['index' => 2, 'chained' => false, 'effectively_chained' => false],
        ], array_map(static fn(array $pull) => array_intersect_key($pull, ['index' => true, 'chained' => true, 'effectively_chained' => true]), $this->structuredContent($response)['pulls']));
    }

    /**
     * @return list<string> the heights of the bars in the card's pull graph, one per pull
     */
    private function readBarHeights(DungeonRoute $dungeonRoute): array
    {
        // A page is rendered for the web guard; the tools authenticate with the api guard
        Auth::shouldUse('web');

        try {
            preg_match_all('/<rect [^>]*height="(\d+)"/', $this->renderCachedCard($dungeonRoute), $heights);
        } finally {
            Auth::shouldUse('api');
        }

        return $heights[1];
    }
}
