<?php

namespace App\Service\Team;

use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Service\Team\Dtos\TeamLineupSlotAssignment;
use App\Service\Team\Enums\TeamLineupSlotRefusal;
use App\Service\Team\Exceptions\TeamLineupRefusedException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

/**
 * The parties a team plays with. Callers authorize the user: `manage-agreed-routes` to change them, `edit` to read them.
 */
interface TeamLineupServiceInterface
{
    /**
     * @return Collection<int, TeamLineup> Oldest first, with the classes, specializations and members of their slots loaded
     */
    public function getLineups(Team $team): Collection;

    /**
     * @param  array<int, TeamLineupSlotAssignment> $slots One per position at most
     * @return array<int, TeamLineupSlotRefusal>    What is wrong with these slots by position, empty when nothing is
     */
    public function getSlotRefusals(Team $team, array $slots): array;

    /**
     * @param array<int, TeamLineupSlotAssignment> $slots One per position at most, the tank's among them
     *
     * @throws TeamLineupRefusedException
     * @throws ModelNotFoundException<Team> When the team was deleted in the meantime
     */
    public function create(Team $team, string $name, array $slots): TeamLineup;

    /**
     * Renames the lineup and replaces all of its slots. Its agreed routes stay.
     *
     * @param array<int, TeamLineupSlotAssignment> $slots One per position at most, the tank's among them
     *
     * @throws TeamLineupRefusedException
     * @throws ModelNotFoundException<Team|TeamLineup> When either was deleted in the meantime
     */
    public function update(Team $team, TeamLineup $lineup, string $name, array $slots): TeamLineup;

    /**
     * Deletes the lineup and its own agreed routes. The team's default routes stay.
     */
    public function delete(Team $team, TeamLineup $lineup): void;
}
