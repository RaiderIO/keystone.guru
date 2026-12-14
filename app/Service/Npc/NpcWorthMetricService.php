<?php

namespace App\Service\Npc;

use App\Logic\NpcWorth\NpcWorthMetricAggregator;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcWorthMetricRepositoryInterface;
use App\Service\Npc\Dtos\NpcWorthMetricBuildResult;
use App\Service\Npc\Logging\NpcWorthMetricServiceLoggingInterface;
use Illuminate\Support\Collection;

class NpcWorthMetricService implements NpcWorthMetricServiceInterface
{
    public function __construct(
        private readonly CombatLogNpcWorthObservationRepositoryInterface $combatLogNpcWorthObservationRepository,
        private readonly CombatLogPullObservationRepositoryInterface     $combatLogPullObservationRepository,
        private readonly NpcWorthMetricRepositoryInterface               $npcWorthMetricRepository,
        private readonly NpcRepositoryInterface                          $npcRepository,
        private readonly NpcWorthMetricServiceLoggingInterface           $log,
    ) {
    }

    public function buildAll(?Dungeon $dungeon = null): Collection
    {
        $dungeonIds = $dungeon === null ? $this->combatLogNpcWorthObservationRepository->getDungeonIds() : collect([$dungeon->id]);

        return $dungeonIds
            ->map(fn(int $dungeonId) => $this->buildDungeon($dungeonId))
            ->values();
    }

    public function buildDungeon(int $dungeonId): NpcWorthMetricBuildResult
    {
        $aggregator = NpcWorthMetricAggregator::fromConfig();
        $aggregator->setRunFiles($this->combatLogNpcWorthObservationRepository->getRunFiles($dungeonId));

        foreach ($this->combatLogNpcWorthObservationRepository->lazyForDungeon($dungeonId) as $observation) {
            /** @var CombatLogNpcWorthObservation $observation */
            $aggregator->addNpcObservation($observation);
        }

        if ($aggregator->getRunCount() === 0) {
            $this->log->buildDungeonNoRuns($dungeonId);

            return new NpcWorthMetricBuildResult($dungeonId, 0, null);
        }

        $bossNpcIds = array_fill_keys(
            $this->npcRepository->findAllById(collect($aggregator->getNpcIds()))
                ->filter(static fn(Npc $npc) => $npc->isBoss())
                ->keys()
                ->all(),
            true,
        );

        foreach ($this->combatLogPullObservationRepository->lazyForDungeon($dungeonId) as $observation) {
            /** @var CombatLogPullObservation $observation */
            $aggregator->addPullObservation($observation, $bossNpcIds);
        }

        $rows = $aggregator->getRows($bossNpcIds);
        $this->npcWorthMetricRepository->replaceForDungeon($dungeonId, $rows);

        $this->log->buildDungeonBuilt($dungeonId, $aggregator->getRunCount(), count($rows));

        return new NpcWorthMetricBuildResult($dungeonId, $aggregator->getRunCount(), count($rows));
    }
}
