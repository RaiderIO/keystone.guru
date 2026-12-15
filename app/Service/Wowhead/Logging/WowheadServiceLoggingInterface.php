<?php

namespace App\Service\Wowhead\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getNpcHealthHtmlParsingException(\Throwable $ex)
 * @method void downloadMissingSpellIconsStart()
 * @method void downloadMissingSpellIconsEnd()
 * @method void getSpellDataSpellDoesNotExist(string $gameVersion, int $spellId)
 * @method void downloadSpellIconDownloadResult(string $targetFilePath, bool $result)
 * @method void getSpellDataIconNameNotFound(string $line, string $jsonString)
 * @method void getSpellDataIconNameSpellIdDoesNotMatch(string $line, array<string, mixed> $json, int $spellId)
 * @method void getSpellDataSpellSchoolNotFound(string $schoolsStr, string $school)
 * @method void getSpellDataSpellDispelTypeNotFound(string $dispelType)
 * @method void getSpellDataDataNotSet(bool $mechanicSet, bool $schoolSet, bool $dispelTypeSet, bool $castTimeSet, bool $durationSet)
 * @method void getSpellTooltipTextInvalidResponse(int $spellId)
 * @method void getNpcDataNotFound(int $npcId)
 * @method void getNpcDataInvalidJson(int $npcId, string $json)
 */
#[LogEvent('getNpcHealthHtmlParsingException', Level::Error)]
#[LogEvent('downloadMissingSpellIconsStart')]
#[LogEvent('downloadMissingSpellIconsEnd')]
#[LogEvent('getSpellDataSpellDoesNotExist', Level::Warning)]
#[LogEvent('downloadSpellIconDownloadResult', Level::Debug)]
#[LogEvent('getSpellDataIconNameNotFound', Level::Info)]
#[LogEvent('getSpellDataIconNameSpellIdDoesNotMatch', Level::Warning)]
#[LogEvent('getSpellDataSpellSchoolNotFound', Level::Error)]
#[LogEvent('getSpellDataSpellDispelTypeNotFound', Level::Error)]
#[LogEvent('getSpellDataDataNotSet', Level::Warning)]
#[LogEvent('getSpellTooltipTextInvalidResponse', Level::Warning)]
#[LogEvent('getNpcDataNotFound', Level::Warning)]
#[LogEvent('getNpcDataInvalidJson', Level::Warning)]
interface WowheadServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
