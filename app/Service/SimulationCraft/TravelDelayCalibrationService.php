<?php

namespace App\Service\SimulationCraft;

use App\Dto\Request\CombatLog\Route\CombatLogRoutePlayerDeathRequestDto;
use App\Dto\Request\CombatLog\Route\CombatLogRouteRequestDto;
use App\Logic\SimulationCraft\RaidEventPull;
use App\Logic\SimulationCraft\RaidEventsCollection;
use App\Logic\Utils\Statistics;
use App\Models\SimulationCraft\SimulationCraftRaidEventsOptions;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteAffixGroupRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\EnemyRepositoryInterface;
use App\Repositories\Interfaces\Floor\FloorRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneEnemyRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneRepositoryInterface;
use App\Repositories\Interfaces\KillZone\KillZoneSpellRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Service\CombatLog\Builders\CombatLogRouteDungeonRouteBuilder;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\SimulationCraft\Dtos\TravelDelayCalibrationSummary;
use App\Service\SimulationCraft\Dtos\TravelDelayTransition;
use App\Service\SimulationCraft\Enums\TravelDelayExclusion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

readonly class TravelDelayCalibrationService implements TravelDelayCalibrationServiceInterface
{
    public function __construct(
        private CoordinatesServiceInterface               $coordinatesService,
        private KillZonePathServiceInterface              $killZonePathService,
        private SeasonServiceInterface                    $seasonService,
        private SeasonAffixGroupServiceInterface          $seasonAffixGroupService,
        private DungeonRouteRepositoryInterface           $dungeonRouteRepository,
        private DungeonRouteAffixGroupRepositoryInterface $dungeonRouteAffixGroupRepository,
        private KillZoneRepositoryInterface               $killZoneRepository,
        private KillZoneEnemyRepositoryInterface          $killZoneEnemyRepository,
        private KillZoneSpellRepositoryInterface          $killZoneSpellRepository,
        private EnemyRepositoryInterface                  $enemyRepository,
        private NpcRepositoryInterface                    $npcRepository,
        private SpellRepositoryInterface                  $spellRepository,
        private FloorRepositoryInterface                  $floorRepository,
        private DungeonRepositoryInterface                $dungeonRepository,
    ) {
    }

    /**
     * The route is persisted inside a transaction that is always rolled back: the kill zone paths are read back from
     * the database, so the Stub repositories the other throwaway builds use would leave them without any kill zones.
     *
     * {@inheritDoc}
     */
    public function measureCombatLogRoute(
        CombatLogRouteRequestDto $combatLogRoute,
        int                      $rangedPullCompensationYards,
        bool                     $useMounts,
    ): Collection {
        DB::beginTransaction();

        try {
            $builder = new CombatLogRouteDungeonRouteBuilder(
                $this->seasonService,
                $this->seasonAffixGroupService,
                $this->coordinatesService,
                $this->dungeonRouteRepository,
                $this->dungeonRouteAffixGroupRepository,
                $this->killZoneRepository,
                $this->killZoneEnemyRepository,
                $this->killZoneSpellRepository,
                $this->enemyRepository,
                $this->npcRepository,
                $this->spellRepository,
                $this->floorRepository,
                $this->dungeonRepository,
                $combatLogRoute,
                -1,
            );
            $dungeonRoute = $builder->build();

            $options = new SimulationCraftRaidEventsOptions([
                'key_level'                      => $combatLogRoute->challengeMode->level ?? 2,
                'affix'                          => '',
                'raid_buffs_mask'                => 0,
                'hp_percent'                     => 100,
                'simulate_bloodlust_per_pull'    => '',
                'ranged_pull_compensation_yards' => $rangedPullCompensationYards,
                'use_mounts'                     => $useMounts,
            ]);
            $options->setRelation('dungeonRoute', $dungeonRoute);

            $raidEventPulls = new RaidEventsCollection($this->coordinatesService, $this->killZonePathService, $options)
                ->calculateRaidEvents()
                ->getRaidEventPulls();

            /** @var array<int, array{seconds: int, yards: float}> $predictionsByPullIndex */
            $predictionsByPullIndex = $raidEventPulls
                ->mapWithKeys(static fn(RaidEventPull $raidEventPull): array => [
                    $raidEventPull->getPullIndex() => [
                        'seconds' => $raidEventPull->getDelay(),
                        'yards'   => $raidEventPull->getTravelYards(),
                    ],
                ])
                ->all();

            return $this->createTransitions(
                $dungeonRoute->dungeon->key,
                $predictionsByPullIndex,
                $builder->getPullTimings(),
                collect($combatLogRoute->playerDeaths ?? [])
                    ->map(static fn(CombatLogRoutePlayerDeathRequestDto $playerDeath): Carbon => $playerDeath->getDiedAt())
                    ->values(),
            );
        } finally {
            DB::rollBack();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function createTransitions(
        string     $dungeonKey,
        array      $predictionsByPullIndex,
        array      $pullTimingsByPullIndex,
        Collection $playerDeaths,
    ): Collection {
        $result = collect();

        ksort($pullTimingsByPullIndex);
        foreach ($pullTimingsByPullIndex as $pullIndex => $pullTiming) {
            $previousPullTiming = $pullTimingsByPullIndex[$pullIndex - 1] ?? null;
            if ($previousPullTiming === null || !isset($predictionsByPullIndex[$pullIndex])) {
                continue;
            }

            $exclusion = null;
            if ($pullTiming->isChainedInto($previousPullTiming)) {
                $exclusion = TravelDelayExclusion::Overlap;
            } elseif ($playerDeaths->contains(
                static fn(Carbon $diedAt): bool => $diedAt->between($previousPullTiming->firstEngagedAt, $pullTiming->firstEngagedAt),
            )) {
                $exclusion = TravelDelayExclusion::PlayerDeath;
            }

            $result->push(new TravelDelayTransition(
                $dungeonKey,
                $pullIndex,
                $predictionsByPullIndex[$pullIndex]['seconds'],
                $pullTiming->getSecondsAfter($previousPullTiming),
                $exclusion,
                $predictionsByPullIndex[$pullIndex]['yards'],
                $previousPullTiming->lastDiedAt,
                $pullTiming->firstEngagedAt,
            ));
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function summarize(Collection $transitions): TravelDelayCalibrationSummary
    {
        $included = $transitions->filter(static fn(TravelDelayTransition $transition): bool => $transition->isIncluded())->values();

        /** @var list<float> $predicted */
        $predicted = $included->map(static fn(TravelDelayTransition $transition): float => (float)$transition->predictedSeconds)->all();
        /** @var list<float> $observed */
        $observed = $included->map(static fn(TravelDelayTransition $transition): float => $transition->observedSeconds)->all();

        $ratios = array_values($included
            ->filter(static fn(TravelDelayTransition $transition): bool => $transition->predictedSeconds > 0)
            ->map(static fn(TravelDelayTransition $transition): float => $transition->observedSeconds / $transition->predictedSeconds)
            ->all());

        [$slope, $intercept] = $this->fitLeastSquares($predicted, $observed);

        return new TravelDelayCalibrationSummary(
            $included->count(),
            $transitions->count() - $included->count(),
            $predicted === [] ? 0.0 : Statistics::median($predicted),
            $observed === [] ? 0.0 : Statistics::median($observed),
            array_sum($predicted),
            array_sum($observed),
            $ratios === [] ? null : Statistics::median($ratios),
            $slope,
            $intercept,
        );
    }

    /**
     * @param list<float> $x
     * @param list<float> $y
     *
     * @return array{0: float|null, 1: float|null} The slope and intercept of y = slope * x + intercept.
     */
    private function fitLeastSquares(array $x, array $y): array
    {
        $count = count($x);
        if ($count < 2) {
            return [null, null];
        }

        $meanX = array_sum($x) / $count;
        $meanY = array_sum($y) / $count;

        $covariance = 0.0;
        $varianceX  = 0.0;
        for ($i = 0; $i < $count; $i++) {
            $covariance += ($x[$i] - $meanX) * ($y[$i] - $meanY);
            $varianceX += ($x[$i] - $meanX) ** 2;
        }

        if ($varianceX == 0.0) {
            return [null, null];
        }

        $slope = $covariance / $varianceX;

        return [$slope, $meanY - ($slope * $meanX)];
    }
}
