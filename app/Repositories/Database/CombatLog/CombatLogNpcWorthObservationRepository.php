<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;

class CombatLogNpcWorthObservationRepository extends DatabaseRepository implements CombatLogNpcWorthObservationRepositoryInterface
{
    private const int LAZY_CHUNK_SIZE = 1_000;

    public function __construct()
    {
        parent::__construct(CombatLogNpcWorthObservation::class);
    }

    public function deleteCreatedBefore(Carbon $cutoff, int $limit): int
    {
        return CombatLogNpcWorthObservation::query()
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->limit($limit)
            ->toBase()
            ->delete();
    }

    public function insertOrIgnore(array $rows): int
    {
        return CombatLogNpcWorthObservation::query()->insertOrIgnore($rows);
    }

    public function getDungeonIds(): Collection
    {
        return CombatLogNpcWorthObservation::query()
            ->distinct()
            ->orderBy('dungeon_id')
            ->pluck('dungeon_id')
            ->map(static fn(int|string $dungeonId) => (int)$dungeonId);
    }

    public function getRunFiles(int $dungeonId): Collection
    {
        return CombatLogNpcWorthObservation::query()
            ->where('dungeon_id', $dungeonId)
            ->groupBy('run_key', 'combat_log_path', 'run_index')
            ->orderByRaw('MIN(id)')
            ->selectRaw('run_key, combat_log_path, run_index, MAX(key_level) AS key_level, MAX(affix_group_id) AS affix_group_id, MAX(season_id) AS season_id, MIN(created_at) AS created_at')
            ->toBase()
            ->get()
            ->map(static fn(object $row) => [
                'run_key'         => (string)$row->run_key,
                'combat_log_path' => (string)$row->combat_log_path,
                'run_index'       => (int)$row->run_index,
                'key_level'       => $row->key_level === null ? null : (int)$row->key_level,
                'affix_group_id'  => $row->affix_group_id === null ? null : (int)$row->affix_group_id,
                'season_id'       => $row->season_id === null ? null : (int)$row->season_id,
                'created_at'      => Carbon::parse($row->created_at),
            ]);
    }

    public function lazyForDungeon(int $dungeonId): LazyCollection
    {
        return CombatLogNpcWorthObservation::query()
            ->where('dungeon_id', $dungeonId)
            ->lazyById(self::LAZY_CHUNK_SIZE);
    }
}
