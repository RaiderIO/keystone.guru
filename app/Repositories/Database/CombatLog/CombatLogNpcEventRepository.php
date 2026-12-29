<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\GameVersion\GameVersion;
use App\Models\Spell\Spell;
use App\Repositories\Database\CombatLog\Traits\FiltersOnCreatedDates;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CombatLogNpcEventRepository extends DatabaseRepository implements CombatLogNpcEventRepositoryInterface
{
    use FiltersOnCreatedDates;

    public function __construct()
    {
        parent::__construct(CombatLogNpcEvent::class);
    }

    public function updateNpcId(int $oldNpcId, int $newNpcId): int
    {
        return CombatLogNpcEvent::query()->where('npc_id', $oldNpcId)->update(['npc_id' => $newNpcId]);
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

    public function getSpellIdsByNpcId(int $npcId): Collection
    {
        return CombatLogNpcEvent::query()
            ->where('npc_id', $npcId)
            ->where('model_class', Spell::class)
            ->distinct()
            ->pluck('model_id');
    }

    public function getDistinctEventDates(Collection $hiddenSpellIds, ?Collection $npcIds = null, ?GameVersion $gameVersion = null): Collection
    {
        return $this->rejectHiddenSpellEvents(CombatLogNpcEvent::query(), $hiddenSpellIds)
            ->selectRaw('DATE(created_at) as event_date')
            ->when($npcIds, static fn(Builder $builder, Collection $npcIds) => $builder->whereIntegerInRaw('npc_id', $npcIds))
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->groupByRaw('DATE(created_at)')
            ->pluck('event_date');
    }

    public function getByDates(Collection $dates, Collection $hiddenSpellIds, ?Collection $npcIds = null, ?GameVersion $gameVersion = null): Collection
    {
        if ($dates->isEmpty()) {
            return collect();
        }

        return $this->whereCreatedOnDates($this->rejectHiddenSpellEvents(CombatLogNpcEvent::query(), $hiddenSpellIds), $dates)
            ->when($npcIds, static fn(Builder $builder, Collection $npcIds) => $builder->whereIntegerInRaw('npc_id', $npcIds))
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->latest('created_at')
            ->latest('id')
            ->get();
    }

    /**
     * The NPC-event equivalent of {@see CombatLogSpellEventRepository::whereVisibleSpell()}: an NPC event whose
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
            $builder->where('model_class', Spell::class)->whereIntegerInRaw('model_id', $hiddenSpellIds);
        });
    }
}
