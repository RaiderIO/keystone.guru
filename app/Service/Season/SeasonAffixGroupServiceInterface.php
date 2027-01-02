<?php

namespace App\Service\Season;

use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\Dtos\WeeklyAffixGroup;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every `$region` is required: callers serving a request pass the viewer's region, console commands and jobs pass
 * `GameServerRegion::getDefaultRegion()`.
 */
interface SeasonAffixGroupServiceInterface
{
    /**
     * @throws Exception
     */
    public function getAffixGroupAt(Season $season, Carbon $date, GameServerRegion $region): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getAffixGroupIndexAt(Carbon $date, GameServerRegion $region, ?Expansion $expansion = null): ?int;

    public function getWeeksSinceStartAt(Season $season, Carbon $date, GameServerRegion $region): int;

    public function getAffixGroupIterations(Season $season, GameServerRegion $region): int;

    public function getAffixGroupIterationsAt(Season $season, Carbon $date, GameServerRegion $region): int;

    /**
     * @throws Exception
     */
    public function getCurrentAffixGroupInRegion(Season $season, GameServerRegion $region): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getNextAffixGroupInRegion(Season $season, GameServerRegion $region): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getCurrentAffixGroup(Season $season, GameServerRegion $region): ?AffixGroup;

    /**
     * The affix group of the route that is active in the region this week, else the first one it has. Null when the
     * route has none, or its dungeon is not in any season.
     *
     * @throws Exception
     */
    public function getMostRelevantAffixGroup(DungeonRoute $dungeonRoute, GameServerRegion $region): ?AffixGroup;

    /**
     * The affix group a route of the season gets when nobody picked one: this week's, else the first one a route may
     * have. Null only when the season has none.
     *
     * @throws Exception
     */
    public function getDefaultAffixGroup(Season $season, GameServerRegion $region): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getNextAffixGroup(Season $season, GameServerRegion $region): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getPresetForAffixGroup(Season $season, AffixGroup $affixGroup, GameServerRegion $region): int;

    public function getPresetAtDate(Season $season, Carbon $date, GameServerRegion $region): int;

    /**
     * @return Collection<int, Affix>
     */
    public function getFeaturedAffixes(Season $season): Collection;

    /**
     * @return Collection<int, array{date_start: Carbon, affix_group: AffixGroup}>
     * @throws Exception
     */
    public function getDisplayedAffixGroups(GameServerRegion $region, int $iterationOffset): Collection;

    /**
     * Every week of the given season with its affix group, from the season's start up to the season's end, or up to
     * and including the current week while the season is still running.
     *
     * @return Collection<int, WeeklyAffixGroup>
     */
    public function getWeeklyAffixGroupsSinceStart(Season $season, GameServerRegion $region): Collection;
}
