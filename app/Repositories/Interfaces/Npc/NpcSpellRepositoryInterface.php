<?php

namespace App\Repositories\Interfaces\Npc;

use App\Models\Npc\NpcSpell;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * @method NpcSpell                  create(array<string, mixed> $attributes)
 * @method NpcSpell|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcSpell                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method NpcSpell                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                      save(NpcSpell $model)
 * @method bool                      update(NpcSpell $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                      delete(NpcSpell $model)
 * @method Collection<int, NpcSpell> all()
 * @method bool                      exists(array<int, string> $columns)
 */
interface NpcSpellRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * The distinct ids of every spell cast by the given NPCs.
     *
     * @param  Collection<int, int> $npcIds
     * @return Collection<int, int>
     */
    public function getSpellIdsByNpcIds(Collection $npcIds): Collection;

    /**
     * @return array<int, array<int, int>> The ids of the NPCs that have the spell, keyed by spell id
     */
    public function getNpcIdsBySpellId(): array;

    /**
     * Inserts the rows, skipping every (npc_id, spell_id) pair that already exists.
     *
     * @param  array<int, array{npc_id: int, spell_id: int}> $rows
     * @return int                                           The number of rows inserted
     */
    public function insertOrIgnore(array $rows): int;

    /**
     * Deletes every row of the given spells, whatever the NPC.
     *
     * @param  array<int, int> $spellIds
     * @return int             The number of rows deleted
     */
    public function deleteBySpellIds(array $spellIds): int;

    /**
     * Re-point every spell row from one NPC id to another. A spell the new id already has keeps its row there, and
     * the old id's row goes.
     *
     * @return int The number of rows updated
     */
    public function updateNpcId(int $oldNpcId, int $newNpcId): int;
}
