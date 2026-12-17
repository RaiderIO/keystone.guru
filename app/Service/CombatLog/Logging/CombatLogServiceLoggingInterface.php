<?php

namespace App\Service\CombatLog\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Exception;
use Monolog\Level;
use Throwable;

/**
 * @method void parseCombatLogToEventsUnableToParseRawEvent(string $rawEvent)
 * @method void getResultEventsForChallengeModeStart(string $combatLogFilePath)
 * @method void getResultEventsForChallengeModeFilterParseError(string $rawEvent, int $lineNr, Throwable $throwable)
 * @method void getResultEventsForChallengeModeAdvancedLogNotEnabled(string $message)
 * @method void getResultEventsForChallengeModeEnd()
 * @method void getResultEventsForDungeonOrRaidStart(string $combatLogFilePath)
 * @method void getResultEventsForDungeonOrRaidEnd()
 * @method void extractCombatLogExtractingArchiveStart()
 * @method void extractCombatLogInvalidZipFile()
 * @method void extractCombatLogExtractedArchive(string $extractedFilePath)
 * @method void extractCombatLogExtractingArchiveEnd()
 * @method void parseCombatLogParseEventsStart()
 * @method void parseCombatLogParseEventsChangedCombatLogVersion(int $combatLogVersion, bool $advancedLoggingEnabled)
 * @method void parseCombatLogUnregisteredCombatLogVersion(int $combatLogVersion)
 * @method void parseCombatLogParseEventsException(string $rawEvent, Exception $exception)
 * @method void parseCombatLogParseEventsEnd()
 * @method void compressCombatLogCompressingArchiveStart()
 * @method void compressCombatLogInvalidZipFile()
 * @method void compressCombatLogCompressedArchive(string $targetFilePath)
 * @method void compressCombatLogCompressingArchiveEnd()
 */
#[LogEvent('parseCombatLogToEventsUnableToParseRawEvent', Level::Warning)]
#[LogEvent('getResultEventsForChallengeModeStart')]
#[LogEvent('getResultEventsForChallengeModeFilterParseError', Level::Error)]
#[LogEvent('getResultEventsForChallengeModeAdvancedLogNotEnabled', Level::Error)]
#[LogEvent('getResultEventsForChallengeModeEnd')]
#[LogEvent('getResultEventsForDungeonOrRaidStart')]
#[LogEvent('getResultEventsForDungeonOrRaidEnd')]
#[LogEvent('extractCombatLogExtractingArchiveStart')]
#[LogEvent('extractCombatLogInvalidZipFile', Level::Error)]
#[LogEvent('extractCombatLogExtractedArchive', Level::Debug)]
#[LogEvent('extractCombatLogExtractingArchiveEnd')]
#[LogEvent('parseCombatLogParseEventsStart')]
#[LogEvent('parseCombatLogParseEventsChangedCombatLogVersion', Level::Debug)]
#[LogEvent('parseCombatLogUnregisteredCombatLogVersion', Level::Error)]
#[LogEvent('parseCombatLogParseEventsException', Level::Error)]
#[LogEvent('parseCombatLogParseEventsEnd')]
#[LogEvent('compressCombatLogCompressingArchiveStart')]
#[LogEvent('compressCombatLogInvalidZipFile', Level::Error)]
#[LogEvent('compressCombatLogCompressedArchive', Level::Debug)]
#[LogEvent('compressCombatLogCompressingArchiveEnd')]
interface CombatLogServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
