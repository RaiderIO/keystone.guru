<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamLineupCreateFormRequest;
use App\Http\Requests\Team\TeamLineupFormRequest;
use App\Http\Requests\Team\TeamLineupListFormRequest;
use App\Http\Requests\Team\TeamLineupOrderFormRequest;
use App\Http\Requests\Team\TeamManageAssignedRoutesFormRequest;
use App\Http\Resources\Team\TeamLineupResource;
use App\Models\Team;
use App\Models\Team\TeamLineup;
use App\Service\Team\TeamAssignedRouteServiceInterface;
use App\Service\Team\TeamLineupServiceInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Response;

class AjaxTeamLineupController extends Controller
{
    /**
     * The team's lineups as the settings show them, to put in place of the ones on the page.
     */
    public function index(
        TeamLineupListFormRequest         $request,
        Team                              $team,
        TeamLineupServiceInterface        $teamLineupService,
        TeamAssignedRouteServiceInterface $teamAssignedRouteService,
    ): View {
        return view('team.lineups.list', [
            'team'                => $team->load('teamUsers.user'),
            'lineups'             => $teamLineupService->getLineupsWithAssignedRouteCounts($team),
            'copyableRouteCounts' => $teamAssignedRouteService->getCopyableCounts($team, $request->getSeason()),
        ]);
    }

    /**
     * Next to `data` the answer tells what became of the routes of the lineup it started with, null without one.
     */
    public function store(
        TeamLineupCreateFormRequest $request,
        Team                        $team,
        TeamLineupServiceInterface  $teamLineupService,
    ): TeamLineupResource {
        $source = $request->getRoutesFromLineup();
        if ($source === null) {
            return new TeamLineupResource($teamLineupService->create($team, $request->validated('name'), $request->getSlots()))
                ->additional(['copied_routes' => null]);
        }

        $result = $teamLineupService->createWithRoutesOf(
            $team,
            $request->validated('name'),
            $request->getSlots(),
            $source,
            $request->getSeason(),
        );

        return new TeamLineupResource($result->lineup)->additional(['copied_routes' => [
            'copied'   => $result->copyResult->copiedCount,
            'left_out' => $result->copyResult->leftOutCount,
        ]]);
    }

    public function update(
        TeamLineupFormRequest      $request,
        Team                       $team,
        TeamLineup                 $lineup,
        TeamLineupServiceInterface $teamLineupService,
    ): TeamLineupResource {
        return new TeamLineupResource($teamLineupService->update(
            $team,
            $lineup,
            $request->validated('name'),
            $request->getSlots(),
            $request->getVersion(),
        ));
    }

    public function reorder(
        TeamLineupOrderFormRequest $request,
        Team                       $team,
        TeamLineupServiceInterface $teamLineupService,
    ): Response {
        $teamLineupService->reorder($team, $request->getLineupIds());

        return response()->noContent();
    }

    public function delete(
        TeamManageAssignedRoutesFormRequest $request,
        Team                                $team,
        TeamLineup                          $lineup,
        TeamLineupServiceInterface          $teamLineupService,
    ): Response {
        $teamLineupService->delete($team, $lineup);

        return response()->noContent();
    }
}
