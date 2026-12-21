<?php

namespace App\Service\CombatLog\DataExtractors\SpellCounter;

/**
 * A counter triggered just after a {@see RemovalCandidate} that no earlier counter explained; `removal` is that
 * candidate's index in the list.
 */
final readonly class LaterCounterCandidate implements SpellCounterCandidate
{
    public function __construct(
        public int    $dungeonId,
        public string $property,
        public int    $removal,
        public int    $ts,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['dungeon_id'], $row['property'], $row['removal'], $row['ts']);
    }

    public function toArray(): array
    {
        return [
            'dungeon_id' => $this->dungeonId,
            'kind'       => SpellCounterFacts::KIND_LATER_COUNTER,
            'property'   => $this->property,
            'removal'    => $this->removal,
            'ts'         => $this->ts,
        ];
    }
}
