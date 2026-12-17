<?php

namespace App\Service\CombatLog\Splitters\Logging;

use App\Logging\Attributes\LogEvent;
use Monolog\Level;

/**
 * @method void splitCombatLogOnChallengeModesStart(string $filePath)
 * @method void splitCombatLogOnChallengeModesNoChallengeModesFound()
 * @method void parseCombatLogEventTooBigTimestampGap(float $seconds, string $previousTimestamp, string $timestamp)
 * @method void parseCombatLogEventZoneChangeMismatch(int $zoneId, string $zoneName, ?int $dungeonZoneId, string $dungeonName)
 * @method void parseCombatLogEventZoneChangeMismatchResolved()
 * @method void parseCombatLogEventChallengeModeStartEvent()
 * @method void parseCombatLogEventCombatLogVersionEvent()
 * @method void parseCombatLogEventZoneChangeEvent()
 * @method void parseCombatLogEventMapChangeEvent()
 * @method void splitCombatLogNoChallengeModesFound()
 * @method void splitCombatLogLastRunNotCompleted()
 * @method void splitCombatLogChallengeModeAndResultMismatched()
 * @method void splitCombatLogOnChallengeModesEnd()
 * @method void resetCurrentChallengeMode()
 * @method void reset()
 * @method void parseCombatLogEventTimestampNotSet()
 */
#[LogEvent('splitCombatLogOnChallengeModesStart')]
#[LogEvent('splitCombatLogOnChallengeModesNoChallengeModesFound')]
#[LogEvent('parseCombatLogEventTooBigTimestampGap')]
#[LogEvent('parseCombatLogEventZoneChangeMismatch', Level::Warning)]
#[LogEvent('parseCombatLogEventZoneChangeMismatchResolved')]
#[LogEvent('parseCombatLogEventChallengeModeStartEvent', Level::Debug)]
#[LogEvent('parseCombatLogEventCombatLogVersionEvent', Level::Debug)]
#[LogEvent('parseCombatLogEventZoneChangeEvent', Level::Debug)]
#[LogEvent('parseCombatLogEventMapChangeEvent', Level::Debug)]
#[LogEvent('splitCombatLogNoChallengeModesFound')]
#[LogEvent('splitCombatLogLastRunNotCompleted', Level::Debug)]
#[LogEvent('splitCombatLogChallengeModeAndResultMismatched', Level::Warning)]
#[LogEvent('splitCombatLogOnChallengeModesEnd')]
#[LogEvent('resetCurrentChallengeMode', Level::Debug)]
#[LogEvent('reset', Level::Debug)]
#[LogEvent('parseCombatLogEventTimestampNotSet')]
interface ChallengeModeSplitterLoggingInterface extends CombatLogSplitterLoggingInterface
{
}
