<?php

namespace App\Repositories\Interfaces\CombatLog;

use App\Models\CombatLog\ParsedCombatLog;
use App\Repositories\BaseRepositoryInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method ParsedCombatLog                  create(array<string, mixed> $attributes)
 * @method ParsedCombatLog|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method ParsedCombatLog                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method ParsedCombatLog                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                             save(ParsedCombatLog $model)
 * @method bool                             update(ParsedCombatLog $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                             delete(ParsedCombatLog $model)
 * @method Collection<int, ParsedCombatLog> all()
 * @method bool                             exists(array<string, mixed> $columns)
 */
interface ParsedCombatLogRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * Makes the run's row eligible for one re-dispatch once $retryAfter has passed. A row only ever gets
     * this once: returns false, and changes nothing, when it already has a retry_after (or doesn't exist).
     */
    public function scheduleRetry(int $runId, Carbon $retryAfter): bool;

    /**
     * Spends the run's retry if it is due, by moving updated_at past retry_after. A conditional update, so
     * of two polls racing for the same run exactly one gets true.
     */
    public function claimDueRetry(int $runId, Carbon $now): bool;

    /**
     * Of the given run ids, the ones that have a row and are not due for their retry.
     *
     * @param  int[] $runIds
     * @return int[]
     */
    public function getRunIdsNotDueForRetry(array $runIds, Carbon $now): array;
}
