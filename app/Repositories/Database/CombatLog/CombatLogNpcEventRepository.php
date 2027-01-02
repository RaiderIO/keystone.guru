<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\GameVersion\GameVersion;
use App\Models\Spell\Spell;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class CombatLogNpcEventRepository extends DatabaseRepository implements CombatLogNpcEventRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CombatLogNpcEvent::class);
    }

    public function updateNpcId(int $oldNpcId, int $newNpcId): int
    {
        return CombatLogNpcEvent::query()->where('npc_id', $oldNpcId)->update(['npc_id' => $newNpcId]);
    }

    public function deleteSpellAssignedBySpellIds(array $spellIds): int
    {
        return CombatLogNpcEvent::query()
            ->where('event_type', CombatLogNpcEventType::SpellAssigned)
            ->where('model_class', Spell::class)
            ->whereIn('model_id', $spellIds)
            ->toBase()
            ->delete();
    }

    public function getLatestByNpcId(int $npcId, Collection $hiddenSpellIds, int $limit, ?GameVersion $gameVersion = null): Collection
    {
        return $this->rejectHiddenSpellEvents(CombatLogNpcEvent::query(), $hiddenSpellIds)
            ->where('npc_id', $npcId)
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    public function getDistinctEventDates(Collection $hiddenSpellIds, ?Collection $npcIds = null, ?GameVersion $gameVersion = null): Collection
    {
        return $this->rejectHiddenSpellEvents(CombatLogNpcEvent::query(), $hiddenSpellIds)
            ->selectRaw('DATE(created_at) as event_date')
            ->when($npcIds !== null, static fn(Builder $builder) => $builder->whereIn('npc_id', $npcIds))
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->groupByRaw('DATE(created_at)')
            ->pluck('event_date');
    }

    public function getByDates(Collection $dates, Collection $hiddenSpellIds, ?Collection $npcIds = null, ?GameVersion $gameVersion = null): Collection
    {
        if ($dates->isEmpty()) {
            return collect();
        }

        return $this->rejectHiddenSpellEvents(CombatLogNpcEvent::query(), $hiddenSpellIds)
            ->whereIn(DB::raw('DATE(created_at)'), $dates->values()->all())
            ->when($npcIds !== null, static fn(Builder $builder) => $builder->whereIn('npc_id', $npcIds))
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->latest('created_at')
            ->get();
    }

    /**
     * The NPC-event equivalent of {@see CombatLogSpellEventRepository::rejectHiddenSpellEvents()}: an NPC event whose
     * polymorphic target is a hidden spell (a `SpellAssigned`, in practice) is excluded. NPC events pointing at any
     * other model class are untouched. Applied to the query rather than to the result, so that a burst of
     * hidden-spell events cannot consume a feed's limit budget, and so that a day whose only events are hidden does
     * not surface as an empty day in the activity dates (#4356).
     *
     * @param Builder<CombatLogNpcEvent> $query
     * @param Collection<int, int>       $hiddenSpellIds
     *
     * @return Builder<CombatLogNpcEvent>
     */
    private function rejectHiddenSpellEvents(Builder $query, Collection $hiddenSpellIds): Builder
    {
        if ($hiddenSpellIds->isEmpty()) {
            return $query;
        }

        return $query->whereNot(static function (Builder $builder) use ($hiddenSpellIds): void {
            $builder->where('model_class', Spell::class)->whereIn('model_id', $hiddenSpellIds);
        });
    }
}
