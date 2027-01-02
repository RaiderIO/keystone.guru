<?php

namespace Tests\Feature\Jobs\CombatLog;

use App\Jobs\CombatLog\ProcessCombatLogSegments;
use App\Jobs\Logging\ProcessCombatLogSegmentsLoggingInterface;
use App\Models\CharacterClassSpecialization;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\Dungeon;
use App\Models\Season;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\CombatLogDataExtractionServiceInterface;
use App\Service\CombatLog\CombatLogParsingCriteriaServiceInterface;
use App\Service\CombatLog\CombatLogPollingHealthServiceInterface;
use App\Service\CombatLog\Dtos\CombatLogParsingCriterionCheck;
use App\Service\CombatLog\Dtos\CombatLogRunContext;
use App\Service\CombatLog\Dtos\CombatLogSeasonRunContext;
use App\Service\CombatLog\Dtos\KeyLevelBand;
use App\Service\CombatLog\Enums\CombatLogPollingFailureReason;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\Exceptions\CombatLogSegmentDownloadFailedException;
use App\Service\RaiderIO\Dtos\CombatLogSegment;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResult;
use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Traits\Dtos\CurlDownloadResult;
use App\Service\Traits\Dtos\PresignedUrlSigning;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use RedisException;
use ReflectionClass;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

#[Group('Jobs')]
#[Group('CombatLog')]
final class ProcessCombatLogSegmentsTest extends PublicTestCase
{
    private const int RUN_ID             = 42;
    private const int COMBAT_LOG_VERSION = 22012000005;
    private const string DOWNLOAD_URL_1  = 'https://raider.io/segments/42/1.txt';
    private const string DOWNLOAD_URL_2  = 'https://raider.io/segments/42/2.txt';
    private const string CRITERIA_DATE   = '2026-08-20';
    private const int RETRY_RUN_ID       = 570057;

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSegments_downloadsAndExtractsEachPart(): void
    {
        // Arrange
        $season         = new Season()->forceFill(['id' => Season::SEASON_TWW_S2]);
        $runContext     = new CombatLogRunContext(keyLevel: 10, affixIds: [9, 10]);
        $segmentsResult = CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
            sourceUserId: 1,
            segments:     [
                new CombatLogSegment(id: 2, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_2),
                new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1),
            ],
        ));

        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getCombatLogSegmentsForRun')
            ->with($this->isInstanceOf(Season::class), self::RUN_ID)
            ->willReturn($segmentsResult);
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        // Each part is extracted independently (no combining), with the run context and the job's season forwarded.
        $extractedContents = [];
        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->exactly(2))
            ->method('extractData')
            ->with($this->isString(), null, null, $this->equalTo(new CombatLogSeasonRunContext($runContext, Season::SEASON_TWW_S2)))
            ->willReturnCallback(static function (string $filePath) use (&$extractedContents): null {
                $extractedContents[$filePath] = file_get_contents($filePath);

                return null;
            });
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())->method('handleStart');
        $log->expects($this->never())->method('handleSegmentsNotAvailable');
        $log->expects($this->exactly(2))->method('handleDownloadingSegment');
        $log->expects($this->never())->method('handleSegmentDownloadFailed');
        $log->expects($this->never())->method('handleParseError');
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, true);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([$season, self::RUN_ID, self::COMBAT_LOG_VERSION, $runContext])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();

        $job->expects($this->exactly(2))
            ->method('curlDownloadToFile')
            ->willReturnCallback(function (string $url, string $tempPath): CurlDownloadResult {
                file_put_contents($tempPath, sprintf('content from %s', $url));

                return self::downloadResult(true, 200);
            });

        // Act
        app()->call([$job, 'handle']);

        // Assert - extracted in segment id order rather than the order Raider.IO listed them, and every
        // downloaded part is removed again
        $this->assertSame([
            sprintf('content from %s', self::DOWNLOAD_URL_1),
            sprintf('content from %s', self::DOWNLOAD_URL_2),
        ], array_values($extractedContents));
        foreach (array_keys($extractedContents) as $extractedPath) {
            $this->assertFileDoesNotExist($extractedPath);
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenZipAndPlainTextSegments_savesZipAsArchiveAndRestAsText(): void
    {
        // Arrange — only a `.zip` URL needs extracting; the `.txt.gz`-named Raider.IO segments arrive already
        // decompressed (via content encoding) and are saved as plain `.txt` so they are parsed as-is.
        $segmentsResult = CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
            sourceUserId: 1,
            segments:     [
                new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: 'https://s3.example.com/WoWCombatLog-1.zip?X-Amz-Signature=abc'),
                new CombatLogSegment(id: 2, type: 'combat_log', downloadUrl: 'https://s3.example.com/02_boss.txt.gz?X-Amz-Signature=def'),
            ],
        ));

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')->willReturn($segmentsResult);
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractedPaths    = [];
        $extractionService = $this->createStubPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->method('extractData')
            ->willReturnCallback(function (string $filePath) use (&$extractedPaths): null {
                $extractedPaths[] = $filePath;

                return null;
            });
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log = $this->createStubPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getStub();
        $job->method('curlDownloadToFile')->willReturnCallback($this->writeSegmentContents(...));

        // Act
        app()->call([$job, 'handle']);

        // Assert
        $this->assertCount(2, $extractedPaths);
        $this->assertStringEndsWith('.zip', $extractedPaths[0]);
        $this->assertStringEndsWith('.txt', $extractedPaths[1]);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenParseException_reportsParseErrorWithLineInfo(): void
    {
        // Arrange
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $parseException = new CombatLogParseException(
            lineNumber: 257080,
            rawLine:    'SPELL_DAMAGE,Player-1084-0B4087DE,"Pa',
            message:    'Unbalanced quotes in string SPELL_DAMAGE,Player-1084-0B4087DE,"Pa',
            previous:   new InvalidArgumentException('Unbalanced quotes in string SPELL_DAMAGE,Player-1084-0B4087DE,"Pa'),
        );

        $extractionService = $this->createStubPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->method('extractData')->willThrowException($parseException);
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        // The parse error is swallowed and only reported (not re-thrown), so the run is not retried.
        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        // Asserted in full: this log line is now the only record of the failure, and it must name the cause
        // (InvalidArgumentException) rather than the CombatLogParseException wrapper - the error tracker
        // fingerprints and tags on exactly these values.
        $log->expects($this->once())
            ->method('handleParseError')
            ->with(
                self::RUN_ID,
                $this->isNull(),
                self::COMBAT_LOG_VERSION,
                257080,
                InvalidArgumentException::class,
                'Unbalanced quotes in string SPELL_DAMAGE,Player-1084-0B4087DE,"Pa',
                'SPELL_DAMAGE,Player-1084-0B4087DE,"Pa',
            );
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, false);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getStub();
        $job->method('curlDownloadToFile')->willReturnCallback($this->writeSegmentContents(...));

        // Act
        app()->call([$job, 'handle']);

        // Assert — handled by mock expectations above
    }

    #[Test]
    public function uniqueId_givenRun_returnsRunIdAndJobIsUnique(): void
    {
        // Arrange
        $job = new ProcessCombatLogSegments(new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION);

        // Act + Assert
        $this->assertInstanceOf(ShouldBeUnique::class, $job);
        $this->assertSame((string)self::RUN_ID, $job->uniqueId());
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSegmentsNotUploadedYet_exitsEarlyWithoutExtracting(): void
    {
        // Arrange
        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::NotUploadedYet));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())->method('handleSegmentsNotAvailable');
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, false);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        // Act
        app()->call([new ProcessCombatLogSegments(new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION), 'handle']);

        // Assert — handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenEmptySegments_exitsEarlyWithoutExtracting(): void
    {
        // Arrange
        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::EmptySegments));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())->method('handleSegmentsNotAvailable');
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, false);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        // Act
        app()->call([new ProcessCombatLogSegments(new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION), 'handle']);

        // Assert — handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSegmentDownloadFails_throwsCombatLogSegmentDownloadFailedExceptionForRetry(): void
    {
        // Arrange
        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())->method('handleSegmentDownloadFailed');
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, false);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();

        $job->expects($this->once())
            ->method('curlDownloadToFile')
            ->willReturn(self::downloadResult(false, 500));

        // Assert + Act
        $this->expectException(CombatLogSegmentDownloadFailedException::class);
        app()->call([$job, 'handle']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('permanentDownloadFailureProvider')]
    public function handle_givenPermanentDownloadFailure_releasesCriteriaBudgetAndDoesNotThrow(
        int $httpCode,
        int $errorNumber,
    ): void {
        // Arrange
        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->once())
            ->method('releaseParsed')
            ->with(self::COMBAT_LOG_VERSION, $this->criteria(), self::CRITERIA_DATE);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('recordFailure')
            ->with(CombatLogPollingFailureReason::SegmentUndownloadable);
        $healthService->expects($this->never())->method('recordSucceeded');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())
            ->method('handleSegmentPermanentlyUndownloadable')
            ->with(self::RUN_ID, 1, $httpCode, $errorNumber, $this->isString(), 'raider.io');
        $log->expects($this->never())->method('handleSegmentDownloadFailed');
        $log->expects($this->never())->method('handleSegmentUrlExpiredRefetching');
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, false);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION, null, $this->criteria(), self::CRITERIA_DATE])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();
        $job->expects($this->once())
            ->method('curlDownloadToFile')
            ->willReturn(self::downloadResult(false, $httpCode, $errorNumber));

        // Act
        app()->call([$job, 'handle']);

        // Assert - handled by mock expectations above
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function permanentDownloadFailureProvider(): array
    {
        return [
            'bad content encoding' => [200, CURLE_BAD_CONTENT_ENCODING],
            'missing object (404)' => [404, CURLE_OK],
            'gone (410)'           => [410, CURLE_OK],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenS3DeniesTheTokenWithHttp400_logsTheS3CodeAndUrlSigning(): void
    {
        // Arrange - S3 answers an invalid or expired session token with a 400, not a 403
        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $this->createStub(CombatLogPollingHealthServiceInterface::class));

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())
            ->method('handleSegmentPermanentlyUndownloadable')
            ->with(
                self::RUN_ID,
                1,
                400,
                CURLE_OK,
                '',
                'raider.io',
                'InvalidToken',
                'The provided token is malformed or otherwise invalid.',
                '20261214T120000Z',
                300,
                true,
                '20261214',
                'us-east-1',
                '2026-12-14T12:00:01.000Z',
            );
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();
        $job->expects($this->once())
            ->method('curlDownloadToFile')
            ->willReturn(new CurlDownloadResult(
                succeeded:       false,
                httpCode:        400,
                errorNumber:     CURLE_OK,
                errorMessage:    '',
                durationSeconds: 0.5,
                s3ErrorCode:     'InvalidToken',
                s3ErrorMessage:  'The provided token is malformed or otherwise invalid.',
                urlSigning:      new PresignedUrlSigning('20261214T120000Z', 300, true, '20261214', 'us-east-1'),
                requestedAt:     '2026-12-14T12:00:01.000Z',
            ));

        // Act
        app()->call([$job, 'handle']);

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('transientDownloadFailureProvider')]
    public function handle_givenTransientDownloadFailure_throwsCombatLogSegmentDownloadFailedExceptionForRetry(
        int $httpCode,
        int $errorNumber,
    ): void {
        // Arrange - a single segment is the first segment, whose URL is fresh: no refetch happens for it
        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->never())->method('releaseParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->never())->method('recordFailure');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())
            ->method('handleSegmentDownloadFailed')
            ->with(self::RUN_ID, 1, $this->isString(), $httpCode, $errorNumber, $this->isString(), 0.5, 'raider.io');
        $log->expects($this->never())->method('handleSegmentPermanentlyUndownloadable');
        $log->expects($this->never())->method('handleSegmentUrlExpiredRefetching');
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION, null, $this->criteria(), self::CRITERIA_DATE])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();
        $job->expects($this->once())
            ->method('curlDownloadToFile')
            ->willReturn(self::downloadResult(false, $httpCode, $errorNumber));

        // Assert + Act
        $this->expectException(CombatLogSegmentDownloadFailedException::class);
        $this->expectExceptionMessage(sprintf('(http=%d, curl=%d, s3=unknown)', $httpCode, $errorNumber));
        app()->call([$job, 'handle']);
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function transientDownloadFailureProvider(): array
    {
        return [
            'service unavailable (503)' => [503, CURLE_OK],
            'expired or denied (403)'   => [403, CURLE_OK],
            'too many requests (429)'   => [429, CURLE_OK],
            'could not connect'         => [0, CURLE_COULDNT_CONNECT],
            'timed out'                 => [200, CURLE_OPERATION_TIMEDOUT],
            'connection reset'          => [200, CURLE_RECV_ERROR],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenExpiredUrlOnLaterSegment_refetchesSegmentListAndSucceeds(): void
    {
        // Arrange
        $refreshedUrl2 = 'https://raider.io/segments/42/2.txt?refreshed=1';

        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->exactly(2))
            ->method('getCombatLogSegmentsForRun')
            ->willReturnOnConsecutiveCalls(
                CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                    sourceUserId: 1,
                    segments:     [
                        new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1),
                        new CombatLogSegment(id: 2, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_2),
                    ],
                )),
                CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                    sourceUserId: 1,
                    segments:     [
                        new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: 'https://raider.io/segments/42/1.txt?refreshed=1'),
                        new CombatLogSegment(id: 2, type: 'combat_log', downloadUrl: $refreshedUrl2),
                    ],
                )),
            );
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->exactly(2))->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())->method('recordSucceeded');
        $healthService->expects($this->never())->method('recordFailure');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())
            ->method('handleSegmentUrlExpiredRefetching')
            ->with(self::RUN_ID, 2, 403, CURLE_OK);
        $log->expects($this->never())->method('handleSegmentDownloadFailed');
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, true);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $requestedUrls = [];
        $job           = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();
        $job->expects($this->exactly(3))
            ->method('curlDownloadToFile')
            ->willReturnCallback(function (string $url, string $tempPath) use (&$requestedUrls): CurlDownloadResult {
                $requestedUrls[] = $url;

                return $url === self::DOWNLOAD_URL_2
                    ? self::downloadResult(false, 403)
                    : $this->writeSegmentContents($url, $tempPath);
            });

        // Act
        app()->call([$job, 'handle']);

        // Assert
        $this->assertSame([self::DOWNLOAD_URL_1, self::DOWNLOAD_URL_2, $refreshedUrl2], $requestedUrls);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenExpiredUrlTwiceOnLaterSegment_refetchesOnceAndThrowsForRetry(): void
    {
        // Arrange
        $segmentsResult = CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
            sourceUserId: 1,
            segments:     [
                new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1),
                new CombatLogSegment(id: 2, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_2),
            ],
        ));

        $raiderIOApiService = $this->createMockPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->exactly(2))
            ->method('getCombatLogSegmentsForRun')
            ->willReturn($segmentsResult);
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())->method('handleSegmentUrlExpiredRefetching');
        $log->expects($this->once())->method('handleSegmentDownloadFailed');
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getMockBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getMock();
        $job->expects($this->exactly(3))
            ->method('curlDownloadToFile')
            ->willReturnCallback(fn(string $url, string $tempPath): CurlDownloadResult => $url === self::DOWNLOAD_URL_2
                ? self::downloadResult(false, 403)
                : $this->writeSegmentContents($url, $tempPath));

        // Assert + Act
        $this->expectException(CombatLogSegmentDownloadFailedException::class);
        app()->call([$job, 'handle']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSegmentDownloadFails_logsHostButNotQueryString(): void
    {
        // Arrange - the query string of a presigned URL holds its signature
        $presignedUrl = 'https://logs.raiderio.net/42/01_segment.txt.gz?X-Amz-Signature=secret';

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: $presignedUrl)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $loggedArguments = [];
        $log             = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())
            ->method('handleSegmentDownloadFailed')
            ->willReturnCallback(function (mixed ...$arguments) use (&$loggedArguments): void {
                $loggedArguments = $arguments;
            });
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getStub();
        $job->method('curlDownloadToFile')->willReturn(self::downloadResult(false, 500));

        // Act
        try {
            app()->call([$job, 'handle']);
            $this->fail('Expected CombatLogSegmentDownloadFailedException');
        } catch (CombatLogSegmentDownloadFailedException) {
            // Expected - the failure is re-thrown for a retry
        }

        // Assert
        $this->assertSame('logs.raiderio.net', $loggedArguments[7] ?? null);
        $this->assertStringNotContainsString('X-Amz-Signature', json_encode($loggedArguments, JSON_THROW_ON_ERROR));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenDeniedSegment_logsSigningMetadataWithoutCredential(): void
    {
        // Arrange
        $accessKeyId  = 'ASIAEXAMPLEKEYID0001';
        $signature    = 'deadbeefcafe0123456789';
        $presignedUrl = sprintf(
            'https://logs.raiderio.net/42/01_segment.txt.gz?X-Amz-Algorithm=AWS4-HMAC-SHA256&X-Amz-Credential=%s%%2F20261214%%2Fus-east-1%%2Fs3%%2Faws4_request&X-Amz-Date=20261214T120000Z&X-Amz-Expires=300&X-Amz-Security-Token=FwoGZXIvYXdz&X-Amz-SignedHeaders=host&X-Amz-Signature=%s',
            $accessKeyId,
            $signature,
        );
        $errorBody = sprintf(
            '<?xml version="1.0" encoding="UTF-8"?><Error><Code>AccessDenied</Code><Message>Access Denied</Message><AWSAccessKeyId>%s</AWSAccessKeyId><SignatureProvided>%s</SignatureProvided></Error>',
            $accessKeyId,
            $signature,
        );

        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: $presignedUrl)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $loggedArguments = [];
        $log             = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())
            ->method('handleSegmentDownloadFailed')
            ->willReturnCallback(function (mixed ...$arguments) use (&$loggedArguments): void {
                $loggedArguments = $arguments;
            });
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlGetResponse'])
            ->getStub();
        $job->method('curlGetResponse')->willReturn([
            'body'            => $errorBody,
            'httpCode'        => 403,
            'errorNumber'     => CURLE_OK,
            'errorMessage'    => '',
            'durationSeconds' => 0.1,
        ]);
        $tempPath = sprintf('%s/run_%d_segment_1.txt', sys_get_temp_dir(), self::RUN_ID);

        // Act
        $exceptionMessage = null;

        try {
            app()->call([$job, 'handle']);
        } catch (CombatLogSegmentDownloadFailedException $e) {
            $exceptionMessage = $e->getMessage();
        }

        // Assert
        $this->assertSame(sprintf('Failed to download segment 1 for run %d (http=403, curl=0, s3=AccessDenied)', self::RUN_ID), $exceptionMessage);
        $this->assertSame(
            ['AccessDenied', 'Access Denied', '20261214T120000Z', 300, true, '20261214', 'us-east-1'],
            array_slice($loggedArguments, 8, 7),
        );
        $this->assertIsString($loggedArguments[15] ?? null);
        $encodedLog = json_encode($loggedArguments, JSON_THROW_ON_ERROR);
        $this->assertStringNotContainsString($accessKeyId, $encodedLog);
        $this->assertStringNotContainsString($signature, $encodedLog);
        $this->assertStringNotContainsString($accessKeyId, $exceptionMessage);
        $this->assertStringNotContainsString($signature, $exceptionMessage);
        $this->assertFileDoesNotExist($tempPath);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('implausibleSegmentBodyProvider')]
    public function handle_givenSegmentIsNotACombatLog_throwsRuntimeExceptionInsteadOfReportingParseError(
        string $body,
    ): void {
        // Arrange — a bad download that still arrives with a 2xx status, so the download itself "succeeds".
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createMockPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->expects($this->never())->method('extractData');
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        // The download is retryable, so it must not be reported as a parse failure blaming the parser.
        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->once())->method('handleSegmentIsNotACombatLog');
        $log->expects($this->never())->method('handleParseError');
        $log->expects($this->once())->method('handleEnd')->with(self::RUN_ID, false);
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getStub();

        $job->method('curlDownloadToFile')
            ->willReturnCallback(function (string $url, string $tempPath) use ($body): CurlDownloadResult {
                file_put_contents($tempPath, $body);

                return self::downloadResult(true, 200);
            });

        // Assert + Act
        $this->expectException(RuntimeException::class);
        app()->call([$job, 'handle']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRedisExceptionDuringExtraction_throwsForRetryInsteadOfReportingParseError(): void
    {
        // Arrange — a dropped Redis/Valkey connection mid-parse (#3791) is a transient infra failure, not an
        // unparsable line: it must be retried by the queue rather than reported as a permanent parse failure.
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createStubPublic(CombatLogDataExtractionServiceInterface::class);
        $extractionService->method('extractData')
            ->willThrowException(new RedisException('read error on connection to tcp://ksg-valkey:6379'));
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $log = $this->createMockPublic(ProcessCombatLogSegmentsLoggingInterface::class);
        $log->expects($this->never())->method('handleParseError');
        app()->instance(ProcessCombatLogSegmentsLoggingInterface::class, $log);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION])
            ->onlyMethods(['curlDownloadToFile'])
            ->getStub();
        $job->method('curlDownloadToFile')->willReturnCallback($this->writeSegmentContents(...));

        // Assert + Act
        $this->expectException(RedisException::class);
        app()->call([$job, 'handle']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenEmptySegments_releasesCriteriaBudgetAndCountsFailure(): void
    {
        // Arrange - a run that yields nothing must not keep the budget it was dispatched on
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::EmptySegments));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->once())
            ->method('releaseParsed')
            ->with(self::COMBAT_LOG_VERSION, $this->criteria(), self::CRITERIA_DATE);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        // An empty segments array has no upstream counter, so the job is what counts it
        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('recordFailure')
            ->with(CombatLogPollingFailureReason::SegmentsEmpty);
        $healthService->expects($this->never())->method('recordSucceeded');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act
        app()->call([$this->jobWithCriteria(), 'handle']);

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenUpstreamError_recordsUpstreamErrorFailure(): void
    {
        // Arrange - the job counts this, not RaiderIOApiService, which also serves non-polling callers
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::UpstreamError));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->once())
            ->method('releaseParsed')
            ->with(self::COMBAT_LOG_VERSION, $this->criteria(), self::CRITERIA_DATE);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('recordFailure')
            ->with(CombatLogPollingFailureReason::SegmentsUpstreamError);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act
        app()->call([$this->jobWithCriteria(), 'handle']);

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenParseError_releasesCriteriaBudgetAndCountsFailure(): void
    {
        // Arrange
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createStubPublic(CombatLogDataExtractionServiceInterface::class);
        // The real exception the parser throws: it extends Exception, not RuntimeException, precisely
        // so it lands in the parse-error branch instead of being re-thrown for a retry
        $extractionService->method('extractData')
            ->willThrowException(new CombatLogParseException(
                42,
                'SPELL_DAMAGE,Player-1084-0B4087DE,"Pa',
                'Unable to parse line',
                new InvalidArgumentException('Unable to parse line'),
            ));
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->once())
            ->method('releaseParsed')
            ->with(self::COMBAT_LOG_VERSION, $this->criteria(), self::CRITERIA_DATE);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('recordFailure')
            ->with(CombatLogPollingFailureReason::ParseFailed);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION, null, $this->criteria(), self::CRITERIA_DATE])
            ->onlyMethods(['curlDownloadToFile'])
            ->getStub();
        $job->method('curlDownloadToFile')->willReturnCallback($this->writeSegmentContents(...));

        // Act
        app()->call([$job, 'handle']);

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenSuccessfulExtraction_keepsCriteriaBudgetAndCountsSuccess(): void
    {
        // Arrange
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')
            ->willReturn(CombatLogSegmentsResult::available(new CombatLogSegmentsResponse(
                sourceUserId: 1,
                segments:     [new CombatLogSegment(id: 1, type: 'combat_log', downloadUrl: self::DOWNLOAD_URL_1)],
            )));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $extractionService = $this->createStubPublic(CombatLogDataExtractionServiceInterface::class);
        app()->instance(CombatLogDataExtractionServiceInterface::class, $extractionService);

        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->never())->method('releaseParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())->method('recordSucceeded');
        $healthService->expects($this->never())->method('recordFailure');
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $job = $this->getStubBuilder(ProcessCombatLogSegments::class)
            ->setConstructorArgs([new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION, null, $this->criteria(), self::CRITERIA_DATE])
            ->onlyMethods(['curlDownloadToFile'])
            ->getStub();
        $job->method('curlDownloadToFile')->willReturnCallback($this->writeSegmentContents(...));

        // Act
        app()->call([$job, 'handle']);

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function failed_givenRetriesExhausted_releasesCriteriaBudgetAndCountsFailure(): void
    {
        // Arrange - the download failures handle() re-throws for a retry end up here once they run out
        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->once())
            ->method('releaseParsed')
            ->with(self::COMBAT_LOG_VERSION, $this->criteria(), self::CRITERIA_DATE);
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('recordFailure')
            ->with(CombatLogPollingFailureReason::RunFailedAfterRetries);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        // Act
        $this->jobWithCriteria()->failed(new RuntimeException('Failed to download segment 1 for run 42'));

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function failed_givenJobSerializedBeforeCriteriaWereAdded_releasesNothingInsteadOfThrowing(): void
    {
        // Arrange - #4233: SerializesModels::__unserialize() only assigns properties present in the
        // stored payload, and readonly promoted properties have no property-level default to fall
        // back to. A job serialized onto the queue before #4173 added $criteria/$criteriaDate is
        // therefore restored with both left uninitialized; reproduce that here via reflection rather
        // than the constructor.
        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->never())->method('releaseParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $healthService = $this->createMockPublic(CombatLogPollingHealthServiceInterface::class);
        $healthService->expects($this->once())
            ->method('recordFailure')
            ->with(CombatLogPollingFailureReason::RunFailedAfterRetries);
        app()->instance(CombatLogPollingHealthServiceInterface::class, $healthService);

        $reflection = new ReflectionClass(ProcessCombatLogSegments::class);
        $job        = $reflection->newInstanceWithoutConstructor();
        $reflection->getProperty('combatLogVersion')->setValue($job, self::COMBAT_LOG_VERSION);

        // Act
        $job->failed(new RuntimeException('Failed to download segment 1 for run 42'));

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNoCriteria_releasesNothing(): void
    {
        // Arrange - runs dispatched outside combatlog:pollruns carry no budget to give back
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')->willReturn(CombatLogSegmentsResult::unavailable(CombatLogSegmentsUnavailableReason::NotUploadedYet));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        $criteriaService = $this->createMockPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->expects($this->never())->method('releaseParsed');
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        // Act
        app()->call([new ProcessCombatLogSegments(new Season(), self::RUN_ID, self::COMBAT_LOG_VERSION), 'handle']);

        // Assert - handled by mock expectations above
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenUpstreamError_makesRunEligibleForRepoll(): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        config(['keystoneguru.raider_io.combat_log_polling.transient_failure_retry_delay_minutes' => 30]);
        $this->stubSegmentsUnavailable(CombatLogSegmentsUnavailableReason::UpstreamError);

        try {
            $this->insertParsedCombatLog(retryAfter: null, updatedAt: Carbon::now());

            // Act
            app()->call([$this->retryableJob(mayRetry: true), 'handle']);

            // Assert
            $retryAfter = ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->firstOrFail()->retry_after?->toDateTimeString();
            $this->assertSame('2026-12-09 10:30:00', $retryAfter);
            $this->assertSame([self::RETRY_RUN_ID], $this->repository()->getRunIdsNotDueForRetry([self::RETRY_RUN_ID], Carbon::now()));
            $this->assertSame([], $this->repository()->getRunIdsNotDueForRetry([self::RETRY_RUN_ID], Carbon::parse('2026-12-09 10:30:00')));
        } finally {
            ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->delete();
            Carbon::setTestNow();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenNotUploadedYet_keepsRunBlacklisted(): void
    {
        // Arrange
        $this->stubSegmentsUnavailable(CombatLogSegmentsUnavailableReason::NotUploadedYet);

        try {
            $this->insertParsedCombatLog(retryAfter: null, updatedAt: Carbon::now());

            // Act
            app()->call([$this->retryableJob(mayRetry: true), 'handle']);

            // Assert
            $this->assertNull(ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->value('retry_after'));
        } finally {
            ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->delete();
        }
    }

    /**
     * The row, not the job, remembers that the run already had its retry: even a job that may retry (a
     * redelivered first attempt) must not hand the run a second one.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenSecondUpstreamError_keepsRunBlacklisted(): void
    {
        // Arrange
        $this->stubSegmentsUnavailable(CombatLogSegmentsUnavailableReason::UpstreamError);
        $spentRetryAfter = Carbon::now()->subHour()->startOfSecond();

        try {
            $this->insertParsedCombatLog(retryAfter: $spentRetryAfter, updatedAt: Carbon::now()->subMinutes(30));

            // Act
            app()->call([$this->retryableJob(mayRetry: true), 'handle']);

            // Assert
            $retryAfter = ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->firstOrFail()->retry_after?->toDateTimeString();
            $this->assertSame($spentRetryAfter->toDateTimeString(), $retryAfter);
        } finally {
            ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->delete();
        }
    }

    /**
     * A --force run, or the retry itself, is dispatched without leave to retry: its row may well be one of
     * a run that parsed fine before.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenUpstreamErrorOnAJobThatMayNotRetry_keepsRunBlacklisted(): void
    {
        // Arrange
        $this->stubSegmentsUnavailable(CombatLogSegmentsUnavailableReason::UpstreamError);

        try {
            $this->insertParsedCombatLog(retryAfter: null, updatedAt: Carbon::now());

            // Act
            app()->call([$this->retryableJob(mayRetry: false), 'handle']);

            // Assert
            $this->assertNull(ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->value('retry_after'));
        } finally {
            ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->delete();
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handle_givenRetryDelayOfZero_stillSchedulesARetryThatComesDue(): void
    {
        // Arrange
        Carbon::setTestNow(Carbon::parse('2026-12-09 10:00:00'));
        config(['keystoneguru.raider_io.combat_log_polling.transient_failure_retry_delay_minutes' => 0]);
        $this->stubSegmentsUnavailable(CombatLogSegmentsUnavailableReason::UpstreamError);

        try {
            $this->insertParsedCombatLog(retryAfter: null, updatedAt: Carbon::now());

            // Act
            app()->call([$this->retryableJob(mayRetry: true), 'handle']);

            // Assert
            $retryAfter = ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->firstOrFail()->retry_after?->toDateTimeString();
            $this->assertSame('2026-12-09 10:01:00', $retryAfter);
        } finally {
            ParsedCombatLog::query()->where('run_id', self::RETRY_RUN_ID)->delete();
            Carbon::setTestNow();
        }
    }

    /**
     * A failing scheduleRetry() fails the attempt, and the queue retries it: the budget must still be held
     * then, or the retried attempt would give it back a second time.
     *
     * @throws Exception
     */
    #[Test]
    public function handle_givenScheduleRetryThrows_keepsTheCriteriaBudget(): void
    {
        // Arrange
        $this->stubSegmentsUnavailable(CombatLogSegmentsUnavailableReason::UpstreamError);

        $timesReleased   = 0;
        $criteriaService = $this->createStubPublic(CombatLogParsingCriteriaServiceInterface::class);
        $criteriaService->method('releaseParsed')->willReturnCallback(static function () use (&$timesReleased): void {
            $timesReleased++;
        });
        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $criteriaService);

        $repository = $this->createStubPublic(ParsedCombatLogRepositoryInterface::class);
        $repository->method('scheduleRetry')->willThrowException(new RuntimeException('Deadlock found'));
        app()->instance(ParsedCombatLogRepositoryInterface::class, $repository);

        // Act
        $thrown = null;

        try {
            app()->call([$this->retryableJob(mayRetry: true), 'handle']);
        } catch (RuntimeException $e) {
            $thrown = $e;
        }

        // Assert
        $this->assertSame(0, $timesReleased);
        $this->assertInstanceOf(RuntimeException::class, $thrown);
    }

    /**
     * The criteria a polled run is dispatched with: the dungeon it was in, and the specs that were in it.
     *
     * @return CombatLogParsingCriterionCheck[]
     */
    private function criteria(): array
    {
        $band = new KeyLevelBand(12, 16);

        return [
            new CombatLogParsingCriterionCheck(Dungeon::class, 1, $band),
            new CombatLogParsingCriterionCheck(CharacterClassSpecialization::class, 2, $band),
        ];
    }

    private function stubSegmentsUnavailable(CombatLogSegmentsUnavailableReason $reason): void
    {
        $raiderIOApiService = $this->createStubPublic(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCombatLogSegmentsForRun')->willReturn(CombatLogSegmentsResult::unavailable($reason));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        app()->instance(CombatLogParsingCriteriaServiceInterface::class, $this->createStubPublic(CombatLogParsingCriteriaServiceInterface::class));
        app()->instance(CombatLogPollingHealthServiceInterface::class, $this->createStubPublic(CombatLogPollingHealthServiceInterface::class));
    }

    private function insertParsedCombatLog(?Carbon $retryAfter, Carbon $updatedAt): void
    {
        ParsedCombatLog::query()->insert([
            'run_id'      => self::RETRY_RUN_ID,
            'retry_after' => $retryAfter,
            'created_at'  => $updatedAt,
            'updated_at'  => $updatedAt,
        ]);
    }

    private function retryableJob(bool $mayRetry): ProcessCombatLogSegments
    {
        return new ProcessCombatLogSegments(
            new Season(),
            self::RETRY_RUN_ID,
            self::COMBAT_LOG_VERSION,
            null,
            $this->criteria(),
            self::CRITERIA_DATE,
            $mayRetry,
        );
    }

    private function repository(): ParsedCombatLogRepositoryInterface
    {
        return app(ParsedCombatLogRepositoryInterface::class);
    }

    private function jobWithCriteria(): ProcessCombatLogSegments
    {
        return new ProcessCombatLogSegments(
            new Season(),
            self::RUN_ID,
            self::COMBAT_LOG_VERSION,
            null,
            $this->criteria(),
            self::CRITERIA_DATE,
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function implausibleSegmentBodyProvider(): array
    {
        return [
            'xml error document' => ['<?xml version="1.0" encoding="UTF-8"?><Error><Code>AccessDenied</Code></Error>'],
            'html error page'    => ['<html><body>403 Forbidden</body></html>'],
            'empty body'         => [''],
        ];
    }

    /**
     * Stand-in for a successful download: writes plausible combat log content to the segment's temp path.
     */
    private function writeSegmentContents(string $url, string $tempPath): CurlDownloadResult
    {
        file_put_contents($tempPath, sprintf('8/2/2026 20:15:01.123-4  ENCOUNTER_START,from %s', $url));

        return self::downloadResult(true, 200);
    }

    private static function downloadResult(bool $succeeded, int $httpCode, int $errorNumber = CURLE_OK): CurlDownloadResult
    {
        return new CurlDownloadResult(
            succeeded:       $succeeded,
            httpCode:        $httpCode,
            errorNumber:     $errorNumber,
            errorMessage:    $errorNumber === CURLE_OK ? '' : sprintf('curl error %d', $errorNumber),
            durationSeconds: 0.5,
        );
    }
}
