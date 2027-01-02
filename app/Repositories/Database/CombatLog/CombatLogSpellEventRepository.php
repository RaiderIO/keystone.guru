<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Database\CombatLog\Traits\FiltersOnCreatedDates;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellEventRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class CombatLogSpellEventRepository extends DatabaseRepository implements CombatLogSpellEventRepositoryInterface
{
    use FiltersOnCreatedDates;

    public function __construct()
    {
        parent::__construct(CombatLogSpellEvent::class);
    }

    public function getLatestBySpellIds(Collection $spellIds, Collection $hiddenSpellIds, int $limit, ?GameVersion $gameVersion = null): Collection
    {
        if ($spellIds->isEmpty()) {
            return collect();
        }

        return $this->whereVisibleSpell(CombatLogSpellEvent::query(), $hiddenSpellIds, $spellIds)
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->latest('created_at')
            ->limit($limit)
            ->get();
    }

    public function getDistinctEventDates(Collection $hiddenSpellIds, ?Collection $spellIds = null, ?GameVersion $gameVersion = null): Collection
    {
        return $this->whereVisibleSpell(CombatLogSpellEvent::query(), $hiddenSpellIds, $spellIds)
            ->selectRaw('DATE(created_at) as event_date')
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->groupByRaw('DATE(created_at)')
            ->pluck('event_date');
    }

    public function getByDates(Collection $dates, Collection $hiddenSpellIds, ?Collection $spellIds = null, ?GameVersion $gameVersion = null): Collection
    {
        if ($dates->isEmpty()) {
            return collect();
        }

        return $this->whereCreatedOnDates($this->whereVisibleSpell(CombatLogSpellEvent::query(), $hiddenSpellIds, $spellIds), $dates)
            ->when($gameVersion, static fn(Builder $builder, GameVersion $gameVersion) => $builder->forGameVersion($gameVersion))
            ->latest('created_at')
            ->latest('id')
            ->get();
    }

    /**
     * Excludes spell events on hidden spells. Applied to the query rather than to the result, so that a burst of
     * hidden-spell events cannot consume a feed's limit budget, and so that a day whose only events are hidden does
     * not surface as an empty day in the activity dates (#4356).
     *
     * @param Builder<CombatLogSpellEvent> $query
     * @param Collection<int, int>         $hiddenSpellIds
     * @param Collection<int, int>|null    $spellIds       when given, only these spells are considered
     *
     * @return Builder<CombatLogSpellEvent>
     */
    private function whereVisibleSpell(Builder $query, Collection $hiddenSpellIds, ?Collection $spellIds): Builder
    {
        if ($spellIds !== null) {
            return $query->whereIntegerInRaw('spell_id', $spellIds->diff($hiddenSpellIds));
        }

        if ($hiddenSpellIds->isEmpty()) {
            return $query;
        }

        return $query->whereIntegerNotInRaw('spell_id', $hiddenSpellIds);
    }
}
