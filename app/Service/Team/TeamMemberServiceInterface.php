<?php

namespace App\Service\Team;

use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Service\Team\Dtos\TeamMemberRemovalImpact;
use App\Service\Team\Exceptions\TeamMemberRemovalFailedException;
use Illuminate\Auth\Access\AuthorizationException;

/**
 * Changes to a team's members that must hold their authorization check under the team's row lock: the check reads
 * the team's roles, and two concurrent changes may each pass it against the state the other is about to change.
 */
interface TeamMemberServiceInterface
{
    /**
     * @throws AuthorizationException When $actor may not give $targetUser this role
     */
    public function changeRole(User $actor, Team $team, User $targetUser, TeamUserRole $role): void;

    /**
     * Removes $member from the team, promotes a successor when $member was its admin, and disbands the team once
     * nobody is left.
     *
     * @throws AuthorizationException           When $actor may not remove $member
     * @throws TeamMemberRemovalFailedException When the removal itself failed
     */
    public function removeMember(User $actor, Team $team, User $member): void;

    /**
     * What removeMember() would do to the team right now. $member must be on it.
     */
    public function getRemovalImpact(Team $team, User $member): TeamMemberRemovalImpact;
}
