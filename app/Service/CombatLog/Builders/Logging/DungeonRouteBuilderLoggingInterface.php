<?php

namespace App\Service\CombatLog\Builders\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Exception;
use Monolog\Level;

/**
 * @method void createPullStart(int $killZoneIndex)
 * @method void createPullFindEnemyForGuidStart(string $guid)
 * @method void createPullEnemyNotFound(int $npcId, float $ingameX, float $ingameY)
 * @method void createPullEnemyAttachedToKillZone(int $npcId, float $ingameX, float $ingameY)
 * @method void createPullFindEnemyForGuidEnd()
 * @method void createPullInsertedEnemies(int $enemyCount)
 * @method void createPullNoEnemiesPullDeleted()
 * @method void createPullSpellsAttachedToKillZone(int $killZoneId, array<int, int> $spellIds, int $spellCount)
 * @method void findUnkilledEnemyForNpcAtIngameLocationMappingToDifferentNpcId(int $npcId, int $targetNpcId)
 * @method void createPullEnd()
 * @method void findFloorByUiMapIdNoFloorFound(Exception $exception, int $uitMapId)
 * @method void findUnkilledEnemyForNpcAtIngameLocationStart(int $npcId, float $ingameX, float $ingameY, array<int, bool> $preferredGroups)
 * @method void findUnkilledEnemyForNpcAtIngameLocationEnemyFoundInPreferredGroup(int $id, float $distanceBetweenEnemies, ?int $group)
 * @method void findUnkilledEnemyForNpcAtIngameLocationEnemyFoundInPreferredFloor(int $id, float $distanceBetweenEnemies, int $floorId)
 * @method void findClosestEnemyInPreferredGroupsStart(array<int, bool> $preferredGroups)
 * @method void findClosestEnemyInPreferredGroupsEnd()
 * @method void findClosestEnemyInPreferredFloorStart(?int $floorId)
 * @method void findClosestEnemyInPreferredFloorEnd()
 * @method void findClosestEnemyInAllFilteredEnemiesStart()
 * @method void findClosestEnemyInAllFilteredEnemiesEnemyIsNull(float $distanceBetweenEnemies)
 * @method void findClosestEnemyInAllFilteredEnemiesEnemyIsBossIgnoringTooFarAwayCheck()
 * @method void findClosestEnemyInAllFilteredEnemiesEnemyTooFarAway(?int $enemyId, float $distanceBetweenEnemies, int $maxDistance)
 * @method void findClosestEnemyInAllFilteredEnemiesEnd()
 * @method void findUnkilledEnemyForNpcAtIngameLocationEnemyFound(int $enemyId, float $distanceBetweenEnemies)
 * @method void findUnkilledEnemyForNpcAtIngameLocationEnd()
 * @method void findUnkilledEnemyForNpcAtIngameLocationRetryingWithoutFirstPassExclusions(int $npcId)
 * @method void applyBossKillFloorCutoffMinimumFloorIndexRaised(int $enemyId, ?int $npcId, int $floorId, int $minimumFloorIndex)
 * @method void theBlindingValeBridgeRuleBridgeEnemiesBlocked(int $npcId, array<int, string> $enemyUniqueKeys)
 * @method void denOfNalorakkDefeatedEncounterRuleEnemyKillsAwarded(int $triggerNpcId, array<int, int> $awardedNpcIds)
 * @method void kingsRestDespawningEnemiesRuleEnemyKillsAwarded(int $triggerNpcId, array<int, int> $awardedNpcIds)
 * @method void templeOfSethralissDespawningEnemiesRuleEnemyKillsAwarded(int $triggerNpcId, array<int, int> $awardedNpcIds)
 * @method void templeOfSethralissDespawningEnemiesRuleRunFinishedEnemyKillsAwarded(array<int, int> $awardedNpcIds)
 * @method void awardEnemyKillsEnemyNotFound(int $npcId)
 * @method void awardEnemyKillsEnemyAwarded(int $npcId, int $enemyId)
 * @method void awardEnemyKillsIterationLimitReached(int $npcId, int $awardedCount)
 * @method void findClosestEnemyAndDistanceFromList(int $enemiesCount, bool $considerPatrols)
 * @method void findClosestEnemyAndDistanceFromListResult(?int $enemyId, float $distanceBetweenEnemies)
 * @method void findClosestEnemyAndDistanceDistanceBetweenEnemies(array<int, float> $enemyXY, array<int, float> $targetEnemyXY, float $distanceBetweenEnemies, float $closestEnemyDistanceBetweenEnemies)
 */
#[LogEvent('createPullStart')]
#[LogEvent('createPullFindEnemyForGuidStart')]
#[LogEvent('createPullEnemyNotFound', Level::Warning)]
#[LogEvent('createPullEnemyAttachedToKillZone', Level::Debug)]
#[LogEvent('createPullFindEnemyForGuidEnd')]
#[LogEvent('createPullInsertedEnemies', Level::Debug)]
#[LogEvent('createPullNoEnemiesPullDeleted', Level::Debug)]
#[LogEvent('createPullSpellsAttachedToKillZone', Level::Debug)]
#[LogEvent('findUnkilledEnemyForNpcAtIngameLocationMappingToDifferentNpcId', Level::Debug)]
#[LogEvent('createPullEnd')]
#[LogEvent('findFloorByUiMapIdNoFloorFound', Level::Critical)]
#[LogEvent('findUnkilledEnemyForNpcAtIngameLocationStart')]
#[LogEvent('findUnkilledEnemyForNpcAtIngameLocationEnemyFoundInPreferredGroup', Level::Debug)]
#[LogEvent('findUnkilledEnemyForNpcAtIngameLocationEnemyFoundInPreferredFloor', Level::Debug)]
#[LogEvent('findClosestEnemyInPreferredGroupsStart')]
#[LogEvent('findClosestEnemyInPreferredGroupsEnd')]
#[LogEvent('findClosestEnemyInPreferredFloorStart')]
#[LogEvent('findClosestEnemyInPreferredFloorEnd')]
#[LogEvent('findClosestEnemyInAllFilteredEnemiesStart')]
#[LogEvent('findClosestEnemyInAllFilteredEnemiesEnemyIsNull', Level::Debug)]
#[LogEvent('findClosestEnemyInAllFilteredEnemiesEnemyIsBossIgnoringTooFarAwayCheck')]
#[LogEvent('findClosestEnemyInAllFilteredEnemiesEnemyTooFarAway', Level::Warning)]
#[LogEvent('findClosestEnemyInAllFilteredEnemiesEnd')]
#[LogEvent('findUnkilledEnemyForNpcAtIngameLocationEnemyFound', Level::Debug)]
#[LogEvent('findUnkilledEnemyForNpcAtIngameLocationEnd')]
#[LogEvent('findUnkilledEnemyForNpcAtIngameLocationRetryingWithoutFirstPassExclusions', Level::Debug)]
#[LogEvent('applyBossKillFloorCutoffMinimumFloorIndexRaised', Level::Debug)]
#[LogEvent('theBlindingValeBridgeRuleBridgeEnemiesBlocked', Level::Debug)]
#[LogEvent('denOfNalorakkDefeatedEncounterRuleEnemyKillsAwarded', Level::Debug)]
#[LogEvent('kingsRestDespawningEnemiesRuleEnemyKillsAwarded', Level::Debug)]
#[LogEvent('templeOfSethralissDespawningEnemiesRuleEnemyKillsAwarded', Level::Debug)]
#[LogEvent('templeOfSethralissDespawningEnemiesRuleRunFinishedEnemyKillsAwarded', Level::Debug)]
#[LogEvent('awardEnemyKillsEnemyNotFound', Level::Warning)]
#[LogEvent('awardEnemyKillsEnemyAwarded', Level::Debug)]
#[LogEvent('awardEnemyKillsIterationLimitReached', Level::Warning)]
#[LogEvent('findClosestEnemyAndDistanceFromList', Level::Debug)]
#[LogEvent('findClosestEnemyAndDistanceFromListResult', Level::Debug)]
#[LogEvent('findClosestEnemyAndDistanceDistanceBetweenEnemies', Level::Debug)]
interface DungeonRouteBuilderLoggingInterface extends EventStructuredLoggingInterface
{
}
