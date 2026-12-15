<?php

namespace App\Service\Npc;

use App\Logic\NpcWorth\NpcWorthMetricAggregator;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Npc\Npc;
use App\Models\Season;
use App\Models\SeasonNpcWorthSetting;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcWorthMetricRepositoryInterface;
use App\Repositories\Interfaces\SeasonNpcWorthSettingRepositoryInterface;
use App\Service\Npc\Dtos\NpcWorthMetricBuildResult;
use App\Service\Npc\Logging\NpcWorthMetricServiceLoggingInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class NpcWorthMetricService implements NpcWorthMetricServiceInterface
{
    public function __construct(
        private readonly CombatLogNpcWorthObservationRepositoryInterface $combatLogNpcWorthObservationRepository,
        private readonly CombatLogPullObservationRepositoryInterface     $combatLogPullObservationRepository,
        private readonly NpcWorthMetricRepositoryInterface               $npcWorthMetricRepository,
        private readonly NpcRepositoryInterface                          $npcRepository,
        private readonly NpcWorthScoreServiceInterface                   $npcWorthScoreService,
        private readonly SeasonServiceInterface                          $seasonService,
        private readonly SeasonNpcWorthSettingRepositoryInterface        $seasonNpcWorthSettingRepository,
        private readonly NpcWorthMetricServiceLoggingInterface           $log,
    ) {
    }

    public function buildAll(?Dungeon $dungeon = null): Collection
    {
        $dungeonIds = $dungeon === null ? $this->combatLogNpcWorthObservationRepository->getDungeonIds() : collect([$dungeon->id]);

        $results = $dungeonIds
            ->map(fn(int $dungeonId) => $this->buildDungeon($dungeonId))
            ->values();

        if ($dungeon === null) {
            $prunedRowCount = $this->npcWorthMetricRepository->deleteForDungeonsNotIn($dungeonIds);
            $this->log->buildAllPruned($prunedRowCount);
        }

        return $results;
    }

    public function buildDungeon(int $dungeonId): NpcWorthMetricBuildResult
    {
        $runFiles           = $this->combatLogNpcWorthObservationRepository->getRunFiles($dungeonId);
        $seasonIdByIdentity = $this->getSeasonIdByRunIdentity($dungeonId, $runFiles);

        /** @var array<int, NpcWorthMetricAggregator> $aggregators season id => its aggregator */
        $aggregators        = [];
        $runFilesBySeasonId = $runFiles->groupBy(
            static fn(array $runFile) => $seasonIdByIdentity[NpcWorthMetricAggregator::getRunIdentity($runFile['run_key'], $runFile['run_index'])] ?? 0,
        );
        $unattributedRunCount = count(array_filter($seasonIdByIdentity, static fn(?int $seasonId) => $seasonId === null));
        if ($unattributedRunCount > 0) {
            $this->log->buildDungeonUnattributedRuns($dungeonId, $unattributedRunCount);
        }

        $seasonIds          = $runFilesBySeasonId->keys()->map(intval(...))->filter(static fn(int $seasonId) => $seasonId > 0)->values();
        $bracketsBySeasonId = $this->seasonNpcWorthSettingRepository->getKeyLevelBracketsBySeasonId($seasonIds->all());
        foreach ($seasonIds as $seasonId) {
            $aggregator = new NpcWorthMetricAggregator(SeasonNpcWorthSetting::resolveKeyLevelBrackets($bracketsBySeasonId[$seasonId] ?? null));
            $aggregator->setRunFiles($runFilesBySeasonId->get($seasonId, collect()));
            $aggregators[$seasonId] = $aggregator;
        }

        $runCount = array_sum(array_map(static fn(NpcWorthMetricAggregator $aggregator) => $aggregator->getRunCount(), $aggregators));
        if ($runCount === 0) {
            $this->log->buildDungeonNoRuns($dungeonId);
            $this->npcWorthMetricRepository->replaceForDungeon($dungeonId, []);
            $this->npcWorthScoreService->forgetMapContextScores($dungeonId);

            return new NpcWorthMetricBuildResult($dungeonId, 0, 0);
        }

        foreach ($this->combatLogNpcWorthObservationRepository->lazyForDungeon($dungeonId) as $observation) {
            foreach ($aggregators as $aggregator) {
                $aggregator->addNpcObservation($observation);
            }
        }

        $npcIds = array_values(array_unique(array_merge(
            ...array_map(static fn(NpcWorthMetricAggregator $aggregator) => $aggregator->getNpcIds(), array_values($aggregators)),
        )));
        $bossNpcIds = array_fill_keys(
            $this->npcRepository->findAllById(collect($npcIds))
                ->filter(static fn(Npc $npc) => $npc->isBoss())
                ->keys()
                ->all(),
            true,
        );

        foreach ($this->combatLogPullObservationRepository->lazyForDungeon($dungeonId) as $observation) {
            foreach ($aggregators as $aggregator) {
                $aggregator->addPullObservation($observation, $bossNpcIds);
            }
        }

        $rows = [];
        foreach ($aggregators as $seasonId => $aggregator) {
            foreach ($aggregator->getRows($bossNpcIds) as $row) {
                $rows[] = array_merge($row, ['season_id' => $seasonId]);
            }
        }

        $this->npcWorthMetricRepository->replaceForDungeon($dungeonId, $rows);
        $this->npcWorthScoreService->forgetMapContextScores($dungeonId);

        $this->log->buildDungeonBuilt($dungeonId, $runCount, count($rows));

        return new NpcWorthMetricBuildResult($dungeonId, $runCount, count($rows));
    }

    /**
     * The season of every run: the season its rows were stored with, which the Raider.IO poll knows for certain.
     * Without one, the season of the dungeon that was running when the run's first row was stored - ingest time, not
     * run time, so a log ingested after its season ended lands in the next one. When none was, the season of the affix
     * group its rows recorded, as long as that season exists and had started by then. Null for a run none attributes.
     *
     * The affix group alone is not trusted: ingestion matches it against the dungeon's upcoming season as soon as one
     * holds the dungeon, so the current season's runs can carry the next season's affix groups.
     *
     * @param  Collection<int, array{run_key: string, combat_log_path: string, run_index: int, key_level: int|null, affix_group_id: int|null, season_id: int|null, created_at: Carbon}> $runFiles
     * @return array<string, int|null>                                                                                                                                                  run identity => season id
     */
    private function getSeasonIdByRunIdentity(int $dungeonId, Collection $runFiles): array
    {
        /** @var array<string, int> $affixGroupIdByIdentity */
        $affixGroupIdByIdentity = [];
        /** @var array<string, int> $storedSeasonIdByIdentity */
        $storedSeasonIdByIdentity = [];
        /** @var array<string, Carbon> $createdAtByIdentity */
        $createdAtByIdentity = [];
        foreach ($runFiles as $runFile) {
            $identity = NpcWorthMetricAggregator::getRunIdentity($runFile['run_key'], $runFile['run_index']);
            if ($runFile['affix_group_id'] !== null) {
                $affixGroupIdByIdentity[$identity] = max($affixGroupIdByIdentity[$identity] ?? 0, $runFile['affix_group_id']);
            }

            if ($runFile['season_id'] !== null) {
                $storedSeasonIdByIdentity[$identity] = max($storedSeasonIdByIdentity[$identity] ?? 0, $runFile['season_id']);
            }

            if (!isset($createdAtByIdentity[$identity]) || $runFile['created_at']->lessThan($createdAtByIdentity[$identity])) {
                $createdAtByIdentity[$identity] = $runFile['created_at'];
            }
        }

        $seasonIdByAffixGroupId = AffixGroup::query()
            ->whereIn('id', array_values(array_unique($affixGroupIdByIdentity)))
            ->pluck('season_id', 'id');
        $seasonsById = Season::query()
            ->whereIn('id', $seasonIdByAffixGroupId->values()->merge(array_values($storedSeasonIdByIdentity))->unique()->values()->all())
            ->get()
            ->keyBy('id');

        $dungeon = Dungeon::query()->find($dungeonId);
        $region  = GameServerRegion::getDefaultRegion();

        $result = [];
        foreach ($createdAtByIdentity as $identity => $createdAt) {
            $season = $seasonsById->get($storedSeasonIdByIdentity[$identity] ?? 0);
            if ($season === null && $dungeon !== null) {
                $season = $this->seasonService->getSeasonForDungeonAt($dungeon, $createdAt, $region);
            }

            if ($season === null) {
                $affixGroupSeason = $seasonsById->get($seasonIdByAffixGroupId->get($affixGroupIdByIdentity[$identity] ?? 0));
                if ($affixGroupSeason instanceof Season && $affixGroupSeason->start($region)->lessThanOrEqualTo($createdAt)) {
                    $season = $affixGroupSeason;
                }
            }

            $result[$identity] = $season?->id;
        }

        return $result;
    }
}
