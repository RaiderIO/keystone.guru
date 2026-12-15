<?php

namespace App\Service\CombatLog\FactSet;

/**
 * The FactSet of a combat log file, from the Rust `ingest facts` subprocess.
 */
interface FactSetProcessInterface
{
    /**
     * @param string         $filePath    an uncompressed combat log
     * @param int|null       $runKeyLevel the key level of the run context, for a log whose header has none
     * @param list<int>|null $runAffixIds the affixes of the run context, for a log whose header has none
     *
     * @throws FactSetProcessException when the subprocess gives no usable facts
     */
    public function extract(string $filePath, FactSetReference $reference, ?int $runKeyLevel, ?array $runAffixIds): FactSet;
}
