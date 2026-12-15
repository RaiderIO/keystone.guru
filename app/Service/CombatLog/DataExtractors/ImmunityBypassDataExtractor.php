<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Models\Spell\KnownSpell;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypassFactsCollector;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityDefinitions;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\ImmunityBypassFactsPersister;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Records the NPC abilities that land on a player despite an active immunity, and assigns them to the NPCs that cast
 * them.
 *
 * The facts come from {@see ImmunityBypassFactsCollector}; this class feeds it and has
 * {@see ImmunityBypassFactsPersister} apply what it found.
 */
class ImmunityBypassDataExtractor implements DataExtractorInterface
{
    private readonly ImmunityBypassFactsCollector $collector;

    private readonly ImmunityBypassFactsPersister $persister;

    private readonly SpellPropertyObservationBuffer $observationBuffer;

    private readonly bool $flushesObservationBuffer;

    /** @var int The dungeon id of $currentDungeonContext - see extractData. */
    private int $currentDungeonId = 0;

    private ?DataExtractionCurrentDungeon $currentDungeonContext = null;

    /**
     * @param SpellPropertyObservationBuffer|null $sharedObservationBuffer shared with the other writers of the
     *                                                                     observations, and flushed by whoever passed
     *                                                                     it; without one, this extractor flushes its own
     * @param FactSetReference|null               $reference               the blocked spells and immunity definitions to
     *                                                                     use instead of the code's
     */
    public function __construct(
        ?SpellPropertyObservationBuffer $sharedObservationBuffer = null,
        ?FactSetReference               $reference = null,
        ?ImmunityBypassFactsPersister   $persister = null,
    ) {
        $this->collector = $reference === null ?
            new ImmunityBypassFactsCollector(KnownSpell::combatLogBlockedSpellIds(), ImmunityDefinitions::toReferences()) :
            new ImmunityBypassFactsCollector($reference->blockedSpellIds, $reference->immunityDefinitions);
        $this->persister                = $persister ?? app(ImmunityBypassFactsPersister::class);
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
        // Reading the id off the Dungeon model goes through Eloquent's __get, measured at 1,185 ns against 79 ns for
        // the same value out of getAttributes(). The context is a readonly DTO that extractDungeon() only replaces when
        // the run's dungeon actually changes, so its identity is a sound cache key.
        if ($this->currentDungeonContext !== $currentDungeon) {
            $this->currentDungeonContext = $currentDungeon;
            $this->currentDungeonId      = $currentDungeon->dungeon->id;
        }

        $this->collector->extract($this->currentDungeonId, $parsedEvent);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->persister->persist($this->collector->finish(), $result, $combatLogFilePath, $this->observationBuffer);

        if ($this->flushesObservationBuffer) {
            $this->observationBuffer->flush();
        }

        $this->currentDungeonId      = 0;
        $this->currentDungeonContext = null;
    }
}
