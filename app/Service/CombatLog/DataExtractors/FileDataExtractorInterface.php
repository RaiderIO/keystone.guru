<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;

/**
 * An extractor that is not handed every line - it reads the whole file at once, or needs no lines at all: it gets no
 * extractData() calls, and extractFile() runs after the lines were read, before afterExtract(). When every extractor
 * is one, the lines are not read.
 */
interface FileDataExtractorInterface
{
    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void;
}
