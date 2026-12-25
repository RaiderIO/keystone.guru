<?php

namespace App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Database\Dtos\PublicCharacterTimedRun;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * Resolves for the routes on a single page whether their author timed the route's dungeon, in the route's season, at or
 * above the route's lowest key level, with the character they show publicly, and where to look that character up. A hidden
 * character never counts. One query for the whole page, on the first question about a route that can qualify; none when the feature is off for the viewer or
 * no route of the page can qualify.
 */
class DungeonRouteAuthorTimedPageResolver
{
    /** @var array<int, array<int, array<int, PublicCharacterTimedRun>>>|null By author id, season id and dungeon id. */
    private ?array $timedRuns = null;

    /**
     * @param Collection<covariant array-key, covariant Collection<int, DungeonRoute>|DungeonRoute> $dungeonRoutes Grouped or not
     * @param bool                                                                                  $isActive      Whether the viewer has the BattleNetCharacters feature.
     */
    public function __construct(
        private readonly UserCharacterBestRunRepositoryInterface $userCharacterBestRunRepository,
        private readonly Collection                              $dungeonRoutes,
        private readonly bool                                    $isActive,
    ) {
    }

    public function isTimedByAuthor(DungeonRoute $dungeonRoute): bool
    {
        return $this->getAuthorCharacterUrl($dungeonRoute) !== null;
    }

    /**
     * @return string|null The Raider.IO profile of the character the author timed it with, null when they did not.
     */
    public function getAuthorCharacterUrl(DungeonRoute $dungeonRoute): ?string
    {
        if (!$this->isActive || !self::canBeTimed($dungeonRoute)) {
            return null;
        }

        $this->timedRuns ??= $this->loadTimedRuns();

        $timedRun = $this->timedRuns[$dungeonRoute->author_id][$dungeonRoute->season_id][$dungeonRoute->dungeon_id] ?? null;

        return $timedRun !== null && $timedRun->keyLevel >= $dungeonRoute->level_min ? $timedRun->raiderIOProfileUrl : null;
    }

    /**
     * @return array<int, array<int, array<int, PublicCharacterTimedRun>>>
     */
    private function loadTimedRuns(): array
    {
        /** @var Collection<int, DungeonRoute> $dungeonRoutes */
        $dungeonRoutes = $this->dungeonRoutes->flatten();
        $dungeonRoutes = $dungeonRoutes->filter(self::canBeTimed(...));

        return $this->userCharacterBestRunRepository->getPublicCharacterTimedRuns(
            $dungeonRoutes->pluck('author_id')->unique()->values(),
            $dungeonRoutes->pluck('season_id')->unique()->values(),
            $dungeonRoutes->pluck('dungeon_id')->unique()->values(),
        );
    }

    private static function canBeTimed(DungeonRoute $dungeonRoute): bool
    {
        return $dungeonRoute->season_id !== null && $dungeonRoute->level_min !== null;
    }
}
