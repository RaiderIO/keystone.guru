<?php

namespace App\Mcp\Tools\Route;

use App\Http\Controllers\Traits\ChangesDungeonRoute;
use App\Mcp\Exceptions\McpToolException;
use App\Mcp\Tools\McpTool;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Service\Notification\FavoriteRoute\FavoriteRouteUnavailableNotificationServiceInterface;
use App\Service\User\ApiTokenScope;
use Exception;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Permanently deletes one of your routes, with all of its pulls. Only a route created through these tools (create_route) can be deleted, and only until its owner changes it on keystone.guru; a route created on keystone.guru itself, including a copy of one of your routes made there, is refused, and only its owner can delete it there.')]
#[IsDestructive]
class DeleteRouteTool extends McpTool
{
    use ChangesDungeonRoute;

    protected string $name = 'delete_route';

    public function __construct(
        private readonly FavoriteRouteUnavailableNotificationServiceInterface $favoriteRouteUnavailableNotificationService,
        DungeonRouteRepositoryInterface                                       $dungeonRouteRepository,
        DungeonRepositoryInterface                                            $dungeonRepository,
    ) {
        parent::__construct($dungeonRouteRepository, $dungeonRepository);
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'route' => $schema->string()->description('The route\'s public_key.')->required(),
        ];
    }

    protected function requiredScope(): ApiTokenScope
    {
        return ApiTokenScope::RoutesWrite;
    }

    protected function run(Request $request, User $user): Response|ResponseFactory
    {
        $validated = $request->validate([
            'route' => ['required', 'string', 'max:255'],
        ]);

        $dungeonRoute = $this->findOwnDungeonRoute($user, $validated['route'], 'delete');

        if (!$dungeonRoute->isManagedByAi()) {
            throw new McpToolException(__('mcp.error.route_not_managed_by_ai', ['route' => $dungeonRoute->public_key]));
        }

        $this->consumeRateLimit($user, 'delete_route', (int)config('keystoneguru.api.mcp.delete_route_per_hour'));

        // The deleting hook removes the route's pulls, settings and drafts first; a failure further on must not leave
        // a route stripped of its content behind
        try {
            DB::transaction(function () use ($dungeonRoute, $user): void {
                $this->favoriteRouteUnavailableNotificationService->notifyDeleted($dungeonRoute, $user);

                if (!$dungeonRoute->delete()) {
                    throw new Exception(sprintf('Unable to delete dungeon route %d', $dungeonRoute->id));
                }

                $this->dungeonRouteChanged($dungeonRoute, $dungeonRoute, null);
            });
        } catch (Exception $exception) {
            report($exception);

            throw new McpToolException(__('mcp.error.unable_to_delete_route'));
        }

        return Response::structured([
            'deleted_route' => $dungeonRoute->public_key,
        ]);
    }
}
