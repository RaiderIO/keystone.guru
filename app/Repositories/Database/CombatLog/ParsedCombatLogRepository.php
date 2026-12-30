<?php

namespace App\Repositories\Database\CombatLog;

use App\Models\CombatLog\ParsedCombatLog;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class ParsedCombatLogRepository extends DatabaseRepository implements ParsedCombatLogRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(ParsedCombatLog::class);
    }

    public function insertOrIgnore(array $attributes): int
    {
        return ParsedCombatLog::query()->insertOrIgnore($attributes);
    }

    public function deleteByRunId(int $runId): int
    {
        return ParsedCombatLog::query()->where('run_id', $runId)->delete();
    }

    public function deleteCreatedBefore(Carbon $cutoff, int $limit): int
    {
        return ParsedCombatLog::query()
            ->where('created_at', '<', $cutoff)
            ->limit($limit)
            ->delete();
    }

    public function scheduleRetry(int $runId, Carbon $retryAfter): bool
    {
        return ParsedCombatLog::query()
            ->where('run_id', $runId)
            ->whereNull('retry_after')
            ->update(['retry_after' => $retryAfter]) > 0;
    }

    public function claimDueRetry(int $runId, Carbon $now): ?Carbon
    {
        /** @var Carbon|null $updatedAtBeforeClaim */
        $updatedAtBeforeClaim = $this->dueForRetry(ParsedCombatLog::query()->where('run_id', $runId), $now)
            ->value('updated_at');

        if ($updatedAtBeforeClaim === null) {
            return null;
        }

        $claimed = $this->dueForRetry(ParsedCombatLog::query()->where('run_id', $runId), $now)
            ->where('updated_at', $updatedAtBeforeClaim)
            ->update(['updated_at' => $now]) > 0;

        return $claimed ? $updatedAtBeforeClaim : null;
    }

    public function releaseRetryClaim(int $runId, Carbon $claimedAt, Carbon $updatedAtBeforeClaim): bool
    {
        return ParsedCombatLog::query()
            ->where('run_id', $runId)
            ->where('updated_at', $claimedAt)
            ->update(['updated_at' => $updatedAtBeforeClaim]) > 0;
    }

    public function getRunIdsNotDueForRetry(array $runIds, Carbon $now): array
    {
        return ParsedCombatLog::query()
            ->whereIn('run_id', $runIds)
            ->whereNot(fn(Builder $query) => $this->dueForRetry($query, $now))
            ->pluck('run_id')
            ->map(static fn($runId): int => (int)$runId)
            ->all();
    }

    /**
     * @param  Builder<ParsedCombatLog> $query
     * @return Builder<ParsedCombatLog>
     */
    private function dueForRetry(Builder $query, Carbon $now): Builder
    {
        return $query
            ->whereNotNull('retry_after')
            ->where('retry_after', '<=', $now)
            ->whereColumn('updated_at', '<', 'retry_after');
    }
}
