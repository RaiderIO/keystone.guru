<?php

namespace App\Policies;

use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class LiveSessionPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can view the live session.
     */
    public function view(User $user, LiveSession $liveSession): bool
    {
        return !$liveSession->isExpired();
    }

    /**
     * Determine whether the user can push combat log lines into this live session. Viewing is open to anyone
     * holding the link, so ingestion is limited to the session's creator, or an admin.
     */
    public function ingest(User $user, LiveSession $liveSession): bool
    {
        return !$liveSession->isExpired() && ($user->id === $liveSession->user_id || $user->hasRole(Role::ROLE_ADMIN));
    }

    /**
     * Determine whether the user can mark enemies as overpulled in this live session, or take a mark back: the
     * session's creator, any member of the route's team whatever their role, or an admin.
     */
    public function markOverpulls(User $user, LiveSession $liveSession): bool
    {
        if ($liveSession->isExpired()) {
            return false;
        }

        return $user->id === $liveSession->user_id ||
            $user->hasRole(Role::ROLE_ADMIN) ||
            ($liveSession->dungeonRoute->team?->isUserMember($user) ?? false);
    }

    /**
     * Determine whether the user can end this live session. A live session may be started on any
     * dungeon route the starting user can view (not just their own), so only the session's own
     * creator - or an admin - may end it; the dungeon route's own edit permissions are irrelevant.
     */
    public function end(User $user, LiveSession $liveSession): bool
    {
        return $user->id === $liveSession->user_id || $user->hasRole(Role::ROLE_ADMIN);
    }
}
