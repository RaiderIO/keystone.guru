<?php

namespace App\Service\CombatLog\DataExtractors\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void constructSpellEvidenceNotConclusive(int $spellId, string $characteristicKey)
 * @method void extractDataAssignedCharacteristicToNpc(int $npcId, string $characteristicKey, int $spellId)
 * @method void extractDataEvidenceNotConclusiveOnNpc(int $npcId, string $characteristicKey)
 * @method void extractDataNpcNotFound(int $npcId)
 * @method void extractDataCharacteristicAlreadyAssigned(int $npcId, string $characteristicKey)
 */
#[LogEvent('constructSpellEvidenceNotConclusive', Level::Debug)]
#[LogEvent('extractDataAssignedCharacteristicToNpc')]
#[LogEvent('extractDataEvidenceNotConclusiveOnNpc', Level::Debug)]
#[LogEvent('extractDataNpcNotFound', Level::Debug)]
#[LogEvent('extractDataCharacteristicAlreadyAssigned', Level::Debug)]
interface NpcCharacteristicDataExtractorLoggingInterface extends EventStructuredLoggingInterface
{
}
