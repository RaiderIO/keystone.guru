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
    private const array DETECTION_SPELL_COLUMNS = [
        'id',
        'name',
        'hidden_on_map',
        'cast_time',
        'duration',
        'cooldown_ms',
        'description_template',
        'dispel_type',
        'mechanic',
        'schools_mask',
        'miss_types_mask',
        'counters_mask',
        'bypasses_immunities_mask',
        'fetched_data_at',
    ];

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
     * @param array<int, int>                           $npcIds
     * @param callable(Collection<int, NpcSpell>): void $callback
     */
    public function eachNpcChunkWithSpell(array $npcIds, int $npcsPerChunk, callable $callback): void
    {
        NpcSpell::query()
            ->when($npcIds !== [], static fn(Builder $query) => $query->whereIn('npc_id', $npcIds))
            ->distinct()
            ->orderBy('npc_id')
            ->pluck('npc_id')
            ->chunk($npcsPerChunk)
            ->each(static function (Collection $npcIdChunk) use ($callback): void {
                $callback(NpcSpell::query()
                    ->with(['spell' => static fn($query) => $query->select(self::DETECTION_SPELL_COLUMNS)])
                    ->whereIn('npc_id', $npcIdChunk->values())
                    ->orderBy('npc_id')
                    ->orderBy('spell_id')
                    ->get());
            });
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

    public function updateNpcId(int $oldNpcId, int $newNpcId): int
    {
        $spellIdsOfNewNpc = NpcSpell::query()->where('npc_id', $newNpcId)->pluck('spell_id');

        NpcSpell::query()
            ->where('npc_id', $oldNpcId)
            ->whereIn('spell_id', $spellIdsOfNewNpc)
            ->delete();

        return NpcSpell::query()->where('npc_id', $oldNpcId)->update(['npc_id' => $newNpcId]);
    }
}
