<?php

namespace App\Service\CombatLog\DataExtractors\CreateMissingNpc;

use JsonException;
use UnexpectedValueException;

/**
 * The CreateMissingNpc facts of one combat log file: the first sighting of every creature the file names that was not
 * summoned before it, in the order the file first names them, whether or not the database knows the NPC. `name` is
 * null when the line names the creature neither as its source nor as its destination; `has_owner` marks a pet, and is false when there is no name.
 *
 * @phpstan-type NpcSightingRow array{dungeon_id: int, has_owner: bool, name: string|null, npc_id: int}
 */
final readonly class CreateMissingNpcFacts
{
    public const string EXTRACTOR = 'createmissingnpc';

    /**
     * Rust's serde_json writes strings as UTF-8 with only quotes, backslashes and control characters escaped.
     */
    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_LINE_TERMINATORS | JSON_INVALID_UTF8_SUBSTITUTE;

    /**
     * @param list<NpcSightingRow> $npcSightings
     */
    public function __construct(public array $npcSightings)
    {
    }

    /**
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not CreateMissingNpc facts
     */
    public static function fromArray(array $facts): self
    {
        $sightings = $facts['npc_sightings'] ?? null;
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR || !is_array($sightings) || !array_is_list($sightings)) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        $result = [];
        foreach ($sightings as $index => $sighting) {
            if (!is_array($sighting) ||
                !is_int($sighting['npc_id'] ?? null) ||
                !is_int($sighting['dungeon_id'] ?? null) ||
                !is_bool($sighting['has_owner'] ?? null) ||
                !array_key_exists('name', $sighting) ||
                !($sighting['name'] === null || is_string($sighting['name']))) {
                throw new UnexpectedValueException(sprintf('npc_sightings row %d is malformed', $index));
            }

            $result[] = [
                'dungeon_id' => $sighting['dungeon_id'],
                'has_owner'  => $sighting['has_owner'],
                'name'       => $sighting['name'],
                'npc_id'     => $sighting['npc_id'],
            ];
        }

        return new self($result);
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return json_encode([
            'extractor'     => self::EXTRACTOR,
            'npc_sightings' => array_map(static fn(array $sighting) => [
                'dungeon_id' => $sighting['dungeon_id'],
                'has_owner'  => $sighting['has_owner'],
                'name'       => $sighting['name'],
                'npc_id'     => $sighting['npc_id'],
            ], $this->npcSightings),
        ], self::JSON_FLAGS);
    }
}
