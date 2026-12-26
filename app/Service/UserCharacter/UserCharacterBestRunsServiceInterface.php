<?php

namespace App\Service\UserCharacter;

use App\Service\UserCharacter\Dtos\BestRunsPass;

interface UserCharacterBestRunsServiceInterface
{
    /**
     * Reads the best timed runs of linked characters from Raider.IO and stores them, for as long as fits in one short
     * queued job. Stored runs only ever go up: an answer that cannot be read, or shows less, changes nothing. The score of
     * the current season is stored as Raider.IO gives it, and cleared when it does not have the character.
     *
     * Reads the current season, and every season of the current expansion for a pass over one user or a character that
     * was never read completely.
     *
     * @return BestRunsPass|null What is left for the next batch, null when the pass is over. With one more pause than the
     *                           given pass when the next batch has to wait for Raider.IO to work again
     */
    public function refreshBestRuns(BestRunsPass $pass): ?BestRunsPass;
}
