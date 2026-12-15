<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

/**
 * An NPC gave up a cast after a counter, with the debuffs that landed on it meanwhile.
 */
final readonly class AbandonedCastCandidate implements SpellCounterCandidate
{
    /**
     * @param list<int> $debuffSpellIds
     */
    public function __construct(
        public array  $debuffSpellIds,
        public int    $dungeonId,
        public int    $npcId,
        public string $property,
        public int    $spellId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['debuff_spell_ids'], $row['dungeon_id'], $row['npc_id'], $row['property'], $row['spell_id']);
    }

    public function toArray(): array
    {
        return [
            'debuff_spell_ids' => $this->debuffSpellIds,
            'dungeon_id'       => $this->dungeonId,
            'kind'             => SpellCounterFacts::KIND_ABANDONED_CAST,
            'npc_id'           => $this->npcId,
            'property'         => $this->property,
            'spell_id'         => $this->spellId,
        ];
    }
}
