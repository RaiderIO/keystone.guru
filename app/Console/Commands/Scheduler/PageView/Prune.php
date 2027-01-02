<?php

namespace App\Console\Commands\Scheduler\PageView;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Repositories\Interfaces\PageViewCountRepositoryInterface;
use App\Repositories\Interfaces\PageViewRepositoryInterface;
use App\Repositories\Interfaces\UserDungeonViewWeekRepositoryInterface;
use Illuminate\Support\Carbon;

class Prune extends SchedulerCommand
{
    protected $signature = 'page-views:prune';

    protected $description = 'Aggregates completed days and weeks of page views into counts, then deletes page view records and weekly counts older than the configured retention period';

    public function handle(
        PageViewRepositoryInterface            $pageViewRepository,
        PageViewCountRepositoryInterface       $pageViewCountRepository,
        UserDungeonViewWeekRepositoryInterface $userDungeonViewWeekRepository,
    ): int {
        return $this->trackTime(function () use ($pageViewRepository, $pageViewCountRepository, $userDungeonViewWeekRepository): void {
            $retentionDays = config('keystoneguru.page_views.retention_days');

            $this->aggregateCompletedDays($pageViewCountRepository, $retentionDays);
            $this->aggregateCompletedWeeks($userDungeonViewWeekRepository, $retentionDays);
            $this->pruneWeeks($userDungeonViewWeekRepository);

            $cutoff       = now()->subDays($retentionDays);
            $batchSize    = 10000;
            $totalDeleted = 0;

            do {
                $deleted = $pageViewRepository->deleteCreatedBefore($cutoff, $batchSize);

                $totalDeleted += $deleted;
            } while ($deleted === $batchSize);

            $this->info(sprintf('Pruned %d page view records older than %d days.', $totalDeleted, $retentionDays));
        });
    }

    /**
     * Aggregates every completed day since the last aggregated one. Days older than the retention window are skipped:
     * the prune may already have deleted part of them, and a partial count would be wrong.
     */
    private function aggregateCompletedDays(PageViewCountRepositoryInterface $pageViewCountRepository, int $retentionDays): void
    {
        $from           = Carbon::today()->subDays($retentionDays - 1);
        $latestViewedOn = $pageViewCountRepository->getLatestViewedOn();
        if ($latestViewedOn !== null && $latestViewedOn->gte($from)) {
            $from = $latestViewedOn->copy()->addDay();
        }

        $yesterday       = Carbon::yesterday();
        $aggregatedDays  = 0;
        $aggregatedCount = 0;
        for ($day = $from->copy(); $day->lte($yesterday); $day->addDay()) {
            $aggregatedCount += $pageViewCountRepository->aggregateDay($day);
            $aggregatedDays++;
        }

        $this->info(sprintf('Aggregated %d page view counts over %d days.', $aggregatedCount, $aggregatedDays));
    }

    /**
     * Aggregates every completed week since the last aggregated one, Monday to Sunday. A week that starts before the
     * retention window is skipped, for the same reason as in {@see self::aggregateCompletedDays()}.
     */
    private function aggregateCompletedWeeks(UserDungeonViewWeekRepositoryInterface $userDungeonViewWeekRepository, int $retentionDays): void
    {
        $from            = Carbon::today()->subDays($retentionDays - 1)->max(Carbon::parse(config('keystoneguru.page_views.dungeon_view_weeks.first_week_start')));
        $latestWeekStart = $userDungeonViewWeekRepository->getLatestWeekStart();
        if ($latestWeekStart !== null) {
            $from = $from->max($latestWeekStart->addWeek());
        }

        $weekStart = $from->isMonday() ? $from->copy() : $from->copy()->next(Carbon::MONDAY);

        $aggregatedWeeks = 0;
        $aggregatedCount = 0;
        for (; $weekStart->copy()->addWeek()->lte(Carbon::today()); $weekStart->addWeek()) {
            $aggregatedCount += $userDungeonViewWeekRepository->aggregateWeek($weekStart);
            $aggregatedWeeks++;
        }

        $this->info(sprintf('Aggregated %d dungeon view counts over %d weeks.', $aggregatedCount, $aggregatedWeeks));
    }

    private function pruneWeeks(UserDungeonViewWeekRepositoryInterface $userDungeonViewWeekRepository): void
    {
        $retentionMonths = config('keystoneguru.page_views.dungeon_view_weeks.retention_months');

        // Also catches a user who opted out or left while the weeks above were being written
        $withoutUser = $userDungeonViewWeekRepository->deleteForOptedOutAndDeletedUsers();
        $expired     = $userDungeonViewWeekRepository->deleteWeeksBefore(Carbon::today()->subMonths($retentionMonths));

        $this->info(sprintf(
            'Pruned %d dungeon view counts older than %d months and %d of users who opted out or deleted their account.',
            $expired,
            $retentionMonths,
            $withoutUser,
        ));
    }
}
