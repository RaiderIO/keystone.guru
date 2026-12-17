<?php

namespace App\Service\CombatLog\Filters\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void parseZoneChangeFound(int $lineNr)
 */
#[LogEvent('parseZoneChangeFound', Level::Debug)]
interface MappingVersionCombatFilterLoggingInterface extends EventStructuredLoggingInterface
{
}
