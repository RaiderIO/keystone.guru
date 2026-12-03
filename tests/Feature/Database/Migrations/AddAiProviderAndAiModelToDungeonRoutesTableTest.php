<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * Runs up() again on the already-migrated schema: the columns exist, so only the backfill runs, and it only touches
 * routes without a provider - the fixtures - leaving every other route's attribution alone.
 */
#[Group('DungeonRoute')]
#[Group('AddAiProviderAndAiModelToDungeonRoutesTableMigration')]
final class AddAiProviderAndAiModelToDungeonRoutesTableTest extends PublicTestCase
{
    private const string MIGRATION = 'database/migrations/2026_12_01_000000_add_ai_provider_and_ai_model_to_dungeon_routes_table.php';

    #[Test]
    public function up_givenRoutesWithAnAiSource_backfillsTheMatchingProvider(): void
    {
        // Arrange
        $dungeonRoutes = [
            'claude' => $this->createRouteWithAiSource('claude'),
            'codex'  => $this->createRouteWithAiSource('codex'),
            'other'  => $this->createRouteWithAiSource('other'),
            'none'   => $this->createRouteWithAiSource(null),
            'kept'   => $this->createRouteWithAiSource('claude', DungeonRouteAiProvider::OpenAi),
        ];

        try {
            // Act
            $this->rerunMigration();

            // Assert
            $this->assertSame(
                ['claude' => 'anthropic', 'codex' => 'openai', 'other' => 'unknown', 'none' => null, 'kept' => 'openai'],
                array_map(static fn(DungeonRoute $dungeonRoute) => DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->value('ai_provider'), $dungeonRoutes),
            );
        } finally {
            DungeonRoute::query()->whereKey(array_map(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->id, $dungeonRoutes))->delete();
        }
    }

    private function createRouteWithAiSource(?string $aiSource, ?DungeonRouteAiProvider $aiProvider = null): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create(['ai_provider' => $aiProvider]);
        DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update(['ai_source' => $aiSource]);

        return $dungeonRoute;
    }

    private function rerunMigration(): void
    {
        (require base_path(self::MIGRATION))->up();
    }
}
