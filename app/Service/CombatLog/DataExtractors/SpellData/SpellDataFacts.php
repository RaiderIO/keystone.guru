<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

use App\Models\CombatLog\SpellProperty;
use UnexpectedValueException;

/**
 * The SpellData facts of one combat log file, every list in the order the file first produced its row:
 *
 * - `spells`: every spell an NPC cast or a player interrupted, with the name and school of its first sighting;
 * - `schools_mask_repairs`: per spell, the first non-zero school any sighting logged;
 * - `spell_dungeon_candidates`: every (spell, dungeon) pair an NPC cast;
 * - `npc_spell_candidates`: every (NPC, spell) pair with the dungeon of its first cast;
 * - `spell_properties`: every (spell, property) pair observed.
 *
 * Whether the database already has a spell, its category and its school are decided when the facts are applied.
 *
 * @phpstan-type SpellRow array{name: string, schools_mask: int, spell_id: int}
 * @phpstan-type SchoolsMaskRepairRow array{schools_mask: int, spell_id: int}
 * @phpstan-type SpellDungeonRow array{dungeon_id: int, spell_id: int}
 * @phpstan-type NpcSpellRow array{dungeon_id: int, npc_id: int, spell_id: int}
 * @phpstan-type SpellPropertyRow array{property: string, spell_id: int}
 * @phpstan-type SpellDataFactsArray array{extractor: string, npc_spell_candidates: list<NpcSpellRow>, schools_mask_repairs: list<SchoolsMaskRepairRow>, spell_dungeon_candidates: list<SpellDungeonRow>, spell_properties: list<SpellPropertyRow>, spells: list<SpellRow>}
 */
final readonly class SpellDataFacts
{
    public const string EXTRACTOR = 'spelldata';

    /**
     * @param list<SpellRow>             $spells
     * @param list<SchoolsMaskRepairRow> $schoolsMaskRepairs
     * @param list<SpellDungeonRow>      $spellDungeonCandidates
     * @param list<NpcSpellRow>          $npcSpellCandidates
     * @param list<SpellPropertyRow>     $spellProperties
     */
    public function __construct(
        public array $spells = [],
        public array $schoolsMaskRepairs = [],
        public array $spellDungeonCandidates = [],
        public array $npcSpellCandidates = [],
        public array $spellProperties = [],
    ) {
    }

    /**
     * @param SpellDataFactsArray $facts as the FactSet schema validated it
     *
     * @throws UnexpectedValueException when a spell property is not a {@see SpellProperty}
     */
    public static function fromArray(array $facts): self
    {
        foreach ($facts['spell_properties'] as $index => $row) {
            if (SpellProperty::tryFrom($row['property']) === null) {
                throw new UnexpectedValueException(sprintf('spell_properties row %d is malformed', $index));
            }
        }

        return new self(
            array_map(static fn(array $row) => [
                'name'         => $row['name'],
                'schools_mask' => $row['schools_mask'],
                'spell_id'     => $row['spell_id'],
            ], $facts['spells']),
            array_map(static fn(array $row) => [
                'schools_mask' => $row['schools_mask'],
                'spell_id'     => $row['spell_id'],
            ], $facts['schools_mask_repairs']),
            array_map(static fn(array $row) => [
                'dungeon_id' => $row['dungeon_id'],
                'spell_id'   => $row['spell_id'],
            ], $facts['spell_dungeon_candidates']),
            array_map(static fn(array $row) => [
                'dungeon_id' => $row['dungeon_id'],
                'npc_id'     => $row['npc_id'],
                'spell_id'   => $row['spell_id'],
            ], $facts['npc_spell_candidates']),
            array_map(static fn(array $row) => [
                'property' => $row['property'],
                'spell_id' => $row['spell_id'],
            ], $facts['spell_properties']),
        );
    }

    /**
     * @return array{extractor: string, npc_spell_candidates: list<NpcSpellRow>, schools_mask_repairs: list<SchoolsMaskRepairRow>, spell_dungeon_candidates: list<SpellDungeonRow>, spell_properties: list<SpellPropertyRow>, spells: list<SpellRow>}
     */
    public function toArray(): array
    {
        return [
            'extractor'            => self::EXTRACTOR,
            'npc_spell_candidates' => array_map(static fn(array $row) => [
                'dungeon_id' => $row['dungeon_id'],
                'npc_id'     => $row['npc_id'],
                'spell_id'   => $row['spell_id'],
            ], $this->npcSpellCandidates),
            'schools_mask_repairs' => array_map(static fn(array $row) => [
                'schools_mask' => $row['schools_mask'],
                'spell_id'     => $row['spell_id'],
            ], $this->schoolsMaskRepairs),
            'spell_dungeon_candidates' => array_map(static fn(array $row) => [
                'dungeon_id' => $row['dungeon_id'],
                'spell_id'   => $row['spell_id'],
            ], $this->spellDungeonCandidates),
            'spell_properties' => array_map(static fn(array $row) => [
                'property' => $row['property'],
                'spell_id' => $row['spell_id'],
            ], $this->spellProperties),
            'spells' => array_map(static fn(array $row) => [
                'name'         => $row['name'],
                'schools_mask' => $row['schools_mask'],
                'spell_id'     => $row['spell_id'],
            ], $this->spells),
        ];
    }
}
