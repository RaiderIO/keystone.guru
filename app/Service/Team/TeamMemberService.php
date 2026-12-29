<?php

namespace App\Service\Team;

use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use App\Repositories\Interfaces\TeamRepositoryInterface;
use App\Service\Team\Dtos\TeamMemberRemovalImpact;
use App\Service\Team\Exceptions\TeamMemberRemovalFailedException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class TeamMemberService implements TeamMemberServiceInterface
{
    public function __construct(
        private readonly TeamRepositoryInterface $teamRepository,
    ) {
    }

    public function changeRole(User $actor, Team $team, User $targetUser, TeamUserRole $role): void
    {
        DB::transaction(function () use ($actor, $team, $targetUser, $role): void {
            // The policy keeps the team's last admin from being demoted; under the lock two concurrent
            // demotions of two different admins cannot both pass that check
            $this->teamRepository->lockForUpdate($team);

            Gate::forUser($actor)->authorize('change-role', [$team, $targetUser, $role]);

            $team->changeRole($targetUser, $role);
        });
    }

    public function removeMember(User $actor, Team $team, User $member): void
    {
        $removed = DB::transaction(function () use ($actor, $team, $member): bool {
            // Without the lock, two admins removed at once each pick the other as successor and the
            // team ends up with no admin
            $this->teamRepository->lockForUpdate($team);

            Gate::forUser($actor)->authorize('remove-member', [$team, $member]);

            // Resolve the successor up front. Both isUserAdmin() and getNewAdminUponAdminAccountDeletion()
            // answer from Team::getUserRole(), which re-queries team_users - so once removeMember() has
            // deleted the row neither can be asked any more, and no successor would be promoted
            $newAdmin = $team->isUserAdmin($member)
                ? $team->getNewAdminUponAdminAccountDeletion($member)
                : null;

            // Nothing has been written by this closure yet, so there is nothing to roll back
            if (!$team->removeMember($member)) {
                return false;
            }

            // Null when the removed user was not the admin, or when they were the last member left -
            // the team gets disbanded below in that case
            if ($newAdmin !== null) {
                $team->changeRole($newAdmin, TeamUserRole::Admin);
            }

            return true;
        });

        if (!$removed) {
            throw new TeamMemberRemovalFailedException();
        }

        // Disband if no team members are left
        if ($team->members->isEmpty()) {
            $team->delete();
        }
    }

    public function getRemovalImpact(Team $team, User $member): TeamMemberRemovalImpact
    {
        $successor = $team->isUserAdmin($member)
            ? $team->getNewAdminUponAdminAccountDeletion($member)
            : null;

        return new TeamMemberRemovalImpact(
            $team->dungeonRoutes()->where('author_id', $member->id)->count(),
            // A team with a second admin keeps that one, which promotes nobody
            $successor === null || $team->isUserAdmin($successor) ? null : $successor->name,
            $team->members()->count() === 1,
        );
    }
}
