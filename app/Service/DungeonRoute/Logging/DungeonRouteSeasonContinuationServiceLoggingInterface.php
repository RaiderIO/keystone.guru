<?php

namespace App\Service\DungeonRoute\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void continueInNewerSeasonStart(int $sourceDungeonRouteId)
 * @method void continueInNewerSeasonNoContinuationSeason(int $sourceDungeonRouteId)
 * @method void continueInNewerSeasonFailed(int $sourceDungeonRouteId, int $continuationDungeonRouteId)
 * @method void continueInNewerSeasonEnd(int $continuationDungeonRouteId, int $seasonId)
 */
#[LogEvent('continueInNewerSeasonStart')]
#[LogEvent('continueInNewerSeasonNoContinuationSeason', Level::Info)]
#[LogEvent('continueInNewerSeasonFailed', Level::Error)]
#[LogEvent('continueInNewerSeasonEnd')]
interface DungeonRouteSeasonContinuationServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
