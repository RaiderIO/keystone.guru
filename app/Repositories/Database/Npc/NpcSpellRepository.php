<?php

namespace App\Repositories\Database\Npc;

use App\Models\Npc\NpcSpell;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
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
     * @param array<int, array{npc_id: int, spell_id: int}> $rows
     */
    public function insertOrIgnore(array $rows): int
    {
        return NpcSpell::query()->insertOrIgnore($rows);
    }

    /**
     * @return Collection<int, NpcSpell>
     */
    public function getAllWithSpell(?int $npcId = null): Collection
    {
        return NpcSpell::query()
            ->with('spell')
            ->when($npcId !== null, static fn(Builder $query) => $query->where('npc_id', $npcId))
            ->orderBy('npc_id')
            ->orderBy('spell_id')
            ->get();
    }

    /**
     * @param Collection<int, int> $npcSpellIds
     */
    public function setHiddenForNpcUnlessManual(Collection $npcSpellIds, bool $hiddenForNpc): int
    {
        if ($npcSpellIds->isEmpty()) {
            return 0;
        }

        return NpcSpell::query()
            ->whereIn('id', $npcSpellIds)
            ->whereNull('hidden_manually_set_at')
            ->where('hidden_for_npc', !$hiddenForNpc)
            ->update(['hidden_for_npc' => $hiddenForNpc]);
    }

    public function setHiddenForNpcManually(NpcSpell $npcSpell, bool $hiddenForNpc): void
    {
        NpcSpell::query()
            ->whereKey($npcSpell->id)
            ->update([
                'hidden_for_npc'         => $hiddenForNpc,
                'hidden_manually_set_at' => Carbon::now(),
            ]);
    }

    /**
     * @return Collection<int, int>
     */
    public function getHiddenForNpcSpellIds(int $npcId): Collection
    {
        return NpcSpell::query()
            ->where('npc_id', $npcId)
            ->where('hidden_for_npc', true)
            ->pluck('spell_id');
    }
}
