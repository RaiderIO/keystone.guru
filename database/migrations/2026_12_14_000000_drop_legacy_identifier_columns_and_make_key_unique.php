<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * @var array<string, array{column: string, length: int, after: string, index: string, unique: bool}> Table name => the legacy identifier column that `key` replaced
     */
    private const array LEGACY_COLUMNS = [
        'expansions'                          => ['column' => 'shortname', 'length' => 255, 'after' => 'name', 'index' => 'expansions_shortname_index', 'unique' => false],
        'game_server_regions'                 => ['column' => 'short', 'length' => 255, 'after' => 'key', 'index' => 'game_server_regions_short_index', 'unique' => false],
        'tag_categories'                      => ['column' => 'name', 'length' => 255, 'after' => 'key', 'index' => 'tag_categories_name_index', 'unique' => false],
        'dungeon_route_collection_categories' => ['column' => 'name', 'length' => 64, 'after' => 'key', 'index' => 'drc_categories_name_unique', 'unique' => true],
    ];

    /**
     * @var array<string, string> Table name => the index on the `name` column that stays, which is now a translation key
     */
    private const array NAME_INDEXES = [
        'raid_markers'     => 'raid_markers_name_index',
        'published_states' => 'published_states_name_index',
    ];

    private const array KEY_TABLES = [
        'expansions',
        'game_server_regions',
        'tag_categories',
        'dungeon_route_collection_categories',
        'raid_markers',
        'published_states',
    ];

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        // MySQL commits every ALTER on its own, so a bad row must stop the migration before the first one runs
        $this->assertKeysAreFilledAndUnique();

        foreach (self::LEGACY_COLUMNS as $tableName => ['column' => $column, 'index' => $index, 'unique' => $unique]) {
            Schema::table($tableName, function (Blueprint $table) use ($column, $index, $unique) {
                if ($unique) {
                    $table->dropUnique($index);
                } else {
                    $table->dropIndex($index);
                }

                $table->dropColumn($column);
            });
        }

        foreach (self::NAME_INDEXES as $tableName => $index) {
            Schema::table($tableName, function (Blueprint $table) use ($index) {
                $table->dropIndex($index);
            });
        }

        foreach (self::KEY_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropIndex(sprintf('%s_key_index', $tableName));
                $table->string('key')->nullable(false)->change();
                $table->unique('key', sprintf('%s_key_unique', $tableName));
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        foreach (self::KEY_TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($tableName) {
                $table->dropUnique(sprintf('%s_key_unique', $tableName));
                $table->string('key')->nullable()->change();
                $table->index('key', sprintf('%s_key_index', $tableName));
            });
        }

        foreach (self::NAME_INDEXES as $tableName => $index) {
            Schema::table($tableName, function (Blueprint $table) use ($index) {
                $table->index('name', $index);
            });
        }

        // Nullable: the seeders and ExpansionController insert rows without these columns
        foreach (self::LEGACY_COLUMNS as $tableName => ['column' => $column, 'length' => $length, 'after' => $after, 'index' => $index, 'unique' => $unique]) {
            Schema::table($tableName, function (Blueprint $table) use ($column, $length, $after) {
                $table->string($column, $length)->nullable()->after($after);
            });

            DB::table($tableName)->update([$column => DB::raw('`key`')]);

            Schema::table($tableName, function (Blueprint $table) use ($column, $index, $unique) {
                if ($unique) {
                    $table->unique($column, $index);
                } else {
                    $table->index($column, $index);
                }
            });
        }
    }

    private function assertKeysAreFilledAndUnique(): void
    {
        foreach (self::KEY_TABLES as $tableName) {
            $nullKeyCount = DB::table($tableName)->whereNull('key')->count();
            if ($nullKeyCount > 0) {
                throw new RuntimeException(sprintf('%s has %d row(s) without a key; seed the table before migrating', $tableName, $nullKeyCount));
            }

            $duplicateKeys = DB::table($tableName)
                ->select('key')
                ->groupBy('key')
                ->havingRaw('COUNT(*) > 1')
                ->pluck('key');
            if ($duplicateKeys->isNotEmpty()) {
                throw new RuntimeException(sprintf('%s has duplicate keys: %s', $tableName, $duplicateKeys->implode(', ')));
            }
        }
    }
};
