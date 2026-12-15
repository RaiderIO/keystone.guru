<?php

namespace App\Service\CombatLog\DataExtractors\SpellData;

use App\Models\CombatLog\SpellProperty;
use JsonException;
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
 */
final readonly class SpellDataFacts
{
    public const string EXTRACTOR = 'spelldata';

    /**
     * Rust's serde_json writes strings as UTF-8 with only quotes, backslashes and control characters escaped.
     */
    private const int JSON_FLAGS = JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE |
        JSON_UNESCAPED_LINE_TERMINATORS;

    private const array SECTIONS = [
        'npc_spell_candidates'     => ['dungeon_id', 'npc_id', 'spell_id'],
        'schools_mask_repairs'     => ['schools_mask', 'spell_id'],
        'spell_dungeon_candidates' => ['dungeon_id', 'spell_id'],
        'spell_properties'         => ['property', 'spell_id'],
        'spells'                   => ['name', 'schools_mask', 'spell_id'],
    ];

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
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not SpellData facts
     */
    public static function fromArray(array $facts): self
    {
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        $sections = [];
        foreach (self::SECTIONS as $section => $keys) {
            $rows = $facts[$section] ?? null;
            if (!is_array($rows) || !array_is_list($rows)) {
                throw new UnexpectedValueException(sprintf('Not %s facts: %s is not a list', self::EXTRACTOR, $section));
            }

            $sections[$section] = [];
            foreach ($rows as $index => $row) {
                if (!is_array($row)) {
                    throw new UnexpectedValueException(sprintf('%s row %d is malformed', $section, $index));
                }

                $result = [];
                foreach ($keys as $key) {
                    $value = $row[$key] ?? null;
                    $valid = match ($key) {
                        'name'     => is_string($value),
                        'property' => is_string($value) && SpellProperty::tryFrom($value) !== null,
                        default    => is_int($value),
                    };
                    if (!$valid) {
                        throw new UnexpectedValueException(sprintf('%s row %d is malformed', $section, $index));
                    }

                    $result[$key] = $value;
                }

                $sections[$section][] = $result;
            }
        }

        /** @var array{npc_spell_candidates: list<NpcSpellRow>, schools_mask_repairs: list<SchoolsMaskRepairRow>, spell_dungeon_candidates: list<SpellDungeonRow>, spell_properties: list<SpellPropertyRow>, spells: list<SpellRow>} $sections */
        return new self(
            $sections['spells'],
            $sections['schools_mask_repairs'],
            $sections['spell_dungeon_candidates'],
            $sections['npc_spell_candidates'],
            $sections['spell_properties'],
        );
    }

    /**
     * @throws JsonException
     */
    public function toJson(): string
    {
        return json_encode([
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
        ], self::JSON_FLAGS);
    }
}
