<?php

namespace App\Repositories\Database\Queue;

use App\Models\Queue\FailedJob;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Queue\FailedJobRepositoryInterface;
use App\Service\Queue\Dtos\FailedJobSummary;
use Illuminate\Support\Carbon;

class FailedJobRepository extends DatabaseRepository implements FailedJobRepositoryInterface
{
    /** Caps the exception line returned per group; a message can embed a whole response body. */
    private const int EXCEPTION_LINE_MAX_LENGTH = 500;

    public function __construct()
    {
        parent::__construct(FailedJob::class);
    }

    /**
     * The job class lives in the JSON payload. It is extracted and grouped in MySQL rather than in PHP: a payload
     * is a longtext holding the serialized job, so a range with a failure storm would otherwise pull every one of
     * them into memory only to read one key, and the payload never leaves the database this way.
     */
    public function getFailedJobSummaries(Carbon $from, Carbon $to): array
    {
        $failures = FailedJob::query()
            ->toBase()
            ->select(['id', 'queue', 'failed_at'])
            ->selectRaw("CASE WHEN JSON_VALID(`payload`) THEN JSON_UNQUOTE(JSON_EXTRACT(`payload`, '$.displayName')) END AS `job_class`")
            ->selectRaw('LEFT(SUBSTRING_INDEX(`exception`, CHAR(10), 1), ?) AS `exception_line`', [self::EXCEPTION_LINE_MAX_LENGTH])
            ->where('failed_at', '>=', $from)
            ->where('failed_at', '<', $to);

        $rankedFailures = FailedJob::query()
            ->toBase()
            ->fromSub($failures, 'failures')
            ->select(['job_class', 'queue', 'exception_line'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY `job_class`, `queue` ORDER BY `failed_at` DESC, `id` DESC) AS `recency`')
            ->selectRaw('COUNT(*) OVER (PARTITION BY `job_class`, `queue`) AS `failure_count`')
            ->selectRaw('MIN(`failed_at`) OVER (PARTITION BY `job_class`, `queue`) AS `first_failed_at`')
            ->selectRaw('MAX(`failed_at`) OVER (PARTITION BY `job_class`, `queue`) AS `last_failed_at`');

        $rows = FailedJob::query()
            ->toBase()
            ->fromSub($rankedFailures, 'ranked')
            ->select(['job_class', 'queue', 'exception_line', 'failure_count', 'first_failed_at', 'last_failed_at'])
            ->where('recency', 1)
            ->orderByDesc('failure_count')
            ->orderBy('job_class')
            ->orderBy('queue')
            ->get();

        return $rows
            ->map(static fn(object $row): FailedJobSummary => new FailedJobSummary(
                $row->job_class === null ? null : (string)$row->job_class,
                (string)$row->queue,
                (int)$row->failure_count,
                Carbon::parse((string)$row->first_failed_at),
                Carbon::parse((string)$row->last_failed_at),
                (string)$row->exception_line,
            ))
            ->values()
            ->all();
    }
}
