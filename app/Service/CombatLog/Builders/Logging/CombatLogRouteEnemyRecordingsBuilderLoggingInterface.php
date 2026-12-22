<?php

namespace App\Service\CombatLog\Builders\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void buildUnableToCalculateMapLocation(int $dungeonRouteId, ?int $npcId, int $floorId)
 * @method void buildSkippingNpcWithoutEnemyForces(int $dungeonRouteId, int $npcId)
 * @method void replaceFailed(int $dungeonRouteId, string $exception)
 */
#[LogEvent('buildUnableToCalculateMapLocation', Level::Warning)]
#[LogEvent('buildSkippingNpcWithoutEnemyForces', Level::Debug)]
#[LogEvent('replaceFailed', Level::Error)]
interface CombatLogRouteEnemyRecordingsBuilderLoggingInterface extends EventStructuredLoggingInterface
{
}
