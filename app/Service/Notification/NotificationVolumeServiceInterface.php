<?php

namespace App\Service\Notification;

use App\Models\Notification\Enums\NotificationType;
use App\Service\Notification\Dtos\NotificationVolume;
use Illuminate\Support\Carbon;

interface NotificationVolumeServiceInterface
{
    /**
     * The notification volume of every day from $from up to and including $to, optionally of one type only.
     */
    public function getVolume(Carbon $from, Carbon $to, ?NotificationType $type): NotificationVolume;
}
