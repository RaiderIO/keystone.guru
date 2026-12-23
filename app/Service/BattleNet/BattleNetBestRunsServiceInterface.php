<?php

namespace App\Service\BattleNet;

use App\Service\BattleNet\Dtos\BestRunsContinuation;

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
     * @param int|null $userId           Only this user's characters, in every season of the current expansion. Null for the daily
     *                                   refresh of everyone, which reads the current season.
     * @param int      $afterCharacterId Where the previous batch stopped
     * @param int      $pauses           How many times in a row this refresh had to wait for Blizzard already
     *
     * @return BestRunsContinuation|null The next batch, or null when the refresh is complete or gave up
     */
    public function refreshBestRuns(?int $userId = null, int $afterCharacterId = 0, int $pauses = 0): ?BestRunsContinuation;
}
