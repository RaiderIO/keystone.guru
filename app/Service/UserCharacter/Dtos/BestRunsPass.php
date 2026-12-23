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
     * @param array<string, int> $counts                  Characters by BestRunsOutcome value
     * @param list<int>          $unknownChallengeModeIds Of runs in the season asked for that match no dungeon of ours
     */
    public function __construct(
        public readonly ?int $userId = null,
        public int           $lastCharacterId = 0,
        public int           $failuresInARow = 0,
        public array         $counts = [],
        public array         $unknownChallengeModeIds = [],
    ) {
    }

    public function add(BestRunsOutcome $outcome): void
    {
        $this->counts[$outcome->value] = $this->getCount($outcome) + 1;
        $this->failuresInARow          = match ($outcome) {
            BestRunsOutcome::Failed, BestRunsOutcome::Unusable => $this->failuresInARow + 1,
            BestRunsOutcome::Skipped                           => $this->failuresInARow,
            default                                            => 0,
        };
    }

    public function getCount(BestRunsOutcome $outcome): int
    {
        return $this->counts[$outcome->value] ?? 0;
    }
}
