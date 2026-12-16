<?php

namespace App\Service\CombatLog\Builders\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getCombatLogRouteStart()
 * @method void getCombatLogRouteEnemyCouldNotBeResolved(?int $npcId, ?string $spawnUid)
 * @method void getCombatLogRouteSpellFloorNotFound(?int $uiMapId)
 * @method void getCombatLogRoutePlayerDeathFloorNotFound(?int $uiMapId)
 * @method void getCombatLogRouteEnd()
 */
#[LogEvent('getCombatLogRouteStart')]
#[LogEvent('getCombatLogRouteEnemyCouldNotBeResolved', Level::Debug)]
#[LogEvent('getCombatLogRouteSpellFloorNotFound')]
#[LogEvent('getCombatLogRoutePlayerDeathFloorNotFound')]
#[LogEvent('getCombatLogRouteEnd')]
interface CombatLogRouteCorrectionBuilderLoggingInterface extends EventStructuredLoggingInterface
{
}
