<?php

namespace Tests\Feature\Console\Commands\Mapping;

use App\Models\Dungeon;
use App\Models\EnemyPack;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('Mapping')]
#[Group(Tier::FULL)]
final class AssignPackGroupsTest extends TestCase
{
    private const string DUNGEON_KEY       = 'assign_pack_groups_test';
    private const string OTHER_DUNGEON_KEY = 'assign_pack_groups_other_test';

    #[Test]
    public function handle_givenDungeonOption_returnsPacksNumberedPerMappingVersionAndOtherDungeonsUntouched(): void
    {
        // Arrange
        $dungeon      = $this->createDungeon(self::DUNGEON_KEY);
        $otherDungeon = $this->createDungeon(self::OTHER_DUNGEON_KEY);

        /** @var array<int, MappingVersion> $mappingVersions */
        $mappingVersions = [];

        try {
            $mappingVersions[] = $firstMappingVersion = $this->createMappingVersion($dungeon, GameVersion::GAME_VERSION_RETAIL);
            $mappingVersions[] = $secondMappingVersion = $this->createMappingVersion($dungeon, GameVersion::GAME_VERSION_CLASSIC_ERA);
            $mappingVersions[] = $otherMappingVersion = $this->createMappingVersion($otherDungeon, GameVersion::GAME_VERSION_RETAIL);

            $firstPacks = [
                $this->createEnemyPack($firstMappingVersion, 7),
                $this->createEnemyPack($firstMappingVersion, 7),
                $this->createEnemyPack($firstMappingVersion, 0),
            ];
            $secondPack = $this->createEnemyPack($secondMappingVersion, 5);
            $otherPack  = $this->createEnemyPack($otherMappingVersion, 42);

            // Act
            $this->artisan('mapping:assignpackgroups', ['--dungeon' => self::DUNGEON_KEY])
                ->expectsOutput('Assigned groups to 4 packs')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(
                [1, 2, 3],
                array_map(static fn(EnemyPack $enemyPack): int => $enemyPack->refresh()->group, $firstPacks),
            );
            $this->assertSame(1, $secondPack->refresh()->group);
            $this->assertSame(42, $otherPack->refresh()->group);
        } finally {
            foreach ($mappingVersions as $mappingVersion) {
                $mappingVersion->delete();
            }
            Dungeon::query()->whereKey([$dungeon->id, $otherDungeon->id])->delete();
        }
    }

    private function createDungeon(string $key): Dungeon
    {
        return Dungeon::create([
            'expansion_id'     => Expansion::ALL[Expansion::EXPANSION_CLASSIC],
            'active'           => 0,
            'speedrun_enabled' => false,
            'zone_id'          => 0,
            'map_id'           => 0,
            'mdt_id'           => 0,
            'name'             => sprintf('dungeons.%s.name', $key),
            'key'              => $key,
            'slug'             => $key,
        ]);
    }

    private function createMappingVersion(Dungeon $dungeon, string $gameVersionKey): MappingVersion
    {
        return MappingVersion::create([
            'dungeon_id'            => $dungeon->id,
            'game_version_id'       => GameVersion::query()->where('key', $gameVersionKey)->firstOrFail()->id,
            'version'               => 1,
            'enemy_forces_required' => 0,
            'timer_max_seconds'     => 0,
        ]);
    }

    private function createEnemyPack(MappingVersion $mappingVersion, int $group): EnemyPack
    {
        return EnemyPack::create([
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => 0,
            'group'              => $group,
            'teeming'            => null,
            'faction'            => MapObjectFaction::Any,
            'label'              => 'pack',
        ]);
    }
}
