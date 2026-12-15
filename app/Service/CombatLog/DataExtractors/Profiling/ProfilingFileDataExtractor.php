<?php

namespace App\Service\CombatLog\DataExtractors\Profiling;

use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;

/**
 * {@see ProfilingDataExtractor} for an extractor that reads the whole file: the extraction service calls extractFile()
 * only on a {@see FileDataExtractorInterface}, so the decorator has to be one too.
 */
class ProfilingFileDataExtractor extends ProfilingDataExtractor implements FileDataExtractorInterface
{
    public function __construct(
        private readonly DataExtractorInterface&FileDataExtractorInterface $fileDataExtractor,
    ) {
        parent::__construct($fileDataExtractor);
    }

    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
    {
        $this->profileExtractFile(fn() => $this->fileDataExtractor->extractFile($result, $combatLogFilePath, $runContext));
    }
}
