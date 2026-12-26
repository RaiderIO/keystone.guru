<?php

namespace App\Service\Npc;

use App\Logic\NpcWorth\NpcWorthScoreCalculator;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\GameServerRegion;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcWorthMetric;
use App\Models\Season;
use App\Repositories\Interfaces\Npc\NpcWorthMetricRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Npc\Dtos\NpcWorthScore;
use App\Service\Npc\Logging\NpcWorthScoreServiceLoggingInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Throwable;

class NpcWorthScoreService implements NpcWorthScoreServiceInterface
{
    public function __construct(
        private readonly NpcWorthMetricRepositoryInterface    $npcWorthMetricRepository,
        private readonly CacheServiceInterface                $cacheService,
        private readonly SeasonServiceInterface               $seasonService,
        private readonly NpcWorthScoreServiceLoggingInterface $log,
    ) {
    }

    public function getScoresForDungeon(Dungeon $dungeon, ?MappingVersion $mappingVersion = null): Collection
    {
        $season = $this->getSeasonForDungeon($dungeon);

        return $season === null ? collect() : $this->getScoresForDungeonSeason($dungeon, $season, $mappingVersion);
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
                    return collect();
                }

                $season = $this->getSeasonForDungeon($dungeon);
                if ($season === null || !$dungeonMetrics->contains(static fn(NpcWorthMetric $metric) => $metric->season_id === $season->id)) {
                    return collect();
                }

                return $this->getScoresForDungeonSeason($dungeon, $season, null)
                    ->filter(static fn(NpcWorthScore $score) => $score->metric->npc_id === $npc->id)
                    ->each(static fn(NpcWorthScore $score) => $score->metric->setRelation('dungeon', $dungeon));
            })
            ->values();
    }

    public function getMapContextScores(Dungeon $dungeon, MappingVersion $mappingVersion): array
    {
        try {
            $season = $this->getSeasonForDungeon($dungeon);
            if ($season === null) {
                return [];
            }

            return $this->cacheService->rememberInHash(
                $this->getMapContextScoresHashKey($dungeon->id),
                sprintf('%d-%d', $season->id, $mappingVersion->id),
                fn() => $this->getScoresForDungeonSeason($dungeon, $season, $mappingVersion)
                    ->groupBy(static fn(NpcWorthScore $score) => $score->metric->npc_id)
                    ->map(static fn(Collection $scores) => $scores
                        ->map(static fn(NpcWorthScore $score) => $score->toMapContextArray())
                        ->values()
                        ->all())
                    ->all(),
                '1 hour',
            );
        } catch (Throwable $e) {
            $this->log->getMapContextScoresFailed($dungeon->id, $mappingVersion->id, $e);

            return [];
        }
    }

    public function getSeasonForDungeon(Dungeon $dungeon): ?Season
    {
        return $this->seasonService->getLatestStartedSeasonForDungeon($dungeon, Carbon::now(), GameServerRegion::getDefaultRegion());
    }

    public function forgetMapContextScores(int $dungeonId): void
    {
        $this->cacheService->dropHashCache($this->getMapContextScoresHashKey($dungeonId));
    }

    /**
     * @return Collection<int, NpcWorthScore>
     */
    private function getScoresForDungeonSeason(Dungeon $dungeon, Season $season, ?MappingVersion $mappingVersion): Collection
    {
        $metrics = $this->npcWorthMetricRepository->getForDungeon($dungeon->id, $season->id, $this->getMinRuns())
            ->each(static fn(NpcWorthMetric $metric) => $metric->setRelation('season', $season));

        return $metrics->isEmpty()
            ? collect()
            : $this->createCalculator($mappingVersion ?? $dungeon->getCurrentMappingVersionOrDefault(null))->calculate($metrics);
    }

    private function getMapContextScoresHashKey(int $dungeonId): string
    {
        return sprintf('npc_worth_scores_%d', $dungeonId);
    }

    private function createCalculator(?MappingVersion $mappingVersion): NpcWorthScoreCalculator
    {
        $enemyForcesByNpcId = [];
        $aoeFactorByNpcId   = [];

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
