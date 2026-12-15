<?php

namespace App\Service\CombatLog\FactSet;

use App\Logic\WalkGraph\WalkGrid;
use App\Repositories\Interfaces\CombatLog\CombatLogWalkGraphContributionRepositoryInterface;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphFacts;
use App\Service\CombatLog\DataExtractors\WalkGraphDataExtractor;
use Illuminate\Support\Carbon;

/**
 * Writes the WalkGraph facts of one combat log file to combat_log_walk_graph_contributions, under the file's run key.
 */
class WalkGraphFactsPersister
{
    public function __construct(
        private readonly CombatLogWalkGraphContributionRepositoryInterface $combatLogWalkGraphContributionRepository,
    ) {
    }

    public function persist(WalkGraphFacts $facts, string $combatLogFilePath): void
    {
        $now     = Carbon::now();
        $runKey  = WalkGraphDataExtractor::getRunKey($combatLogFilePath);
        $records = [];
        foreach ($facts->contributions as $contribution) {
            $records[] = [
                'ui_map_id'       => $contribution['ui_map_id'],
                'run_key'         => $runKey,
                'combat_log_path' => $combatLogFilePath,
                'edge_count'      => $contribution['edge_count'],
                'edges'           => WalkGrid::encodeEdgeKeys($contribution['edges']),
                'created_at'      => $now,
                'updated_at'      => $now,
            ];
        }

        // The table has no unique key: a file re-read after a later failure stores its contributions twice
        if ($records !== []) {
            $this->combatLogWalkGraphContributionRepository->insert($records);
        }
    }
}
