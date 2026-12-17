<?php

namespace App\Service\CombatLog\DataExtractors\NpcWorth;

/**
 * The NpcWorth facts of one combat log file: the observation rows before the file's identity (run key, path), the
 * affix group and the timestamps are added. {@see toArray()} is the canonical form that the Rust `ingest facts`
 * subprocess emits byte for byte: sorted keys, rows in (run_index, npc_id) and (run_index, pull_index) order.
 */
final readonly class NpcWorthFacts
{
    public const string EXTRACTOR = 'npcworth';

    /**
     * @param list<NpcWorthObservation> $npcRows
     * @param list<PullObservation>     $pullRows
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

        usort($npcRows, static fn(NpcWorthObservation $a, NpcWorthObservation $b) => [$a->runIndex, $a->npcId] <=> [$b->runIndex, $b->npcId]);
        usort($pullRows, static fn(PullObservation $a, PullObservation $b) => [$a->runIndex, $a->pullIndex] <=> [$b->runIndex, $b->pullIndex]);

        return new self($npcRows, $pullRows);
    }

    /**
     * @param array<string, mixed> $facts as the FactSet schema validated it
     */
    public static function fromArray(array $facts): self
    {
        return new self(
            array_values(array_map(NpcWorthObservation::fromArray(...), $facts['npc_worth_observations'])),
            array_values(array_map(PullObservation::fromArray(...), $facts['pull_observations'])),
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'extractor'              => self::EXTRACTOR,
            'npc_worth_observations' => array_map(static fn(NpcWorthObservation $row) => $row->toArray(), $this->npcRows),
            'pull_observations'      => array_map(static fn(PullObservation $row) => $row->toArray(), $this->pullRows),
        ];
    }

    /**
     * A row's id => counts map as the JSON object it is written as, keys in order at both levels.
     *
     * @param array<int, array<string, int>> $map
     */
    public static function canonicalMap(array $map): object
    {
        $sorted = [];
        foreach ($map as $id => $counts) {
            ksort($counts, SORT_STRING);
            $sorted[(string)$id] = $counts;
        }

        // A JSON object sorts its keys as strings: spell 100 before spell 99
        ksort($sorted, SORT_STRING);

        return (object)$sorted;
    }
}
