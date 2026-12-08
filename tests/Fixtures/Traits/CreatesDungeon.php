<?php

namespace Tests\Fixtures\Traits;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use Database\Factories\FloorFactory;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCase;

/**
 * A dungeon of the test's own, for a test that needs one in a state the seed does not promise: inactive, without
 * seasons, without enemies on its mapping version, on a given expansion. The seed does promise active dungeons with
 * enemies - use {@see ProvidesDungeon::findDungeon()} for those.
 *
 * Everything created here is deleted again when the test's application is torn down.
 *
 * @mixin TestCase
 */
trait CreatesDungeon
{
    /** @var array<int, Dungeon> */
    private array $createdDungeons = [];

    /**
     * @param array<string, mixed> $attributes               Any `dungeons` column. Defaults to an inactive Mythic+ dungeon on the first active expansion.
     * @param bool                 $withMappingVersion       Give it a current (empty) mapping version on the default game version.
     * @param bool                 $withDefaultFloor         Give it one fully configured default floor, which every map page needs.
     * @param array<string, mixed> $mappingVersionAttributes Any `mapping_versions` column, merged over the defaults. Ignored without a mapping version.
     */
    protected function createDungeon(
        array $attributes = [],
        bool  $withMappingVersion = true,
        bool  $withDefaultFloor = true,
        array $mappingVersionAttributes = [],
    ): Dungeon {
        if ($this->createdDungeons === []) {
            $this->beforeApplicationDestroyed(fn() => $this->deleteCreatedDungeons());
        }

        $key = sprintf('test_dungeon_%s', uniqid());
        // Combat logs resolve a dungeon by map id, so it must not collide with a seeded one
        $mapId = max(9_000_000, (int)Dungeon::query()->max('map_id') + 1);

        $dungeon = Dungeon::create(array_merge([
            'expansion_id'      => Expansion::query()->where('active', 1)->firstOrFail()->id,
            'active'            => false,
            'zone_id'           => $mapId,
            'map_id'            => $mapId,
            'challenge_mode_id' => $mapId,
            'name'              => 'Test Dungeon',
            'key'               => $key,
            'slug'              => $key,
        ], $attributes));

        $this->createdDungeons[] = $dungeon;

        if ($withDefaultFloor) {
            FloorFactory::new()->create([
                'dungeon_id' => $dungeon->id,
                'index'      => 1,
                'name'       => 'Test Floor',
                'default'    => true,
            ]);
        }

        if ($withMappingVersion) {
            MappingVersion::create(array_merge([
                'game_version_id'                 => GameVersion::getDefaultGameVersion()->id,
                'dungeon_id'                      => $dungeon->id,
                'version'                         => 1,
                'enemy_forces_required'           => 100,
                'enemy_forces_required_teeming'   => null,
                'enemy_forces_shrouded'           => 0,
                'enemy_forces_shrouded_zul_gamux' => 0,
                'timer_max_seconds'               => 1800,
                'facade_enabled'                  => false,
                'mdt_mapping_hash'                => null,
                'mdt_changes_pending'             => false,
            ], $mappingVersionAttributes));
        }

        return $dungeon;
    }

    /**
     * A second, empty mapping version for a dungeon made by {@see createDungeon()}, on another game version, so the
     * dungeon is mapped in several. Deleted with the dungeon.
     */
    protected function createMappingVersionForGameVersion(Dungeon $dungeon, GameVersion $gameVersion): MappingVersion
    {
        $mappingVersion = MappingVersion::create([
            'game_version_id'                 => $gameVersion->id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => 1,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
            'mdt_mapping_hash'                => null,
            'mdt_changes_pending'             => false,
        ]);

        $dungeon->unsetRelation('mappingVersions');

        return $mappingVersion;
    }

    /**
     * Runs on teardown by itself; call it directly only when the dungeon must be gone before the test ends.
     */
    protected function deleteCreatedDungeons(): void
    {
        foreach ($this->createdDungeons as $dungeon) {
            // Through the models on purpose: MappingVersion::deleting removes whatever the test hung off the version
            // One at a time: a model of a multi-row result may not lazy-load what MappingVersion::deleting walks
            foreach ($dungeon->mappingVersions()->pluck('id') as $mappingVersionId) {
                MappingVersion::findOrFail((int)$mappingVersionId)->delete();
            }
            foreach ($dungeon->floors()->get() as $floor) {
                $floor->delete();
            }

            // Dungeon::boot() refuses `deleting`, so only the query builder can remove the row
            Dungeon::query()->whereKey($dungeon->id)->delete();
        }

        $this->createdDungeons = [];
    }
}
