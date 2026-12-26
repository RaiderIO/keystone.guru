<?php

namespace App\Jobs;

use App\Jobs\Enums\QueueName;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use App\Service\UserCharacter\UserCharacterBestRunsServiceInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * Refreshes the best timed Mythic+ runs of linked characters, one short batch at a time: each job queues the next one, so
 * the calls to Raider.IO stay in a row whatever the number of characters. Running it twice only repeats reads.
 *
 * One waits per user, one for everyone, and one for the Patreon subscribers. Until processing, as a running job could not queue the next one otherwise. When
 * the user links again while a batch runs, the pass of that link waits already: it starts over, and the running one ends.
 *
 * Not on the default queue: that has one worker in production, which also broadcasts live map edits.
 */
class RefreshCharacterBestRuns implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    private const int PAUSE_MINUTES = 15;

    public int $tries = 3;

    /** A batch takes about half of this at worst, and Redis hands a job out again after 90 seconds. */
    public int $timeout = 60;

    /** @var list<int> */
    public array $backoff = [60, 600];

    /** Longer than a pause plus a wait in the queue; a job that got lost blocks the next one for this long. */
    public int $uniqueFor = 3600;

    public function __construct(
        public readonly BestRunsPass $pass,
    ) {
        $this->queue = QueueName::LongRunning->queueName();
    }

    public function handle(UserCharacterBestRunsServiceInterface $userCharacterBestRunsService): void
    {
        $nextPass = $userCharacterBestRunsService->refreshBestRuns($this->pass);

        if ($nextPass !== null) {
            self::dispatch($nextPass)->delay($nextPass->pauses > $this->pass->pauses ? now()->addMinutes(self::PAUSE_MINUTES) : null);
        }
    }

    public function uniqueId(): string
    {
        return (string)($this->pass->userId ?? ($this->pass->onlyPatrons ? 'patrons' : 'everyone'));
    }
}
