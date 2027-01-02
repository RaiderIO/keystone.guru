<?php

namespace App\Repositories\Interfaces\Npc;

use App\Models\Dungeon;
use App\Models\Npc\NpcDungeon;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method NpcDungeon                  create(array<string, mixed> $attributes)
 * @method NpcDungeon|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcDungeon                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcDungeon                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                        save(NpcDungeon $model)
 * @method bool                        update(NpcDungeon $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                        delete(NpcDungeon $model)
 * @method Collection<int, NpcDungeon> all()
 * @method bool                        exists(array<int, string> $columns)
 */
interface NpcDungeonRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The ids of every NPC that occurs in the given dungeon.
     *
     * @return Collection<int, int>
     */
    public function getNpcIdsByDungeon(Dungeon $dungeon): Collection;

    /**
     * Link an NPC to a dungeon, unless the link exists already.
     */
    public function firstOrCreateLink(int $npcId, int $dungeonId): NpcDungeon;

    /**
     * How many NPCs that are not a boss occur in each dungeon; a dungeon without any is left out.
     *
     * @return Collection<int, int> dungeon id => count
     */
    public function getNonBossNpcCounts(): Collection;

    /**
     * As {@see self::getNonBossNpcCounts()}, of only the NPCs whose enemy forces are unknown: they have none on any
     * mapping version, or the newest mapping version that lists them has -1.
     *
     * @return Collection<int, int> dungeon id => count
     */
    public function getNonBossNpcCountsWithoutEnemyForces(): Collection;
}
