<?php

namespace Tests\Feature\Console\Commands\Wowhead;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcHealth;
use App\Service\Wowhead\WowheadServiceInterface;
use Exception;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Wowhead')]
#[Group(Tier::FULL)]
final class FetchHealthTest extends PublicTestCase
{
    private const string DUNGEON_KEY        = 'fetch_health_test';
    private const int    NPC_WITHOUT_HEALTH = 961380001;
    private const int    NPC_WITH_HEALTH    = 961380002;

    #[Test]
    public function handle_givenNpcsWithAndWithoutHealth_returnsHealthStoredOnlyForTheMissingOne(): void
    {
        // Arrange
        [$dungeon, $mappingVersion, $gameVersion] = $this->createDungeonWithMappingVersion();

        try {
            $npcWithoutHealth = $this->createNpc($dungeon, self::NPC_WITHOUT_HEALTH);
            $npcWithHealth    = $this->createNpc($dungeon, self::NPC_WITH_HEALTH);
            NpcHealth::create(['npc_id' => $npcWithHealth->id, 'game_version_id' => $gameVersion->id, 'health' => 500]);

            $wowheadService = $this->createMockPublic(WowheadServiceInterface::class);
            $wowheadService->expects($this->once())
                ->method('getNpcHealth')
                ->with(
                    $this->callback(static fn(GameVersion $passed): bool => $passed->id === $gameVersion->id),
                    $this->callback(static fn(Npc $passed): bool => $passed->id === self::NPC_WITHOUT_HEALTH),
                )
                ->willReturn(123456);
            $this->app->instance(WowheadServiceInterface::class, $wowheadService);

            // Act
            $this->artisan('wowhead:fetchhealth', ['dungeon' => self::DUNGEON_KEY])
                ->expectsOutputToContain(sprintf('Skipping already set health for %s (%d)', $npcWithHealth->name, $npcWithHealth->id))
                ->expectsOutput('- 123456')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(
                [123456],
                NpcHealth::query()->where('npc_id', self::NPC_WITHOUT_HEALTH)->where('game_version_id', $gameVersion->id)->pluck('health')->all(),
            );
            $this->assertSame(
                [500],
                NpcHealth::query()->where('npc_id', self::NPC_WITH_HEALTH)->pluck('health')->all(),
            );
        } finally {
            $this->cleanUp($dungeon, $mappingVersion);
        }
    }

    #[Test]
    public function handle_givenWowheadKnowsNoHealth_returnsWarningAndStoresNothing(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->createDungeonWithMappingVersion();

        try {
            $this->createNpc($dungeon, self::NPC_WITHOUT_HEALTH);

            $wowheadService = $this->createStubPublic(WowheadServiceInterface::class);
            $wowheadService->method('getNpcHealth')->willReturn(null);
            $this->app->instance(WowheadServiceInterface::class, $wowheadService);

            // Act
            $this->artisan('wowhead:fetchhealth', ['dungeon' => self::DUNGEON_KEY])
                ->expectsOutput('- Unable to find health for npc!')
                ->assertExitCode(0);

            // Assert
            $this->assertFalse(NpcHealth::query()->where('npc_id', self::NPC_WITHOUT_HEALTH)->exists());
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
        $this->artisan('wowhead:fetchhealth', ['dungeon' => 'fetch_health_does_not_exist'])->run();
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

    private function createNpc(Dungeon $dungeon, int $id): Npc
    {
        $npc = Npc::create([
            'id'                => $id,
            'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL],
            'name'              => sprintf('Fetch health test npc %d', $id),
            'dangerous'         => false,
            'truesight'         => false,
        ]);
        NpcDungeon::create(['npc_id' => $id, 'dungeon_id' => $dungeon->id]);

        return $npc;
    }

    private function cleanUp(Dungeon $dungeon, MappingVersion $mappingVersion): void
    {
        $npcIds = [self::NPC_WITHOUT_HEALTH, self::NPC_WITH_HEALTH];
        NpcHealth::query()->whereIn('npc_id', $npcIds)->delete();
        NpcDungeon::query()->whereIn('npc_id', $npcIds)->delete();
        Npc::query()->whereKey($npcIds)->delete();
        $mappingVersion->delete();
        Dungeon::query()->whereKey($dungeon->id)->delete();
    }
}
