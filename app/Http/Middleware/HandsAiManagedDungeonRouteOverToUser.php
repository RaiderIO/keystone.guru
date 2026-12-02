<?php

namespace App\Http\Middleware;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Put on the website's route-editing endpoints: once a user successfully changes an AI-managed route there, the route
 * is theirs and the MCP server cannot delete it. The MCP tools do not pass through here, so an AI client editing its
 * own route keeps managing it.
 */
class HandsAiManagedDungeonRouteOverToUser
{
    public function __construct(
        private readonly DungeonRouteRepositoryInterface $dungeonRouteRepository,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (!$response->isSuccessful()) {
            return $response;
        }

        foreach ($request->route()?->parameters() ?? [] as $parameter) {
            if ($parameter instanceof DungeonRoute) {
                $this->dungeonRouteRepository->handOverToUser($parameter);
            }
        }

        return $response;
    }
}
