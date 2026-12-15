<?php

namespace App\Service\CombatLog\NpcWorthFacts;

use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsReference;
use RuntimeException;

/**
 * The NpcWorth facts of a combat log file, from the Rust `ingest facts` subprocess.
 */
interface NpcWorthFactsProcessInterface
{
    /**
     * @param string         $filePath    an uncompressed combat log
     * @param int|null       $runKeyLevel the key level of the run context, for a log whose header has none
     * @param list<int>|null $runAffixIds the affixes of the run context, for a log whose header has none
     *
     * @throws RuntimeException when the subprocess fails or its output does not decode
     */
    public function extract(string $filePath, NpcWorthFactsReference $reference, ?int $runKeyLevel, ?array $runAffixIds): NpcWorthFacts;
}
