<?php

namespace App\Service\CombatLogEvent\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Exception;
use Monolog\Level;

/**
 * @method void getCombatLogEventsStart(array<string, mixed> $filters)
 * @method void getCombatLogEventsException(Exception $e)
 * @method void getCombatLogEventsEnd()
 * @method void getGeotileGridAggregationStart(array<string, mixed> $filters)
 * @method void getGeotileGridAggregationException(Exception $e)
 * @method void getGeotileGridAggregationEnd()
 * @method void getRunCountResult(int $runCount)
 * @method void getRunCountException(Exception $e)
 * @method void getRunCountPerDungeonResult(array<int, int> $runCount)
 * @method void getRunCountPerDungeonException(Exception $e)
 * @method void getAvailableDateRangeResult(int $start, int $end)
 * @method void getAvailableDateRangeException(Exception $e)
 */
#[LogEvent('getCombatLogEventsStart')]
#[LogEvent('getCombatLogEventsException', Level::Error)]
#[LogEvent('getCombatLogEventsEnd')]
#[LogEvent('getGeotileGridAggregationStart')]
#[LogEvent('getGeotileGridAggregationException', Level::Error)]
#[LogEvent('getGeotileGridAggregationEnd')]
#[LogEvent('getRunCountResult', Level::Debug)]
#[LogEvent('getRunCountException', Level::Error)]
#[LogEvent('getRunCountPerDungeonResult', Level::Debug)]
#[LogEvent('getRunCountPerDungeonException', Level::Error)]
#[LogEvent('getAvailableDateRangeResult', Level::Debug)]
#[LogEvent('getAvailableDateRangeException', Level::Error)]
interface CombatLogEventServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
