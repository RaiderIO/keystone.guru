<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void extractDataTimestampNotSet()
 * @method void extractDataDungeonNotSet()
 * @method void extractDataSetDungeon(string $dungeonName, ?int $keyLevel, ?string $affixGroup)
 * @method void extractDataSetZoneFailedChallengeModeActive()
 * @method void extractDataZoneChangeDungeonNotFound(int $zoneId, string $zoneName)
 * @method void extractDataZoneChangeSetZone(string $dungeonName)
 * @method void extractSpellAuraIdsDungeonNotSet()
 * @method void extractSpellAuraIdsFoundSpellId(int $spellId)
 * @method void extractDataAsyncStart(string $filePath, int $id)
 * @method void extractDataAsyncVerifying()
 * @method void extractDataAsyncVerifyError(\Exception $e)
 * @method void extractDataAsyncProcessing()
 * @method void extractDataAsyncAnalyzeProgress(int $progressPercent, int $lineNr, int $totalLines)
 * @method void extractDataAsyncAnalyzeError(\Throwable $e)
 * @method void extractDataAsyncCompleted()
 * @method void extractDataAsyncEnd()
 */
#[LogEvent('extractDataTimestampNotSet', Level::Warning)]
#[LogEvent('extractDataDungeonNotSet')]
#[LogEvent('extractDataSetDungeon', Level::Debug)]
#[LogEvent('extractDataSetZoneFailedChallengeModeActive')]
#[LogEvent('extractDataZoneChangeDungeonNotFound', Level::Warning)]
#[LogEvent('extractDataZoneChangeSetZone', Level::Debug)]
#[LogEvent('extractSpellAuraIdsDungeonNotSet', Level::Debug)]
#[LogEvent('extractSpellAuraIdsFoundSpellId')]
#[LogEvent('extractDataAsyncStart')]
#[LogEvent('extractDataAsyncVerifying', Level::Debug)]
#[LogEvent('extractDataAsyncVerifyError', Level::Error)]
#[LogEvent('extractDataAsyncProcessing', Level::Debug)]
#[LogEvent('extractDataAsyncAnalyzeProgress', Level::Debug)]
#[LogEvent('extractDataAsyncAnalyzeError', Level::Error)]
#[LogEvent('extractDataAsyncCompleted', Level::Debug)]
#[LogEvent('extractDataAsyncEnd')]
interface CombatLogDataExtractionServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
