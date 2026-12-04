<?php

namespace App\Repositories\Database\DungeonRoute;

use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Repositories\Database\DatabaseRepository;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteFavoriteRepositoryInterface;

class DungeonRouteFavoriteRepository extends DatabaseRepository implements DungeonRouteFavoriteRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(DungeonRouteFavorite::class);
    }

    /**
     * {@inheritDoc}
     */
    public function getUserIdsByDungeonRouteId(array $dungeonRouteIds): array
    {
        if ($dungeonRouteIds === []) {
            return [];
        }

        $userIdsByDungeonRouteId = [];
        DungeonRouteFavorite::query()
            ->whereIn('dungeon_route_id', $dungeonRouteIds)
            ->get(['dungeon_route_id', 'user_id'])
            ->each(static function (DungeonRouteFavorite $dungeonRouteFavorite) use (&$userIdsByDungeonRouteId): void {
                $userIdsByDungeonRouteId[$dungeonRouteFavorite->dungeon_route_id][] = $dungeonRouteFavorite->user_id;
            });

        return $userIdsByDungeonRouteId;
    }
}
