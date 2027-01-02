<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogPullObservation;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class CombatLogPullObservationRepository extends DatabaseRepository implements CombatLogPullObservationRepositoryInterface
{
    private const int LAZY_CHUNK_SIZE = 1_000;

    public function __construct()
    {
        parent::__construct(CombatLogPullObservation::class);
    }

    public function deleteCreatedBefore(Carbon $cutoff, int $limit): int
    {
        return CombatLogPullObservation::query()
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->toBase()
            ->delete();
    }

    public function insertOrIgnore(array $rows): int
    {
        return CombatLogPullObservation::query()->insertOrIgnore($rows);
    }

    public function lazyForDungeon(int $dungeonId): LazyCollection
    {
        return CombatLogPullObservation::query()
            ->where('dungeon_id', $dungeonId)
            ->lazyById(self::LAZY_CHUNK_SIZE);
    }

    public function getRaiderIORunKeysWithoutSeason(): Collection
    {
        return CombatLogPullObservation::query()
            ->where('run_key', 'like', 'run:%')
            ->whereNull('season_id')
            ->distinct()
            ->pluck('run_key');
    }

    public function setMissingSeason(array $runKeys, int $seasonId): int
    {
        return CombatLogPullObservation::query()
            ->whereIn('run_key', $runKeys)
            ->whereNull('season_id')
            ->toBase()
            ->update(['season_id' => $seasonId]);
    }
}
