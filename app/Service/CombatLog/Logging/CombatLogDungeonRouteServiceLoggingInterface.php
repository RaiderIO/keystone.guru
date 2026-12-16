<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;

/**
 * @method void convertCombatLogToDungeonRoutesStart(string $combatLogFilePath)
 * @method void convertCombatLogToDungeonRoutesEnd()
 */
#[LogEvent('convertCombatLogToDungeonRoutesStart')]
#[LogEvent('convertCombatLogToDungeonRoutesEnd')]
interface CombatLogDungeonRouteServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
