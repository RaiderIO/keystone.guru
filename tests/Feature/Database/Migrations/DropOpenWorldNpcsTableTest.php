<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The migration alters the schema, which MySQL commits implicitly, so a transaction cannot undo it.
 * Each test starts from the migrated schema and always ends back on it.
 */
#[Group('Migrations')]
#[Group(Tier::FULL)]
final class DropOpenWorldNpcsTableTest extends PublicTestCase
{
    private const MIGRATION = 'migrations/2026_12_14_100000_drop_open_world_npcs_table.php';

    #[Test]
    public function up_givenTheOpenWorldNpcsTable_dropsIt(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $migration->down();
            $this->assertTrue(Schema::hasTable('open_world_npcs'));

            // Act
            $migration->up();

            // Assert
            $this->assertFalse(Schema::hasTable('open_world_npcs'));
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function down_givenNoTable_recreatesItWithTheColumnsAndIndexesOfItsCreatingMigrations(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $this->assertFalse(Schema::hasTable('open_world_npcs'));

            // Act
            $migration->down();

            // Assert
            $columns = [];
            foreach (DB::select('SHOW COLUMNS FROM `open_world_npcs`') as $column) {
                $columns[$column->Field] = [$column->Type, $column->Null, $column->Key, $column->Default];
            }

            $this->assertSame([
                'id'                    => ['int unsigned', 'NO', 'PRI', null],
                'name'                  => ['varchar(255)', 'NO', '', null],
                'display_id'            => ['int unsigned', 'YES', 'MUL', null],
                'has_portrait'          => ['tinyint(1)', 'NO', 'MUL', '0'],
                'portrait_unrenderable' => ['tinyint(1)', 'NO', '', '0'],
                'created_at'            => ['timestamp', 'YES', '', null],
                'updated_at'            => ['timestamp', 'YES', '', null],
            ], $columns);

            $indexes = [];
            foreach (DB::select('SHOW INDEX FROM `open_world_npcs`') as $index) {
                $indexes[$index->Key_name] = $index->Column_name;
            }

            $this->assertSame([
                'PRIMARY'                            => 'id',
                'open_world_npcs_display_id_index'   => 'display_id',
                'open_world_npcs_has_portrait_index' => 'has_portrait',
            ], $indexes);
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function down_givenTheTableAlreadyExists_keepsItsRows(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $migration->down();
            DB::table('open_world_npcs')->insert(['id' => 1, 'name' => 'Kept']);

            // Act
            $migration->down();

            // Assert
            $this->assertSame('Kept', DB::table('open_world_npcs')->where('id', 1)->value('name'));
        } finally {
            $migration->up();
        }
    }
}
