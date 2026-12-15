<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * The NpcWorth facts of one combat log file: the observation rows before the file's identity (run key, path), the
 * affix group and the timestamps are added. {@see toArray()} is the canonical form that the Rust `ingest facts`
 * subprocess emits byte for byte: sorted keys, rows in (run_index, npc_id) and (run_index, pull_index) order.
 *
 * @phpstan-type NpcWorthFactsArray array{extractor: string, npc_worth_observations: list<array<string, mixed>>, pull_observations: list<array<string, mixed>>}
 */
final readonly class NpcWorthFacts
{
    public const string EXTRACTOR = 'npcworth';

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
     * @param NpcWorthFactsArray $facts as the FactSet schema validated it
     */
    public static function fromArray(array $facts): self
    {
        return new self($facts['npc_worth_observations'], $facts['pull_observations']);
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
