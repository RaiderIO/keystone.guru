<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

/**
 * An NPC debuff fell off a player, with the counters that player triggered just before it, newest first. Signature A
 * attributes it to the NPC's cast, signature B to the debuff itself.
 */
final readonly class RemovalCandidate implements SpellCounterCandidate
{
    /**
     * @param list<string> $properties
     */
    public function __construct(
        public int    $attributedSpellId,
        public bool   $blocked,
        public int    $dungeonId,
        public int    $lifetimeMs,
        public ?int   $npcId,
        public array  $properties,
        public int    $removedSpellId,
        public string $signature,
        public int    $ts,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self(
            $row['attributed_spell_id'],
            $row['blocked'],
            $row['dungeon_id'],
            $row['lifetime_ms'],
            $row['npc_id'],
            $row['properties'],
            $row['removed_spell_id'],
            $row['signature'],
            $row['ts'],
        );
    }

    public function toArray(): array
    {
        return [
            'attributed_spell_id' => $this->attributedSpellId,
            'blocked'             => $this->blocked,
            'dungeon_id'          => $this->dungeonId,
            'kind'                => SpellCounterFacts::KIND_REMOVAL,
            'lifetime_ms'         => $this->lifetimeMs,
            'npc_id'              => $this->npcId,
            'properties'          => $this->properties,
            'removed_spell_id'    => $this->removedSpellId,
            'signature'           => $this->signature,
            'ts'                  => $this->ts,
        ];
    }
}
