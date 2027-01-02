<?php

namespace App\Service\Season;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\Dtos\SeasonWeek;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every `$region` is required: callers serving a request pass the viewer's region, console commands and jobs pass
 * `GameServerRegion::getDefaultRegion()`.
 */
interface SeasonServiceInterface
{
    /**
     * @return Collection<int, Season>
     */
    public function getSeasons(GameServerRegion $region, ?Expansion $expansion = null): Collection;

    /**
     * @return Collection<int, Season>
     */
    public function getAllSeasons(): Collection;

    /**
     * Every season that has started in the region, of any expansion.
     *
     * @return Collection<int, Season> The newest first
     */
    public function getStartedSeasons(GameServerRegion $region): Collection;

    public function getFirstSeason(): Season;

    /**
     * The season of the given expansion - the current one by default - that was active at the given date. Null when
     * none of its seasons had started by then; unlike getCurrentSeason() this never answers with an earlier
     * expansion's season.
     */
    public function getSeasonAt(Carbon $date, GameServerRegion $region, ?Expansion $expansion = null): ?Season;

    public function getNextSeason(Season $season, GameServerRegion $region): ?Season;

    /**
     * Every week of the given season that has already started, keyed by its week number. Week 1 is the week the
     * season starts in; the list stops at the start of the next season - of any expansion, seasons run back to
     * back across them - or at the current week, whichever comes first.
     *
     * @return Collection<int, SeasonWeek>
     */
    public function getSeasonWeeks(Season $season, GameServerRegion $region): Collection;

    /**
     * The moment the given season ends: the start of the next season - of any expansion, seasons run back to back
     * across them - whether or not that one has started yet. Null when no later season exists.
     */
    public function getSeasonEnd(Season $season, GameServerRegion $region): ?Carbon;

    /**
     * The season that is active right now. An expansion is released before its first season starts; until that season
     * starts, the current expansion answers with the last season that did start, so that pages always have a season to
     * show. Null for any other expansion without a started season.
     */
    public function getCurrentSeason(GameServerRegion $region, ?Expansion $expansion = null): ?Season;

    public function getNextSeasonOfExpansion(GameServerRegion $region, ?Expansion $expansion = null): ?Season;

    public function getMostRecentSeasonForDungeon(Dungeon $dungeon): ?Season;

    public function getUpcomingSeasonForDungeon(Dungeon $dungeon): ?Season;

    /**
     * The upcoming season of each given dungeon, else its most recent one: the season whose affix groups a route of the
     * dungeon is saved with. Dungeons without a season are left out.
     *
     * @param  Collection<int, int>    $dungeonIds
     * @return Collection<int, Season> Keyed by dungeon id; dungeons of the same season share the instance.
     */
    public function getNewestSeasonsForDungeons(Collection $dungeonIds): Collection;

    /**
     * The current season, but only if the given dungeon is part of it. Returns null for dungeons
     * that are not in the currently active season (such as legacy dungeons).
     */
    public function getCurrentSeasonForDungeon(Dungeon $dungeon, GameServerRegion $region): ?Season;

    /**
     * The season that is active for the given dungeon right now: its upcoming season when the current and next
     * season overlap, else its most recent season, else the current season of its expansion (timewalking).
     */
    public function getActiveSeasonForDungeon(Dungeon $dungeon, GameServerRegion $region): ?Season;

    /**
     * The season of the dungeon that was running at the given moment: the latest season holding the dungeon that had
     * started by then, as long as no later season of any expansion had started since. Null when the dungeon was in no
     * running season at that moment.
     */
    public function getSeasonForDungeonAt(Dungeon $dungeon, Carbon $date, GameServerRegion $region): ?Season;

    /**
     * The latest season holding the dungeon that had started by the given moment, whether or not it has ended since.
     */
    public function getLatestStartedSeasonForDungeon(Dungeon $dungeon, Carbon $date, GameServerRegion $region): ?Season;

    public function getSeasonFromShortString(string $season): ?Season;

    /**
     * Find the season active at a given date across all expansions, skipping seasons with no affix groups defined.
     * Unlike getSeasonAt(), this is not scoped to a single expansion and filters out placeholder seasons.
     */
    public function findSeasonWithAffixGroupsAt(Carbon $date, GameServerRegion $region): ?Season;
}
