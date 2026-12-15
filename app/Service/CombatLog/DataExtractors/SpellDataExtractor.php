<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Models\Spell\KnownSpell;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDataFactsCollector;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Records the spells NPCs cast: creates the missing ones, assigns them to their dungeons and NPCs, and observes their
 * properties. Runs after CreateMissingNpc, so the NPCs this file created exist when its spells are assigned.
 *
 * The facts come from {@see SpellDataFactsCollector}; this class feeds it and has {@see SpellDataFactsPersister} apply
 * what it found.
 */
class SpellDataExtractor implements DataExtractorInterface
{
    private readonly SpellDataFactsCollector $collector;

    private readonly SpellPropertyObservationBuffer $observationBuffer;

    private readonly bool $flushesObservationBuffer;

    /**
     * @param SpellPropertyObservationBuffer|null $sharedObservationBuffer shared with the other writers of the
     *                                                                     observations, and flushed by whoever passed
     *                                                                     it; without one, this extractor flushes its own
     * @param FactSetReference|null               $reference               the blocked spells to use instead of the code's
     */
    public function __construct(
        private readonly SpellDataFactsPersister $persister,
        ?SpellPropertyObservationBuffer          $sharedObservationBuffer = null,
        ?FactSetReference                        $reference = null,
    ) {
        $this->collector                = new SpellDataFactsCollector($reference === null ? KnownSpell::combatLogBlockedSpellIds() : $reference->blockedSpellIds);
        $this->observationBuffer        = $sharedObservationBuffer ?? new SpellPropertyObservationBuffer();
        $this->flushesObservationBuffer = $sharedObservationBuffer === null;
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
        $this->persister->persist($this->collector->finish(), $result, $combatLogFilePath, $this->observationBuffer);

        if ($this->flushesObservationBuffer) {
            $this->observationBuffer->flush();
        }
    }
}
