<?php

namespace App\Service\Queue\Dtos;

use Illuminate\Support\Carbon;

/**
 * The failures of one job class on one queue over a time range.
 */
final readonly class FailedJobSummary
{
    /**
     * @param string|null $jobClass                Null when the payload carries no `displayName`
     * @param string|null $latestExceptionClass    The most recent failure's exception class; null when unreadable
     * @param string|null $latestExceptionLocation `<file>:<line>` the most recent failure was thrown at; null when unreadable
     */
    public function __construct(
        public ?string $jobClass,
        public string  $queue,
        public int     $failures,
        public Carbon  $firstFailedAt,
        public Carbon  $lastFailedAt,
        public ?string $latestExceptionClass,
        public ?string $latestExceptionLocation,
    ) {
    }
}
