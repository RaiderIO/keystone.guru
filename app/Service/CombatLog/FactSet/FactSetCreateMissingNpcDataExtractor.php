<?php

namespace App\Service\CombatLog\FactSet;

use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Takes CreateMissingNpcDataExtractor's place when the facts come from the subprocess: creates the file's missing
 * NPCs from {@see FactSetSubprocessDataExtractor}'s FactSet at the first extractor's position, so every later
 * extractor's afterExtract sees them.
 */
class FactSetCreateMissingNpcDataExtractor implements DataExtractorInterface, FileDataExtractorInterface
{
    public function __construct(private readonly FactSetSubprocessDataExtractor $factSetExtractor)
    {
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
        $this->factSetExtractor->applyNpcSightings($result);
    }
}
