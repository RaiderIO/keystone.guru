<?php

namespace Tests\Feature\Database\Migrations;

use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use stdClass;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The migration alters the schema, which MySQL commits implicitly, so a transaction cannot undo it.
 * Each test starts from the migrated schema and always ends back on it.
 */
#[Group('Migrations')]
#[Group(Tier::FULL)]
final class DropLegacyIdentifierColumnsAndMakeKeyUniqueTest extends PublicTestCase
{
    private const string MIGRATION = 'migrations/2026_12_14_000000_drop_legacy_identifier_columns_and_make_key_unique.php';

    /**
     * @var array<string, array{string, string, string, bool}> Table, legacy column, its index, whether that index is unique
     */
    private const array LEGACY_COLUMNS = [
        'expansions.shortname'                     => ['expansions', 'shortname', 'expansions_shortname_index', false],
        'game_server_regions.short'                => ['game_server_regions', 'short', 'game_server_regions_short_index', false],
        'tag_categories.name'                      => ['tag_categories', 'name', 'tag_categories_name_index', false],
        'dungeon_route_collection_categories.name' => ['dungeon_route_collection_categories', 'name', 'drc_categories_name_unique', true],
    ];

    private const array TRANSLATION_KEY_NAME_TABLES = [
        'raid_markers',
        'published_states',
    ];

    #[Test]
    #[DataProvider('keyTablesProvider')]
    public function schema_givenTheMigratedTable_hasANotNullUniqueKey(string $tableName): void
    {
        // Arrange
        $uniqueIndexName = sprintf('%s_key_unique', $tableName);
        $plainIndexName  = sprintf('%s_key_index', $tableName);

        // Act
        $keyColumn = $this->getColumn($tableName, 'key');
        $indexes   = $this->getIndexes($tableName);

        // Assert
        $this->assertNotNull($keyColumn);
        $this->assertSame('NO', $keyColumn->Null, sprintf('%s.key must be NOT NULL', $tableName));
        $this->assertArrayHasKey($uniqueIndexName, $indexes);
        $this->assertSame(['key'], $indexes[$uniqueIndexName]['columns']);
        $this->assertTrue($indexes[$uniqueIndexName]['unique'], sprintf('%s must be unique', $uniqueIndexName));
        $this->assertArrayNotHasKey($plainIndexName, $indexes);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function keyTablesProvider(): array
    {
        return [
            'expansions'                          => ['expansions'],
            'game_server_regions'                 => ['game_server_regions'],
            'tag_categories'                      => ['tag_categories'],
            'dungeon_route_collection_categories' => ['dungeon_route_collection_categories'],
            'raid_markers'                        => ['raid_markers'],
            'published_states'                    => ['published_states'],
        ];
    }

    #[Test]
    #[DataProvider('legacyColumnsProvider')]
    public function schema_givenTheMigratedTable_hasNoLegacyColumnOrIndex(string $tableName, string $column, string $indexName, bool $unique): void
    {
        // Arrange

        // Act
        $legacyColumn = $this->getColumn($tableName, $column);
        $indexes      = $this->getIndexes($tableName);

        // Assert
        $this->assertNull($legacyColumn, sprintf('%s.%s must be dropped', $tableName, $column));
        $this->assertArrayNotHasKey($indexName, $indexes);
    }

    /**
     * @return array<string, array{string, string, string, bool}>
     */
    public static function legacyColumnsProvider(): array
    {
        return self::LEGACY_COLUMNS;
    }

    #[Test]
    #[DataProvider('translationKeyNameTablesProvider')]
    public function schema_givenATableWhoseNameIsATranslationKey_keepsNameWithoutItsIndex(string $tableName): void
    {
        // Arrange
        $indexName = sprintf('%s_name_index', $tableName);

        // Act
        $nameColumn = $this->getColumn($tableName, 'name');
        $indexes    = $this->getIndexes($tableName);

        // Assert
        $this->assertNotNull($nameColumn, sprintf('%s.name must stay', $tableName));
        $this->assertArrayNotHasKey($indexName, $indexes);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function translationKeyNameTablesProvider(): array
    {
        $tables = [];
        foreach (self::TRANSLATION_KEY_NAME_TABLES as $tableName) {
            $tables[$tableName] = [$tableName];
        }

        return $tables;
    }

    #[Test]
    public function down_givenTheMigratedSchema_restoresEveryLegacyColumnFilledFromKeyAndEveryOldIndex(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            // Act
            $migration->down();

            // Assert
            foreach (self::LEGACY_COLUMNS as [$tableName, $column, $indexName, $unique]) {
                $legacyColumn = $this->getColumn($tableName, $column);
                $this->assertNotNull($legacyColumn, sprintf('%s.%s must be restored', $tableName, $column));
                $this->assertSame('YES', $legacyColumn->Null, sprintf('%s.%s must come back nullable', $tableName, $column));

                $indexes = $this->getIndexes($tableName);
                $this->assertArrayHasKey($indexName, $indexes);
                $this->assertSame([$column], $indexes[$indexName]['columns']);
                $this->assertSame($unique, $indexes[$indexName]['unique'], sprintf('%s has the wrong uniqueness', $indexName));

                $rowCount = DB::table($tableName)->count();
                $this->assertGreaterThan(0, $rowCount, sprintf('%s has no seeded rows to backfill', $tableName));
                $this->assertSame($rowCount, DB::table($tableName)->whereColumn($column, 'key')->count(), sprintf('%s.%s must be backfilled from key', $tableName, $column));
            }

            foreach (self::TRANSLATION_KEY_NAME_TABLES as $tableName) {
                $this->assertArrayHasKey(sprintf('%s_name_index', $tableName), $this->getIndexes($tableName));
            }

            foreach (self::keyTablesProvider() as [$tableName]) {
                $indexes   = $this->getIndexes($tableName);
                $keyColumn = $this->getColumn($tableName, 'key');
                $this->assertNotNull($keyColumn);
                $this->assertSame('YES', $keyColumn->Null, sprintf('%s.key must come back nullable', $tableName));
                $this->assertArrayHasKey(sprintf('%s_key_index', $tableName), $indexes);
                $this->assertFalse($indexes[sprintf('%s_key_index', $tableName)]['unique']);
                $this->assertArrayNotHasKey(sprintf('%s_key_unique', $tableName), $indexes);
            }
        } finally {
            $migration->up();
        }
    }

    #[Test]
    public function up_givenARowWithoutAKey_throwsBeforeAlteringAnyTable(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);
        DB::statement('CREATE TEMPORARY TABLE `expansions` (`id` INT UNSIGNED NOT NULL, `key` VARCHAR(255) NULL)');

        try {
            DB::table('expansions')->insert(['id' => 1, 'key' => null]);

            // Assert
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('expansions has 1 row(s) without a key');

            // Act
            $migration->up();
        } finally {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `expansions`');
        }
    }

    #[Test]
    public function up_givenDuplicateKeys_throwsBeforeAlteringAnyTable(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);
        DB::statement('CREATE TEMPORARY TABLE `expansions` (`id` INT UNSIGNED NOT NULL, `key` VARCHAR(255) NULL)');

        try {
            DB::table('expansions')->insert([
                ['id' => 1, 'key' => 'duplicated'],
                ['id' => 2, 'key' => 'duplicated'],
            ]);

            // Assert
            $this->expectException(RuntimeException::class);
            $this->expectExceptionMessage('expansions has duplicate keys: duplicated');

            // Act
            $migration->up();
        } finally {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS `expansions`');
        }
    }

    private function getColumn(string $tableName, string $column): ?stdClass
    {
        return collect(DB::select(sprintf('SHOW COLUMNS FROM `%s`', $tableName)))
            ->firstWhere('Field', $column);
    }

    /**
     * @return array<string, array{columns: list<string>, unique: bool}>
     */
    private function getIndexes(string $tableName): array
    {
        $indexes = [];
        foreach (DB::select(sprintf('SHOW INDEX FROM `%s`', $tableName)) as $index) {
            $indexes[$index->Key_name]['columns'][] = $index->Column_name;
            $indexes[$index->Key_name]['unique']    = (int)$index->Non_unique === 0;
        }

        return $indexes;
    }
}
