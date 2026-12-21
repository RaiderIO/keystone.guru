<?php

namespace App\Service\CombatLog\DataExtractors\NpcCharacteristic;

/**
 * An (NPC, spell) pair whose spell a SPELL_AURA_APPLIED put on a real NPC.
 */
final readonly class AuraSighting
{
    public function __construct(
        public int $npcId,
        public int $spellId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['npc_id'], $row['spell_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'npc_id'   => $this->npcId,
            'spell_id' => $this->spellId,
        ];
    }
}
