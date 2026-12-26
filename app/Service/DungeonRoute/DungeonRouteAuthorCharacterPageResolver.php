<?php

namespace App\Service\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Repositories\Database\Dtos\PublicCharacterTimedRun;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;
use App\Service\UserCharacter\Dtos\PublicCharacterScore;
use App\Service\UserCharacter\UserCharacterScoreServiceInterface;
use Illuminate\Support\Collection;

/**
 * Resolves for the routes on a single page what their cards show of the character their author shows publicly: the highest
 * key it timed of the route's dungeon, in the route's season, at or above the route's lowest key level, and its Raider.IO
 * score. A hidden character never counts. Each of the two is read once for the whole page, on the first question about a
 * route that can have it; none when the feature is off for the viewer. A question about a route that is not on the page
 * adds it, and queries again.
 */
class DungeonRouteAuthorCharacterPageResolver
{
    /** @var Collection<int, DungeonRoute> By id. */
    private readonly Collection $dungeonRoutes;

    /** @var array<int, array<int, array<int, PublicCharacterTimedRun>>>|null By author id, season id and dungeon id. */
    private ?array $timedRuns = null;

    /** @var array<int, PublicCharacterScore>|null By author id. */
    private ?array $scores = null;

    /**
     * @param Collection<covariant array-key, covariant Collection<int, DungeonRoute>|DungeonRoute> $dungeonRoutes Grouped or not
     * @param bool                                                                                  $isActive      Whether the viewer has the BattleNetCharacters feature.
     */
    public function __construct(
        private readonly UserCharacterBestRunRepositoryInterface $userCharacterBestRunRepository,
        private readonly UserCharacterScoreServiceInterface      $userCharacterScoreService,
        Collection                                               $dungeonRoutes,
        private readonly bool                                    $isActive,
    ) {
        /** @var Collection<int, DungeonRoute> $flatDungeonRoutes */
        $flatDungeonRoutes   = $dungeonRoutes->flatten();
        $this->dungeonRoutes = $flatDungeonRoutes->keyBy('id');
    }

    /**
     * @return PublicCharacterTimedRun|null The author's highest timed run of the dungeon, null when it is below the route's
     *                                      lowest key level or there is none.
     */
    public function getAuthorTimedRun(DungeonRoute $dungeonRoute): ?PublicCharacterTimedRun
    {
        if (!$this->isActive || !self::canBeTimed($dungeonRoute)) {
            return null;
        }

        $this->ensureOnPage($dungeonRoute);
        $this->timedRuns ??= $this->loadTimedRuns();

        $timedRun = $this->timedRuns[$dungeonRoute->author_id][$dungeonRoute->season_id][$dungeonRoute->dungeon_id] ?? null;

        return $timedRun !== null && $timedRun->keyLevel >= $dungeonRoute->level_min ? $timedRun : null;
    }

    public function getAuthorScore(DungeonRoute $dungeonRoute): ?PublicCharacterScore
    {
        if (!$this->isActive) {
            return null;
        }

        $this->ensureOnPage($dungeonRoute);
        $this->scores ??= $this->userCharacterScoreService->getPublicCharacterScores(
            $this->dungeonRoutes->pluck('author_id')->unique()->values(),
        );

        return $this->scores[$dungeonRoute->author_id] ?? null;
    }

    /**
     * @return string|null Differs whenever a card shows something else of the author's character, null when it shows nothing.
     */
    public function getCardVariant(DungeonRoute $dungeonRoute): ?string
    {
        $timedRun = $this->getAuthorTimedRun($dungeonRoute);
        $score    = $this->getAuthorScore($dungeonRoute);

        return $timedRun === null && $score === null
            ? null
            : sprintf('%s|%s', $timedRun?->getCardVariant(), $score?->getCardVariant());
    }

    /**
     * @return array<int, array<int, array<int, PublicCharacterTimedRun>>>
     */
    private function loadTimedRuns(): array
    {
        $dungeonRoutes = $this->dungeonRoutes->filter(self::canBeTimed(...));

        return $this->userCharacterBestRunRepository->getPublicCharacterTimedRuns(
            $dungeonRoutes->pluck('author_id')->unique()->values(),
            $dungeonRoutes->pluck('season_id')->unique()->values(),
            $dungeonRoutes->pluck('dungeon_id')->unique()->values(),
        );
    }

    private function ensureOnPage(DungeonRoute $dungeonRoute): void
    {
        if ($this->dungeonRoutes->has($dungeonRoute->id)) {
            return;
        }

        $this->dungeonRoutes->put($dungeonRoute->id, $dungeonRoute);
        $this->timedRuns = null;
        $this->scores    = null;
    }

    private static function canBeTimed(DungeonRoute $dungeonRoute): bool
    {
        return $dungeonRoute->season_id !== null && $dungeonRoute->level_min !== null;
    }
}
