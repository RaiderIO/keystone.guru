<?php

namespace App\Jobs\CombatLog;

use App\Jobs\Enums\QueueName;
use App\Jobs\Logging\ProcessCombatLogSegmentsLoggingInterface;
use App\Logging\SensitiveDataRedactor;
use App\Models\Season;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\CombatLogDataExtractionServiceInterface;
use App\Service\CombatLog\CombatLogParsingCriteriaServiceInterface;
use App\Service\CombatLog\CombatLogPollingHealthServiceInterface;
use App\Service\CombatLog\Dtos\CombatLogParsingCriterionCheck;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\CombatLogSeasonRunContext;
use App\Service\CombatLog\Enums\CombatLogPollingFailureReason;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Exceptions\CombatLogSegmentDownloadFailedException;
use App\Service\RaiderIO\Dtos\CombatLogSegment;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Traits\CombatLogSegmentFile;
use App\Service\Traits\Curl;
use App\Service\Traits\Dtos\CurlDownloadResult;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use RuntimeException;
use Throwable;

/**
 * Resolves the Raider.IO combat log segments for a run and processes them in a single execution.
 *
 * The segment download URLs are presigned and short-lived (5 minutes), so they must be resolved and
 * downloaded within the same job run rather than handed off across the queue. Each part is processed
 * independently; they do not need to be combined into a single file.
 *
 * A run that yields no data at all - no segments, an undownloadable segment, an unparsable log - stays
 * blacklisted by the parsed_combat_logs row combatlog:pollruns wrote for it, so it is never picked up
 * again. What it must not also keep is the parsing budget it was handed on dispatch: that is given back
 * here, so the next hourly poll spends it on a run that does yield data (#4173).
 *
 * The one exception is a first attempt lost to a Raider.IO outage (a 5xx or a 401/403 on the segments
 * endpoint): its row gets a retry_after, and the poll may dispatch it once more after that.
 */
class ProcessCombatLogSegments implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use Curl;
    use CombatLogSegmentFile;

    public int $timeout = 1800;

    public int $tries = 3;

    public int $uniqueFor = 7200;

    /**
     * @param CombatLogParsingCriterionCheck[] $criteria     The criteria whose budget this run was recorded against.
     * @param string|null                      $criteriaDate The date those counts were recorded on. Carried explicitly
     *                                                       because a retried or backlogged job can end up releasing
     *                                                       after midnight, and Carbon::now() would then decrement a
     *                                                       different day's row than the one that was incremented.
     * @param bool                             $mayRetry     Whether a transient segments failure may schedule this run's
     *                                                       one re-dispatch: only for the poll's first dispatch of a run,
     *                                                       never for that re-dispatch or for a --force run.
     */
    public function __construct(
        private readonly Season                        $season,
        private readonly int                           $runId,
        private readonly int                           $combatLogVersion,
        private readonly ?CombatLogRunContextInterface $runContext = null,
        private readonly array                         $criteria = [],
        private readonly ?string                       $criteriaDate = null,
        private readonly bool                          $mayRetry = false,
    ) {
        $this->queue = QueueName::CombatLogProcess->queueName();
    }

    public function handle(
        RaiderIOApiServiceInterface              $raiderIOApiService,
        CombatLogDataExtractionServiceInterface  $extractionService,
        CombatLogPollingHealthServiceInterface   $healthService,
        ParsedCombatLogRepositoryInterface       $parsedCombatLogRepository,
        ProcessCombatLogSegmentsLoggingInterface $log,
    ): void {
        $log->handleStart($this->runId, $this->combatLogVersion);

        /** @var string[] $tempFiles */
        $tempFiles = [];
        $result    = false;

        try {
            $segmentsResult = $raiderIOApiService->getCombatLogSegmentsForRun($this->season, $this->runId);

            if ($segmentsResult->unavailableReason !== null) {
                $log->handleSegmentsNotAvailable($this->runId, $segmentsResult->unavailableReason->value);

                // First, so a database error here fails the attempt before anything is counted or released:
                // the queue's retry then neither counts the failure twice nor gives the budget back twice.
                if ($segmentsResult->unavailableReason->isTransient()) {
                    $this->scheduleRetry($parsedCombatLogRepository, $log);
                }

                // Counted here rather than in RaiderIOApiService, which serves callers that have
                // nothing to do with polling (the internal API, combatlog:downloadruns): only a run
                // this job was handed is a polled run.
                $healthService->recordFailure(
                    CombatLogPollingFailureReason::forSegmentsUnavailable($segmentsResult->unavailableReason),
                );

                $this->releaseCriteriaBudget();

                return;
            }

            $segments = $segmentsResult->getSegments();
            usort($segments, fn(CombatLogSegment $a, CombatLogSegment $b): int => $a->id <=> $b->id);

            // Download every part first while the presigned URLs are still fresh, then extract each.
            foreach ($segments as $index => $segment) {
                $tempPath = sprintf(
                    '%s/run_%d_segment_%d.%s',
                    sys_get_temp_dir(),
                    $this->runId,
                    $segment->id,
                    $this->resolveSegmentExtension($segment->downloadUrl),
                );
                $log->handleDownloadingSegment($this->runId, $segment->id, $segment->downloadUrl, $tempPath);

                $downloadResult = $this->downloadSegment($raiderIOApiService, $log, $segment, $index > 0, $tempPath);

                if (!$downloadResult->succeeded) {
                    $urlHost        = parse_url($segment->downloadUrl, PHP_URL_HOST) ?: null;
                    $s3ErrorMessage = $downloadResult->s3ErrorMessage === null ? null : SensitiveDataRedactor::scrubString($downloadResult->s3ErrorMessage);

                    if ($downloadResult->isPermanent()) {
                        $log->handleSegmentPermanentlyUndownloadable(
                            $this->runId,
                            $segment->id,
                            $downloadResult->httpCode,
                            $downloadResult->errorNumber,
                            $downloadResult->errorMessage,
                            $urlHost,
                            $downloadResult->s3ErrorCode,
                            $s3ErrorMessage,
                            $downloadResult->urlSigning?->signedAt,
                            $downloadResult->urlSigning?->expiresSeconds,
                            $downloadResult->urlSigning?->hasSecurityToken,
                            $downloadResult->urlSigning?->scopeDate,
                            $downloadResult->urlSigning?->scopeRegion,
                            $downloadResult->requestedAt,
                        );

                        $healthService->recordFailure(CombatLogPollingFailureReason::SegmentUndownloadable);
                        $this->releaseCriteriaBudget();

                        return;
                    }

                    $log->handleSegmentDownloadFailed(
                        $this->runId,
                        $segment->id,
                        $tempPath,
                        $downloadResult->httpCode,
                        $downloadResult->errorNumber,
                        $downloadResult->errorMessage,
                        $downloadResult->durationSeconds,
                        $urlHost,
                        $downloadResult->s3ErrorCode,
                        $s3ErrorMessage,
                        $downloadResult->urlSigning?->signedAt,
                        $downloadResult->urlSigning?->expiresSeconds,
                        $downloadResult->urlSigning?->hasSecurityToken,
                        $downloadResult->urlSigning?->scopeDate,
                        $downloadResult->urlSigning?->scopeRegion,
                        $downloadResult->requestedAt,
                    );

                    throw CombatLogSegmentDownloadFailedException::forSegment($segment->id, $this->runId, $downloadResult);
                }

                $tempFiles[] = $tempPath;

                if (!$this->isPlausibleSegment($tempPath)) {
                    $log->handleSegmentIsNotACombatLog($this->runId, $segment->id, $tempPath);

                    throw new RuntimeException(
                        sprintf('Downloaded segment %d for run %d is not a combat log', $segment->id, $this->runId),
                    );
                }
            }

            $runContext = $this->runContext === null ? null : new CombatLogSeasonRunContext($this->runContext, $this->season->id);
            foreach ($tempFiles as $tempFile) {
                $extractionService->extractData($tempFile, runContext: $runContext);
            }

            $result = true;
        } catch (RuntimeException $e) {
            // Re-throw so the job is retried instead of being reported as a permanent parse failure: this
            // covers download failures (fresh one-time URLs on retry) as well as RedisException, which
            // extends RuntimeException and is rethrown unwrapped by CombatLogService::parseCombatLog() for
            // the same reason - a dropped Redis/Valkey connection mid-parse is a transient infra blip, not
            // an unparsable line (see #3791).
            throw $e;
        } catch (Throwable $e) {
            // CombatLogParseException only wraps the real failure, so the class worth grouping and reporting on is
            // the one it wrapped.
            $exceptionClass = $e instanceof CombatLogParseException ? $e->getOriginalExceptionClass() : $e::class;
            $lineNumber     = $e instanceof CombatLogParseException ? $e->lineNumber : null;
            $rawLine        = $e instanceof CombatLogParseException ? $e->rawLine : null;

            $log->handleParseError(
                $this->runId,
                $this->season->id,
                $this->combatLogVersion,
                $lineNumber,
                $exceptionClass,
                $e->getMessage(),
                $rawLine,
            );

            $healthService->recordFailure(CombatLogPollingFailureReason::ParseFailed);
            $this->releaseCriteriaBudget();
        } finally {
            foreach ($tempFiles as $tempFile) {
                if (file_exists($tempFile)) {
                    unlink($tempFile);
                }
            }

            if ($result) {
                $healthService->recordSucceeded();
            }

            $log->handleEnd($this->runId, $result);
        }
    }

    /**
     * Runs once the last attempt has failed - which is every path that throws out of handle(), so
     * chiefly the download and infrastructure failures it deliberately re-throws for a retry. The
     * paths handle() swallows release their own budget inline; this covers the ones it doesn't.
     */
    public function failed(?Throwable $throwable): void
    {
        app(CombatLogPollingHealthServiceInterface::class)
            ->recordFailure(CombatLogPollingFailureReason::RunFailedAfterRetries);

        $this->releaseCriteriaBudget();
    }

    /**
     * Gives back the parsing budget this run was handed on dispatch, so the criteria it was meant to
     * satisfy are polled for again on the next hourly run. Deliberately not a retry of this run: it
     * is blacklisted, and finding a replacement immediately would mean re-querying Raider.IO from
     * inside the job for what the next poll finds on its own an hour later (#4173).
     *
     * $criteria/$criteriaDate are readonly promoted properties, so a job that was serialized onto the
     * queue before this constructor gained them is restored by SerializesModels::__unserialize() with
     * both left uninitialized - it only assigns properties present in the stored payload and never
     * falls back to the constructor's default, which only applies when the constructor actually runs.
     * Direct access would then throw "must not be accessed before initialization" (#4233); isset() is
     * the safe way to read a possibly-uninitialized typed property.
     */
    private function releaseCriteriaBudget(): void
    {
        // PHPStan sees the constructor default and assumes it always runs; a job restored from the queue
        // via SerializesModels::__unserialize() never calls it - see the docblock above.
        // @phpstan-ignore isset.property
        if (!isset($this->criteria) || $this->criteria === [] || !isset($this->criteriaDate)) {
            return;
        }

        app(CombatLogParsingCriteriaServiceInterface::class)
            ->releaseParsed($this->combatLogVersion, $this->criteria, $this->criteriaDate);
    }

    private function scheduleRetry(
        ParsedCombatLogRepositoryInterface       $parsedCombatLogRepository,
        ProcessCombatLogSegmentsLoggingInterface $log,
    ): void {
        // A job serialized before $mayRetry existed is restored with it uninitialized; see releaseCriteriaBudget().
        // @phpstan-ignore isset.property
        if (!isset($this->mayRetry) || !$this->mayRetry) {
            return;
        }

        // A retry_after of now would equal the updated_at scheduleRetry() writes, and never come due.
        $retryAfter = Carbon::now()->addMinutes(
            max(1, (int)config('keystoneguru.raider_io.combat_log_polling.transient_failure_retry_delay_minutes')),
        );

        if ($parsedCombatLogRepository->scheduleRetry($this->runId, $retryAfter)) {
            $log->handleRetryScheduled($this->runId, $retryAfter->toDateTimeString());
        }
    }

    /**
     * Segments are downloaded one after another on URLs that were all signed up front, so a slow earlier
     * segment can run a later one's URL past its expiry. Such a segment gets exactly one retry on a freshly
     * signed URL within this attempt.
     */
    private function downloadSegment(
        RaiderIOApiServiceInterface              $raiderIOApiService,
        ProcessCombatLogSegmentsLoggingInterface $log,
        CombatLogSegment                         $segment,
        bool                                     $mayRefreshUrl,
        string                                   $tempPath,
    ): CurlDownloadResult {
        $downloadResult = $this->curlDownloadToFile($segment->downloadUrl, $tempPath);

        if (!$mayRefreshUrl || !$downloadResult->isExpiredOrDenied()) {
            return $downloadResult;
        }

        $log->handleSegmentUrlExpiredRefetching(
            $this->runId,
            $segment->id,
            $downloadResult->httpCode,
            $downloadResult->errorNumber,
        );

        $refreshedSegments = $raiderIOApiService->getCombatLogSegmentsForRun($this->season, $this->runId)->getSegments();
        foreach ($refreshedSegments as $refreshedSegment) {
            if ($refreshedSegment->id === $segment->id) {
                return $this->curlDownloadToFile($refreshedSegment->downloadUrl, $tempPath);
            }
        }

        return $downloadResult;
    }

    public function uniqueId(): string
    {
        return (string)$this->runId;
    }

    /**
     * @return int[]
     */
    public function backoff(): array
    {
        return [30, 120];
    }
}
