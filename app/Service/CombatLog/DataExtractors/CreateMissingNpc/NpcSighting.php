<?php

namespace App\Service\CombatLog\DataExtractors\CreateMissingNpc;

/**
 * The first sighting of a creature in a combat log file. `name` is null when the line names the creature neither as
 * its source nor as its destination; `hasOwner` marks a pet, and is false when there is no name.
 */
final readonly class NpcSighting
{
    public function __construct(
        public int     $dungeonId,
        public bool    $hasOwner,
        public ?string $name,
        public int     $npcId,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['dungeon_id'], $row['has_owner'], $row['name'], $row['npc_id']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'dungeon_id' => $this->dungeonId,
            'has_owner'  => $this->hasOwner,
            'name'       => $this->name,
            'npc_id'     => $this->npcId,
        ];
    }
}
