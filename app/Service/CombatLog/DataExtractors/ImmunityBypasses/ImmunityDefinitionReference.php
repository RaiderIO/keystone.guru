<?php

namespace App\Service\CombatLog\DataExtractors\ImmunityBypasses;

/**
 * What the facts need of one {@see ImmunityDefinition}, as the FactSet reference carries it.
 */
final readonly class ImmunityDefinitionReference
{
    /**
     * @param list<int> $buffSpellIds
     */
    public function __construct(
        public bool   $blocksDamage,
        public bool   $blocksHarmfulAuras,
        public array  $buffSpellIds,
        public int    $maxDurationMs,
        public string $property,
        public int    $protectedSchoolsMask,
    ) {
    }

    public static function fromDefinition(ImmunityDefinitionInterface $definition): self
    {
        return new self(
            $definition->blocksDamage(),
            $definition->blocksHarmfulAuras(),
            array_values($definition->getBuffSpellIds()),
            $definition->getMaxDurationMs(),
            $definition->getProperty()->value,
            $definition->getProtectedSchoolsMask(),
        );
    }

    /**
     * @param array<string, mixed> $row as the reference schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self(
            $row['blocks_damage'],
            $row['blocks_harmful_auras'],
            $row['buff_spell_ids'],
            $row['max_duration_ms'],
            $row['property'],
            $row['protected_schools_mask'],
        );
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'blocks_damage'          => $this->blocksDamage,
            'blocks_harmful_auras'   => $this->blocksHarmfulAuras,
            'buff_spell_ids'         => $this->buffSpellIds,
            'max_duration_ms'        => $this->maxDurationMs,
            'property'               => $this->property,
            'protected_schools_mask' => $this->protectedSchoolsMask,
        ];
    }
}
