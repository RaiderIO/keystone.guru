<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\CombatLogEvent;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogEventRepositoryInterface;
use Closure;
use Illuminate\Support\Collection;

class CombatLogEventRepository extends DatabaseRepository implements CombatLogEventRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(CombatLogEvent::class);
    }

    public function getByRunId(string $runId): Collection
    {
        return CombatLogEvent::query()->where('run_id', $runId)->get();
    }

    public function getNewest(int $limit): Collection
    {
        return CombatLogEvent::query()->orderByDesc('id')->take($limit)->get();
    }

    public function chunkAll(int $chunkSize, Closure $callback): void
    {
        CombatLogEvent::query()->chunk($chunkSize, $callback);
    }
}
