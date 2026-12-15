<?php

namespace App\Service\Npc\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void buildEncounterTooFewRuns(int $dungeonId, int $encounterId, int $runCount, int $minRuns)
 * @method void buildEncounterNoGameVersion(int $dungeonId, int $encounterId)
 * @method void buildEncounterBuilt(int $dungeonId, int $encounterId, int $runCount, int $rowCount)
 */
#[LogEvent('buildEncounterTooFewRuns', Level::Debug)]
#[LogEvent('buildEncounterNoGameVersion', Level::Warning)]
#[LogEvent('buildEncounterBuilt', Level::Info)]
interface NpcEncounterMechanicServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
