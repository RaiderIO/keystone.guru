<?php

namespace App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Service\BattleNet\BattleNetBestRunsServiceInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Refreshes the best timed Mythic+ runs of linked characters, one short batch at a time: each job queues the next one, so
 * the calls to Blizzard stay in a row whatever the number of characters. Running it twice only repeats reads.
 */
class RefreshCharacterBestRuns implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * @param int|null $userId Only this user's characters, null for everyone's
     */
    public function __construct(
        public readonly ?int $userId = null,
        public readonly int  $afterCharacterId = 0,
        public readonly int  $pauses = 0,
    ) {
        $this->queue = QueueName::Default->queueName();
    }

    public function handle(BattleNetBestRunsServiceInterface $battleNetBestRunsService): void
    {
        $continuation = $battleNetBestRunsService->refreshBestRuns($this->userId, $this->afterCharacterId, $this->pauses);

        if ($continuation !== null) {
            self::dispatch($this->userId, $continuation->afterCharacterId, $continuation->pauses)
                ->delay($continuation->delaySeconds);
        }
    }
}
