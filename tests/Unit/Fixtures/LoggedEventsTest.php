<?php

namespace Tests\Unit\Fixtures;

use OutOfBoundsException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;
use Tests\Unit\App\Logging\TestableEventLoggingInterface;

#[Group('Logging')]
#[Group('EventStructuredLogging')]
class LoggedEventsTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    public function names_givenSeveralLoggedEvents_returnsTheirNamesInLoggingOrder(): void
    {
        // Arrange
        $log          = $this->createStub(TestableEventLoggingInterface::class);
        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $log->somethingWarned(itemId: 1);
        $log->somethingBroke(itemId: 2, exceptionClass: 'RuntimeException');
        $log->somethingWarned(itemId: 3);

        // Assert
        $this->assertSame(['somethingWarned', 'somethingBroke', 'somethingWarned'], $loggedEvents->names());
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function count_givenRepeatedAndAbsentEvents_returnsHowOftenEachWasLogged(): void
    {
        // Arrange
        $log          = $this->createStub(TestableEventLoggingInterface::class);
        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $log->somethingWarned(itemId: 1);
        $log->somethingBroke(itemId: 2, exceptionClass: 'RuntimeException');
        $log->somethingWarned(itemId: 3);

        // Assert
        $this->assertSame(2, $loggedEvents->count('somethingWarned'));
        $this->assertSame(1, $loggedEvents->count('somethingBroke'));
        $this->assertSame(0, $loggedEvents->count('somethingInformed'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function context_givenRepeatedEvent_returnsTheNamedArgumentsOfTheRequestedOccurrence(): void
    {
        // Arrange
        $log          = $this->createStub(TestableEventLoggingInterface::class);
        $loggedEvents = LoggingFixtures::recordEvents($log);

        // Act
        $log->somethingWarned(itemId: 1);
        $log->somethingBroke(itemId: 2, exceptionClass: 'RuntimeException');
        $log->somethingWarned(itemId: 3);

        // Assert
        $this->assertSame(['itemId' => 1], $loggedEvents->context('somethingWarned'));
        $this->assertSame(['itemId' => 3], $loggedEvents->context('somethingWarned', 1));
        $this->assertSame(['itemId' => 2, 'exceptionClass' => 'RuntimeException'], $loggedEvents->context('somethingBroke'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function context_givenOccurrenceThatWasNotLogged_throwsOutOfBoundsException(): void
    {
        // Arrange
        $log          = $this->createStub(TestableEventLoggingInterface::class);
        $loggedEvents = LoggingFixtures::recordEvents($log);
        $log->somethingWarned(itemId: 1);

        // Assert
        $this->expectException(OutOfBoundsException::class);
        $this->expectExceptionMessage('Event "somethingWarned" was logged 1 time(s), occurrence 1 requested');

        // Act
        $loggedEvents->context('somethingWarned', 1);
    }
}
