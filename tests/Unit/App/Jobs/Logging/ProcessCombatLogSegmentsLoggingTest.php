<?php

namespace Tests\Unit\App\Jobs\Logging;

use App\Jobs\Logging\ProcessCombatLogSegmentsLoggingInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * handleSegmentsNotAvailable() logs at info, not error: the sentry log channel (config/logging.php) alerts on
 * error level, and segments that are not available yet are an expected, recurring state. Asserted directly
 * against the concrete logging class, since a mocked interface (as used elsewhere in this job's own test
 * suite) can't observe the level.
 */
#[Group('Logging')]
#[Group('ProcessCombatLogSegmentsLogging')]
#[Group(Tier::LIGHT)]
final class ProcessCombatLogSegmentsLoggingTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['app.log_level' => 'debug', 'app.type' => 'local']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handleSegmentsNotAvailable_givenCalled_logsAtInfoNotError(): void
    {
        // Arrange
        $logManager = LoggingFixtures::createLogManager($this);
        app()->instance('log', $logManager);

        $logManager->expects($this->once())->method('log')->with('INFO');

        /** @var ProcessCombatLogSegmentsLoggingInterface $log */
        $log = app(ProcessCombatLogSegmentsLoggingInterface::class);

        // Act
        $log->handleSegmentsNotAvailable(37830910, 'upstream_error');
    }

    /**
     * Warning, not error, for the same reason: a log we cannot parse costs the one run it came from, whose
     * parsing budget is given back, and only a lot of them at once is worth paging for - which
     * combatlog:reportpollinghealth does. The detail stays in the logs at warning level.
     *
     * @throws Exception
     */
    #[Test]
    public function handleParseError_givenCalled_logsAtWarningNotError(): void
    {
        // Arrange
        $logManager = LoggingFixtures::createLogManager($this);
        app()->instance('log', $logManager);

        $logManager->expects($this->once())->method('log')->with('WARNING');

        /** @var ProcessCombatLogSegmentsLoggingInterface $log */
        $log = app(ProcessCombatLogSegmentsLoggingInterface::class);

        // Act
        $log->handleParseError(37830910, 1, 22012000005, 42, 'InvalidArgumentException', 'Unable to parse', 'raw line');
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handleSegmentDownloadFailed_givenCalled_logsAtWarningNotError(): void
    {
        // Arrange
        $logManager = LoggingFixtures::createLogManager($this);
        app()->instance('log', $logManager);

        $logManager->expects($this->once())->method('log')->with('WARNING');

        /** @var ProcessCombatLogSegmentsLoggingInterface $log */
        $log = app(ProcessCombatLogSegmentsLoggingInterface::class);

        // Act
        $log->handleSegmentDownloadFailed(
            37830910,
            1,
            '/tmp/run_37830910_segment_1.txt',
            503,
            CURLE_OK,
            '',
            0.4,
            'logs.raiderio.net',
            'AccessDenied',
            'Access Denied',
            '20261214T120000Z',
            300,
            true,
            '20261214',
            'us-east-1',
            '2026-12-14T12:00:01.000Z',
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handleSegmentPermanentlyUndownloadable_givenCalled_logsAtWarningNotError(): void
    {
        // Arrange
        $logManager = LoggingFixtures::createLogManager($this);
        app()->instance('log', $logManager);

        $logManager->expects($this->once())->method('log')->with('WARNING');

        /** @var ProcessCombatLogSegmentsLoggingInterface $log */
        $log = app(ProcessCombatLogSegmentsLoggingInterface::class);

        // Act
        $log->handleSegmentPermanentlyUndownloadable(
            37830910,
            1,
            200,
            CURLE_BAD_CONTENT_ENCODING,
            'Error while processing content unencoding',
            'logs.raiderio.net',
            null,
            null,
            null,
            null,
            null,
            null,
            null,
            null,
        );
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function handleSegmentUrlExpiredRefetching_givenCalled_logsAtInfo(): void
    {
        // Arrange
        $logManager = LoggingFixtures::createLogManager($this);
        app()->instance('log', $logManager);

        $logManager->expects($this->once())->method('log')->with('INFO');

        /** @var ProcessCombatLogSegmentsLoggingInterface $log */
        $log = app(ProcessCombatLogSegmentsLoggingInterface::class);

        // Act
        $log->handleSegmentUrlExpiredRefetching(37830910, 2, 403, CURLE_OK);
    }
}
