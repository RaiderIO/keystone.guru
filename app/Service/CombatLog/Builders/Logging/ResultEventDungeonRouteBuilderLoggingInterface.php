<?php

namespace App\Service\CombatLog\Builders\Logging;

use App\Logging\Attributes\LogEvent;
use Monolog\Level;

/**
 * @method void buildStart(string $toDateTimeString, string $eventName)
 * @method void buildNoFloorFoundYet()
 * @method void buildChallengeModeEnded()
 * @method void buildUnableToFindEnemyForNpc(string $guid)
 * @method void buildInCombatWithEnemy(string $guid)
 * @method void buildEnemyNotInValidNpcIds(string $guid)
 * @method void buildSpellCast(?string $guid, int $spellId)
 * @method void buildCreateNewFinalPull(array<int, string> $guids)
 * @method void buildEnd()
 * @method void buildCreateNewActivePull()
 * @method void buildCreateNewActivePullChainPullCompleted()
 * @method void buildCreateNewActiveChainPull(float $activePullAverageHPPercent, int $chainPullDetectionHPPercent)
 * @method void buildEnemyKilled(string $guid, string $timestamp)
 * @method void buildAwardedEnemyKillsDroppedWithoutTrigger(string $guid, array<int, int> $awardedNpcIds)
 */
#[LogEvent('buildStart')]
#[LogEvent('buildNoFloorFoundYet', Level::Warning)]
#[LogEvent('buildChallengeModeEnded', Level::Debug)]
#[LogEvent('buildUnableToFindEnemyForNpc', Level::Debug)]
#[LogEvent('buildInCombatWithEnemy', Level::Debug)]
#[LogEvent('buildEnemyNotInValidNpcIds', Level::Debug)]
#[LogEvent('buildSpellCast', Level::Debug)]
#[LogEvent('buildCreateNewFinalPull', Level::Debug)]
#[LogEvent('buildEnd')]
#[LogEvent('buildCreateNewActivePull', Level::Debug)]
#[LogEvent('buildCreateNewActivePullChainPullCompleted', Level::Debug)]
#[LogEvent('buildCreateNewActiveChainPull', Level::Debug)]
#[LogEvent('buildEnemyKilled', Level::Debug)]
#[LogEvent('buildAwardedEnemyKillsDroppedWithoutTrigger', Level::Warning)]
interface ResultEventDungeonRouteBuilderLoggingInterface extends DungeonRouteBuilderLoggingInterface
{
}
