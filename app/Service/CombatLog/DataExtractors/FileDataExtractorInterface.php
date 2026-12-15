<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;

/**
 * An extractor that reads the whole file at once instead of being handed every line: it gets no extractData() calls,
 * and extractFile() runs after the lines were read, before afterExtract().
 */
interface FileDataExtractorInterface
{
    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void;
}
