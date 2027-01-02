<?php

namespace App\Repositories\Database\Npc;

use App\Models\Npc\NpcSpell;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use Illuminate\Support\Collection;

class NpcSpellRepository extends DatabaseRepository implements NpcSpellRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(NpcSpell::class);
    }

    /**
     * @param  Collection<int, int> $npcIds
     * @return Collection<int, int>
     */
    public function getSpellIdsByNpcIds(Collection $npcIds): Collection
    {
        return NpcSpell::query()
            ->whereIn('npc_id', $npcIds)
            ->pluck('spell_id')
            ->unique()
            ->values();
    }

    /**
     * {@inheritDoc}
     */
    public function getNpcIdsBySpellId(): array
    {
        $npcIdsBySpellId = [];
        foreach (NpcSpell::query()->orderBy('npc_id')->toBase()->get(['npc_id', 'spell_id']) as $row) {
            $npcIdsBySpellId[(int)$row->spell_id][] = (int)$row->npc_id;
        }

        return $npcIdsBySpellId;
    }

    /**
     * @param array<int, array{npc_id: int, spell_id: int}> $rows
     */
    public function insertOrIgnore(array $rows): int
    {
        return NpcSpell::query()->insertOrIgnore($rows);
    }

    public function deleteBySpellIds(array $spellIds): int
    {
        return NpcSpell::query()->whereIn('spell_id', $spellIds)->toBase()->delete();
    }

    public function updateNpcId(int $oldNpcId, int $newNpcId): int
    {
        if ($oldNpcId === $newNpcId) {
            return 0;
        }

        NpcSpell::query()
            ->where('npc_id', $oldNpcId)
            ->whereIn('spell_id', NpcSpell::query()->where('npc_id', $newNpcId)->pluck('spell_id'))
            ->delete();

        return NpcSpell::query()->where('npc_id', $oldNpcId)->update(['npc_id' => $newNpcId]);
    }
}
