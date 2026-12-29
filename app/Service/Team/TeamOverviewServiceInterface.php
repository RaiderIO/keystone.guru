<?php

namespace App\Service\Team;

use App\Models\Season;
use App\Models\Team;
use App\Models\User;
use App\Service\Team\Dtos\TeamOverview;
use App\Service\Team\Dtos\TeamOverviewChoice;

/**
 * Answers which route a team runs. Callers authorize the user: `edit` on the team.
 */
interface TeamOverviewServiceInterface
{
    /**
     * What $choice leaves open comes from $remembered, and then from what fits $user and the team best. A choice that
     * does not exist (any more) is replaced the same way, with a notice; a remembered one is replaced silently.
     *
     * The number of queries does not depend on how many routes, dungeons or lineups there are.
     *
     * @return TeamOverview|null Null when there is no season, or no dungeon in it
     */
    public function getOverview(
        Team               $team,
        ?Season            $season,
        ?User              $user,
        TeamOverviewChoice $choice,
        TeamOverviewChoice $remembered,
    ): ?TeamOverview;
}
