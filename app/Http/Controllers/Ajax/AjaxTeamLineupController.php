<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamLineupFormRequest;
use App\Http\Requests\Team\TeamManageAgreedRoutesFormRequest;
use App\Http\Resources\Team\TeamLineupResource;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Service\Team\TeamLineupServiceInterface;
use Illuminate\Http\Response;

class AjaxTeamLineupController extends Controller
{
    public function store(
        TeamLineupFormRequest      $request,
        Team                       $team,
        TeamLineupServiceInterface $teamLineupService,
    ): TeamLineupResource {
        return new TeamLineupResource($teamLineupService->create($team, $request->validated('name'), $request->getSlots()));
    }

    public function update(
        TeamLineupFormRequest      $request,
        Team                       $team,
        TeamLineup                 $lineup,
        TeamLineupServiceInterface $teamLineupService,
    ): TeamLineupResource {
        return new TeamLineupResource($teamLineupService->update($team, $lineup, $request->validated('name'), $request->getSlots()));
    }

    public function delete(
        TeamManageAgreedRoutesFormRequest $request,
        Team                              $team,
        TeamLineup                        $lineup,
        TeamLineupServiceInterface        $teamLineupService,
    ): Response {
        $teamLineupService->delete($team, $lineup);

        return response()->noContent();
    }
}
