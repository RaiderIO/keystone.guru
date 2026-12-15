<?php

namespace App\Service\CombatLog\DataExtractors\CreateMissingNpc;

/**
 * The CreateMissingNpc facts of one combat log file: the first sighting of every creature the file names that was not
 * summoned before it, in the order the file first names them, whether or not the database knows the NPC. `name` is
 * null when the line names the creature neither as its source nor as its destination; `has_owner` marks a pet, and is false when there is no name.
 *
 * @phpstan-type NpcSightingRow array{dungeon_id: int, has_owner: bool, name: string|null, npc_id: int}
 * @phpstan-type CreateMissingNpcFactsArray array{extractor: string, npc_sightings: list<NpcSightingRow>}
 */
final readonly class CreateMissingNpcFacts
{
    public const string EXTRACTOR = 'createmissingnpc';

    /**
     * @param list<NpcSightingRow> $npcSightings
     */
    public function __construct(public array $npcSightings)
    {
    }

    /**
     * @param CreateMissingNpcFactsArray $facts as the FactSet schema validated it
     */
    public static function fromArray(array $facts): self
    {
        return new self(array_map(static fn(array $sighting) => [
            'dungeon_id' => $sighting['dungeon_id'],
            'has_owner'  => $sighting['has_owner'],
            'name'       => $sighting['name'],
            'npc_id'     => $sighting['npc_id'],
        ], $facts['npc_sightings']));
    }

    /**
     * @return array{extractor: string, npc_sightings: list<NpcSightingRow>}
     */
    public function toArray(): array
    {
        return [
            'extractor'     => self::EXTRACTOR,
            'npc_sightings' => array_map(static fn(array $sighting) => [
                'dungeon_id' => $sighting['dungeon_id'],
                'has_owner'  => $sighting['has_owner'],
                'name'       => $sighting['name'],
                'npc_id'     => $sighting['npc_id'],
            ], $this->npcSightings),
        ];
    }
}
