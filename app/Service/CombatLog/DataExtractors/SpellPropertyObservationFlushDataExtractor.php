<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Writes the shared spell property observations once every other extractor's afterExtract() has queued its own -
 * must therefore run last. It reads no lines, so it is a file extractor whose extractFile() does nothing.
 */
class SpellPropertyObservationFlushDataExtractor implements DataExtractorInterface, FileDataExtractorInterface
{
    public function __construct(
        private readonly SpellPropertyObservationBuffer $observationBuffer,
    ) {
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
    }

    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
    {
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->observationBuffer->flush();
    }
}
