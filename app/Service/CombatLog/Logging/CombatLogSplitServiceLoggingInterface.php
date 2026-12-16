<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void splitCombatLogUsingSplitterStart(string $filePath, string $splitter)
 * @method void splitCombatLogUsingSplitterNoChallengeModesFound()
 * @method void splitCombatLogUsingSplitterMovingFile(string $originalCombatLogPath, string $targetCombatLogPath)
 * @method void splitCombatLogUsingSplitterMovingFileFailed(string $originalCombatLogPath, string $targetCombatLogPath)
 * @method void splitCombatLogUsingSplitterEnd()
 */
#[LogEvent('splitCombatLogUsingSplitterStart')]
#[LogEvent('splitCombatLogUsingSplitterNoChallengeModesFound', Level::Warning)]
#[LogEvent('splitCombatLogUsingSplitterMovingFile', Level::Debug)]
#[LogEvent('splitCombatLogUsingSplitterMovingFileFailed', Level::Warning)]
#[LogEvent('splitCombatLogUsingSplitterEnd')]
interface CombatLogSplitServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
