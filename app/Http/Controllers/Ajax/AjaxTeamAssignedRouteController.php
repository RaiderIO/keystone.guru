<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamAssignedRouteContinueFormRequest;
use App\Http\Requests\Team\TeamAssignedRouteFormRequest;
use App\Http\Requests\Team\TeamAssignedRouteLookupFormRequest;
use App\Http\Requests\Team\TeamAssignedRouteUpdateFormRequest;
use App\Http\Requests\Team\TeamManageAssignedRoutesFormRequest;
use App\Http\Resources\Team\TeamAssignedRouteContinuationResource;
use App\Http\Resources\Team\TeamAssignedRouteCoverageResource;
use App\Http\Resources\Team\TeamAssignedRouteResource;
use App\Models\GameServerRegion;
use App\Models\Team;
use App\Models\Team\TeamAssignedRoute;
use App\Models\User;
use App\Service\Team\TeamAssignedRouteContinuationServiceInterface;
use App\Service\Team\TeamAssignedRouteServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class AjaxTeamAssignedRouteController extends Controller
{
    /**
     * The route to run in a dungeon at a key level; `data` is null when the team has not assigned one.
     */
    public function lookup(
        TeamAssignedRouteLookupFormRequest $request,
        Team                               $team,
        TeamAssignedRouteServiceInterface  $teamAssignedRouteService,
    ): JsonResponse {
        $coverage = $teamAssignedRouteService->find(
            $team,
            $request->getTeamLineup($team),
            $request->integer('dungeon_id'),
            $request->integer('key_level'),
        );

        return response()->json([
            'data' => $coverage === null ? null : new TeamAssignedRouteCoverageResource($coverage),
        ]);
    }

    public function store(
        TeamAssignedRouteFormRequest      $request,
        Team                              $team,
        TeamAssignedRouteServiceInterface $teamAssignedRouteService,
    ): JsonResponse {
        $assignedRoute = $teamAssignedRouteService->assign(
            $team,
            $request->getDungeonRoute(),
            $request->getSeason(),
            $request->getTeamLineup($team),
            $request->getLevels(),
            seenLevels: $request->getSeenLevels(),
        );

        return new TeamAssignedRouteResource($assignedRoute)->response();
    }

    /**
     * The assigned route comes back with a new id.
     */
    public function update(
        TeamAssignedRouteUpdateFormRequest $request,
        Team                               $team,
        TeamAssignedRoute                  $assignedRoute,
        TeamAssignedRouteServiceInterface  $teamAssignedRouteService,
    ): JsonResponse {
        $newAssignedRoute = $teamAssignedRouteService->assign(
            $team,
            $request->getDungeonRoute(),
            $request->getSeason(),
            $request->getTeamLineup($team),
            $request->getLevels(),
            $assignedRoute,
            $request->getSeenLevels(),
        );

        return new TeamAssignedRouteResource($newAssignedRoute)->response()->setStatusCode(Response::HTTP_OK);
    }

    /**
     * Assigns the route's copy for the current season instead, which is made when the team has none.
     */
    public function continueInCurrentSeason(
        TeamAssignedRouteContinueFormRequest          $request,
        Team                                          $team,
        TeamAssignedRoute                             $assignedRoute,
        TeamAssignedRouteContinuationServiceInterface $teamAssignedRouteContinuationService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        return new TeamAssignedRouteContinuationResource($teamAssignedRouteContinuationService->continueInSeason(
            $team,
            $user,
            $request->getSeason(),
            $assignedRoute,
            GameServerRegion::getUserOrDefaultRegion($user),
        ))->response()->setStatusCode(Response::HTTP_OK);
    }

    public function delete(
        TeamManageAssignedRoutesFormRequest $request,
        Team                                $team,
        TeamAssignedRoute                   $assignedRoute,
        TeamAssignedRouteServiceInterface   $teamAssignedRouteService,
    ): Response {
        $teamAssignedRouteService->remove($assignedRoute);

        return response()->noContent();
    }
}
