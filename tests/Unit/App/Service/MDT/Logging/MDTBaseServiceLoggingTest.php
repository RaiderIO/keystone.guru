<?php

namespace Tests\Unit\App\Service\MDT\Logging;

use App\Logic\MDT\Exception\LegacyMDTDecodeException;
use App\Logic\MDT\Exception\MDT2DecodeException;
use App\Service\MDT\Logging\MDTBaseServiceLogging;
use App\Service\MDT\Logging\MDTBaseServiceLoggingInterface;
use App\Service\MDT\Logging\MDTExportStringServiceLogging;
use App\Service\MDT\Logging\MDTImportStringServiceLogging;
use Illuminate\Support\Facades\Log;
use Monolog\Level;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

/**
 * Guards the levels of the decode-failure log events: which one alerts (error - Discord + Sentry) and which
 * ones only show up in the logs (warning) is their entire point, and the service-level tests can only assert
 * which event was raised, not at what level it lands.
 */
#[Group('Logging')]
#[Group('MDTBaseServiceLogging')]
class MDTBaseServiceLoggingTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    public function decodeFailed_givenAnyString_logsAtWarningLevel(): void
    {
        // Arrange
        config(['app.log_level' => 'debug']);

        $logManager = LoggingFixtures::createLogManager($this);
        Log::swap($logManager);

        $logManager
            ->expects($this->once())
            ->method('log')
            ->with(
                Level::Warning->getName(),
                $this->stringContains('decodeFailed'),
                $this->callback(static fn(array $context) => ($context['string'] ?? null) === '!abc' &&
                    ($context['exceptionClass'] ?? null) === LegacyMDTDecodeException::class &&
                    ($context['message'] ?? null) === 'Failed to decompress data'),
            );

        // Act
        (new MDTBaseServiceLogging())->decodeFailed('!abc', LegacyMDTDecodeException::class, 'Failed to decompress data');

        // Assert
        // Already checked by the mock expectation
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function decodePasteDefectFailed_givenAnyString_logsAtWarningLevel(): void
    {
        // Arrange
        config(['app.log_level' => 'debug']);

        $logManager = LoggingFixtures::createLogManager($this);
        Log::swap($logManager);

        $logManager
            ->expects($this->once())
            ->method('log')
            ->with(
                Level::Warning->getName(),
                $this->stringContains('decodePasteDefectFailed'),
                $this->callback(static fn(array $context) => ($context['string'] ?? null) === '!~MDT2~abc' &&
                    ($context['exceptionClass'] ?? null) === MDT2DecodeException::class &&
                    ($context['message'] ?? null) === 'Unable to decode Base64 payload' &&
                    ($context['pasteDefect'] ?? null) === 'truncated'),
            );

        // Act
        (new MDTBaseServiceLogging())->decodePasteDefectFailed('!~MDT2~abc', MDT2DecodeException::class, 'Unable to decode Base64 payload', 'truncated');

        // Assert
        // Already checked by the mock expectation
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function decodeUnexpectedExceptionFailed_givenAnyString_logsAtErrorLevel(): void
    {
        // Arrange
        config(['app.log_level' => 'debug']);

        $logManager = LoggingFixtures::createLogManager($this);
        Log::swap($logManager);

        $logManager
            ->expects($this->once())
            ->method('log')
            ->with(
                Level::Error->getName(),
                $this->stringContains('decodeUnexpectedExceptionFailed'),
                $this->callback(static fn(array $context) => ($context['string'] ?? null) === '!abc' &&
                    ($context['exceptionClass'] ?? null) === 'RuntimeException' &&
                    ($context['message'] ?? null) === 'Failed to decompress data'),
            );

        // Act
        (new MDTBaseServiceLogging())->decodeUnexpectedExceptionFailed('!abc', 'RuntimeException', 'Failed to decompress data');

        // Assert
        // Already checked by the mock expectation - the exceptionClass/message context keys fingerprint the Sentry issue
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function decodeInvalidStringFailed_givenAnyString_logsAtWarningLevel(): void
    {
        // Arrange
        config(['app.log_level' => 'debug']);

        $logManager = LoggingFixtures::createLogManager($this);
        Log::swap($logManager);

        $logManager
            ->expects($this->once())
            ->method('log')
            ->with(
                Level::Warning->getName(),
                $this->stringContains('decodeInvalidStringFailed'),
                $this->callback(static fn(array $context) => ($context['string'] ?? null) === 'garbage' &&
                    ($context['exceptionClass'] ?? null) === 'RuntimeException' &&
                    ($context['message'] ?? null) === 'Invalid prefix'),
            );

        // Act
        (new MDTBaseServiceLogging())->decodeInvalidStringFailed('garbage', 'RuntimeException', 'Invalid prefix');

        // Assert
        // Already checked by the mock expectation
    }

    /**
     * The decode events fingerprint their Sentry issues by message, and that message must not follow the subclass
     * that happens to log it: a generated #[LogEvent] would log MDTImportStringServiceLogging::... instead.
     *
     * @param class-string<MDTBaseServiceLoggingInterface> $class
     *
     * @throws Exception
     */
    #[Test]
    #[DataProvider('decodeUnexpectedExceptionFailed_givenSubclass_logsTheBaseClassMessage_Provider')]
    public function decodeUnexpectedExceptionFailed_givenSubclass_logsTheBaseClassMessage(string $class): void
    {
        // Arrange
        config(['app.log_level' => 'debug', 'app.type' => 'production']);

        $logManager = LoggingFixtures::createLogManagerStub($this);
        $messages   = [];
        $logManager->method('log')->willReturnCallback(static function (string $level, string $message) use (&$messages): void {
            $messages[] = $message;
        });
        Log::swap($logManager);
        $log = new $class();

        // Act
        $log->decodeUnexpectedExceptionFailed('!abc', 'RuntimeException', 'Failed to decompress data');

        // Assert
        $this->assertSame(['MDTBaseServiceLogging::decodeUnexpectedExceptionFailed'], $messages);
    }

    /**
     * @return array<string, array{class-string<MDTBaseServiceLoggingInterface>}>
     */
    public static function decodeUnexpectedExceptionFailed_givenSubclass_logsTheBaseClassMessage_Provider(): array
    {
        return [
            'import' => [MDTImportStringServiceLogging::class],
            'export' => [MDTExportStringServiceLogging::class],
        ];
    }
}
