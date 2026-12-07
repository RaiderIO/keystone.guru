<?php

namespace App\Service\Notification;

use App\Models\Notification\Enums\NotificationType;
use App\Repositories\Interfaces\Notification\GlobalNotificationReadRepositoryInterface;
use App\Repositories\Interfaces\Notification\NotificationMessageRepositoryInterface;
use App\Service\Notification\Dtos\NotificationVolume;
use App\Service\Notification\Dtos\NotificationVolumeFigures;
use Illuminate\Support\Carbon;

class NotificationVolumeService implements NotificationVolumeServiceInterface
{
    public function __construct(
        private readonly NotificationMessageRepositoryInterface    $notificationMessageRepository,
        private readonly GlobalNotificationReadRepositoryInterface $globalNotificationReadRepository,
    ) {
    }

    public function getVolume(Carbon $from, Carbon $to, ?NotificationType $type): NotificationVolume
    {
        $since = $from->copy()->startOfDay();
        $until = $to->copy()->addDay()->startOfDay();

        /** @var array<string, array{0: string, 1: string}> $dateAndTypeByKey */
        $dateAndTypeByKey = [];
        /** @var array<string, array<string, int>> $countsByKey */
        $countsByKey = [];

        foreach ($this->notificationMessageRepository->getTargetedVolumeByDay($since, $until, $type) as $targeted) {
            $key                                      = sprintf('%s|%s', $targeted['date'], $targeted['type']);
            $dateAndTypeByKey[$key]                   = [$targeted['date'], $targeted['type']];
            $countsByKey[$key]['targeted_messages']   = $targeted['messages'];
            $countsByKey[$key]['targeted_deliveries'] = $targeted['deliveries'];
            $countsByKey[$key]['reads']               = ($countsByKey[$key]['reads'] ?? 0) + $targeted['reads'];
        }

        foreach ($this->notificationMessageRepository->getGlobalVolumeByDay($since, $until, $type) as $global) {
            $key                                  = sprintf('%s|%s', $global['date'], $global['type']);
            $dateAndTypeByKey[$key]               = [$global['date'], $global['type']];
            $countsByKey[$key]['global_messages'] = $global['messages'];
            $countsByKey[$key]['global_audience'] = $global['audience'];
        }

        foreach ($this->globalNotificationReadRepository->getReadCountsByDay($since, $until, $type) as $globalReads) {
            $key                        = sprintf('%s|%s', $globalReads['date'], $globalReads['type']);
            $dateAndTypeByKey[$key]     = [$globalReads['date'], $globalReads['type']];
            $countsByKey[$key]['reads'] = ($countsByKey[$key]['reads'] ?? 0) + $globalReads['reads'];
        }

        ksort($dateAndTypeByKey);

        $days = [];
        foreach ($dateAndTypeByKey as $key => [$date, $dayType]) {
            $counts = $countsByKey[$key] ?? [];
            $days[] = new NotificationVolumeFigures(
                $date,
                $dayType,
                $counts['targeted_messages'] ?? 0,
                $counts['targeted_deliveries'] ?? 0,
                $counts['global_messages'] ?? 0,
                $counts['global_audience'] ?? 0,
                $counts['reads'] ?? 0,
            );
        }

        return new NotificationVolume(
            $since,
            $to->copy()->startOfDay(),
            $type,
            $days,
            NotificationVolumeFigures::sum(null, $days),
            $this->getMaxDay($days),
        );
    }

    /**
     * @param array<int, NotificationVolumeFigures> $days
     */
    private function getMaxDay(array $days): ?NotificationVolumeFigures
    {
        $figuresByDate = [];
        foreach ($days as $day) {
            $figuresByDate[(string)$day->date][] = $day;
        }

        $maxDay = null;
        foreach ($figuresByDate as $date => $figures) {
            $dayTotal = NotificationVolumeFigures::sum((string)$date, $figures);
            if ($maxDay === null || $dayTotal->emailUpperBound() > $maxDay->emailUpperBound()) {
                $maxDay = $dayTotal;
            }
        }

        return $maxDay;
    }
}
