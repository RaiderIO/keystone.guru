<?php

namespace App\Service\CombatLog\DataExtractors\CreateMissingNpc;

/**
 * The CreateMissingNpc facts of one combat log file: the first sighting of every creature the file names that was not
 * summoned before it, in the order the file first names them, whether or not the database knows the NPC.
 */
final readonly class CreateMissingNpcFacts
{
    public const string EXTRACTOR = 'createmissingnpc';

    /**
     * @param list<NpcSighting> $npcSightings
     */
    public function __construct(public array $npcSightings)
    {
    }

    /**
     * @param array<string, mixed> $facts as the FactSet schema validated it
     */
    public static function fromArray(array $facts): self
    {
        return new self(array_values(array_map(NpcSighting::fromArray(...), $facts['npc_sightings'])));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'extractor'     => self::EXTRACTOR,
            'npc_sightings' => array_map(static fn(NpcSighting $sighting) => $sighting->toArray(), $this->npcSightings),
        ];
    }
}
