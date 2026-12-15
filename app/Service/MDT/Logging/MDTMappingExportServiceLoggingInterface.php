<?php

namespace App\Service\MDT\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getDungeonEnemiesEnemiesWithoutNpcIdFound(array<int, int> $enemyIds)
 */
#[LogEvent('getDungeonEnemiesEnemiesWithoutNpcIdFound', Level::Warning)]
interface MDTMappingExportServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
