<?php

namespace App\Service\CombatLog\DataExtractors\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void extractDataNpcNameNotFound(int $npcId)
 * @method void extractDataNpcWasAPet(int $npcId, string $name)
 * @method void extractDataCreatedNpc(int $npcId, string $name, int $dungeonId)
 * @method void extractDataNpcCreatedElsewhere(int $npcId, string $name)
 */
#[LogEvent('extractDataNpcNameNotFound', Level::Warning)]
#[LogEvent('extractDataNpcWasAPet', Level::Debug)]
#[LogEvent('extractDataCreatedNpc')]
#[LogEvent('extractDataNpcCreatedElsewhere')]
interface CreateMissingNpcDataExtractorLoggingInterface extends EventStructuredLoggingInterface
{
}
