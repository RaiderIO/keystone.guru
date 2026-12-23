<?php

namespace App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Service\BattleNet\BattleNetBestRunsServiceInterface;
use App\Service\BattleNet\Dtos\BestRunsPass;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Refreshes the best timed Mythic+ runs of linked characters, one short batch at a time: each job queues the next one, so
 * the calls to Blizzard stay in a row whatever the number of characters. Running it twice only repeats reads.
 *
 * Not on the default queue: that has one worker in production, which also broadcasts live map edits.
 */
class RefreshCharacterBestRuns implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** A batch takes about half of this at worst, and Redis hands a job out again after 90 seconds. */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 600];

    public function __construct(
        public readonly BestRunsPass $pass,
    ) {
        $this->queue = QueueName::LongRunning->queueName();
    }

    public function handle(BattleNetBestRunsServiceInterface $battleNetBestRunsService): void
    {
        $continuation = $battleNetBestRunsService->refreshBestRuns($this->pass);

        if ($continuation !== null) {
            self::dispatch($continuation->pass)->delay($continuation->delaySeconds);
        }
    }
}
