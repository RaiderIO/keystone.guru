<?php

namespace App\Policies;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Tags\Tag;
use App\Models\Tags\TagCategory;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;

class TagPolicy
{
    use HandlesAuthorization;

    /**
     * Determine whether the user can edit every tag that shares this tag's name within its context.
     *
     * Only the context itself grants this. edit()'s fallback to the tagged route's own permissions
     * deliberately does not: a bulk action also reaches tags on routes that the owner of this one
     * route has nothing to do with.
     */
    public function editAll(User $user, Tag $tag): bool
    {
        return match ($tag->context_class) {
            // If the tag is from a specific user, you can only edit it if you're that user
            User::class => $tag->context_id === $user->id,
            // If we're editing a team tag, the user must be allowed to manage that team's tags.
            // find() rather than findOrFail(): a team tag can outlive its team. Team::removeMember()
            // and the team's deleting hook now clean up a leaving/removed member's team tags going
            // forward (#3866), but rows orphaned before that fix shipped can still have a
            // context_id that dangles, and findOrFail() would 404 every caller instead of denying
            // them.
            Team::class => Team::find($tag->context_id)?->canManageTags($user) ?? false,
            default     => false,
        };
    }

    /**
     * @return bool
     */
    public function deleteAll(User $user, Tag $tag): bool
    {
        return $this->editAll($user, $tag);
    }

    /**
     * Determine whether the user can edit this one tag, on the one route it is on.
     */
    public function edit(User $user, Tag $tag): bool
    {
        $result = $this->editAll($user, $tag);

        // Falling back to the tagged route's own permissions lets everybody who may edit the route take a tag off
        // it. That includes a tag whose team is gone entirely, which nobody could delete otherwise
        if (!$result && $tag->model_id !== null) {
            switch ($tag->tagCategory->key) {
                case TagCategory::DUNGEON_ROUTE_PERSONAL:
                    /** @var DungeonRoute|null $dungeonRoute */
                    $dungeonRoute = $tag->model;

                    // Personal tags are shown to the route's author only, so nobody else working on the route takes one off
                    $result = $dungeonRoute?->isOwnedByUser($user) || $user->hasRole(Role::ROLE_ADMIN);
                    break;
                case TagCategory::DUNGEON_ROUTE_TEAM:
                    /** @var DungeonRoute|null $dungeonRoute */
                    $dungeonRoute = $tag->model;

                    $result = $dungeonRoute?->mayUserEdit($user) ?? false;
                    break;
            }
        }

        return $result;
    }

    /**
     * @return bool
     */
    public function delete(User $user, Tag $tag): bool
    {
        return $this->edit($user, $tag);
    }
}
