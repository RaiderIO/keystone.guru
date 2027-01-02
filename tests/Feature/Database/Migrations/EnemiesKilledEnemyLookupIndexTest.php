<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Pins the index that resolves a killed enemy (npc_id, mdt_id) to its enemy within a mapping version, the join of
 * DungeonRoute::getEnemyForces() and DungeonRouteRepository::getEnemyForcesPerKillZoneForRoutes(), against the
 * migrated and seeded test schema.
 */
#[Group('Migrations')]
#[Group('Enemy')]
#[Group(Tier::FULL)]
final class EnemiesKilledEnemyLookupIndexTest extends PublicTestCase
{
    private const string INDEX_NAME = 'enemies_mv_mdt_npc_idx';

    #[Test]
    public function enemies_givenMigratedSchema_indexesMappingVersionMdtIdAndBothNpcIds(): void
    {
        // Arrange
        $indexes = collect(Schema::getIndexes('enemies'));

        // Act
        $index = $indexes->first(static fn(array $index) => $index['name'] === self::INDEX_NAME);

        // Assert
        $this->assertNotNull($index);
        $this->assertSame(['mapping_version_id', 'mdt_id', 'mdt_npc_id', 'npc_id'], $index['columns']);
        $this->assertFalse($index['unique']);
    }

    #[Test]
    public function killedEnemyLookup_givenSeededEnemies_filtersOnTheNpcInsideTheIndex(): void
    {
        // Arrange
        // The busiest clone index of all mapping versions, so that the row estimates of the three candidate indexes
        // (mdt_id, mapping_version_id and this one) are far apart
        $enemy = DB::table('enemies')
            ->selectRaw('mapping_version_id, mdt_id, MIN(coalesce(mdt_npc_id, npc_id)) as npc_id, COUNT(*) as enemy_count')
            ->whereNotNull('mdt_id')
            ->whereNotNull('npc_id')
            ->groupBy('mapping_version_id', 'mdt_id')
            ->orderByDesc('enemy_count')
            ->first();
        $this->assertNotNull($enemy);
        $this->assertGreaterThan(1, $enemy->enemy_count);

        // Act
        $plan = DB::selectOne(
            'EXPLAIN SELECT `enemy_forces_override` FROM `enemies`
             WHERE `mapping_version_id` = ? AND `mdt_id` = ? AND coalesce(`mdt_npc_id`, `npc_id`) = ?',
            [$enemy->mapping_version_id, $enemy->mdt_id, $enemy->npc_id],
        );

        // Assert
        $this->assertSame(self::INDEX_NAME, $plan->key);
        $this->assertSame('const,const', $plan->ref);
        $this->assertStringContainsString('Using index condition', (string)$plan->Extra);
    }
}
