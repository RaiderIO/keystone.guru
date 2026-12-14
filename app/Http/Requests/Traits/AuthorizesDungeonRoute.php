<?php

namespace App\Http\Requests\Traits;

use App\Models\DungeonRoute\DungeonRoute;
use Illuminate\Auth\Access\Response;
use Illuminate\Support\Facades\Gate;

/**
 * For a Form Request on a route that binds the dungeon route as {dungeonRoute} (AJAX) or {dungeonroute} (pages).
 */
trait AuthorizesDungeonRoute
{
    public function getBoundDungeonRoute(): DungeonRoute
    {
        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = $this->route('dungeonRoute') ?? $this->route('dungeonroute');

        return $dungeonRoute;
    }

    /**
     * The policy's answer for the bound route, so a denial keeps the policy's message and status.
     */
    protected function inspectDungeonRoute(string $ability, mixed ...$arguments): Response
    {
        return Gate::inspect($ability, [$this->getBoundDungeonRoute(), ...$arguments]);
    }
}
