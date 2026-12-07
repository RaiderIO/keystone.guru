<?php

namespace App\Service\Notification\Dtos;

use App\Models\Notification\Enums\NotificationType;
use Illuminate\Support\Carbon;

/**
 * How many notifications went out over a range of days, and so how much mail they would have been.
 */
readonly class NotificationVolume
{
    /**
     * @param array<int, NotificationVolumeFigures> $days   One entry per day and type that saw any notification, oldest first.
     * @param NotificationVolumeFigures|null        $maxDay The day with the highest email upper bound over all types; null when no day saw any.
     */
    public function __construct(
        public Carbon                     $from,
        public Carbon                     $to,
        public ?NotificationType          $type,
        public array                      $days,
        public NotificationVolumeFigures  $totals,
        public ?NotificationVolumeFigures $maxDay,
    ) {
    }
}
