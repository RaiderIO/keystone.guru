<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

/**
 * A spell an NPC cast or a player interrupted, with the name and school of its first sighting.
 */
final readonly class SpellSighting
{
    public function __construct(
        public string $name,
        public int    $schoolsMask,
        public int    $spellId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['name'], $row['schools_mask'], $row['spell_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'name'         => $this->name,
            'schools_mask' => $this->schoolsMask,
            'spell_id'     => $this->spellId,
        ];
    }
}
