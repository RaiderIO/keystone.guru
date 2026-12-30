<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcCharacteristicObservationRepositoryInterface;
use App\Service\CombatLog\Dtos\ObservationDensity;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CombatLogNpcCharacteristicObservationRepository extends DatabaseRepository implements CombatLogNpcCharacteristicObservationRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CombatLogNpcCharacteristicObservation::class);
    }

    public function getObservedOnDateRange(): array
    {
        /** @var object{min_date: ?string, max_date: ?string, date_count: int}|null $row */
        $row = CombatLogNpcCharacteristicObservation::query()
            ->selectRaw('MIN(observed_on) as min_date, MAX(observed_on) as max_date, COUNT(DISTINCT observed_on) as date_count')
            ->first();

        return [
            'min'   => $row?->min_date === null ? null : Carbon::parse($row->min_date),
            'max'   => $row?->max_date === null ? null : Carbon::parse($row->max_date),
            'count' => (int)($row->date_count ?? 0),
        ];
    }

    public function getObservedOnDates(): Collection
    {
        /** @var Collection<int, Carbon> $result */
        $result = CombatLogNpcCharacteristicObservation::query()
            ->distinct()
            ->pluck('observed_on');

        return $result;
    }

    public function deleteObservedBefore(string $date): int
    {
        return CombatLogNpcCharacteristicObservation::query()->where('observed_on', '<', $date)->delete();
    }

    public function getDensityHistogram(): array
    {
        $tupleDensity = CombatLogNpcCharacteristicObservation::query()
            ->selectRaw('COUNT(DISTINCT observed_on) as days_observed')
            ->groupBy('npc_id', 'characteristic_id');

        /** @var Collection<int, object{days_observed: int, tuple_count: int}> $rows */
        $rows = CombatLogNpcCharacteristicObservation::query()
            ->getQuery()
            ->newQuery()
            ->fromSub($tupleDensity, 't')
            ->selectRaw('days_observed, COUNT(*) as tuple_count')
            ->groupBy('days_observed')
            ->orderBy('days_observed')
            ->get();

        $histogram = [];
        foreach ($rows as $row) {
            $histogram[(int)$row->days_observed] = (int)$row->tuple_count;
        }

        return $histogram;
    }

    public function getTupleCount(): int
    {
        $tuples = CombatLogNpcCharacteristicObservation::query()
            ->select('npc_id', 'characteristic_id')
            ->groupBy('npc_id', 'characteristic_id');

        return (int)CombatLogNpcCharacteristicObservation::query()
            ->getQuery()
            ->newQuery()
            ->fromSub($tuples, 't')
            ->count();
    }

    public function getTuples(int $limit): Collection
    {
        /** @var Collection<int, CombatLogNpcCharacteristicObservation> $result */
        $result = CombatLogNpcCharacteristicObservation::query()
            ->selectRaw('npc_id, characteristic_id, COUNT(DISTINCT observed_on) as days_observed')
            ->groupBy('npc_id', 'characteristic_id')
            ->orderBy('npc_id')
            ->orderBy('characteristic_id')
            ->limit($limit)
            ->get();

        return $result;
    }

    public function getHistory(int $npcId): Collection
    {
        /** @var Collection<int, CombatLogNpcCharacteristicObservation> $rows */
        $rows = CombatLogNpcCharacteristicObservation::query()
            ->where('npc_id', $npcId)
            ->orderBy('characteristic_id')
            ->orderByDesc('observed_on')
            ->get(['characteristic_id', 'observed_on']);

        /** @var Collection<int, Collection<int, Carbon>> $result */
        $result = $rows
            ->groupBy('characteristic_id')
            ->map(static fn(Collection $rows) => $rows->pluck('observed_on')->values());

        return $result;
    }

    public function getDensity(int $npcId, int $characteristicId, ?Carbon $before = null, ?Carbon $recentSince = null): ObservationDensity
    {
        $select   = 'COUNT(DISTINCT observed_on) as subject_days, COUNT(DISTINCT CASE WHEN characteristic_id = ? THEN observed_on END) as fact_days';
        $bindings = [$characteristicId];
        if ($recentSince !== null) {
            $select .= ', COUNT(DISTINCT CASE WHEN observed_on >= ? THEN observed_on END) as recent_subject_days';
            $bindings[] = $recentSince->toDateString();
        }

        $query = CombatLogNpcCharacteristicObservation::query()
            ->selectRaw($select, $bindings)
            ->where('npc_id', $npcId);
        if ($before !== null) {
            $query->where('observed_on', '<', $before->toDateString());
        }

        /** @var object{subject_days: int, fact_days: int, recent_subject_days?: int}|null $row */
        $row = $query->toBase()->first();

        return new ObservationDensity(
            (int)($row->fact_days ?? 0),
            (int)($row->subject_days ?? 0),
            (int)($row->recent_subject_days ?? 0),
        );
    }

    public function getFactsObservedSince(Collection $npcIds, string $date): Collection
    {
        return CombatLogNpcCharacteristicObservation::query()
            ->select(['npc_id', 'characteristic_id'])
            ->whereIn('npc_id', $npcIds)
            ->where('observed_on', '>=', $date)
            ->get();
    }

    public function updateNpcId(int $oldNpcId, int $newNpcId): int
    {
        $query = CombatLogNpcCharacteristicObservation::query()->where('npc_id', $oldNpcId);

        foreach ($this->getHistory($newNpcId) as $characteristicId => $observedOn) {
            $query->whereNot(static fn(Builder $builder) => $builder
                ->where('characteristic_id', $characteristicId)
                ->whereIn('observed_on', $observedOn->map(static fn(Carbon $date) => $date->toDateString())));
        }

        return $query->update(['npc_id' => $newNpcId]);
    }
}
