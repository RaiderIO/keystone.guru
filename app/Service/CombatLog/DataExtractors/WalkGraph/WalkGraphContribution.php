<?php

namespace App\Service\CombatLog\DataExtractors\WalkGraph;

/**
 * The edges a combat log file walked on one ui map, as edge keys in the order the file first walked them, which is
 * the order the stored `edges` blob packs them in.
 */
final readonly class WalkGraphContribution
{
    /**
     * @param list<int> $edges
     */
    public function __construct(
        public int   $uiMapId,
        public int   $edgeCount,
        public array $edges,
    ) {
    }

    /**
     * @param array<string, mixed> $row as the FactSet schema validated it
     */
    public static function fromArray(array $row): self
    {
        return new self($row['ui_map_id'], $row['edge_count'], $row['edges']);
    }

    /**
     * @return array<string, mixed> in key order
     */
    public function toArray(): array
    {
        return [
            'edge_count' => $this->edgeCount,
            'edges'      => $this->edges,
            'ui_map_id'  => $this->uiMapId,
        ];
    }
}
