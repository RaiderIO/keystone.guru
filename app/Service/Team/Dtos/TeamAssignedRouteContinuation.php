<?php

namespace App\Service\Team\Dtos;

use App\Models\DungeonRoute\DungeonRoute;

/**
 * How a moderator can bring an assigned route from an earlier season into the current one.
 */
readonly class TeamAssignedRouteContinuation
{
    /**
     * @param DungeonRoute|null $copy               The copy the team already has, null when the moderator gets one of their
     *                                              own. One that is not published is always the moderator's.
     * @param bool              $isWaitingForAuthor Nothing can be done: the team's only copy is somebody else's, who has yet
     *                                              to publish it
     */
    public function __construct(
        public ?DungeonRoute $copy = null,
        public bool          $isWaitingForAuthor = false,
    ) {
    }

    public function isCopyOpenToTeam(): bool
    {
        return $this->copy !== null && in_array($this->copy->published_state_id, DungeonRoute::OPEN_TO_TEAM_PUBLISHED_STATE_IDS, true);
    }
}
