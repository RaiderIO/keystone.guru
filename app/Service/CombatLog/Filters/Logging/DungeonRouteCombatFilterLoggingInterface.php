<?php

namespace App\Service\CombatLog\Filters\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void parseChallengeModeStartFound(int $lineNr)
 */
#[LogEvent('parseChallengeModeStartFound', Level::Debug)]
interface DungeonRouteCombatFilterLoggingInterface extends EventStructuredLoggingInterface
{
}
