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
     * The enemies with the given ids, keyed by id, with their pack.
     *
     * @param  Collection<int, int>   $enemyIds
     * @return Collection<int, Enemy>
     */
    public function getByIdsWithEnemyPack(Collection $enemyIds): Collection;

    /**
     * The enemies of the given npcs in the mapping version that are on a floor and do not depend on the Teeming affix,
     * with their pack.
     *
     * @param  Collection<int, int>   $npcIds
     * @return Collection<int, Enemy>
     */
    public function getNonTeemingByNpcIdsWithEnemyPack(MappingVersion $mappingVersion, Collection $npcIds): Collection;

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
}
