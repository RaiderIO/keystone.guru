<?php

namespace App\Repositories\Database\Queue;

use App\Models\Queue\FailedJob;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\Queue\FailedJobRepositoryInterface;
use App\Service\Queue\Dtos\FailedJobSummary;
use Illuminate\Support\Carbon;

class FailedJobRepository extends DatabaseRepository implements FailedJobRepositoryInterface
{
    /** Caps each exception snippet read from the database; a message can embed a whole response body. */
    private const int EXCEPTION_SNIPPET_MAX_LENGTH = 500;

    /** `Throwable::__toString()` starts with the exception class, followed by `: <message>` when there is one. */
    private const string EXCEPTION_CLASS_PATTERN = '/^([A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*)(?::|$)/';

    /** The line before `Stack trace:` ends with ` in <file>:<line>`, after the message's last line. */
    private const string EXCEPTION_LOCATION_PATTERN = '/ in (\/[A-Za-z0-9_\/.\-]+\.php):(\d+)$/';

    /**
     * `Throwable::__toString()` prints a chain innermost first and each wrapper after a blank line and `Next `, so the
     * thrown exception is the last block.
     */
    private const string OUTERMOST_EXCEPTION_SQL = "SUBSTRING_INDEX(`exception`, CONCAT(CHAR(10), CHAR(10), 'Next '), -1)";

    public function __construct()
    {
        parent::__construct(FailedJob::class);
    }

    /**
     * The job class lives in the JSON payload. It is extracted and grouped in MySQL rather than in PHP: a payload
     * is a longtext holding the serialized job, so a range with a failure storm would otherwise pull every one of
     * them into memory only to read one key, and the payload never leaves the database this way.
     *
     * Of the exception only the class and the file and line it was thrown at are returned: its message can quote
     * user data, e.g. the bindings of a failed query.
     */
    public function getFailedJobSummaries(Carbon $from, Carbon $to): array
    {
        $failures = FailedJob::query()
            ->toBase()
            ->select(['id', 'queue', 'failed_at'])
            ->selectRaw("CASE WHEN JSON_VALID(`payload`) THEN JSON_UNQUOTE(JSON_EXTRACT(`payload`, '$.displayName')) END AS `job_class`")
            ->selectRaw(
                sprintf('LEFT(SUBSTRING_INDEX(%s, CHAR(10), 1), ?) AS `exception_first_line`', self::OUTERMOST_EXCEPTION_SQL),
                [self::EXCEPTION_SNIPPET_MAX_LENGTH],
            )
            ->selectRaw(
                sprintf(
                    "RIGHT(SUBSTRING_INDEX(SUBSTRING_INDEX(%s, CONCAT(CHAR(10), 'Stack trace:'), 1), CHAR(10), -1), ?) AS `exception_location_line`",
                    self::OUTERMOST_EXCEPTION_SQL,
                ),
                [self::EXCEPTION_SNIPPET_MAX_LENGTH],
            )
            ->where('failed_at', '>=', $from)
            ->where('failed_at', '<', $to);

        $rankedFailures = FailedJob::query()
            ->toBase()
            ->fromSub($failures, 'failures')
            ->select(['job_class', 'queue', 'exception_first_line', 'exception_location_line'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY `job_class`, `queue` ORDER BY `failed_at` DESC, `id` DESC) AS `recency`')
            ->selectRaw('COUNT(*) OVER (PARTITION BY `job_class`, `queue`) AS `failure_count`')
            ->selectRaw('MIN(`failed_at`) OVER (PARTITION BY `job_class`, `queue`) AS `first_failed_at`')
            ->selectRaw('MAX(`failed_at`) OVER (PARTITION BY `job_class`, `queue`) AS `last_failed_at`');

        $rows = FailedJob::query()
            ->toBase()
            ->fromSub($rankedFailures, 'ranked')
            ->select(['job_class', 'queue', 'exception_first_line', 'exception_location_line', 'failure_count', 'first_failed_at', 'last_failed_at'])
            ->where('recency', 1)
            ->orderByDesc('failure_count')
            ->orderBy('job_class')
            ->orderBy('queue')
            ->get();

        return $rows
            ->map(fn(object $row): FailedJobSummary => new FailedJobSummary(
                $row->job_class === null ? null : (string)$row->job_class,
                (string)$row->queue,
                (int)$row->failure_count,
                Carbon::parse((string)$row->first_failed_at),
                Carbon::parse((string)$row->last_failed_at),
                $this->getExceptionClass((string)$row->exception_first_line),
                $this->getExceptionLocation((string)$row->exception_location_line),
            ))
            ->values()
            ->all();
    }

    private function getExceptionClass(string $firstLine): ?string
    {
        return preg_match(self::EXCEPTION_CLASS_PATTERN, $firstLine, $matches) === 1 ? $matches[1] : null;
    }

    private function getExceptionLocation(string $locationLine): ?string
    {
        return preg_match(self::EXCEPTION_LOCATION_PATTERN, rtrim($locationLine), $matches) === 1
            ? sprintf('%s:%s', $matches[1], $matches[2])
            : null;
    }
}
