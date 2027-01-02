<?php

namespace App\Repositories\Interfaces;

use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method Enemy                  create(array<string, mixed> $attributes)
 * @method Enemy|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method Enemy                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method Enemy                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                   save(Enemy $model)
 * @method bool                   update(Enemy $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                   delete(Enemy $model)
 * @method Collection<int, Enemy> all()
 * @method bool                   exists(array<string, mixed> $columns)
 */
interface EnemyRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @param  MappingVersion         $mappingVersion
     * @return Collection<int, Enemy>
     */
    public function getAvailableEnemiesForDungeonRouteBuilder(MappingVersion $mappingVersion): Collection;

    /**
     * Re-point every enemy from one NPC id to another.
     *
     * @return int The number of enemies updated
     */
    public function updateNpcId(int $oldNpcId, int $newNpcId): int;

    /**
     * Whether any enemy of the mapping version only exists on a specific dungeon difficulty (e.g. 25-man).
     */
    public function hasDungeonDifficultyEnemies(MappingVersion $mappingVersion): bool;

    /**
     * The npc_ids of every boss and final boss mapped in each of the given mapping versions.
     *
     * @param  array<int, int>                  $mappingVersionIds
     * @return Collection<int, array<int, int>> mapping_version_id => npc_ids
     */
    public function getBossNpcIdsPerMappingVersion(array $mappingVersionIds): Collection;

    /**
     * How many enemies each of the given mapping versions has on its own dungeon's floors, how many of those have no
     * NPC and how many only appear with the Teeming affix; a mapping version without enemies is left out.
     *
     * @param  Collection<int, int>                                                            $mappingVersionIds
     * @return Collection<int, array{total: int, without_npc: int, only_visible_teeming: int}> By mapping version id
     */
    public function getAssignmentCountsPerMappingVersion(Collection $mappingVersionIds): Collection;
}
