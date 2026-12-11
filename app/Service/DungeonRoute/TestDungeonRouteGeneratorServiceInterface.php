<?php

namespace App\Service\DungeonRoute;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Models\User;
use App\Service\DungeonRoute\Dtos\GeneratedTestRoute;
use App\Service\DungeonRoute\Exceptions\TestDungeonRouteGeneratorException;
use Illuminate\Support\Collection;

/**
 * Generates throwaway dungeon routes that walk the dungeon the way a party would, so that pages which list, pick
 * or draw routes can be tested without creating routes by hand. Never available in production.
 */
interface TestDungeonRouteGeneratorServiceInterface
{
    public const int MAX_ROUTES_PER_DUNGEON = 20;

    /** Personal tag (on the author) that marks a route as generated, so cleanup never touches a real route. */
    public const string TAG_NAME = 'generated-test-route';

    public function isAvailable(): bool;

    /**
     * Creates $count routes for the dungeon's current mapping version, each walking from a dungeon start past every
     * boss to the final boss, with pulls that reach between 100% and 104% of the required enemy forces where the
     * mapping allows it. Route $i of a batch is planned from seed $seed + $i - 1.
     *
     * @param  GameVersion|null                    $gameVersion The game version whose current mapping version to use; null for the default.
     * @param  int|null                            $keyLevel    The key level to plan pull sizes for; null picks one in the season's range per route.
     * @param  int|null                            $seed        Null picks one at random.
     * @return Collection<int, GeneratedTestRoute>
     *
     * @throws TestDungeonRouteGeneratorException
     */
    public function generate(
        Dungeon      $dungeon,
        User         $author,
        int          $count,
        int          $publishedStateId,
        ?GameVersion $gameVersion = null,
        ?int         $keyLevel = null,
        ?int         $seed = null,
    ): Collection;

    /**
     * Deletes at most $limit generated routes (of $author only, when given), one model at a time so every
     * delete hook runs.
     *
     * @return array{deleted: int, remaining: int}
     *
     * @throws TestDungeonRouteGeneratorException
     */
    public function deleteGenerated(int $limit, ?User $author = null): array;

    public function countGenerated(?User $author = null): int;
}
