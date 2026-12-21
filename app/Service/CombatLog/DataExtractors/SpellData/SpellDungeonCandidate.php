<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

/**
 * A (spell, dungeon) pair an NPC cast.
 */
final readonly class SpellDungeonCandidate
{
    public function __construct(
        public int $dungeonId,
        public int $spellId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['dungeon_id'], $row['spell_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'dungeon_id' => $this->dungeonId,
            'spell_id'   => $this->spellId,
        ];
    }
}
