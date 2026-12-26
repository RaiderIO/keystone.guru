<?php

namespace App\Http\Controllers\Ajax;

use App\Http\Controllers\Controller;
use App\Http\Requests\Team\TeamAgreedRouteContinueFormRequest;
use App\Http\Requests\Team\TeamAgreedRouteFormRequest;
use App\Http\Requests\Team\TeamAgreedRouteLookupFormRequest;
use App\Http\Requests\Team\TeamAgreedRouteUpdateFormRequest;
use App\Http\Requests\Team\TeamManageAgreedRoutesFormRequest;
use App\Http\Resources\Team\TeamAgreedRouteContinuationResource;
use App\Http\Resources\Team\TeamAgreedRouteCoverageResource;
use App\Http\Resources\Team\TeamAgreedRouteResource;
use App\Models\GameServerRegion;
use App\Models\Team;
use App\Models\Team\TeamAgreedRoute;
use App\Models\User;
use App\Service\Team\TeamAgreedRouteContinuationServiceInterface;
use App\Service\Team\TeamAgreedRouteServiceInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class AjaxTeamAgreedRouteController extends Controller
{
    /**
     * The route to run in a dungeon at a key level; `data` is null when the team has not agreed on one.
     */
    public function lookup(
        TeamAgreedRouteLookupFormRequest $request,
        Team                             $team,
        TeamAgreedRouteServiceInterface  $teamAgreedRouteService,
    ): JsonResponse {
        $coverage = $teamAgreedRouteService->find(
            $team,
            $request->getTeamLineup($team),
            $request->integer('dungeon_id'),
            $request->integer('key_level'),
        );

        return response()->json([
            'data' => $coverage === null ? null : new TeamAgreedRouteCoverageResource($coverage),
        ]);
    }

    public function store(
        TeamAgreedRouteFormRequest      $request,
        Team                            $team,
        TeamAgreedRouteServiceInterface $teamAgreedRouteService,
    ): JsonResponse {
        $agreedRoute = $teamAgreedRouteService->agree(
            $team,
            $request->getDungeonRoute(),
            $request->getSeason(),
            $request->getTeamLineup($team),
            $request->getLevels(),
            seenLevels: $request->getSeenLevels(),
        );

        return new TeamAgreedRouteResource($agreedRoute)->response();
    }

    /**
     * The agreed route comes back with a new id.
     */
    public function update(
        TeamAgreedRouteUpdateFormRequest $request,
        Team                             $team,
        TeamAgreedRoute                  $agreedRoute,
        TeamAgreedRouteServiceInterface  $teamAgreedRouteService,
    ): JsonResponse {
        $newAgreedRoute = $teamAgreedRouteService->agree(
            $team,
            $request->getDungeonRoute(),
            $request->getSeason(),
            $request->getTeamLineup($team),
            $request->getLevels(),
            $agreedRoute,
            $request->getSeenLevels(),
        );

        return new TeamAgreedRouteResource($newAgreedRoute)->response()->setStatusCode(Response::HTTP_OK);
    }

    /**
     * Agrees on the route's copy for the current season instead, which is made when the team has none.
     */
    public function continueInCurrentSeason(
        TeamAgreedRouteContinueFormRequest          $request,
        Team                                        $team,
        TeamAgreedRoute                             $agreedRoute,
        TeamAgreedRouteContinuationServiceInterface $teamAgreedRouteContinuationService,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        return new TeamAgreedRouteContinuationResource($teamAgreedRouteContinuationService->continueInSeason(
            $team,
            $user,
            $request->getSeason(),
            $agreedRoute,
            GameServerRegion::getUserOrDefaultRegion($user),
        ))->response()->setStatusCode(Response::HTTP_OK);
    }

    public function delete(
        TeamManageAgreedRoutesFormRequest $request,
        Team                              $team,
        TeamAgreedRoute                   $agreedRoute,
        TeamAgreedRouteServiceInterface   $teamAgreedRouteService,
    ): Response {
        $teamAgreedRouteService->remove($agreedRoute);

        return response()->noContent();
    }
}
