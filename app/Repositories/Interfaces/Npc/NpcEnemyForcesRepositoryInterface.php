<?php

namespace App\Repositories\Interfaces\Npc;

use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcEnemyForces;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method NpcEnemyForces                  create(array<string, mixed> $attributes)
 * @method NpcEnemyForces|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcEnemyForces                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcEnemyForces                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                            save(NpcEnemyForces $model)
 * @method bool                            update(NpcEnemyForces $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                            delete(NpcEnemyForces $model)
 * @method Collection<int, NpcEnemyForces> all()
 * @method bool                            exists(array<int, string> $columns)
 */
interface NpcEnemyForcesRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Re-point every enemy forces row from one NPC id to another.
     *
     * @return int The number of rows updated
     */
    public function updateNpcId(int $oldNpcId, int $newNpcId): int;

    public function findByMappingVersionAndNpcId(MappingVersion $mappingVersion, int $npcId): ?NpcEnemyForces;

    /**
     * The enemy forces of the mapping version, optionally only of the given NPCs, keyed by NPC id.
     *
     * @param  Collection<int, int>|null       $npcIds
     * @return Collection<int, NpcEnemyForces>
     */
    public function getByMappingVersionKeyedByNpcId(MappingVersion $mappingVersion, ?Collection $npcIds = null): Collection;

    /**
     * The npcs worth any enemy forces in the mapping version.
     *
     * @return Collection<int, int>
     */
    public function getNonZeroNpcIds(MappingVersion $mappingVersion): Collection;

    /**
     * Only the mapping version id and npc id of every npc worth any enemy forces in the given mapping versions.
     *
     * @param  Collection<int, int>            $mappingVersionIds
     * @return Collection<int, NpcEnemyForces>
     */
    public function getNonZeroByMappingVersionIds(Collection $mappingVersionIds): Collection;
}
