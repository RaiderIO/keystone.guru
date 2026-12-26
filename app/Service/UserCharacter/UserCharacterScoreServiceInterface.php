<?php

namespace App\Service\UserCharacter;

use App\Service\UserCharacter\Dtos\PublicCharacterScore;
use Illuminate\Support\Collection;

interface UserCharacterScoreServiceInterface
{
    /**
     * A new season does not replace the score of the season before it at once: that one shows until the new score reaches
     * 90% of it, as in Raider.IO's addon, and for this long at most.
     */
    public const int PREVIOUS_SEASON_SCORE_DAYS = 14;

    /**
     * The one Raider.IO score to show for the character each user shows publicly: that of the current season in the
     * character's region, or still that of the season before it. Users who show no character are absent, and so are those
     * whose shown character has neither score.
     *
     * @param  Collection<int, int>             $userIds
     * @return array<int, PublicCharacterScore> By user id.
     */
    public function getPublicCharacterScores(Collection $userIds): array;
}
