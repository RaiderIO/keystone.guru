<?php

namespace App\Console\Commands\CombatLog;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcWorthObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogPullObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class BackfillWorthSeasons extends Command
{
    private const int RUNS_PER_CHUNK = 500;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'combatlog:backfillworthseasons
                            {season : The id of the season}
                            {--dry-run : Only count, write nothing}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Stores the season on the worth observations that lack one, for the runs combatlog:pollruns claimed during that season.';

    public function handle(
        CombatLogNpcWorthObservationRepositoryInterface $npcWorthObservationRepository,
        CombatLogPullObservationRepositoryInterface     $pullObservationRepository,
        ParsedCombatLogRepositoryInterface              $parsedCombatLogRepository,
        SeasonServiceInterface                          $seasonService,
    ): int {
        $season = Season::query()->find((int)$this->argument('season'));
        if ($season === null) {
            $this->error(sprintf('Season %s not found', $this->argument('season')));

            return self::FAILURE;
        }

        $region = GameServerRegion::getDefaultRegion();
        $start  = $season->start($region);
        $end    = $seasonService->getSeasonEnd($season, $region);

        $runKeys = $npcWorthObservationRepository->getRaiderIORunKeysWithoutSeason()
            ->merge($pullObservationRepository->getRaiderIORunKeysWithoutSeason())
            ->unique()
            ->values();

        $attributedRunCount = 0;
        $updatedRowCount    = 0;
        foreach ($runKeys->chunk(self::RUNS_PER_CHUNK) as $chunk) {
            /** @var Collection<int, string> $chunk */
            $runIds = $chunk->map(static fn(string $runKey) => (int)substr($runKey, strlen('run:')))->all();

            // The poll only ever claims runs of the season that is current at that moment. A run it did not claim was
            // imported by hand and can be of any season, so it is left alone.
            $claimedRunKeys = array_map(
                static fn(int $runId) => sprintf('run:%d', $runId),
                $parsedCombatLogRepository->getRunIdsClaimedBetween($runIds, $start, $end),
            );
            $attributedRunCount += count($claimedRunKeys);

            if (!$this->option('dry-run')) {
                $updatedRowCount += $npcWorthObservationRepository->setMissingSeason($claimedRunKeys, $season->id);
                $updatedRowCount += $pullObservationRepository->setMissingSeason($claimedRunKeys, $season->id);
            }
        }

        $this->info(sprintf(
            '%s%d run(s) without a season: %d claimed by the poll during season %d, %d left alone; %d row(s) updated',
            $this->option('dry-run') ? 'Dry run: ' : '',
            $runKeys->count(),
            $attributedRunCount,
            $season->id,
            $runKeys->count() - $attributedRunCount,
            $updatedRowCount,
        ));

        return self::SUCCESS;
    }
}
