<?php

namespace App\Console\Commands\CombatLog;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Models\Dungeon;
use App\Service\Npc\Dtos\NpcWorthMetricBuildResult;
use App\Service\Npc\NpcWorthMetricServiceInterface;

class BuildNpcWorthMetrics extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'combatlog:buildnpcworthmetrics {--dungeon= : Only the dungeon with this key}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sums the per-NPC worth observations of every dungeon into metrics per NPC and key level bracket.';

    public function handle(NpcWorthMetricServiceInterface $npcWorthMetricService): int
    {
        $dungeonKey = $this->option('dungeon');
        $dungeon    = null;
        if ($dungeonKey !== null) {
            $dungeon = Dungeon::query()->where('key', $dungeonKey)->first();
            if ($dungeon === null) {
                $this->error(sprintf('Dungeon %s not found', $dungeonKey));

                return 1;
            }
        }

        return $this->trackTime(function () use ($npcWorthMetricService, $dungeon) {
            $results     = $npcWorthMetricService->buildAll($dungeon);
            $dungeonKeys = Dungeon::query()->whereIn('id', $results->pluck('dungeonId')->unique())->pluck('key', 'id');

            foreach ($results as $result) {
                /** @var NpcWorthMetricBuildResult $result */
                $dungeonName = $dungeonKeys->get($result->dungeonId, (string)$result->dungeonId);
                if ($result->rowCount === null) {
                    $this->comment(sprintf('%s: no runs in any key level bracket - kept its rows', $dungeonName));

                    continue;
                }

                $this->info(sprintf('%s: %d run(s), %d row(s)', $dungeonName, $result->runCount, $result->rowCount));
            }
        });
    }
}
