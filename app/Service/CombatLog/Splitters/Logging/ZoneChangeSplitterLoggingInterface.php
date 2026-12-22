<?php

namespace App\Service\CombatLog\Splitters\Logging;

use App\Logging\Attributes\LogEvent;
use Monolog\Level;

/**
 * @method void parseCombatLogEventTimestampNotSet()
 * @method void parseCombatLogEventZoneChangeEvent()
 * @method void parseCombatLogEventCombatLogVersionEvent()
 * @method void resetCurrentZone()
 * @method void reset()
 */
#[LogEvent('parseCombatLogEventTimestampNotSet')]
#[LogEvent('parseCombatLogEventZoneChangeEvent', Level::Debug)]
#[LogEvent('parseCombatLogEventCombatLogVersionEvent', Level::Debug)]
#[LogEvent('resetCurrentZone', Level::Debug)]
#[LogEvent('reset', Level::Debug)]
interface ZoneChangeSplitterLoggingInterface extends CombatLogSplitterLoggingInterface
{
}
