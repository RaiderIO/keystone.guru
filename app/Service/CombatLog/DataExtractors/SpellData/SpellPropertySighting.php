<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

/**
 * A (spell, property) pair observed.
 */
final readonly class SpellPropertySighting
{
    public function __construct(
        public string $property,
        public int    $spellId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['property'], $row['spell_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'property' => $this->property,
            'spell_id' => $this->spellId,
        ];
    }
}
