<?php

namespace App\Service\CombatLog\DataExtractors\ImmunityBypasses;

/**
 * A (spell, property) pair an NPC ability landed through an immunity with, with the NPC and dungeon of its first
 * confirmation.
 */
final readonly class ImmunityBypass
{
    public function __construct(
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
        return new self($row['dungeon_id'], $row['npc_id'], $row['property'], $row['spell_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'dungeon_id' => $this->dungeonId,
            'npc_id'     => $this->npcId,
            'property'   => $this->property,
            'spell_id'   => $this->spellId,
        ];
    }
}
