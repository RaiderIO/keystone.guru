<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\LiveSession\LiveSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The migration alters the schema, which MySQL commits implicitly, so a transaction cannot undo it.
 * Each test starts from the migrated schema and always ends back on it.
 */
#[Group('Migrations')]
#[Group('LiveSession')]
#[Group(Tier::FULL)]
final class DropOverpulledEnemiesTableTest extends PublicTestCase
{
    private const string MIGRATION = 'migrations/2026_12_14_200000_drop_overpulled_enemies_table.php';

    private const int UNMATCHED_NPC_ID = 987654;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('overpulled_enemies');
    }

    #[Test]
    public function up_givenTheOverpulledEnemiesTable_dropsIt(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $migration->down();
            $this->assertTrue(Schema::hasTable('overpulled_enemies'));

            // Act
            $migration->up();

            // Assert
            $this->assertFalse(Schema::hasTable('overpulled_enemies'));
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function up_givenLiveSessionOverpulledEnemies_keepsThem(): void
    {
        // Arrange
        $migration   = require database_path(self::MIGRATION);
        $liveSession = null;

        try {
            $liveSession = LiveSession::factory()->create();
            $migration->down();
            $id = DB::table('live_session_overpulled_enemies')->insertGetId([
                'live_session_id' => $liveSession->id,
                'kill_zone_id'    => 111,
                'npc_id'          => self::UNMATCHED_NPC_ID,
                'mdt_id'          => 1,
            ]);

            // Act
            $migration->up();

            // Assert
            $this->assertDatabaseHas('live_session_overpulled_enemies', [
                'id'              => $id,
                'live_session_id' => $liveSession->id,
                'kill_zone_id'    => 111,
                'npc_id'          => self::UNMATCHED_NPC_ID,
                'mdt_id'          => 1,
            ]);
        } finally {
            $migration->up();
            $this->deleteLiveSession($liveSession);
        }
    }

    #[Test]
    public function down_givenNoTable_recreatesItWithItsColumnsAndIndexes(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $this->assertFalse(Schema::hasTable('overpulled_enemies'));

            // Act
            $migration->down();

            // Assert
            $columns = [];
            foreach (DB::select('SHOW COLUMNS FROM `overpulled_enemies`') as $column) {
                $columns[$column->Field] = [$column->Type, $column->Null, $column->Default, $column->Extra];
            }

            $this->assertSame([
                'id'              => ['bigint unsigned', 'NO', null, 'auto_increment'],
                'live_session_id' => ['int', 'NO', null, ''],
                'kill_zone_id'    => ['int', 'NO', null, ''],
                'npc_id'          => ['int', 'YES', null, ''],
                'mdt_id'          => ['int', 'YES', null, ''],
                'enemy_id'        => ['int', 'NO', null, ''],
            ], $columns);

            $indexes = [];
            foreach (DB::select('SHOW INDEX FROM `overpulled_enemies`') as $index) {
                $indexes[$index->Key_name][(int)$index->Seq_in_index] = $index->Column_name;
            }

            $this->assertEquals([
                'PRIMARY'                                                        => [1 => 'id'],
                'overpulled_enemies_live_session_id_index'                       => [1 => 'live_session_id'],
                'overpulled_enemies_kill_zone_id_index'                          => [1 => 'kill_zone_id'],
                'overpulled_enemies_enemy_id_index'                              => [1 => 'enemy_id'],
                'overpulled_enemies_live_session_id_kill_zone_id_enemy_id_index' => [
                    1 => 'live_session_id',
                    2 => 'kill_zone_id',
                    3 => 'enemy_id',
                ],
                'overpulled_enemies_npc_id_mdt_id_index' => [1 => 'npc_id', 2 => 'mdt_id'],
            ], $indexes);
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function down_givenLiveSessionOverpulledEnemies_refillsThemWithTheEnemyOfTheRouteMappingVersionOrZero(): void
    {
        // Arrange
        $migration   = require database_path(self::MIGRATION);
        $liveSession = null;

        try {
            $liveSession = LiveSession::factory()->create();
            /** @var Enemy|null $enemy */
            $enemy = Enemy::query()
                ->where('mapping_version_id', $liveSession->dungeonRoute->mapping_version_id)
                ->whereNotNull('npc_id')
                ->whereNotNull('mdt_id')
                ->orderBy('id')
                ->first();
            $this->assertNotNull($enemy);

            DB::table('live_session_overpulled_enemies')->insert([
                [
                    'live_session_id' => $liveSession->id,
                    'kill_zone_id'    => 111,
                    'npc_id'          => $enemy->npc_id,
                    'mdt_id'          => $enemy->mdt_id,
                ],
                [
                    'live_session_id' => $liveSession->id,
                    'kill_zone_id'    => 112,
                    'npc_id'          => self::UNMATCHED_NPC_ID,
                    'mdt_id'          => 1,
                ],
            ]);

            // Act
            $migration->down();

            // Assert
            $rows = DB::table('overpulled_enemies')
                ->where('live_session_id', $liveSession->id)
                ->orderBy('kill_zone_id')
                ->get(['kill_zone_id', 'npc_id', 'mdt_id', 'enemy_id'])
                ->map(static fn(object $row) => [(int)$row->kill_zone_id, (int)$row->npc_id, (int)$row->mdt_id, (int)$row->enemy_id])
                ->all();

            $this->assertSame([
                [111, $enemy->npc_id, $enemy->mdt_id, $enemy->id],
                [112, self::UNMATCHED_NPC_ID, 1, 0],
            ], $rows);
        } finally {
            $migration->up();
            $this->deleteLiveSession($liveSession);
        }
    }

    #[Test]
    public function down_givenTheTableAlreadyExistsWithoutTheRows_refillsThem(): void
    {
        // Arrange
        $migration   = require database_path(self::MIGRATION);
        $liveSession = null;

        try {
            $liveSession = LiveSession::factory()->create();
            DB::table('live_session_overpulled_enemies')->insert([
                'live_session_id' => $liveSession->id,
                'kill_zone_id'    => 111,
                'npc_id'          => self::UNMATCHED_NPC_ID,
                'mdt_id'          => 1,
            ]);
            $migration->down();
            DB::table('overpulled_enemies')->where('live_session_id', $liveSession->id)->delete();

            // Act
            $migration->down();

            // Assert
            $this->assertSame([[111, self::UNMATCHED_NPC_ID, 1, 0]], $this->getOverpulledEnemyRows($liveSession));
        } finally {
            $migration->up();
            $this->deleteLiveSession($liveSession);
        }
    }

    #[Test]
    public function down_givenItRanBefore_insertsEachRowOnce(): void
    {
        // Arrange
        $migration   = require database_path(self::MIGRATION);
        $liveSession = null;

        try {
            $liveSession = LiveSession::factory()->create();
            DB::table('live_session_overpulled_enemies')->insert([
                [
                    'live_session_id' => $liveSession->id,
                    'kill_zone_id'    => 111,
                    'npc_id'          => self::UNMATCHED_NPC_ID,
                    'mdt_id'          => 1,
                ],
                [
                    'live_session_id' => $liveSession->id,
                    'kill_zone_id'    => 112,
                    'npc_id'          => null,
                    'mdt_id'          => null,
                ],
            ]);
            $migration->down();

            // Act
            $migration->down();

            // Assert
            $this->assertSame([
                [111, self::UNMATCHED_NPC_ID, 1, 0],
                [112, 0, 0, 0],
            ], $this->getOverpulledEnemyRows($liveSession));
        } finally {
            $migration->up();
            $this->deleteLiveSession($liveSession);
        }
    }

    #[Test]
    public function down_givenTheEnemyAlreadyCopiedUnderAnotherKillZone_keepsTheCopy(): void
    {
        // Arrange
        $migration   = require database_path(self::MIGRATION);
        $liveSession = null;

        try {
            $liveSession = LiveSession::factory()->create();
            $migration->down();
            DB::table('overpulled_enemies')->insert([
                'live_session_id' => $liveSession->id,
                'kill_zone_id'    => 110,
                'npc_id'          => self::UNMATCHED_NPC_ID,
                'mdt_id'          => 1,
                'enemy_id'        => 0,
            ]);
            DB::table('live_session_overpulled_enemies')->insert([
                'live_session_id' => $liveSession->id,
                'kill_zone_id'    => 111,
                'npc_id'          => self::UNMATCHED_NPC_ID,
                'mdt_id'          => 1,
            ]);

            // Act
            $migration->down();

            // Assert
            $this->assertSame([[110, self::UNMATCHED_NPC_ID, 1, 0]], $this->getOverpulledEnemyRows($liveSession));
        } finally {
            $migration->up();
            $this->deleteLiveSession($liveSession);
        }
    }

    /**
     * @return array<int, array{int, int, int, int}>
     */
    private function getOverpulledEnemyRows(LiveSession $liveSession): array
    {
        return DB::table('overpulled_enemies')
            ->where('live_session_id', $liveSession->id)
            ->orderBy('kill_zone_id')
            ->get(['kill_zone_id', 'npc_id', 'mdt_id', 'enemy_id'])
            ->map(static fn(object $row) => [(int)$row->kill_zone_id, (int)$row->npc_id, (int)$row->mdt_id, (int)$row->enemy_id])
            ->all();
    }

    private function deleteLiveSession(?LiveSession $liveSession): void
    {
        if ($liveSession === null) {
            return;
        }

        DB::table('live_session_overpulled_enemies')->where('live_session_id', $liveSession->id)->delete();
        LiveSession::query()->whereKey($liveSession->id)->delete();
        DungeonRoute::query()->whereKey($liveSession->dungeon_route_id)->first()?->delete();
    }
}
