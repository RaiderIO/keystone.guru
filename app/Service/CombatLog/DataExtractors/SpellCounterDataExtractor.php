<?php

namespace App\Service\CombatLog\DataExtractors;

use App;
use App\Models\Spell\KnownSpell;
use App\Service\CombatLog\DataExtractors\Logging\SpellCounterDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFactsCollector;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\SpellCounterFactsPersister;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Detects "spell counter" tricks - a player using a counter ability to make an incoming NPC ability fizzle - and
 * records them on the Spell that was countered.
 *
 * The facts come from {@see SpellCounterFactsCollector}; this class feeds it and has {@see SpellCounterFactsPersister}
 * apply what it found, which is where the spell catalog is read.
 */
class SpellCounterDataExtractor implements DataExtractorInterface
{
    private ?SpellCounterFactsCollector $collector = null;

    /** @var DataExtractionCurrentDungeon|null The context $currentDungeonId was read from - see extractData. */
    private ?DataExtractionCurrentDungeon $currentDungeonContext = null;

    private int $currentDungeonId = 0;

    /** Shared with the other writers of the observation table when injected - whoever injected it flushes it. */
    private readonly SpellPropertyObservationBuffer $observationBuffer;

    private readonly bool $flushesObservationBuffer;

    private readonly SpellCounterFactsPersister $persister;

    /**
     * @param list<int>|null $blockedSpellIds the spells never recorded as countered, instead of the code's
     */
    public function __construct(
        ?SpellPropertyObservationBuffer $sharedObservationBuffer = null,
        private readonly ?array         $blockedSpellIds = null,
        ?SpellCounterFactsPersister     $persister = null,
    ) {
        $this->observationBuffer        = $sharedObservationBuffer ?? new SpellPropertyObservationBuffer();
        $this->flushesObservationBuffer = $sharedObservationBuffer === null;
        $this->persister                = $persister ?? App::make(SpellCounterFactsPersister::class);
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->collector ??= new SpellCounterFactsCollector(
            $this->blockedSpellIds ?? KnownSpell::combatLogBlockedSpellIds(),
            App::make(SpellCounterDataExtractorLoggingInterface::class),
        );
        $this->collector->finish();
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        // Reading the id off the Dungeon model goes through Eloquent's __get, measured at 1,185 ns against 79 ns for a
        // property read; the context is a readonly DTO that is only replaced when the run's dungeon changes
        if ($this->currentDungeonContext !== $currentDungeon) {
            $this->currentDungeonContext = $currentDungeon;
            $this->currentDungeonId      = $currentDungeon->dungeon->id;
        }

        $this->collector?->extract($this->currentDungeonId, $parsedEvent);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        if ($this->collector === null) {
            return;
        }

        $this->currentDungeonContext = null;
        $this->persister->persist($this->collector->finish(), $result, $combatLogFilePath, $this->observationBuffer);

        if ($this->flushesObservationBuffer) {
            $this->observationBuffer->flush();
        }
    }
}
