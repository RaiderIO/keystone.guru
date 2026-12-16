<?php

namespace App\Service\CombatLog\Builders\Logging;

use App\Logging\Attributes\LogEvent;
use Monolog\Level;

/**
 * @method void buildKillZonesFloorAssigningDefaultFloor(?int $currentFloorId)
 * @method void buildKillZonesNewCurrentFloor(int $floorId, ?int $uiMapId)
 * @method void buildKillZonesNewCurrentFloorFromResolvedEnemy(int $enemyId, int $floorId, int $uiMapId)
 * @method void buildKillZonesCreateNewActivePull()
 * @method void buildKillZonesCreateNewActivePullChainPullCompleted()
 * @method void buildKillZonesCreateNewActiveChainPull(float $activePullAverageHPPercent, int $chainPullDetectionHPPercent)
 * @method void buildKillZonesUnableToFindEnemyForNpc(string $uniqueUid)
 * @method void buildKillZonesEnemyEngaged(string $uniqueUid, string $timestamp)
 * @method void buildKillZonesEnemyKilled(string $uniqueUid, string $timestamp)
 * @method void buildKillZonesNotAllSpellsAssigned(int $totalAssignedSpells, int $totalSpells)
 * @method void buildKillZonesCreateNewFinalPull(array<int, string> $guids)
 * @method void determineSpellsCastBetweenInvalidSpellIdBetween(int $spellId)
 * @method void determineSpellsCastBetweenInvalidSpellIdAfter(int $spellId)
 */
#[LogEvent('buildKillZonesFloorAssigningDefaultFloor')]
#[LogEvent('buildKillZonesNewCurrentFloor', Level::Debug)]
#[LogEvent('buildKillZonesNewCurrentFloorFromResolvedEnemy', Level::Debug)]
#[LogEvent('buildKillZonesCreateNewActivePull', Level::Debug)]
#[LogEvent('buildKillZonesCreateNewActivePullChainPullCompleted', Level::Debug)]
#[LogEvent('buildKillZonesCreateNewActiveChainPull', Level::Debug)]
#[LogEvent('buildKillZonesUnableToFindEnemyForNpc', Level::Debug)]
#[LogEvent('buildKillZonesEnemyEngaged', Level::Debug)]
#[LogEvent('buildKillZonesEnemyKilled', Level::Debug)]
#[LogEvent('buildKillZonesNotAllSpellsAssigned')]
#[LogEvent('buildKillZonesCreateNewFinalPull', Level::Debug)]
#[LogEvent('determineSpellsCastBetweenInvalidSpellIdBetween')]
#[LogEvent('determineSpellsCastBetweenInvalidSpellIdAfter', Level::Warning)]
interface CombatLogRouteDungeonRouteBuilderLoggingInterface extends DungeonRouteBuilderLoggingInterface
{
}
