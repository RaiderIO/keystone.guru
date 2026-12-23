<?php

namespace App\Console\Commands\Scheduler\BattleNet;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Jobs\RefreshCharacterBestRuns;
use App\Service\BattleNet\BattleNetBestRunsServiceInterface;
use App\Service\BattleNet\Dtos\BestRunsPass;

class RefreshBestRuns extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'battlenet:refreshbestruns';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Queues reading the best timed Mythic+ runs of every linked character from Blizzard.';

    public function handle(BattleNetBestRunsServiceInterface $battleNetBestRunsService): int
    {
        return $this->trackTime(function () use ($battleNetBestRunsService): void {
            if (!$battleNetBestRunsService->hasCharactersToRefresh()) {
                $this->info('No characters to refresh');

                return;
            }

            RefreshCharacterBestRuns::dispatch(BestRunsPass::forEveryone());
            $this->info('Queued the refresh');
        });
    }
}
