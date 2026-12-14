<?php

namespace App\Http\Controllers\Api\V1\InternalTeam\Combatlog;

use App\Dto\Request\CombatLog\Route\CombatLogRouteRequestDto;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CombatLog\Route\CombatLogRouteRequest;
use App\Http\Requests\Api\V1\CombatLog\Route\CombatLogRouteStoreRequest;
use App\Http\Resources\CombatLog\Route\CombatLogRouteCorrectionRequestResource;
use App\Http\Resources\DungeonRoute\DungeonRouteResource;
use App\Service\CombatLog\CombatLogRouteDungeonRouteServiceInterface;

class APICombatLogController extends Controller
{
    /**
     * @OA\Post(
     *     operationId="createCombatLogRoute",
     *     path="/api/v1/combatlog/route",
     *     summary="Create a new route from a combat log",
     *     tags={"CombatLog"},
     *
     *     @OA\RequestBody(
     *           description="Request object containing all parameters required to generate a route from a combat log",
     *          required=true,
     *
     *          @OA\JsonContent(ref="#/components/schemas/CombatLogRouteRequest")
     *      ),
     *
     *     @OA\Response(response=200, description="Successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/DungeonRoute")
     *     ),
     *     @OA\Response(response=403, description="The caller has neither the admin nor the internal_team role, or settings.publicKey names a combat log route the caller did not author")
     * )
     */
    public function store(
        CombatLogRouteStoreRequest                 $request,
        CombatLogRouteDungeonRouteServiceInterface $combatLogRouteDungeonRouteService,
    ): DungeonRouteResource {
        return new DungeonRouteResource($combatLogRouteDungeonRouteService->convertCombatLogRouteToDungeonRoute(
            CombatLogRouteRequestDto::createFromArray($request->validated()),
            $request->user(),
        ));
    }

    /**
     * @OA\Post(
     *     operationId="combatLogRouteCorrection",
     *     path="/api/v1/combatlog/route/correct",
     *     summary="Create a new route from a combat log, and correct the events in it",
     *     tags={"CombatLog"},
     *
     *     @OA\RequestBody(
     *           description="Request object containing all parameters required to generate a route from a combat log",
     *          required=true,
     *          @OA\JsonContent(ref="#/components/schemas/CombatLogRouteRequest")
     *      ),
     *
     *     @OA\Response(response=200, description="Successful operation",
     *         @OA\JsonContent(ref="#/components/schemas/CombatLogRouteRequestCorrection")
     *     ),
     *     @OA\Response(response=403, description="The caller has neither the admin nor the internal_team role")
     * )
     */
    public function correctEvents(
        CombatLogRouteRequest                      $request,
        CombatLogRouteDungeonRouteServiceInterface $combatLogRouteDungeonRouteService,
    ): CombatLogRouteCorrectionRequestResource {
        $validated = $request->validated();

        return new CombatLogRouteCorrectionRequestResource($combatLogRouteDungeonRouteService->correctCombatLogRoute(
            CombatLogRouteRequestDto::createFromArray($validated),
        ));
    }
}
