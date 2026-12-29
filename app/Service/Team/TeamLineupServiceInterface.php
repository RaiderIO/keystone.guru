<?php

namespace App\Service\Team;

use App\Models\Season;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Service\Team\Dtos\TeamLineupSlotAssignment;
use App\Service\Team\Dtos\TeamLineupWithCopiedRoutes;
use App\Service\Team\Enums\TeamLineupSlotRefusal;
use App\Service\Team\Exceptions\TeamAssignedRouteRefusedException;
use App\Service\Team\Exceptions\TeamLineupLimitReachedException;
use App\Service\Team\Exceptions\TeamLineupOrderOutdatedException;
use App\Service\Team\Exceptions\TeamLineupOutdatedException;
use App\Service\Team\Exceptions\TeamLineupRefusedException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

/**
 * The parties a team plays with. Callers authorize the user: `manage-assigned-routes` to change them, `edit` to read them.
 */
interface TeamLineupServiceInterface
{
    /**
     * @return Collection<int, TeamLineup> In the team's order, with the classes, specializations and members of their slots loaded
     */
    public function getLineups(Team $team): Collection;

    /**
     * @return Collection<int, TeamLineup> As {@see getLineups()}, with `assigned_routes_count`: what goes when the lineup is deleted
     */
    public function getLineupsWithAssignedRouteCounts(Team $team): Collection;

    /**
     * @param  array<int, TeamLineupSlotAssignment> $slots One per position at most
     * @return array<int, TeamLineupSlotRefusal>    What is wrong with these slots by position, empty when nothing is
     */
    public function getSlotRefusals(Team $team, array $slots): array;

    /**
     * Adds a lineup after the ones the team has.
     *
     * @param array<int, TeamLineupSlotAssignment> $slots One per position at most, the tank's among them
     *
     * @throws TeamLineupRefusedException
     * @throws TeamLineupLimitReachedException When the team has TeamLineup::MAX_PER_TEAM lineups already
     * @throws ModelNotFoundException<Team>    When the team was deleted in the meantime
     */
    public function create(Team $team, string $name, array $slots): TeamLineup;

    /**
     * As {@see create()}, with a copy of the assigned routes that $source has of its own. Both are stored, or neither.
     *
     * @param array<int, TeamLineupSlotAssignment> $slots  One per position at most, the tank's among them
     * @param Season|null                          $season The season the routes have to be for, null when there is none
     *
     * @throws TeamLineupRefusedException
     * @throws TeamLineupLimitReachedException
     * @throws TeamAssignedRouteRefusedException When $source is not a lineup of the team (any more)
     * @throws ModelNotFoundException<Team>
     */
    public function createWithRoutesOf(Team $team, string $name, array $slots, TeamLineup $source, ?Season $season): TeamLineupWithCopiedRoutes;

    /**
     * Renames the lineup and replaces all of its slots. Its assigned routes stay.
     *
     * @param array<int, TeamLineupSlotAssignment> $slots   One per position at most, the tank's among them
     * @param string|null                          $version TeamLineup::getVersion() of what the change started from, null to overwrite whatever is there
     *
     * @throws TeamLineupRefusedException
     * @throws TeamLineupOutdatedException             When somebody else changed the lineup first
     * @throws ModelNotFoundException<Team|TeamLineup> When either was deleted in the meantime
     */
    public function update(Team $team, TeamLineup $lineup, string $name, array $slots, ?string $version = null): TeamLineup;

    /**
     * Puts the team's lineups in the given order. The order is replaced as a whole, so of two people who do this at once
     * the last one's stands.
     *
     * @param array<int, int> $lineupIds Every lineup of the team, first to last
     *
     * @throws TeamLineupOrderOutdatedException When a lineup was added or deleted in the meantime; nothing changes
     */
    public function reorder(Team $team, array $lineupIds): void;

    /**
     * Deletes the lineup and its own assigned routes. The team's default routes stay.
     */
    public function delete(Team $team, TeamLineup $lineup): void;
}
