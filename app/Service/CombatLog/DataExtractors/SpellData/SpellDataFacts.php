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
 */
final readonly class SpellDataFacts
{
    public const string EXTRACTOR = 'spelldata';

    /**
     * @param list<SpellSighting>         $spells
     * @param list<SchoolsMaskRepair>     $schoolsMaskRepairs
     * @param list<SpellDungeonCandidate> $spellDungeonCandidates
     * @param list<NpcSpellCandidate>     $npcSpellCandidates
     * @param list<SpellPropertySighting> $spellProperties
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
     * @param array<string, mixed> $facts as the FactSet schema validated it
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
            array_values(array_map(SpellSighting::fromArray(...), $facts['spells'])),
            array_values(array_map(SchoolsMaskRepair::fromArray(...), $facts['schools_mask_repairs'])),
            array_values(array_map(SpellDungeonCandidate::fromArray(...), $facts['spell_dungeon_candidates'])),
            array_values(array_map(NpcSpellCandidate::fromArray(...), $facts['npc_spell_candidates'])),
            array_values(array_map(SpellPropertySighting::fromArray(...), $facts['spell_properties'])),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'extractor'                => self::EXTRACTOR,
            'npc_spell_candidates'     => array_map(static fn(NpcSpellCandidate $row) => $row->toArray(), $this->npcSpellCandidates),
            'schools_mask_repairs'     => array_map(static fn(SchoolsMaskRepair $row) => $row->toArray(), $this->schoolsMaskRepairs),
            'spell_dungeon_candidates' => array_map(static fn(SpellDungeonCandidate $row) => $row->toArray(), $this->spellDungeonCandidates),
            'spell_properties'         => array_map(static fn(SpellPropertySighting $row) => $row->toArray(), $this->spellProperties),
            'spells'                   => array_map(static fn(SpellSighting $row) => $row->toArray(), $this->spells),
        ];
    }
}
