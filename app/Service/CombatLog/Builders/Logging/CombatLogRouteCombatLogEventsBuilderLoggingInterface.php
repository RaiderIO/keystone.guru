<?php

namespace App\Service\CombatLog\Builders\Logging;

use App\Logging\Attributes\LogEvent;
use Monolog\Level;

/**
 * @method void getCombatLogEventsStart(?string $runId)
 * @method void getCombatLogEventsEnemyNotFound(int $npcId, int $mdtId)
 * @method void getCombatLogEventsEnemyCouldNotBeResolved(int $npcId, string $spawnUid)
 * @method void getCombatLogEventsSpellFloorCouldNotBeResolved(?int $uiMapId)
 * @method void getCombatLogEventsPlayerDeathFloorCouldNotBeResolved(?int $uiMapId)
 * @method void getCombatLogEventsEnd()
 */
#[LogEvent('getCombatLogEventsStart')]
#[LogEvent('getCombatLogEventsEnemyNotFound', Level::Warning)]
#[LogEvent('getCombatLogEventsEnemyCouldNotBeResolved', Level::Warning)]
#[LogEvent('getCombatLogEventsSpellFloorCouldNotBeResolved', Level::Warning)]
#[LogEvent('getCombatLogEventsPlayerDeathFloorCouldNotBeResolved', Level::Warning)]
#[LogEvent('getCombatLogEventsEnd')]
interface CombatLogRouteCombatLogEventsBuilderLoggingInterface extends CombatLogRouteDungeonRouteBuilderLoggingInterface
{
}
