<?php

namespace App\Service\CombatLog;

use App\Models\CombatLog\CombatLogAnalyze;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Wotuu\WowCombatLog\BaseEvent;

interface CombatLogDataExtractionServiceInterface
{
    /**
     * The lines are parsed only when an extractor is handed every line (not a FileDataExtractorInterface) or
     * $onProcessLine is given; otherwise the file extractors read the file themselves.
     *
     * @param (callable(int, ?BaseEvent): mixed)|null $onProcessLine gets every line's number and parsed event
     */
    public function extractData(
        string                        $filePath,
        ?bool                         $force = null,
        ?callable                     $onProcessLine = null,
        ?CombatLogRunContextInterface $runContext = null,
    ): ?ExtractedDataResult;

    /**
     * Analyzes a combat log and extracts all relevant information from it.
     */
    public function extractDataAsync(string $filePath, CombatLogAnalyze $combatLogAnalyze): ?ExtractedDataResult;
}
