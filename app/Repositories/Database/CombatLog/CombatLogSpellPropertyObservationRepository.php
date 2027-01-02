<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\SpellProperty;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellPropertyObservationRepositoryInterface;
use App\Service\CombatLog\Dtos\ObservationDensity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class CombatLogSpellPropertyObservationRepository extends DatabaseRepository implements CombatLogSpellPropertyObservationRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CombatLogSpellPropertyObservation::class);
    }

    public function getObservedOnDateRange(): array
    {
        /** @var object{min_date: ?string, max_date: ?string, date_count: int}|null $row */
        $row = CombatLogSpellPropertyObservation::query()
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
        $result = CombatLogSpellPropertyObservation::query()
            ->distinct()
            ->pluck('observed_on');

        return $result;
    }

    public function deleteObservedBefore(string $date): int
    {
        return CombatLogSpellPropertyObservation::query()->where('observed_on', '<', $date)->delete();
    }

    public function getDensityHistogram(): array
    {
        $tupleDensity = CombatLogSpellPropertyObservation::query()
            ->selectRaw('COUNT(DISTINCT observed_on) as days_observed')
            ->groupBy('spell_id', 'property');

        /** @var Collection<int, object{days_observed: int, tuple_count: int}> $rows */
        $rows = CombatLogSpellPropertyObservation::query()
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
        $tuples = CombatLogSpellPropertyObservation::query()
            ->select('spell_id', 'property')
            ->groupBy('spell_id', 'property');

        return (int)CombatLogSpellPropertyObservation::query()
            ->getQuery()
            ->newQuery()
            ->fromSub($tuples, 't')
            ->count();
    }

    public function getTuples(int $limit): Collection
    {
        /** @var Collection<int, CombatLogSpellPropertyObservation> $result */
        $result = CombatLogSpellPropertyObservation::query()
            ->selectRaw('spell_id, property, COUNT(DISTINCT observed_on) as days_observed')
            ->groupBy('spell_id', 'property')
            ->orderBy('spell_id')
            ->orderBy('property')
            ->limit($limit)
            ->get();

        return $result;
    }

    public function getHistory(int $spellId): Collection
    {
        /** @var Collection<int, CombatLogSpellPropertyObservation> $rows */
        $rows = CombatLogSpellPropertyObservation::query()
            ->where('spell_id', $spellId)
            ->orderBy('property')
            ->orderByDesc('observed_on')
            ->get(['property', 'observed_on']);

        /** @var Collection<string, Collection<int, Carbon>> $result */
        $result = $rows
            ->groupBy(static fn(CombatLogSpellPropertyObservation $row) => $row->property->value)
            ->map(static fn(Collection $rows) => $rows->pluck('observed_on')->values());

        return $result;
    }

    public function getDensity(int $spellId, SpellProperty $property, ?Carbon $before = null, ?Carbon $recentSince = null): ObservationDensity
    {
        $select   = 'COUNT(DISTINCT observed_on) as subject_days, COUNT(DISTINCT CASE WHEN property = ? THEN observed_on END) as fact_days';
        $bindings = [$property->value];
        if ($recentSince !== null) {
            $select .= ', COUNT(DISTINCT CASE WHEN observed_on >= ? THEN observed_on END) as recent_subject_days';
            $bindings[] = $recentSince->toDateString();
        }

        $query = CombatLogSpellPropertyObservation::query()
            ->selectRaw($select, $bindings)
            ->where('spell_id', $spellId);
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

    public function getSpellIdsObservedSince(Collection $spellIds, SpellProperty $property, string $date): Collection
    {
        return CombatLogSpellPropertyObservation::query()
            ->whereIn('spell_id', $spellIds)
            ->where('property', $property)
            ->where('observed_on', '>=', $date)
            ->pluck('spell_id');
    }

    public function deleteBySpellIds(array $spellIds): int
    {
        return CombatLogSpellPropertyObservation::query()->whereIn('spell_id', $spellIds)->toBase()->delete();
    }
}
