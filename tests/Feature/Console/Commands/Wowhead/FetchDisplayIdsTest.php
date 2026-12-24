<?php

namespace Tests\Feature\Console\Commands\Wowhead;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Service\Wowhead\WowheadServiceInterface;
use Exception;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Wowhead')]
#[Group(Tier::FULL)]
final class FetchDisplayIdsTest extends PublicTestCase
{
    private const string DUNGEON_KEY            = 'fetch_display_ids_test';
    private const int    NPC_WITHOUT_DISPLAY_ID = 961380011;
    private const int    NPC_WITH_DISPLAY_ID    = 961380012;

    #[Test]
    public function handle_givenNpcsWithAndWithoutDisplayId_returnsDisplayIdSetOnlyOnTheMissingOne(): void
    {
        // Arrange
        [$dungeon, $mappingVersion, $gameVersion] = $this->createDungeonWithMappingVersion();

        try {
            $this->createNpc($dungeon, self::NPC_WITHOUT_DISPLAY_ID, null);
            $npcWithDisplayId = $this->createNpc($dungeon, self::NPC_WITH_DISPLAY_ID, 777);

            $wowheadService = $this->createMockPublic(WowheadServiceInterface::class);
            $wowheadService->expects($this->once())
                ->method('getNpcDisplayId')
                ->with(
                    $this->callback(static fn(GameVersion $passed): bool => $passed->id === $gameVersion->id),
                    $this->callback(static fn(Npc $passed): bool => $passed->id === self::NPC_WITHOUT_DISPLAY_ID),
                )
                ->willReturn(4242);
            $this->app->instance(WowheadServiceInterface::class, $wowheadService);

            // Act
            $this->artisan('wowhead:fetchdisplayids', ['dungeon' => self::DUNGEON_KEY])
                ->expectsOutputToContain(sprintf('Skipping already set display ID for %s (%d)', $npcWithDisplayId->name, $npcWithDisplayId->id))
                ->expectsOutput('- 4242')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(4242, Npc::query()->findOrFail(self::NPC_WITHOUT_DISPLAY_ID)->display_id);
            $this->assertSame(777, Npc::query()->findOrFail(self::NPC_WITH_DISPLAY_ID)->display_id);
        } finally {
            $this->cleanUp($dungeon, $mappingVersion);
        }
    }

    #[Test]
    public function handle_givenWowheadKnowsNoDisplayId_returnsWarningAndLeavesItEmpty(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->createDungeonWithMappingVersion();

        try {
            $this->createNpc($dungeon, self::NPC_WITHOUT_DISPLAY_ID, null);

            $wowheadService = $this->createStubPublic(WowheadServiceInterface::class);
            $wowheadService->method('getNpcDisplayId')->willReturn(null);
            $this->app->instance(WowheadServiceInterface::class, $wowheadService);

            // Act
            $this->artisan('wowhead:fetchdisplayids', ['dungeon' => self::DUNGEON_KEY])
                ->expectsOutput('- Unable to find display ID for npc! Is the game version correct?')
                ->assertExitCode(0);

            // Assert
            $this->assertNull(Npc::query()->findOrFail(self::NPC_WITHOUT_DISPLAY_ID)->display_id);
        } finally {
            $this->cleanUp($dungeon, $mappingVersion);
        }
    }

    #[Test]
    public function handle_givenUnknownDungeon_returnsException(): void
    {
        // Arrange
        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Unable to find dungeon!');

        // Act
        $this->artisan('wowhead:fetchdisplayids', ['dungeon' => 'fetch_display_ids_does_not_exist'])->run();
    }

    /**
     * @return array{Dungeon, MappingVersion, GameVersion}
     */
    private function createDungeonWithMappingVersion(): array
    {
        $dungeon = Dungeon::create([
            'expansion_id'     => Expansion::ALL[Expansion::EXPANSION_CLASSIC],
            'active'           => 0,
            'speedrun_enabled' => false,
            'zone_id'          => 0,
            'map_id'           => 0,
            'mdt_id'           => 0,
            'name'             => sprintf('dungeons.%s.name', self::DUNGEON_KEY),
            'key'              => self::DUNGEON_KEY,
            'slug'             => self::DUNGEON_KEY,
        ]);

        $gameVersion    = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $mappingVersion = MappingVersion::create([
            'dungeon_id'            => $dungeon->id,
            'game_version_id'       => $gameVersion->id,
            'version'               => 1,
            'enemy_forces_required' => 0,
            'timer_max_seconds'     => 0,
        ]);

        return [$dungeon, $mappingVersion, $gameVersion];
    }

    private function createNpc(Dungeon $dungeon, int $id, ?int $displayId): Npc
    {
        $npc = Npc::create([
            'id'                => $id,
            'display_id'        => $displayId,
            'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL],
            'name'              => sprintf('Fetch display ids test npc %d', $id),
            'dangerous'         => false,
            'truesight'         => false,
        ]);
        NpcDungeon::create(['npc_id' => $id, 'dungeon_id' => $dungeon->id]);

        return $npc;
    }

    private function cleanUp(Dungeon $dungeon, MappingVersion $mappingVersion): void
    {
        $npcIds = [self::NPC_WITHOUT_DISPLAY_ID, self::NPC_WITH_DISPLAY_ID];
        NpcDungeon::query()->whereIn('npc_id', $npcIds)->delete();
        Npc::query()->whereKey($npcIds)->delete();
        $mappingVersion->delete();
        Dungeon::query()->whereKey($dungeon->id)->delete();
    }
}
