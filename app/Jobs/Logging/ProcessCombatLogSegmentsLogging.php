<?php

namespace App\Jobs\Logging;

use App\Logging\StructuredLogging;

class ProcessCombatLogSegmentsLogging extends StructuredLogging implements ProcessCombatLogSegmentsLoggingInterface
{
    public function handleStart(int $runId, int $combatLogVersion): void
    {
        $this->start(__METHOD__, get_defined_vars());
    }

    public function handleSegmentsNotAvailable(int $runId, string $reason): void
    {
        // RaiderIOApiServiceLogging already logged the upstream answer, at warning or info depending on
        // the reason; the hourly polling health summary is what alerts, so this must not page Sentry.
        $this->info(__METHOD__, get_defined_vars());
    }

    public function handleRetryScheduled(int $runId, string $retryAfter): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function handleDownloadingSegment(int $runId, int $segmentId, string $downloadUrl, string $tempPath): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function handleSegmentUrlExpiredRefetching(int $runId, int $segmentId, int $httpCode, int $curlErrorNumber): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function handleSegmentDownloadFailed(
        int     $runId,
        int     $segmentId,
        string  $tempPath,
        int     $httpCode,
        int     $curlErrorNumber,
        string  $curlError,
        float   $durationSeconds,
        ?string $urlHost,
        ?string $s3Code,
        ?string $s3Message,
        ?string $urlSignedAt,
        ?int    $urlExpiresSeconds,
        ?bool   $urlHasSecurityToken,
        ?string $urlScopeDate,
        ?string $urlScopeRegion,
        ?string $requestedAt,
    ): void {
        // One run's segments failing to download costs nothing: the run is skipped, the parsing
        // budget it consumed is given back, and the next poll spends it elsewhere. Only the volume
        // of these matters, which combatlog:reportpollinghealth reports on hourly (#4173).
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function handleSegmentPermanentlyUndownloadable(
        int     $runId,
        int     $segmentId,
        int     $httpCode,
        int     $curlErrorNumber,
        string  $curlError,
        ?string $urlHost,
        ?string $s3Code,
        ?string $s3Message,
        ?string $urlSignedAt,
        ?int    $urlExpiresSeconds,
        ?bool   $urlHasSecurityToken,
        ?string $urlScopeDate,
        ?string $urlScopeRegion,
        ?string $requestedAt,
    ): void {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function handleSegmentIsNotACombatLog(int $runId, int $segmentId, string $tempPath): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function handleParseError(
        int     $runId,
        ?int    $seasonId,
        int     $combatLogVersion,
        ?int    $lineNumber,
        string  $exceptionClass,
        string  $message,
        ?string $rawLine,
    ): void {
        // Players upload logs we cannot parse all the time, and there is nothing to do about any one
        // of them - the run is skipped and its budget given back. What is worth acting on is a lot of
        // them at once, which is what combatlog:reportpollinghealth reports at error level (#4173).
        // The full detail (exception class, line number, raw line) stays in the logs either way, so a
        // spike can still be traced back to the line that caused it.
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function handleEnd(int $runId, bool $result): void
    {
        $this->end(__METHOD__, get_defined_vars());
    }
}
