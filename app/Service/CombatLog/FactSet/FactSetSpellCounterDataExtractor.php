<?php

namespace App\Service\CombatLog\FactSet;

use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Takes SpellCounterDataExtractor's place when the facts come from the subprocess: applies the file's spell counters
 * from {@see FactSetSubprocessDataExtractor}'s FactSet at SpellCounter's position, after the spell data, with its
 * observations on the buffer the later extractors share, so the flush writes them all at once and applies the
 * counters in today's order.
 */
class FactSetSpellCounterDataExtractor implements DataExtractorInterface, FileDataExtractorInterface
{
    public function __construct(
        private readonly FactSetSubprocessDataExtractor $factSetExtractor,
        private readonly SpellPropertyObservationBuffer $observationBuffer,
    ) {
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
    }

    public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
    {
    }

    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
    {
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->factSetExtractor->applySpellCounter($result, $combatLogFilePath, $this->observationBuffer);
    }
}
