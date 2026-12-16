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
     * Inserts the rows, skipping every (npc_id, spell_id) pair that already exists.
     *
     * @param  array<int, array{npc_id: int, spell_id: int}> $rows
     * @return int                                           The number of rows inserted
     */
    public function insertOrIgnore(array $rows): int;

    /**
     * Every NPC spell row with its spell, ordered by NPC, optionally for one NPC only.
     *
     * @return Collection<int, NpcSpell>
     */
    public function getAllWithSpell(?int $npcId = null): Collection;

    /**
     * Sets `hidden_for_npc` on the given rows, skipping every row an admin set by hand.
     *
     * @param  Collection<int, int> $npcSpellIds
     * @return int                  The number of rows changed
     */
    public function setHiddenForNpcUnlessManual(Collection $npcSpellIds, bool $hiddenForNpc): int;

    /**
     * Sets `hidden_for_npc` as an admin decision, which npc:hideduplicatespells never overrides.
     */
    public function setHiddenForNpcManually(NpcSpell $npcSpell, bool $hiddenForNpc): void;

    /**
     * The ids of the spells the NPC hides for itself.
     *
     * @return Collection<int, int>
     */
    public function getHiddenForNpcSpellIds(int $npcId): Collection;
}
