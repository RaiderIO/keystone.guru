<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Models\Spell\Spell as SpellModel;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\DataExtractors\NpcCharacteristic\NpcCharacteristicFactsCollector;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\NpcCharacteristicFactsPersister;
use Illuminate\Support\Collection;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Records which crowd control NPCs are affected by: observes every characteristic a conclusive spell proved on an
 * NPC, and assigns the ones the NPC lacks.
 *
 * The facts come from {@see NpcCharacteristicFactsCollector}; this class feeds it and has
 * {@see NpcCharacteristicFactsPersister} apply what it found.
 */
class NpcCharacteristicDataExtractor implements DataExtractorInterface
{
    private readonly NpcCharacteristicFactsCollector $collector;

    private readonly NpcCharacteristicFactsPersister $persister;

    /** @var Collection<int, SpellModel> */
    private readonly Collection $conclusiveSpells;

    public function __construct(
        SpellRepositorySwooleInterface   $spellRepository,
        ?NpcCharacteristicFactsPersister $persister = null,
    ) {
        $this->collector        = new NpcCharacteristicFactsCollector();
        $this->persister        = $persister ?? app(NpcCharacteristicFactsPersister::class);
        $this->conclusiveSpells = $this->persister->loadConclusiveSpells($spellRepository);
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
        $this->collector->extract($parsedEvent);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->persister->persist($this->collector->finish(), $this->conclusiveSpells, $result, $combatLogFilePath);
    }
}
