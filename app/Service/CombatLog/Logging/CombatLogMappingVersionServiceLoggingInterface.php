<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void createMappingVersionFromChallengeModeStart(string $filePath)
 * @method void createMappingVersionFromChallengeModeNoChallengeModesFound()
 * @method void createMappingVersionFromChallengeModeMultipleChallengeModesFound(int $challengeModeCount)
 * @method void createMappingVersionFromChallengeModeEnd()
 * @method void createMappingVersionFromDungeonOrRaidEnd()
 * @method void createMappingVersionFromCombatLogTimestampNotSet()
 * @method void createMappingVersionFromCombatLogDungeonFromExistingMappingVersion(int $dungeonId)
 * @method void createMappingVersionFromCombatLogCurrentFloorFromMapChange(int $uiMapId, int $id)
 * @method void createMappingVersionFromCombatLogCurrentFloorDefaultFloor(int $dungeonId, int $defaultFloorId)
 * @method void createMappingVersionFromCombatLogSkipEntryNoDungeon()
 * @method void createMappingVersionFromCombatLogAddedNewFloorConnection(int $previousFloorId, int $currentFloorId)
 * @method void createMappingVersionFromCombatLogSkipEntryMapChangeFloorNotFound(int $uiMapId, int $dungeonId)
 * @method void createMappingVersionFromCombatLogSkipEntryNoFloor()
 * @method void createMappingVersionFromCombatLogUnableToFindNpc(int $floorId, int $npcId)
 * @method void createMappingVersionFromCombatLogSkipEnemyIsCritter(int $floorId, int $npcId)
 * @method void createMappingVersionFromCombatLogNewEnemy(int $floorId, int $npcId)
 */
#[LogEvent('createMappingVersionFromChallengeModeStart')]
#[LogEvent('createMappingVersionFromChallengeModeNoChallengeModesFound', Level::Debug)]
#[LogEvent('createMappingVersionFromChallengeModeMultipleChallengeModesFound', Level::Debug)]
#[LogEvent('createMappingVersionFromChallengeModeEnd')]
#[LogEvent('createMappingVersionFromDungeonOrRaidEnd')]
#[LogEvent('createMappingVersionFromCombatLogTimestampNotSet', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogDungeonFromExistingMappingVersion', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogCurrentFloorFromMapChange', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogCurrentFloorDefaultFloor', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogSkipEntryNoDungeon', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogAddedNewFloorConnection', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogSkipEntryMapChangeFloorNotFound', Level::Warning)]
#[LogEvent('createMappingVersionFromCombatLogSkipEntryNoFloor', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogUnableToFindNpc', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogSkipEnemyIsCritter', Level::Debug)]
#[LogEvent('createMappingVersionFromCombatLogNewEnemy', Level::Debug)]
interface CombatLogMappingVersionServiceLoggingInterface extends EventStructuredLoggingInterface
{
    public function createMappingVersionFromDungeonOrRaidStart(string $filePath): void;
}
