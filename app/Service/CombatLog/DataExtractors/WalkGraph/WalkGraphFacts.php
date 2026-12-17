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
     * @param list<WalkGraphContribution> $contributions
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
            $contributions[] = new WalkGraphContribution($uiMapId, count($edgeKeys), array_values($edgeKeys));
        }

        return new self($contributions);
    }

    /**
     * @param array<string, mixed> $facts as the FactSet schema validated it
     *
     * @throws UnexpectedValueException when a contribution's edge count is not the number of its edges
     */
    public static function fromArray(array $facts): self
    {
        $result = [];
        foreach ($facts['walk_graph_contributions'] as $index => $contribution) {
            if (count($contribution['edges']) !== $contribution['edge_count']) {
                throw new UnexpectedValueException(sprintf('walk_graph_contributions row %d is malformed', $index));
            }

            $result[] = WalkGraphContribution::fromArray($contribution);
        }

        return new self($result);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'extractor'                => self::EXTRACTOR,
            'walk_graph_contributions' => array_map(static fn(WalkGraphContribution $contribution) => $contribution->toArray(), $this->contributions),
        ];
    }
}
