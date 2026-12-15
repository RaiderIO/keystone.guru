<?php

namespace App\Service\Dungeon\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void importInstanceIdsFromCsvStart(string $filePath)
 * @method void importInstanceIdsFromCsvUnableToParseFile()
 * @method void importInstanceIdsFromCsvInstanceIdEmpty(int $index)
 * @method void importInstanceIdsFromCsvUpdatedZoneId(string $dungeonKey, int $instanceId)
 * @method void importInstanceIdsFromCsvEnd()
 */
#[LogEvent('importInstanceIdsFromCsvStart')]
#[LogEvent('importInstanceIdsFromCsvUnableToParseFile', Level::Error)]
#[LogEvent('importInstanceIdsFromCsvInstanceIdEmpty', Level::Warning)]
#[LogEvent('importInstanceIdsFromCsvUpdatedZoneId', Level::Debug)]
#[LogEvent('importInstanceIdsFromCsvEnd')]
interface DungeonServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
