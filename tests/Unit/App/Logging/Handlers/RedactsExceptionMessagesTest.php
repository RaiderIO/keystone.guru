<?php

namespace Tests\Unit\App\Logging\Handlers;

use App\Logging\Handlers\RedactsExceptionMessages;
use Illuminate\Database\QueryException;
use Illuminate\Log\Logger;
use Monolog\Handler\TestHandler;
use Monolog\Logger as Monolog;
use PDOException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

#[Group('Logging')]
final class RedactsExceptionMessagesTest extends PublicTestCase
{
    /**
     * The framework logs a reported exception under its own message, and that record is what the Discord channel posts.
     */
    #[Test]
    public function invoke_givenTheFrameworksRecordOfAQueryException_logsTheMessageWithoutTheBindings(): void
    {
        // Arrange
        $testHandler = new TestHandler();
        $logger      = new Logger(new Monolog('testing', [$testHandler]));
        new RedactsExceptionMessages()($logger);
        $exception = new QueryException(
            'mysql::write',
            'insert into `users` (`email`, `password`) values (?, ?)',
            ['leaky.user@example.com', '$2y$12$K3xQ9vLmT7pRw2sYz8aBcOeFgHiJkLmNoPqRsTuVwXyZ0123456789'],
            new PDOException("SQLSTATE[23000]: Integrity constraint violation: 1062 Duplicate entry 'leaky.user@example.com' for key 'users_email_unique'"),
        );

        // Act
        $logger->error($exception->getMessage(), ['exception' => $exception]);

        // Assert
        $message = $testHandler->getRecords()[0]->message;
        self::assertStringNotContainsString('leaky.user@example.com', $message);
        self::assertStringNotContainsString('$2y$12$K3xQ9vLmT7pRw2sYz8aBc', $message);
        self::assertStringContainsString('insert into `users` (`email`, `password`) values (?, ?)', $message);
    }

    #[Test]
    public function invoke_givenARecordWithItsOwnMessage_leavesTheMessageUnchanged(): void
    {
        // Arrange
        $testHandler = new TestHandler();
        $logger      = new Logger(new Monolog('testing', [$testHandler]));
        new RedactsExceptionMessages()($logger);

        // Act
        $logger->error('MDTImportServiceLogging::importError', ['exception' => new RuntimeException("Duplicate entry 'a' for key 'b'")]);

        // Assert
        self::assertSame('MDTImportServiceLogging::importError', $testHandler->getRecords()[0]->message);
    }
}
