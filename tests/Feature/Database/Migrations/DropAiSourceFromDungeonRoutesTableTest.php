<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Each test adds dungeon_routes.ai_source to the migrated test schema for its own duration and drops it again
 * afterwards.
 */
#[Group('Migrations')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DropAiSourceFromDungeonRoutesTableTest extends PublicTestCase
{
    private const string MIGRATION = 'migrations/2026_12_14_000000_drop_ai_source_from_dungeon_routes_table.php';

    protected function setUp(): void
    {
        parent::setUp();

        if (!Schema::hasColumn('dungeon_routes', 'ai_source')) {
            Schema::table('dungeon_routes', function (Blueprint $table) {
                $table->string('ai_source', 16)->nullable()->after('published_state_id');
            });
        }
    }

    protected function tearDown(): void
    {
        if (Schema::hasColumn('dungeon_routes', 'ai_source')) {
            Schema::table('dungeon_routes', function (Blueprint $table) {
                $table->dropColumn('ai_source');
            });
        }

        parent::tearDown();
    }

    #[Test]
    public function up_givenRoutesWithAnAiSource_backfillsTheMatchingProvider(): void
    {
        // Arrange
        $dungeonRoutes = [];

        try {
            $dungeonRoutes = [
                'claude' => $this->createRoute(['ai_source' => 'claude']),
                'codex'  => $this->createRoute(['ai_source' => 'codex']),
                'other'  => $this->createRoute(['ai_source' => 'other']),
                'none'   => $this->createRoute(['ai_source' => null]),
                'kept'   => $this->createRoute(['ai_source' => 'claude', 'ai_provider' => 'openai']),
            ];

            // Act
            $this->runUp();

            // Assert
            $this->assertSame(
                ['claude' => 'anthropic', 'codex' => 'openai', 'other' => 'unknown', 'none' => null, 'kept' => 'openai'],
                $this->rawValues($dungeonRoutes, 'ai_provider'),
            );
        } finally {
            $this->deleteRoutes($dungeonRoutes);
        }
    }

    #[Test]
    public function up_givenCopiesOfAnAiProviderRoute_copiesItsProviderAndModelOntoCopiesWithAClientName(): void
    {
        // Arrange
        $dungeonRoutes = [];

        try {
            $dungeonRoutes['source']       = $source = $this->createRoute(['ai_client_name' => 'Claude Code', 'ai_provider' => 'anthropic', 'ai_model' => 'claude-test']);
            $dungeonRoutes['clone']        = $this->createRoute(['ai_client_name' => 'Claude Code', 'clone_of' => $source->public_key]);
            $dungeonRoutes['draft']        = $this->createRoute(['ai_client_name' => 'Claude Code', 'upgrade_of_dungeon_route_id' => $source->id]);
            $dungeonRoutes['websiteClone'] = $this->createRoute(['clone_of' => $source->public_key]);
            $dungeonRoutes['ownProvider']  = $this->createRoute(['ai_client_name' => 'Codex', 'ai_provider' => 'openai', 'clone_of' => $source->public_key]);
            $dungeonRoutes['human']        = $human = $this->createRoute([]);
            $dungeonRoutes['cloneOfHuman'] = $this->createRoute(['ai_client_name' => 'Claude Code', 'clone_of' => $human->public_key]);

            // Act
            $this->runUp();

            // Assert
            $this->assertSame(
                ['source' => 'anthropic', 'clone' => 'anthropic', 'draft' => 'anthropic', 'websiteClone' => null, 'ownProvider' => 'openai', 'human' => null, 'cloneOfHuman' => null],
                $this->rawValues($dungeonRoutes, 'ai_provider'),
            );
            $this->assertSame(
                ['source' => 'claude-test', 'clone' => 'claude-test', 'draft' => 'claude-test', 'websiteClone' => null, 'ownProvider' => null, 'human' => null, 'cloneOfHuman' => null],
                $this->rawValues($dungeonRoutes, 'ai_model'),
            );
        } finally {
            $this->deleteRoutes($dungeonRoutes);
        }
    }

    #[Test]
    public function up_givenTheAiSourceColumn_dropsIt(): void
    {
        // Act
        $this->runUp();

        // Assert
        $this->assertFalse(Schema::hasColumn('dungeon_routes', 'ai_source'));
    }

    #[Test]
    public function down_givenTheDroppedColumn_restoresItAsANullableString16AfterPublishedStateId(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);
        Schema::table('dungeon_routes', function (Blueprint $table) {
            $table->dropColumn('ai_source');
        });

        // Act
        $migration->down();

        // Assert
        $columns  = array_values(array_map(static fn(object $column) => (array)$column, DB::select('SHOW COLUMNS FROM dungeon_routes')));
        $names    = array_column($columns, 'Field');
        $position = array_search('ai_source', $names, true);
        $this->assertIsInt($position);
        $this->assertSame('published_state_id', $names[$position - 1]);
        $this->assertSame('varchar(16)', $columns[$position]['Type']);
        $this->assertSame('YES', $columns[$position]['Null']);
        $this->assertNull($columns[$position]['Default']);
    }

    private function runUp(): void
    {
        (require database_path(self::MIGRATION))->up();
    }

    /**
     * @param array<string, mixed> $columns
     */
    private function createRoute(array $columns): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create();
        DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update(array_merge([
            'ai_source'      => null,
            'ai_client_name' => null,
            'ai_provider'    => null,
            'ai_model'       => null,
        ], $columns));

        return $dungeonRoute->refresh();
    }

    /**
     * @param  array<string, DungeonRoute> $dungeonRoutes
     * @return array<string, mixed>
     */
    private function rawValues(array $dungeonRoutes, string $column): array
    {
        return array_map(
            static fn(DungeonRoute $dungeonRoute) => DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->value($column),
            $dungeonRoutes,
        );
    }

    /**
     * @param array<string, DungeonRoute> $dungeonRoutes
     */
    private function deleteRoutes(array $dungeonRoutes): void
    {
        DungeonRoute::query()->whereKey(array_map(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->id, $dungeonRoutes))->delete();
    }
}
