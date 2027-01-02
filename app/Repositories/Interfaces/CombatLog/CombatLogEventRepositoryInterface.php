<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\CombatLogEvent;
use App\Repositories\BaseRepositoryInterface;
use Closure;
use Illuminate\Support\Collection;

/**
 * @method CombatLogEvent                  create(array<string, mixed> $attributes)
 * @method CombatLogEvent|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogEvent                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method CombatLogEvent                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                            save(CombatLogEvent $model)
 * @method bool                            update(CombatLogEvent $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                            delete(CombatLogEvent $model)
 * @method Collection<int, CombatLogEvent> all()
 * @method bool                            exists(array<int, string> $columns)
 */
interface CombatLogEventRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * @return Collection<int, CombatLogEvent>
     */
    public function getByRunId(string $runId): Collection;

    /**
     * The most recently inserted events, newest first.
     *
     * @return Collection<int, CombatLogEvent>
     */
    public function getNewest(int $limit): Collection;

    /**
     * @param Closure(Collection<int, CombatLogEvent>): void $callback
     */
    public function chunkAll(int $chunkSize, Closure $callback): void;
}
