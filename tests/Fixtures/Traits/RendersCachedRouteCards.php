<?php

namespace Tests\Fixtures\Traits;

use App\Models\DungeonRoute\DungeonRoute;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;

/**
 * Renders route cards through the card cache, which nothing uses outside production. A test that renders one drops it
 * with DungeonRoute::dropCaches() when it is done.
 */
trait RendersCachedRouteCards
{
    protected function enableCardCache(): void
    {
        app()->instance(CacheServiceInterface::class, app(CacheService::class));
    }

    /**
     * @param view-string $view
     */
    protected function renderCachedCard(DungeonRoute $dungeonRoute, string $view = 'common.dungeonroute.cardrow'): string
    {
        return view($view, [
            // Read again: a page never renders the instance that was edited
            'dungeonroute'      => DungeonRoute::query()->findOrFail($dungeonRoute->id),
            'currentAffixGroup' => null,
            'tierAffixGroup'    => null,
            'cache'             => true,
        ])->render();
    }
}
