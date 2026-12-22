<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getCombatLogRouteStart(string $combatLogFilePath)
 * @method void getCombatLogRouteUnableToGenerateDungeonRouteFromDungeonOrRaid()
 * @method void getCombatLogRouteUnableToGenerateDungeonRouteFromChallengeMode()
 * @method void getCombatLogRouteEnemyEngagedInvalidNpcId(int $npcId)
 * @method void getCombatLogRouteEnemyKilledInvalidNpcId(int $npcId)
 * @method void getCombatLogRoutePlayerDiedUnableToFindCombatantInfo(string $playerGuid)
 * @method void getCombatLogRouteEnd()
 * @method void saveChallengeModeRunUnableToFindFloor(int $uiMapId)
 * @method void generateMapIconsUnableToFindFloor(string $uniqueId)
 * @method void generateMapIconsUnableToCalculateMapLocation(string $uniqueId, int $floorId)
 * @method void convertCombatLogRouteToDungeonRouteBuildFailedDeletingNewRoute(int $dungeonRouteId, string $exception)
 * @method void convertCombatLogRouteToDungeonRouteDiscardingAbandonedDraft(int $dungeonRouteId, int $draftDungeonRouteId)
 * @method void applyRegeneratedDungeonRouteDraftTakenOver(string $publicKey, int $dungeonRouteId, int $draftDungeonRouteId)
 * @method void applyRegeneratedDungeonRouteApplied(string $publicKey, int $dungeonRouteId, int $draftDungeonRouteId)
 */
#[LogEvent('getCombatLogRouteStart')]
#[LogEvent('getCombatLogRouteUnableToGenerateDungeonRouteFromDungeonOrRaid', Level::Warning)]
#[LogEvent('getCombatLogRouteUnableToGenerateDungeonRouteFromChallengeMode', Level::Warning)]
#[LogEvent('getCombatLogRouteEnemyEngagedInvalidNpcId')]
#[LogEvent('getCombatLogRouteEnemyKilledInvalidNpcId')]
#[LogEvent('getCombatLogRoutePlayerDiedUnableToFindCombatantInfo', Level::Warning)]
#[LogEvent('getCombatLogRouteEnd')]
#[LogEvent('saveChallengeModeRunUnableToFindFloor', Level::Warning)]
#[LogEvent('generateMapIconsUnableToFindFloor', Level::Warning)]
#[LogEvent('generateMapIconsUnableToCalculateMapLocation', Level::Warning)]
#[LogEvent('convertCombatLogRouteToDungeonRouteBuildFailedDeletingNewRoute', Level::Warning)]
#[LogEvent('convertCombatLogRouteToDungeonRouteDiscardingAbandonedDraft', Level::Warning)]
#[LogEvent('applyRegeneratedDungeonRouteDraftTakenOver', Level::Warning)]
#[LogEvent('applyRegeneratedDungeonRouteApplied')]
interface CombatLogRouteDungeonRouteServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
