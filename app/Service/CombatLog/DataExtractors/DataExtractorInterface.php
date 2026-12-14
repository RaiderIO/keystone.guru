<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Wotuu\WowCombatLog\BaseEvent;

interface DataExtractorInterface
{
    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void;

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void;

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void;
}
