<?php

namespace App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use Illuminate\Support\Collection;

/**
 * Resolves for the routes on a single page whether their author timed the route's dungeon, in the route's season, at or
 * above the route's lowest key level, with the character they show publicly. A hidden character never counts. One query
 * for the whole page, on the first call to {@see self::isTimedByAuthor()}; none when the feature is off for the viewer or
 * no route of the page can qualify.
 */
class DungeonRouteAuthorTimedPageResolver
{
    /** @var array<int, array<int, array<int, int>>>|null Key levels by author id, season id and dungeon id. */
    private ?array $keyLevels = null;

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
        if (!$this->isActive || !self::canBeTimed($dungeonRoute)) {
            return false;
        }

        $this->keyLevels ??= $this->loadKeyLevels();

        $keyLevel = $this->keyLevels[$dungeonRoute->author_id][$dungeonRoute->season_id][$dungeonRoute->dungeon_id] ?? null;

        return $keyLevel !== null && $keyLevel >= $dungeonRoute->level_min;
    }

    /**
     * @return array<int, array<int, array<int, int>>>
     */
    private function loadKeyLevels(): array
    {
        /** @var Collection<int, DungeonRoute> $dungeonRoutes */
        $dungeonRoutes = $this->dungeonRoutes->flatten();
        $dungeonRoutes = $dungeonRoutes->filter(self::canBeTimed(...));

        return $this->userCharacterBestRunRepository->getPublicCharacterKeyLevels(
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
