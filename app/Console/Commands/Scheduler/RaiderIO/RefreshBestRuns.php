<?php

namespace App\Console\Commands\Scheduler\RaiderIO;

use App\Console\Commands\Scheduler\SchedulerCommand;
use App\Jobs\RefreshCharacterBestRuns;
use App\Models\UserCharacter;
use App\Service\UserCharacter\Dtos\BestRunsPass;

class RefreshBestRuns extends SchedulerCommand
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'raiderio:refreshbestruns';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Queues reading the best timed Mythic+ runs of every linked character from Raider.IO.';

    public function handle(): int
    {
        return $this->trackTime(static function (): void {
            // Staging has no worker for this queue: without linked characters no job may pile up there
            if (UserCharacter::query()->exists()) {
                RefreshCharacterBestRuns::dispatch(new BestRunsPass());
            }
        });
    }
}
