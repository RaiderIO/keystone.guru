<?php

namespace App\Service\BattleNet\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getAccountCharactersStart(array<string> $regions)
 * @method void getAccountCharactersRegionNotSupported(string $region)
 * @method void getAccountCharactersRequestFailed(string $region, string $message)
 * @method void getAccountCharactersNoCharacters(string $region)
 * @method void getAccountCharactersErrorStatus(string $region, int $status)
 * @method void getAccountCharactersInvalidBody(string $region)
 * @method void getAccountCharactersIncompleteCharactersSkipped(string $region, int $count)
 * @method void getAccountCharactersUnknownClass(string $region, int $classId)
 * @method void getAccountCharactersUnknownRace(string $region, int $raceId)
 * @method void getAccountCharactersRegionRead(string $region, int $characterCount)
 * @method void getAccountCharactersEnd()
 * @method void getCharacterTimedRunsRequestFailed(int $userCharacterId, string $exceptionClass)
 * @method void getCharacterTimedRunsErrorStatus(int $userCharacterId, int $status)
 * @method void getCharacterTimedRunsLeftOut(int $userCharacterId, int $incompleteCount, int $otherCharacterCount)
 */
#[LogEvent('getAccountCharactersStart', Level::Info)]
#[LogEvent('getAccountCharactersRegionNotSupported', Level::Notice)]
#[LogEvent('getAccountCharactersRequestFailed', Level::Warning)]
#[LogEvent('getAccountCharactersNoCharacters', Level::Debug)]
#[LogEvent('getAccountCharactersErrorStatus', Level::Warning)]
#[LogEvent('getAccountCharactersInvalidBody', Level::Warning)]
#[LogEvent('getAccountCharactersIncompleteCharactersSkipped', Level::Info)]
#[LogEvent('getAccountCharactersUnknownClass', Level::Warning)]
#[LogEvent('getAccountCharactersUnknownRace', Level::Warning)]
#[LogEvent('getAccountCharactersRegionRead', Level::Debug)]
#[LogEvent('getAccountCharactersEnd', Level::Info)]
#[LogEvent('getCharacterTimedRunsRequestFailed', Level::Info)]
#[LogEvent('getCharacterTimedRunsErrorStatus', Level::Info)]
#[LogEvent('getCharacterTimedRunsLeftOut', Level::Info)]
interface BattleNetProfileServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
