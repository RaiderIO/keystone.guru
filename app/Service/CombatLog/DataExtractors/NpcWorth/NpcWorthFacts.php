<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

use JsonException;
use UnexpectedValueException;

/**
 * The NpcWorth facts of one combat log file: the observation rows before the file's identity (run key, path), the
 * affix group and the timestamps are added. {@see toArray()} is the canonical form that the Rust `ingest facts`
 * subprocess emits byte for byte: sorted keys, rows in (run_index, npc_id) and (run_index, pull_index) order.
 */
final readonly class NpcWorthFacts
{
    public const string EXTRACTOR = 'npcworth';

    private const array NPC_ROW_KEYS = [
        'affix_ids', 'damage_done', 'damage_taken', 'dungeon_id', 'engaged_ms', 'key_level', 'killed_damage_taken',
        'killed_max_hp', 'max_hp', 'npc_id', 'player_deaths', 'run_index', 'spells', 'units_engaged', 'units_killed',
        'units_seen', 'units_summoned',
    ];

    private const array PULL_ROW_KEYS = [
        'affix_ids', 'dungeon_id', 'duration_ms', 'encounter_id', 'key_level', 'killed_max_hp', 'npcs',
        'party_spec_ids', 'player_deaths', 'pull_index', 'run_index',
    ];

    /**
     * @param list<array<string, mixed>> $npcRows  see {@see NpcWorthObservationRow::toFacts()}
     * @param list<array<string, mixed>> $pullRows see {@see PullObservationRow::toFacts()}
     */
    public function __construct(
        public array $npcRows,
        public array $pullRows,
    ) {
    }

    /**
     * @param list<NpcWorthRunRows> $runRows
     */
    public static function fromRunRows(array $runRows): self
    {
        $npcRows  = [];
        $pullRows = [];
        foreach ($runRows as $rows) {
            foreach ($rows->npcRows as $npcRow) {
                $npcRows[] = $npcRow->toFacts();
            }

            foreach ($rows->pullRows as $pullRow) {
                $pullRows[] = $pullRow->toFacts();
            }
        }

        usort($npcRows, static fn(array $a, array $b) => [$a['run_index'], $a['npc_id']] <=> [$b['run_index'], $b['npc_id']]);
        usort($pullRows, static fn(array $a, array $b) => [$a['run_index'], $a['pull_index']] <=> [$b['run_index'], $b['pull_index']]);

        return new self($npcRows, $pullRows);
    }

    /**
     * @throws JsonException            when the JSON does not decode
     * @throws UnexpectedValueException when it decodes into something other than NpcWorth facts
     */
    public static function fromJson(string $json): self
    {
        $facts = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($facts)) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        return self::fromArray($facts);
    }

    /**
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not NpcWorth facts
     */
    public static function fromArray(array $facts): self
    {
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        return new self(
            self::validRows($facts, 'npc_worth_observations', self::NPC_ROW_KEYS, 'spells'),
            self::validRows($facts, 'pull_observations', self::PULL_ROW_KEYS, 'npcs'),
        );
    }

    /**
     * @return array{extractor: string, npc_worth_observations: list<array<string, mixed>>, pull_observations: list<array<string, mixed>>}
     */
    public function toArray(): array
    {
        return [
            'extractor'              => self::EXTRACTOR,
            'npc_worth_observations' => array_map(static fn(array $row) => self::canonicalRow($row, 'spells'), $this->npcRows),
            'pull_observations'      => array_map(static fn(array $row) => self::canonicalRow($row, 'npcs'), $this->pullRows),
        ];
    }

    /**
     * @param  array<mixed>               $facts
     * @param  list<string>               $keys
     * @return list<array<string, mixed>>
     *
     * @throws UnexpectedValueException
     */
    private static function validRows(array $facts, string $name, array $keys, string $mapKey): array
    {
        $rows = $facts[$name] ?? null;
        if (!is_array($rows) || !array_is_list($rows)) {
            throw new UnexpectedValueException(sprintf('%s is not a list', $name));
        }

        foreach ($rows as $index => $row) {
            if (!is_array($row) || array_diff($keys, array_keys($row)) !== [] || !is_array($row[$mapKey])) {
                throw new UnexpectedValueException(sprintf('%s row %d lacks a required key', $name, $index));
            }
        }

        /** @var list<array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * @param  array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function canonicalRow(array $row, string $mapKey): array
    {
        /** @var array<int, array<string, int>> $map */
        $map    = $row[$mapKey];
        $sorted = [];
        foreach ($map as $id => $counts) {
            ksort($counts, SORT_STRING);
            $sorted[(string)$id] = $counts;
        }

        // A JSON object sorts its keys as strings: spell 100 before spell 99
        ksort($sorted, SORT_STRING);
        $row[$mapKey] = (object)$sorted;
        ksort($row, SORT_STRING);

        return $row;
    }
}
