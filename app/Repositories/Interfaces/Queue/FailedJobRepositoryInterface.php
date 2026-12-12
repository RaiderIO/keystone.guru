<?php

namespace App\Repositories\Interfaces\Queue;

use App\Models\Queue\FailedJob;
use App\Repositories\BaseRepositoryInterface;
use App\Service\Queue\Dtos\FailedJobSummary;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * @method FailedJob                  create(array<string, mixed> $attributes)
 * @method FailedJob|null             find(int $id, array<int, string>|string $columns = ['*'])
 * @method FailedJob                  findOrFail(int $id, array<int, string>|string $columns = ['*'])
 * @method FailedJob                  findOrNew(int $id, array<int, string>|string $columns = ['*'])
 * @method bool                       save(FailedJob $model)
 * @method bool                       update(FailedJob $model, array<string, mixed> $attributes = [], array<string, mixed> $options = [])
 * @method bool                       delete(FailedJob $model)
 * @method Collection<int, FailedJob> all()
 * @method bool                       exists(array<int, string> $columns)
 */
interface FailedJobRepositoryInterface extends BaseRepositoryInterface
{
    /**
     * One summary per (job class, queue) that failed in [$from, $to), the most failures first. Never exposes the
     * payload or the exception message, which can carry user data.
     *
     * @return array<int, FailedJobSummary>
     */
    public function getFailedJobSummaries(Carbon $from, Carbon $to): array;
}
