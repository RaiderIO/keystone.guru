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
     * The other dungeon that has most of the given NPCs. The result carries only `dungeon_id` and, as `npc_count`, how
     * many of the NPCs occur in it.
     *
     * @param array<int, int> $npcIds
     */
    public function findOtherDungeonWithMostNpcs(Dungeon $dungeon, array $npcIds): ?NpcDungeon;

    /**
     * Link an NPC to a dungeon, unless the link exists already.
     */
    public function firstOrCreateLink(int $npcId, int $dungeonId): NpcDungeon;
}
