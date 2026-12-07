<?php

namespace Tests\Fixtures;

use App\Logging\EventStructuredLoggingInterface;
use OutOfBoundsException;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;

/**
 * Records every event logged on a mocked EventStructuredLogging interface, so a test asserts on the events after
 * acting instead of stacking one __call expectation per event (PHPUnit checks every expectation's with() against
 * every call, so two expectations on __call reject each other's events).
 */
final class LoggedEvents
{
    /** @var list<array{name: string, context: array<int|string, mixed>}> */
    private array $events = [];

    public function __construct(Stub&EventStructuredLoggingInterface $log)
    {
        $log->method('__call')->willReturnCallback(function (string $name, array $arguments): void {
            $this->events[] = ['name' => $name, 'context' => $arguments];
        });
    }

    /**
     * @return list<string> The event names in the order they were logged
     */
    public function names(): array
    {
        return array_column($this->events, 'name');
    }

    public function count(string $event): int
    {
        return count(array_keys($this->names(), $event, true));
    }

    /**
     * @return array<int|string, mixed> The named arguments of the nth (zero-based) occurrence of the event
     */
    public function context(string $event, int $occurrence = 0): array
    {
        $matching = array_values(array_filter($this->events, static fn(array $logged) => $logged['name'] === $event));

        return $matching[$occurrence]['context'] ?? throw new OutOfBoundsException(
            sprintf('Event "%s" was logged %d time(s), occurrence %d requested', $event, count($matching), $occurrence),
        );
    }
}
