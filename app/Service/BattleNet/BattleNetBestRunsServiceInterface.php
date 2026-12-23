<?php

namespace App\Service\BattleNet;

use App\Service\BattleNet\Dtos\BestRunsContinuation;
use App\Service\BattleNet\Dtos\BestRunsPass;

interface BattleNetBestRunsServiceInterface
{
    /**
     * Whether the daily refresh has anything to do: the feature is on, and a linked character near the level cap was not
     * read in the last hours.
     */
    public function hasCharactersToRefresh(): bool;

    /**
     * Reads the best timed runs of linked characters from Blizzard and stores them, for as long as fits in one short
     * queued job. Stored runs only ever go up: an answer that cannot be read, or shows less, changes nothing.
     *
     * Reads the current season, and every season of the current expansion for a pass over one user or a character whose
     * earlier seasons were never read completely.
     *
     * @return BestRunsContinuation|null The next batch, or null when the pass is complete or gave up
     */
    public function refreshBestRuns(BestRunsPass $pass): ?BestRunsContinuation;
}
