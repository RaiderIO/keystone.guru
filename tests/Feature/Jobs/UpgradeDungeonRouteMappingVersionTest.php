<?php

namespace Tests\Feature\Jobs;

use App\Jobs\UpgradeDungeonRouteMappingVersion;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Mapping\MappingVersion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\App\Service\DungeonRoute\DungeonRouteSaveServiceTestCase;
use Tests\Tier\Tier;

#[Group('Jobs')]
#[Group('DungeonRouteService')]
#[Group(Tier::FULL)]
final class UpgradeDungeonRouteMappingVersionTest extends DungeonRouteSaveServiceTestCase
{
    private const int ORPHAN_NPC_ID = 987654321;
    private const int ORPHAN_MDT_ID = 98765;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
    }

    #[Test]
    public function handle_givenRouteOnOlderMappingVersion_returnsRouteUpgradedAndOrphanedEnemiesDeleted(): void
    {
        // Arrange
        [$dungeonRoute, $newMappingVersion, $matchedKillZoneEnemy, $orphanedKillZoneEnemy] = $this->createRouteOnOlderMappingVersion();

        try {
            // Act
            new UpgradeDungeonRouteMappingVersion($dungeonRoute)->handle();

            // Assert
            $this->assertRouteUpgraded($dungeonRoute, $newMappingVersion, $matchedKillZoneEnemy, $orphanedKillZoneEnemy);
        } finally {
            $this->cleanUp($dungeonRoute, $newMappingVersion);
        }
    }

    /**
     * @return array{DungeonRoute, MappingVersion, KillZoneEnemy, KillZoneEnemy}
     */
    private function createRouteOnOlderMappingVersion(): array
    {
        $dungeon        = $this->getDungeonWithCurrentMappingVersionWithEnemies();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $enemy = Enemy::query()
            ->where('mapping_version_id', $mappingVersion->id)
            ->whereNotNull('mdt_id')
            ->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $enemy->floor_id,
        ]);
        $matchedKillZoneEnemy = KillZoneEnemy::create([
            'kill_zone_id' => $killZone->id,
            'npc_id'       => $enemy->mdt_npc_id ?? $enemy->npc_id,
            'mdt_id'       => $enemy->mdt_id,
            'enemy_id'     => $enemy->id,
        ]);
        $orphanedKillZoneEnemy = KillZoneEnemy::create([
            'kill_zone_id' => $killZone->id,
            'npc_id'       => self::ORPHAN_NPC_ID,
            'mdt_id'       => self::ORPHAN_MDT_ID,
            'enemy_id'     => $enemy->id,
        ]);

        // Clones the current mapping (enemies included) into a newer version, leaving the route behind
        $newMappingVersion = $this->createNewerMappingVersion($dungeon, $mappingVersion);

        return [$dungeonRoute, $newMappingVersion, $matchedKillZoneEnemy, $orphanedKillZoneEnemy];
    }

    private function assertRouteUpgraded(
        DungeonRoute   $dungeonRoute,
        MappingVersion $newMappingVersion,
        KillZoneEnemy  $matchedKillZoneEnemy,
        KillZoneEnemy  $orphanedKillZoneEnemy,
    ): void {
        $this->assertSame($newMappingVersion->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('mapping_version_id'));

        $matchedEnemyId = KillZoneEnemy::query()->whereKey($matchedKillZoneEnemy->id)->value('enemy_id');
        $this->assertNotNull($matchedEnemyId);
        $this->assertSame($newMappingVersion->id, Enemy::query()->whereKey($matchedEnemyId)->value('mapping_version_id'));

        $this->assertFalse(KillZoneEnemy::query()->whereKey($orphanedKillZoneEnemy->id)->exists());
    }

    private function cleanUp(DungeonRoute $dungeonRoute, MappingVersion $newMappingVersion): void
    {
        $killZoneIds = KillZone::query()->where('dungeon_route_id', $dungeonRoute->id)->pluck('id');
        KillZoneEnemy::query()->whereIn('kill_zone_id', $killZoneIds)->delete();
        KillZone::query()->whereIn('id', $killZoneIds)->delete();
        DungeonRoute::query()->whereKey($dungeonRoute->id)->delete();
        $newMappingVersion->delete();
    }
}
