<?php

namespace App\Service\CombatLog\DataExtractors\WalkGraph;

use UnexpectedValueException;

/**
 * The WalkGraph facts of one combat log file: one contribution per ui map, before the file's identity (run key,
 * path) and the timestamps are added. Contributions are in ui map id order; the edge keys of each stay in the order
 * the file first walked them, which is the order the stored `edges` blob packs them in.
 */
final readonly class WalkGraphFacts
{
    public const string EXTRACTOR = 'walkgraph';

    /**
     * @param list<array{ui_map_id: int, edge_count: int, edges: list<int>}> $contributions
     */
    public function __construct(public array $contributions)
    {
    }

    /**
     * @param array<int, array<int, int>> $edgeKeysByUiMapId ui map id => edge keys in the order first walked
     */
    public static function fromEdgeKeysByUiMapId(array $edgeKeysByUiMapId): self
    {
        ksort($edgeKeysByUiMapId);

        $contributions = [];
        foreach ($edgeKeysByUiMapId as $uiMapId => $edgeKeys) {
            $contributions[] = ['ui_map_id' => $uiMapId, 'edge_count' => count($edgeKeys), 'edges' => array_values($edgeKeys)];
        }

        return new self($contributions);
    }

    /**
     * @param array<mixed> $facts
     *
     * @throws UnexpectedValueException when it is not WalkGraph facts
     */
    public static function fromArray(array $facts): self
    {
        $contributions = $facts['walk_graph_contributions'] ?? null;
        if (($facts['extractor'] ?? null) !== self::EXTRACTOR || !is_array($contributions) || !array_is_list($contributions)) {
            throw new UnexpectedValueException(sprintf('Not %s facts', self::EXTRACTOR));
        }

        $result = [];
        foreach ($contributions as $index => $contribution) {
            if (!is_array($contribution) ||
                !is_int($contribution['ui_map_id'] ?? null) ||
                !is_int($contribution['edge_count'] ?? null) ||
                !is_array($contribution['edges'] ?? null) ||
                !array_is_list($contribution['edges']) ||
                count($contribution['edges']) !== $contribution['edge_count']) {
                throw new UnexpectedValueException(sprintf('walk_graph_contributions row %d is malformed', $index));
            }

            $result[] = [
                'ui_map_id'  => $contribution['ui_map_id'],
                'edge_count' => $contribution['edge_count'],
                'edges'      => array_map(intval(...), $contribution['edges']),
            ];
        }

        return new self($result);
    }

    /**
     * @return array{extractor: string, walk_graph_contributions: list<array{edge_count: int, edges: list<int>, ui_map_id: int}>}
     */
    public function toArray(): array
    {
        return [
            'extractor'                => self::EXTRACTOR,
            'walk_graph_contributions' => array_map(static fn(array $contribution) => [
                'edge_count' => $contribution['edge_count'],
                'edges'      => $contribution['edges'],
                'ui_map_id'  => $contribution['ui_map_id'],
            ], $this->contributions),
        ];
    }
}
