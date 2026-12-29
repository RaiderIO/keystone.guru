<?php

namespace App\Policies;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;

class TeamPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view a team's page. Site admins may open any team to help its members.
     */
    public function edit(User $user, Team $team): bool
    {
        return $team->isUserMember($user) || $user->hasRole(Role::ROLE_ADMIN);
    }

    /**
     * Determine whether the user can change a team's details (description, logo). Site admins are
     * included, as the edit page offers them the details tab.
     */
    public function update(User $user, Team $team): bool
    {
        return $team->isUserModerator($user) || $user->hasRole(Role::ROLE_ADMIN);
    }

    /**
     * Determine whether the user can delete a team or not: the team's admin, or a site admin.
     */
    public function delete(User $user, Team $team): bool
    {
        return $team->isUserAdmin($user) || $user->hasRole(Role::ROLE_ADMIN);
    }

    /**
     * Determine whether the user can add routes to a team.
     */
    public function addRoute(User $user, Team $team): bool
    {
        return $team->canAddRoute($user);
    }

    /**
     * Determine whether the user can take a route out of a team.
     */
    public function removeRoute(User $user, Team $team, DungeonRoute $dungeonRoute): bool
    {
        return $team->canRemoveRoute($user, $dungeonRoute);
    }

    /**
     * Determine whether the user can create, rename, recolour and delete the team's tags.
     */
    public function manageTags(User $user, Team $team): Response
    {
        return $team->canManageTags($user) ? Response::allow() : Response::deny(__('policy.manage_team_tags_moderator_only'));
    }

    /**
     * Determine whether the user can create, change and delete the team's lineups and the routes it assigned. Whoever
     * may open the team's page may read them.
     */
    public function manageAssignedRoutes(User $user, Team $team): bool
    {
        return $team->isUserModerator($user) || $user->hasRole(Role::ROLE_ADMIN);
    }

    /**
     * Determine whether the user can change $targetUser's role in the team into $role.
     * Being a moderator is not enough on its own - canChangeRole() additionally enforces the rank
     * ordering, so nobody can promote past their own rank or demote someone above them. Site admins
     * are outside the ranks and may change anyone, short of demoting the team's last admin.
     */
    public function changeRole(User $user, Team $team, User $targetUser, TeamUserRole $role): bool
    {
        return ($team->isUserModerator($user) || $user->hasRole(Role::ROLE_ADMIN)) && $team->canChangeRole($user, $targetUser, $role);
    }

    public function removeMember(User $user, Team $team, User $member): bool
    {
        return $team->canRemoveMember($user, $member);
    }

    public function refreshInviteLink(User $user, Team $team): bool
    {
        return $team->isUserModerator($user) || $user->hasRole(Role::ROLE_ADMIN);
    }

    /**
     * Determine whether the user can perform ad-free giveaways on a member of a team.
     */
    public function canAdFreeGiveaway(User $user, Team $team): bool
    {
        // Everyone can view dungeon routes (for now)
        return $team->isUserMember($user);
    }
}
