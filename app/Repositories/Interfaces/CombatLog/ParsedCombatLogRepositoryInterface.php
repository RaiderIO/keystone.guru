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
     * Inserts the row, unless its run already has one.
     *
     * @param  array<string, mixed> $attributes
     * @return int                  The number of rows inserted
     */
    public function insertOrIgnore(array $attributes): int;

    /**
     * Deletes the row of one run.
     *
     * @return int The number of rows deleted
     */
    public function deleteByRunId(int $runId): int;

    /**
     * Deletes up to $limit rows created before $cutoff, whatever their run.
     *
     * @return int The number of rows deleted
     */
    public function deleteCreatedBefore(Carbon $cutoff, int $limit): int;

    /**
     * Makes the run's row eligible for one re-dispatch once $retryAfter has passed. A row only ever gets
     * this once: returns false, and changes nothing, when it already has a retry_after (or doesn't exist).
     */
    public function scheduleRetry(int $runId, Carbon $retryAfter): bool;

    /**
     * Spends the run's retry if it is due, by moving updated_at to $now, past retry_after. A conditional
     * update on the updated_at it read, so of two polls racing for the same run exactly one claims it.
     *
     * @return Carbon|null The updated_at the row had before the claim, or null when it was not claimed.
     */
    public function claimDueRetry(int $runId, Carbon $now): ?Carbon;

    /**
     * Gives back a retry claimDueRetry() claimed at $claimedAt, so a later poll can claim it again. Changes
     * nothing unless the row still carries that exact claim.
     */
    public function releaseRetryClaim(int $runId, Carbon $claimedAt, Carbon $updatedAtBeforeClaim): bool;

    /**
     * Of the given run ids, the ones that have a row and are not due for their retry.
     *
     * @param  int[] $runIds
     * @return int[]
     */
    public function getRunIdsNotDueForRetry(array $runIds, Carbon $now): array;
}
