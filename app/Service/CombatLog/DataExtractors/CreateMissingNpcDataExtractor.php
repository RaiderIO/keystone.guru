<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\CreateMissingNpcFactsCollector;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\CreateMissingNpcFactsPersister;
use App\Service\CombatLog\FactSet\FactSetReference;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Creates the NPCs a combat log names that the database does not have yet. Runs before every extractor that reads
 * the NPCs, so their afterExtract sees the ones this file created.
 *
 * The facts come from {@see CreateMissingNpcFactsCollector}; this class feeds it and persists what it found.
 */
class CreateMissingNpcDataExtractor implements DataExtractorInterface
{
    private readonly CreateMissingNpcFactsCollector $collector;

    /**
     * @param FactSetReference|null $reference the summoned NPCs to use instead of the code's
     */
    public function __construct(
        private readonly CreateMissingNpcFactsPersister $persister,
        ?FactSetReference                               $reference = null,
    ) {
        $this->collector = new CreateMissingNpcFactsCollector($reference === null ? CombatLogDataExtractionService::SUMMONED_NPC_IDS : $reference->summonedNpcIds);
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->collector->finish();
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        $this->collector->extract($currentDungeon->dungeon->id, $parsedEvent);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->persister->persist($this->collector->finish(), $result);
    }
}
