<?php

namespace App\Service\Notification\MappingVersion;

use App\Service\Notification\MappingVersion\Dtos\MappingVersionScanResult;
use Illuminate\Support\Carbon;

/**
 * Announces mapping versions that arrived since the previous scan: to the owners of routes a newer
 * mapping version makes upgradable, and to everyone when a dungeon got its first mapping version.
 *
 * Mapping versions arrive through the seeder, so this observes the table rather than being called
 * from the code that writes it.
 */
interface MappingVersionNotificationScanServiceInterface
{
    public function scan(Carbon $now): MappingVersionScanResult;
}
