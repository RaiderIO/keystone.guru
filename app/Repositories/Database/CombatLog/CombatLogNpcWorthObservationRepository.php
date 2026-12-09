<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use Illuminate\Support\Carbon;

class CombatLogNpcWorthObservationRepository extends DatabaseRepository implements CombatLogNpcWorthObservationRepositoryInterface
{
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
}
