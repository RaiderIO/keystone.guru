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
     * Calls the callback with the NPC spell rows of up to $npcsPerChunk NPCs at a time, each row with the spell
     * columns the duplicate detection reads.
     *
     * @param array<int, int>                           $npcIds   Only these NPCs; every NPC when empty
     * @param callable(Collection<int, NpcSpell>): void $callback
     */
    public function eachNpcChunkWithSpell(array $npcIds, int $npcsPerChunk, callable $callback): void;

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
     * Moves the old NPC id's rows, with their visibility flags, to the new id. Where the new id already has a row for
     * the same spell, that row stays and the old one is deleted.
     *
     * @return int The number of rows moved
     */
    public function updateNpcId(int $oldNpcId, int $newNpcId): int;
}
