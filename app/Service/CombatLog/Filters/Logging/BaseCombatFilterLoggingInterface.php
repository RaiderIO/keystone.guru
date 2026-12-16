<?php

namespace App\Service\CombatLog\Filters\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void parseEncounterEndBossFoundAndKilled(int $lineNr, string $bossGuid)
 * @method void parseEncounterEndNpcNotInCombat(int $lineNr, int $npcId)
 * @method void parseEncounterEndNoNpc(int $lineNr)
 * @method void parseUnitDied(int $lineNr, string $guid)
 * @method void parseInvalidCombatLogEvent(int $lineNr)
 * @method void parseEnemyWasNotPartOfCurrentPull(int $lineNr, string $guid)
 * @method void parseEnemyWasAlreadyKilled(int $lineNr, string $guid)
 * @method void parseEnemyWasSummoned(int $lineNr, string $guid)
 * @method void parseInvalidNpcId(int $lineNr, string $guid)
 * @method void parseEnemyWasNotEngaged(int $lineNr, string $guid)
 * @method void parseUnitInCurrentPullKilled(int $lineNr, string $guid)
 * @method void parseUnitSummonedInWhitelist(int $lineNr, string $guid)
 * @method void parseUnitSummoned(int $lineNr, string $guid)
 * @method void parseUnitFirstSighted(int $lineNr, string $guid)
 * @method void parseUnitEvadedRemovedFromCurrentPull(int $lineNr, string $guid)
 * @method void parseUnitAddedToCurrentPull(int $lineNr, string $newEnemyGuid)
 * @method void parsePlayerDeath(int $lineNr, string $playerGuid)
 * @method void getEnemyEngagedEventUsingFirstSightedEvent(string $guid)
 * @method void getEnemyEngagedEventUsingEngagedEvent(string $guid)
 */
#[LogEvent('parseEncounterEndBossFoundAndKilled', Level::Debug)]
#[LogEvent('parseEncounterEndNpcNotInCombat', Level::Debug)]
#[LogEvent('parseEncounterEndNoNpc', Level::Debug)]
#[LogEvent('parseUnitDied', Level::Debug)]
#[LogEvent('parseInvalidCombatLogEvent', Level::Warning)]
#[LogEvent('parseEnemyWasNotPartOfCurrentPull', Level::Debug)]
#[LogEvent('parseEnemyWasAlreadyKilled', Level::Debug)]
#[LogEvent('parseEnemyWasSummoned', Level::Debug)]
#[LogEvent('parseInvalidNpcId', Level::Debug)]
#[LogEvent('parseEnemyWasNotEngaged', Level::Debug)]
#[LogEvent('parseUnitInCurrentPullKilled', Level::Debug)]
#[LogEvent('parseUnitSummonedInWhitelist', Level::Debug)]
#[LogEvent('parseUnitSummoned', Level::Debug)]
#[LogEvent('parseUnitFirstSighted', Level::Debug)]
#[LogEvent('parseUnitEvadedRemovedFromCurrentPull')]
#[LogEvent('parseUnitAddedToCurrentPull', Level::Debug)]
#[LogEvent('parsePlayerDeath', Level::Debug)]
#[LogEvent('getEnemyEngagedEventUsingFirstSightedEvent', Level::Debug)]
#[LogEvent('getEnemyEngagedEventUsingEngagedEvent', Level::Debug)]
interface BaseCombatFilterLoggingInterface extends EventStructuredLoggingInterface
{
}
