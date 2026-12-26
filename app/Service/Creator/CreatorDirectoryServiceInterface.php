<?php

namespace App\Service\Creator;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\User;
use App\Repositories\Database\Dtos\PublicCharacterScore;
use App\Service\Creator\Dtos\CreatorStats;
use App\Service\Creator\Dtos\CreatorTimedKey;
use App\Service\Creator\Enums\CreatorDirectorySort;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Collection as SupportCollection;

interface CreatorDirectoryServiceInterface
{
    /**
     * A page of listed creators with their social links, their season figures counted for getStatsSeason().
     *
     * @param GameVersion      $gameVersion The viewer's game version, which decides the stats season.
     * @param GameServerRegion $region      The region whose current season counts.
     * @param string|null      $search      Optional case-insensitive match on the creator's name.
     * @param int|null         $categoryId  Optional DungeonRouteCollectionCategory to filter on: only
     *                                      creators who publicly share a collection of that kind.
     * @param Dungeon|null     $dungeon     Optional dungeon to filter on: only creators with routes for it
     *                                      in its current season, ranked like getFeaturedCreators() and
     *                                      regardless of $sort.
     *
     * @return LengthAwarePaginator<int, User>
     */
    public function paginateCreators(
        GameVersion          $gameVersion,
        GameServerRegion     $region,
        ?string              $search = null,
        ?int                 $categoryId = null,
        ?Dungeon             $dungeon = null,
        CreatorDirectorySort $sort = CreatorDirectorySort::ActiveThisSeason,
        ?int                 $perPage = null,
    ): LengthAwarePaginator;

    /**
     * The creators to feature in the rail on a dungeon's route page: listed creators ranked by the
     * popularity of their routes for that dungeon in its current season (all its routes when the
     * dungeon is in no current season). Empty when fewer than featured_min_count qualify.
     *
     * @param GameServerRegion $region The region whose current season counts.
     *
     * @return Collection<int, User>
     */
    public function getFeaturedCreators(Dungeon $dungeon, GameServerRegion $region, ?int $limit = null): Collection;

    public function getCreatorStats(User $user, GameVersion $gameVersion, GameServerRegion $region): CreatorStats;

    /**
     * The highest key each user timed in the current season with the character they show publicly. Users who show none, or
     * whose shown character timed nothing, are absent: what their other characters did is not for a visitor.
     *
     * @param  SupportCollection<int, User>            $users
     * @return SupportCollection<int, CreatorTimedKey> Keyed by user id.
     */
    public function getHighestTimedKeys(SupportCollection $users, GameServerRegion $region): SupportCollection;

    /**
     * The Raider.IO score of the character each user shows publicly. Users who show none, or whose character has no score,
     * are absent.
     *
     * @param  SupportCollection<int, User>     $users
     * @return array<int, PublicCharacterScore> By user id.
     */
    public function getPublicCharacterScores(SupportCollection $users): array;

    /**
     * The season "this season" means on the directory and profiles: the current season of the
     * viewer's game version $gameVersion in $region, or null when that game version has no seasons.
     */
    public function getStatsSeason(GameVersion $gameVersion, GameServerRegion $region): ?Season;
}
