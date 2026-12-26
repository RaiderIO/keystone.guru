<?php

namespace App\Service\UserCharacter\Dtos;

use App\Service\UserCharacter\Enums\BestRunsOutcome;

/**
 * One pass over the linked characters in the order of their id, handed from one queued batch to the next.
 */
class BestRunsPass
{
    /**
     * @param int|null           $userId                  Only this user's characters, null for everyone's
     * @param bool               $onlyPatrons             Only the characters of users with a Patreon benefit, whichever
     * @param int                $lastAnsweredCharacterId The last one before the failures in a row
     * @param int                $pauses                  How often the pass waited for Raider.IO to work again
     * @param array<string, int> $counts                  Characters by BestRunsOutcome value, again for one asked again after a pause
     * @param list<int>          $unknownChallengeModeIds Of runs in the season asked for that match no dungeon of ours
     */
    public function __construct(
        public readonly ?int $userId = null,
        public readonly bool $onlyPatrons = false,
        public int           $lastCharacterId = 0,
        public int           $lastAnsweredCharacterId = 0,
        public int           $failuresInARow = 0,
        public int           $pauses = 0,
        public array         $counts = [],
        public array         $unknownChallengeModeIds = [],
    ) {
    }

    public function add(int $characterId, BestRunsOutcome $outcome): void
    {
        $this->lastCharacterId         = $characterId;
        $this->counts[$outcome->value] = $this->getCount($outcome) + 1;
        $this->failuresInARow          = match ($outcome) {
            BestRunsOutcome::Failed  => $this->failuresInARow + 1,
            BestRunsOutcome::Skipped => $this->failuresInARow,
            default                  => 0,
        };

        if ($this->failuresInARow === 0) {
            $this->lastAnsweredCharacterId = $characterId;
        }
    }

    /**
     * Goes back to the first of the characters that failed in a row, to ask for them again later.
     */
    public function pause(): void
    {
        $this->lastCharacterId = $this->lastAnsweredCharacterId;
        $this->failuresInARow  = 0;
        $this->pauses++;
    }

    public function getCount(BestRunsOutcome $outcome): int
    {
        return $this->counts[$outcome->value] ?? 0;
    }
}
