<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiSource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonRoute')]
#[Group('AddAiManagedToDungeonRoutesTableMigration')]
final class AddAiManagedToDungeonRoutesTableTest extends PublicTestCase
{
    #[Test]
    public function up_givenMcpCreatedRouteAndItsCloneAndDraft_marksOnlyTheMcpCreatedRouteAiManaged(): void
    {
        // Arrange
        $mcpRoute = DungeonRoute::factory()->create(['ai_source' => DungeonRouteAiSource::Claude]);
        $clone    = DungeonRoute::factory()->create([
            'ai_source' => DungeonRouteAiSource::Claude,
            'clone_of'  => $mcpRoute->public_key,
        ]);
        $draft = DungeonRoute::factory()->create([
            'ai_source'                   => DungeonRouteAiSource::Claude,
            'upgrade_of_dungeon_route_id' => $mcpRoute->id,
        ]);
        $handMadeRoute = DungeonRoute::factory()->create(['ai_source' => null]);
        $dungeonRoutes = [$draft, $clone, $mcpRoute, $handMadeRoute];

        try {
            // Act
            (require base_path('database/migrations/2026_12_01_000001_add_ai_managed_to_dungeon_routes_table.php'))->up();

            // Assert
            $this->assertTrue($mcpRoute->fresh()->isManagedByAi());
            $this->assertFalse($clone->fresh()->isManagedByAi());
            $this->assertFalse($draft->fresh()->isManagedByAi());
            $this->assertFalse($handMadeRoute->fresh()->isManagedByAi());
        } finally {
            foreach ($dungeonRoutes as $dungeonRoute) {
                $dungeonRoute->fresh()?->delete();
            }
        }
    }

    #[Test]
    public function up_givenRouteWithOnlyAnAiProvider_marksItAiManagedButNotItsClone(): void
    {
        if (!Schema::hasColumn('dungeon_routes', 'ai_provider')) {
            $this->markTestSkipped('dungeon_routes.ai_provider does not exist in this schema yet');
        }

        // Arrange
        $mcpRoute      = DungeonRoute::factory()->create(['ai_source' => null]);
        $clone         = DungeonRoute::factory()->create(['ai_source' => null, 'clone_of' => $mcpRoute->public_key]);
        $handMadeRoute = DungeonRoute::factory()->create(['ai_source' => null]);
        DB::table('dungeon_routes')->whereIn('id', [$mcpRoute->id, $clone->id])->update(['ai_provider' => 'anthropic']);
        $dungeonRoutes = [$clone, $mcpRoute, $handMadeRoute];

        try {
            // Act
            (require base_path('database/migrations/2026_12_01_000001_add_ai_managed_to_dungeon_routes_table.php'))->up();

            // Assert
            $this->assertTrue($mcpRoute->fresh()->isManagedByAi());
            $this->assertFalse($clone->fresh()->isManagedByAi());
            $this->assertFalse($handMadeRoute->fresh()->isManagedByAi());
        } finally {
            foreach ($dungeonRoutes as $dungeonRoute) {
                $dungeonRoute->fresh()?->delete();
            }
        }
    }
}
