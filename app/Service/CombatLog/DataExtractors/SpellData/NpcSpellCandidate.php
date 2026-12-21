<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

/**
 * An (NPC, spell) pair, with the dungeon of its first cast.
 */
final readonly class NpcSpellCandidate
{
    public function __construct(
        public int $dungeonId,
        public int $npcId,
        public int $spellId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['dungeon_id'], $row['npc_id'], $row['spell_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'dungeon_id' => $this->dungeonId,
            'npc_id'     => $this->npcId,
            'spell_id'   => $this->spellId,
        ];
    }
}
