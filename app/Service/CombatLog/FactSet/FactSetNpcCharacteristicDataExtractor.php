<?php

namespace App\Service\CombatLog\FactSet;

use App\Models\Spell\Spell as SpellModel;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FileDataExtractorInterface;
use App\Service\CombatLog\Dtos\CombatLogRunContextInterface;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Support\Collection;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Takes NpcCharacteristicDataExtractor's place when the facts come from the subprocess: reads the conclusive
 * characteristic spells when it is built, as that extractor does, and applies the file's NpcCharacteristic facts from
 * {@see FactSetSubprocessDataExtractor}'s FactSet at NpcCharacteristic's position, after the missing NPCs exist.
 */
class FactSetNpcCharacteristicDataExtractor implements DataExtractorInterface, FileDataExtractorInterface
{
    /** @var Collection<int, SpellModel> */
    private readonly Collection $conclusiveSpells;

    public function __construct(
        private readonly FactSetSubprocessDataExtractor $factSetExtractor,
        SpellRepositorySwooleInterface                  $spellRepository,
        NpcCharacteristicFactsPersister                 $persister,
    ) {
        $this->conclusiveSpells = $persister->loadConclusiveSpells($spellRepository);
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
    }

    public function extractData(ExtractedDataResult $result, DataExtractionCurrentDungeon $currentDungeon, BaseEvent $parsedEvent): void
    {
    }

    public function extractFile(ExtractedDataResult $result, string $combatLogFilePath, ?CombatLogRunContextInterface $runContext): void
    {
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->factSetExtractor->applyNpcCharacteristic($result, $combatLogFilePath, $this->conclusiveSpells);
    }
}
