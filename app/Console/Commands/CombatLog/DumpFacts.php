<?php

namespace App\Console\Commands\CombatLog;

use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsFileExtractor;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsReference;
use App\Service\CombatLog\NpcWorthFacts\NpcWorthFactsReferenceFactory;
use Illuminate\Console\Command;
use Throwable;

/**
 * The PHP side of the facts conformance check against the Rust `ingest facts`: the same arguments, the same output.
 */
class DumpFacts extends Command
{
    protected $signature = 'combatlog:dumpfacts
        {files* : Uncompressed combat log files}
        {--extractor=npcworth : The extractor whose facts to dump}
        {--reference= : A reference data JSON file (combatlog:exportfactsreference); the database when left out}
        {--key-level= : The key level of the run context}
        {--affix-ids= : The comma separated affix ids of the run context}';

    protected $description = 'Writes the facts of each combat log file as one line of canonical JSON, or an {"error": ...} line when a file fails.';

    public function handle(NpcWorthFactsReferenceFactory $referenceFactory): int
    {
        if ($this->option('extractor') !== NpcWorthFacts::EXTRACTOR) {
            $this->error(sprintf('Unknown extractor %s, only %s is supported', $this->option('extractor'), NpcWorthFacts::EXTRACTOR));

            return self::INVALID;
        }

        $referencePath = $this->option('reference');
        $reference     = $referencePath === null ?
            $referenceFactory->create() :
            NpcWorthFactsReference::fromJson((string)file_get_contents($referencePath));

        $keyLevel = $this->option('key-level');
        $affixIds = $this->option('affix-ids');

        $extractor = new NpcWorthFactsFileExtractor($reference);
        $result    = self::SUCCESS;
        foreach ($this->argument('files') as $file) {
            try {
                $this->line($extractor->extract(
                    $file,
                    $keyLevel === null ? null : (int)$keyLevel,
                    $affixIds === null ? null : ($affixIds === '' ? [] : array_map(intval(...), explode(',', $affixIds))),
                )->toJson());
            } catch (Throwable $exception) {
                $this->line((string)json_encode(['error' => $exception->getMessage()]));
                $result = self::FAILURE;
            }
        }

        return $result;
    }
}
