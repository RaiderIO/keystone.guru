<?php

namespace App\Service\Notification\MappingVersion;

use Illuminate\Support\Carbon;

/**
 * Tells route owners that a newer mapping version of their dungeon makes their routes upgradable.
 * Mapping versions only reach production through the seeder, so this runs once after each deploy.
 */
interface MappingVersionNotificationServiceInterface
{
    /**
     * Notifies, for the newest mapping version of every visible dungeon and game version that was not
     * announced more than {@see MappingVersionNotificationService::RESUME_DAYS} days ago, the authors of routes on an older one that were edited within the last
     * {@see MappingVersionNotificationService::RECENTLY_EDITED_MONTHS} months.
     *
     * @return array<int, int> The ids of the mapping versions whose route owners were notified.
     */
    public function notifyUpgradableRouteOwners(Carbon $now): array;
}
