<?php

namespace App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Mapping\MappingVersion;
use App\Models\User;

interface DungeonRouteServiceInterface
{
    public function updatePopularity(): int;

    public function updateRating(): int;

    public function refreshOutdatedThumbnails(): int;

    public function deleteExpiredDungeonRoutes(): int;

    public function touchRoutesForTeam(int $teamId): int;

    public function upgradeMappingVersion(DungeonRoute $dungeonRoute): void;

    public function upgradeMappingVersionBulk(MappingVersion $mappingVersion): int;

    public function publishScheduledDungeonRoutes(): int;

    /**
     * Shares an unpublished route with the team it is on, when the user may publish it. A route that is published
     * already keeps its state.
     *
     * @return bool Whether the team can see the route.
     */
    public function publishToTeam(DungeonRoute $dungeonRoute, User $user): bool;
}
