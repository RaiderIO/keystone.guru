<?php

namespace Tests\Feature\Routes;

use Cron\CronExpression;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schedule as ScheduleFacade;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Schedule')]
final class ConsoleScheduleTest extends PublicTestCase
{
    /** Commands that run long, call an upstream (AWS included) or are unsafe to run twice at once. */
    private const array COMMANDS_WITH_OVERLAP_LOCK = [
        'affixgroupeasetiers:refresh',
        'combatlog:buildencountermechanics',
        'combatlog:buildnpcworthmetrics',
        'combatlog:buildwalkgraphs',
        'combatlog:detectstaledata',
        'combatlog:pollruns',
        'dungeonroute:deleteexpired',
        'dungeonroute:refreshoutdatedthumbnails',
        'livesession:cleanup-expired',
        'patreon:refreshmembers',
        'scheduler:telemetry',
        'scheduler:telemetrydaily',
        'thumbnail:deleteexpiredjobs',
        'thumbnail:ensureheroes',
        'thumbnail:expireinactive',
        'wagotools:checkforspelldescriptionpatch',
    ];

    /** What withoutOverlapping() uses when it is called without an expiry. */
    private const int FRAMEWORK_DEFAULT_EXPIRY_MINUTES = 1440;

    private Schedule $schedule;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // Production schedules every command; the test environment's own schedule lacks the guarded ones
        config(['app.type' => 'production', 'app.debug' => false]);

        $this->schedule = new Schedule();
        $this->app->instance(Schedule::class, $this->schedule);
        ScheduleFacade::clearResolvedInstance(Schedule::class);

        require base_path('routes/console.php');
    }

    #[Test]
    public function schedule_givenLongOrUpstreamCommand_returnsEventWithOverlapLock(): void
    {
        // Arrange
        $eventsByCommand = $this->getEvents()->groupBy(fn(Event $event): string => $this->getCommandName($event));

        // Act
        $lockedCommands = $eventsByCommand
            ->filter(static fn(Collection $events): bool => $events->every(static fn(Event $event): bool => $event->withoutOverlapping))
            ->keys()
            ->all();
        $commandsWithoutLock = array_values(array_diff(self::COMMANDS_WITH_OVERLAP_LOCK, $lockedCommands));

        // Assert
        $this->assertSame([], $commandsWithoutLock, sprintf(
            'Not scheduled, or scheduled without withoutOverlapping(<minutes>): %s',
            implode(', ', $commandsWithoutLock),
        ));
    }

    #[Test]
    public function schedule_givenOverlapLock_returnsExplicitExpiryThatCostsAtMostOneRun(): void
    {
        // Arrange
        $lockedEvents = $this->getEvents()->filter(static fn(Event $event): bool => $event->withoutOverlapping);

        // Act
        $violations = $lockedEvents
            ->map(fn(Event $event): ?string => $this->getExpiryViolation($event))
            ->filter()
            ->values()
            ->all();

        // Assert
        $this->assertGreaterThanOrEqual(count(self::COMMANDS_WITH_OVERLAP_LOCK), $lockedEvents->count());
        $this->assertSame([], $violations, implode(PHP_EOL, $violations));
    }

    private function getExpiryViolation(Event $event): ?string
    {
        $command         = $this->getCommandName($event);
        $intervalMinutes = $this->getIntervalMinutes($event);

        if ($event->expiresAt === self::FRAMEWORK_DEFAULT_EXPIRY_MINUTES) {
            return sprintf('%s: withoutOverlapping() has no explicit expiry', $command);
        }

        if ($event->expiresAt >= $intervalMinutes * 2) {
            return sprintf('%s: a lock of %d minutes left by a killed run silences more than one run of every %d minutes', $command, $event->expiresAt, $intervalMinutes);
        }

        if ($intervalMinutes <= 60 && $event->expiresAt <= $intervalMinutes) {
            return sprintf('%s: a lock of %d minutes is gone before the next run, %d minutes later', $command, $event->expiresAt, $intervalMinutes);
        }

        return null;
    }

    private function getIntervalMinutes(Event $event): int
    {
        $cronExpression = new CronExpression($event->expression);
        $now            = Carbon::parse('2026-01-05 00:00:00', 'UTC');

        return (int)Carbon::instance($cronExpression->getNextRunDate($now))
            ->diffInMinutes(Carbon::instance($cronExpression->getNextRunDate($now, 1)));
    }

    private function getCommandName(Event $event): string
    {
        return preg_match('/artisan[\'"]?\s+(\S+)/', (string)$event->command, $matches) === 1 ? $matches[1] : (string)$event->command;
    }

    /** @return Collection<int, Event> */
    private function getEvents(): Collection
    {
        return collect($this->schedule->events());
    }
}
