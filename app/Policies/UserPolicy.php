<?php

namespace App\Policies;

use App\Features\CreatorProfiles;
use App\Models\Laratrust\Role;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Illuminate\Auth\Access\Response;
use Laravel\Pennant\Feature;

class UserPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can update the target user's profile settings.
     */
    public function update(User $user, User $target): bool
    {
        // A user may only ever update their own settings
        return $user->id === $target->id;
    }

    /**
     * Determine whether the user can see the target's creator profile: the bio, socials and pinned
     * routes that {@see CreatorProfiles} puts on top of the plain profile page.
     */
    public function viewCreatorProfile(User $user, User $target): bool
    {
        return Feature::for($user)->active(CreatorProfiles::class);
    }

    /**
     * Determine whether the user can start following the target as a creator. Never consulted when
     * unfollowing: a follow stays removable after the profile stopped being viewable.
     */
    public function follow(User $user, User $target): bool
    {
        return $user->id !== $target->id && $this->viewCreatorProfile($user, $target);
    }

    /**
     * Determine whether the user can delete the target user's account.
     * Admins cannot delete themselves - the site would be left without one.
     */
    public function delete(User $user, User $target): Response
    {
        if ($user->id !== $target->id) {
            return $this->deny();
        }

        if ($user->hasRole(Role::ROLE_ADMIN)) {
            return $this->deny(__('controller.profile.flash.admins_cannot_delete_themselves'));
        }

        return $this->allow();
    }

    /**
     * Determine whether the user can grant or revoke the given role on the target user.
     * Granting or revoking admin is restricted to the super admins (by user id, see
     * User::isSuperAdmin()); every other role only requires being an admin. Resetting an admin to
     * the plain user role strips their admin role, so it is restricted the same way.
     */
    public function makeRole(User $user, User $target, string $role): Response
    {
        if (!$user->hasRole(Role::ROLE_ADMIN)) {
            return $this->deny();
        }

        $revokesAdmin = $role === Role::ROLE_USER && $target->hasRole(Role::ROLE_ADMIN);

        if ($role !== Role::ROLE_ADMIN && !$revokesAdmin) {
            return $this->allow();
        }

        return $user->isSuperAdmin() ?
            $this->allow() :
            $this->deny(__('policy.make_role_only_super_admins_may_grant_admin'));
    }

    /**
     * Determine whether the user can delete the target user's account from the admin user list.
     * A super admin can never be deleted this way, and only a super admin may delete an admin.
     */
    public function adminDelete(User $user, User $target): Response
    {
        if (!$user->hasRole(Role::ROLE_ADMIN)) {
            return $this->deny();
        }

        if ($target->isSuperAdmin()) {
            return $this->deny(__('policy.admin_delete_super_admin_not_allowed'));
        }

        if ($target->hasRole(Role::ROLE_ADMIN) && !$user->isSuperAdmin()) {
            return $this->deny(__('policy.admin_delete_only_super_admins_may_delete_admins'));
        }

        return $this->allow();
    }

    /**
     * Determine whether the user can revoke the ad-free giveaway the target user currently has.
     * Only the giver may take their own giveaway back. Callers already guard the "no giveaway to
     * revoke" case themselves before authorizing, so this only needs to carry the "not yours"
     * message the old inline checks showed instead of a generic deny.
     */
    public function revokeAdFreeGiveaway(User $user, User $target): Response
    {
        return $target->patreonAdFreeGiveaway !== null &&
            $target->patreonAdFreeGiveaway->giver_user_id === $user->id ?
            $this->allow() :
            $this->deny(__('controller.profile.error.remove_ad_free_giveaway_not_yours'));
    }
}
