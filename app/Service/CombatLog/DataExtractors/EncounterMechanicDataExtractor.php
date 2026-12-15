<?php

namespace App\Service\CombatLog\DataExtractors;

use App\Models\Spell\KnownSpell;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterMechanicFactsCollector;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthContext;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\EncounterMechanicFactsPersister;
use App\Service\CombatLog\FactSet\FactSetReference;
use Wotuu\WowCombatLog\BaseEvent;

/**
 * Records what every boss encounter attempt in a combat log showed: per NPC its reaction, max HP, spawn waves,
 * summoner, deaths and the player damage it took, the stretches the most-attacked units took no player damage, the
 * units whose HP moved in lockstep and the moments the whole party was forced to move. One raw observation per
 * attempt, kill or wipe; an attempt without an ENCOUNTER_END in the file is dropped. Deciding which of it is a
 * mechanic is left to the aggregation.
 *
 * The facts come from {@see EncounterMechanicFactsCollector}; this class feeds it and persists what it found.
 */
class EncounterMechanicDataExtractor implements DataExtractorInterface
{
    private readonly EncounterMechanicFactsCollector $collector;

    private ?DataExtractionCurrentDungeon $currentDungeon = null;

    private ?NpcWorthContext $context = null;

    /** @var array<string, int|null> "<dungeon id>|<affix ids>" => the affix group id of the dungeon seen with them */
    private array $affixGroupIds = [];

    /**
     * @param FactSetReference|null $reference the blocked spells to use instead of the code's
     */
    public function __construct(
        private readonly EncounterMechanicFactsPersister $persister,
        ?FactSetReference                                $reference = null,
    ) {
        $this->collector = new EncounterMechanicFactsCollector($reference === null ? KnownSpell::combatLogBlockedSpellIds() : $reference->blockedSpellIds);
    }

    public function beforeExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $this->collector->finish();
        $this->currentDungeon = null;
        $this->context        = null;
        $this->affixGroupIds  = [];
    }

    public function extractData(
        ExtractedDataResult          $result,
        DataExtractionCurrentDungeon $currentDungeon,
        BaseEvent                    $parsedEvent,
    ): void {
        if ($this->currentDungeon !== $currentDungeon || $this->context === null) {
            $this->currentDungeon = $currentDungeon;
            $this->context        = new NpcWorthContext($currentDungeon->dungeon->id, $currentDungeon->keyLevel, $currentDungeon->affixIds);

            $this->affixGroupIds[self::affixGroupKey($this->context->dungeonId, $this->context->affixIds)] = $currentDungeon->affixGroup?->id;
        }

        $this->collector->extract($this->context, $parsedEvent);
    }

    public function afterExtract(ExtractedDataResult $result, string $combatLogFilePath): void
    {
        $affixGroupIds = $this->affixGroupIds;
        $this->persister->persist(
            $this->collector->finish(),
            $combatLogFilePath,
            static fn(int $dungeonId, ?array $affixIds) => $affixGroupIds[self::affixGroupKey($dungeonId, $affixIds)] ?? null,
        );

        $this->currentDungeon = null;
        $this->context        = null;
        $this->affixGroupIds  = [];
    }

    /**
     * @param list<int>|null $affixIds
     */
    private static function affixGroupKey(int $dungeonId, ?array $affixIds): string
    {
        return sprintf('%d|%s', $dungeonId, $affixIds === null ? 'null' : implode(',', $affixIds));
    }
}
