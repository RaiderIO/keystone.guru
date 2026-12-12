<?php

namespace App\Http\Requests\Team;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Team;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A team member takes a route out of the team.
 */
class TeamRemoveRouteFormRequest extends FormRequest
{
    public function authorize(): Response
    {
        /** @var Team $team */
        $team = $this->route('team');
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonroute');

        // remove-route resolves to TeamPolicy::removeRoute, which is Team::canRemoveRoute()
        $response = Gate::forUser($this->user())->inspect('remove-route', [$team, $dungeonRoute]);
        if ($response->denied()) {
            return $response;
        }

        // Removing also drops this team's tags from the route, so a route held by another team is
        // not this team's to unassign. Being on no team at all is not an error - removeRoute() then
        // has nothing left to do
        if ($dungeonRoute->team_id !== null && $dungeonRoute->team_id !== $team->id) {
            return Response::denyAsNotFound();
        }

        return Response::allow();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
