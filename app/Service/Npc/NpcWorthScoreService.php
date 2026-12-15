<?php

namespace App\Service\Npc;

use App\Logic\NpcWorth\NpcWorthScoreCalculator;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcWorthMetric;
use App\Repositories\Interfaces\Npc\NpcWorthMetricRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Npc\Dtos\NpcWorthScore;
use Illuminate\Support\Collection;

class NpcWorthScoreService implements NpcWorthScoreServiceInterface
{
    public function __construct(
        private readonly NpcWorthMetricRepositoryInterface $npcWorthMetricRepository,
        private readonly CacheServiceInterface             $cacheService,
    ) {
    }

    public function getScoresForDungeon(Dungeon $dungeon): Collection
    {
        $metrics = $this->npcWorthMetricRepository->getForDungeon($dungeon->id, $this->getMinRuns());

        return $metrics->isEmpty() ? collect() : $this->createCalculator($dungeon)->calculate($metrics);
    }

    public function getScoresForNpc(Npc $npc): Collection
    {
        return $this->npcWorthMetricRepository->getForNpc($npc->id, $this->getMinRuns())
            ->groupBy('dungeon_id')
            ->flatMap(function (Collection $dungeonMetrics) use ($npc) {
                /** @var NpcWorthMetric $firstMetric */
                $firstMetric = $dungeonMetrics->first();
                $dungeon     = $firstMetric->getRelation('dungeon');

                if (!$dungeon instanceof Dungeon) {
                    return $this->createCalculator(null)->calculate($dungeonMetrics);
                }

                return $this->getScoresForDungeon($dungeon)
                    ->filter(static fn(NpcWorthScore $score) => $score->metric->npc_id === $npc->id)
                    ->each(static fn(NpcWorthScore $score) => $score->metric->setRelation('dungeon', $dungeon));
            })
            ->values();
    }

    public function getMapContextScores(Dungeon $dungeon): array
    {
        return $this->cacheService->remember(
            sprintf('npc_worth_scores_%d', $dungeon->id),
            fn() => $this->getScoresForDungeon($dungeon)
                ->groupBy(static fn(NpcWorthScore $score) => $score->metric->npc_id)
                ->map(static fn(Collection $scores) => $scores
                    ->map(static fn(NpcWorthScore $score) => $score->toMapContextArray())
                    ->values()
                    ->all())
                ->all(),
            '1 hour',
        );
    }

    private function createCalculator(?Dungeon $dungeon): NpcWorthScoreCalculator
    {
        $enemyForcesByNpcId = [];
        $aoeFactorByNpcId   = [];

        $mappingVersion = $dungeon?->getCurrentMappingVersionOrDefault(null);
        if ($mappingVersion !== null) {
            $enemyForcesByNpcId = NpcEnemyForces::query()
                ->where('mapping_version_id', $mappingVersion->id)
                ->pluck('enemy_forces', 'npc_id')
                ->all();

            $aoeFactorByNpcId = $this->getAoeFactorByNpcId(
                Enemy::query()
                    ->where('mapping_version_id', $mappingVersion->id)
                    ->whereNotNull('npc_id')
                    ->toBase()
                    ->get(['npc_id', 'enemy_pack_id']),
            );
        }

        return new NpcWorthScoreCalculator(
            $enemyForcesByNpcId,
            $aoeFactorByNpcId,
            (int)config('keystoneguru.combat_log_worth_observations.metrics.score.min_runs_killed'),
            (int)config('keystoneguru.combat_log_worth_observations.metrics.score.min_runs_seen_for_deaths'),
        );
    }

    /**
     * The mean AoE factor over each NPC's placements.
     *
     * @param  Collection<int, \stdClass> $enemies Each with npc_id and enemy_pack_id
     * @return array<int, float>
     */
    private function getAoeFactorByNpcId(Collection $enemies): array
    {
        $packSizes = $enemies
            ->whereNotNull('enemy_pack_id')
            ->countBy('enemy_pack_id');

        return $enemies
            ->groupBy('npc_id')
            ->map(static fn(Collection $placements) => (float)$placements->avg(
                static fn(\stdClass $placement) => NpcWorthScoreCalculator::getAoeFactor(
                    $placement->enemy_pack_id === null ? 1 : $packSizes->get($placement->enemy_pack_id, 1),
                ),
            ))
            ->all();
    }

    private function getMinRuns(): int
    {
        return (int)config('keystoneguru.combat_log_worth_observations.metrics.min_runs');
    }
}
