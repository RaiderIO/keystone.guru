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

    public function lazyForDungeon(int $dungeonId): LazyCollection
    {
        return CombatLogNpcWorthObservation::query()
            ->where('dungeon_id', $dungeonId)
            ->lazyById(self::LAZY_CHUNK_SIZE);
    }
}
