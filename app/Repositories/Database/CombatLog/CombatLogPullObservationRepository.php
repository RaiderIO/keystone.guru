<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogPullObservation;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;
use Illuminate\Support\Carbon;

class CombatLogPullObservationRepository extends DatabaseRepository implements CombatLogPullObservationRepositoryInterface
{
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
}
