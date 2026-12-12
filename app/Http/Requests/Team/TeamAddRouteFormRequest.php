<?php

namespace App\Http\Requests\Team;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Team;
use App\Models\User;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A team collaborator (or higher) adds one of their own routes to the team.
 */
class TeamAddRouteFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var Team $team */
        $team = $this->route('team');
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonroute');
        /** @var User $user */
        $user = $this->user();

        // add-route resolves to TeamPolicy::addRoute, which is Team::canAddRoute()
        $response = Gate::forUser($user)->inspect('add-route', $team);
        if ($response->denied()) {
            return $response;
        }

        return self::inspectRouteJoiningTeam($user, $team, $dungeonRoute);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    /**
     * Authorizing the team says nothing about the route: only a route's own author decides which team it belongs
     * to, site admins included. A route held by another team is not this team's to move (404); already being on
     * this team is not an error - Team::addRoute() then leaves it where it is.
     */
    public static function inspectRouteJoiningTeam(User $user, Team $team, DungeonRoute $dungeonRoute): Response
    {
        if (!$dungeonRoute->isOwnedByUser($user)) {
            return Response::deny();
        }

        if ($dungeonRoute->team_id !== null && $dungeonRoute->team_id !== $team->id) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }
}
