<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

/**
 * The first non-zero school any sighting of a spell logged.
 */
final readonly class SchoolsMaskRepair
{
    public function __construct(
        public int $schoolsMask,
        public int $spellId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['schools_mask'], $row['spell_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'schools_mask' => $this->schoolsMask,
            'spell_id'     => $this->spellId,
        ];
    }
}
