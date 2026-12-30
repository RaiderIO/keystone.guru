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

    /**
     * Sets the enemy forces of one NPC in one mapping version; its teeming enemy forces stay as they are.
     *
     * @return int The number of rows updated
     */
    public function updateEnemyForces(int $mappingVersionId, int $npcId, int $enemyForces): int;

    /**
     * @return Collection<int, int> The enemy forces of the mapping version, keyed by NPC id
     */
    public function getEnemyForcesByNpcId(int $mappingVersionId): Collection;

    public function findByMappingVersionAndNpcId(MappingVersion $mappingVersion, int $npcId): ?NpcEnemyForces;

    /**
     * The enemy forces of the mapping version, optionally only of the given NPCs, keyed by NPC id.
     *
     * @param  Collection<int, int>|null       $npcIds
     * @return Collection<int, NpcEnemyForces>
     */
    public function getByMappingVersionKeyedByNpcId(MappingVersion $mappingVersion, ?Collection $npcIds = null): Collection;
}
