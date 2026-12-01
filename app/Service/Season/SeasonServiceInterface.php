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
 * Every nullable `$region` means the system default region when null, never the viewer's; callers serving a request
 * resolve the viewer's region and pass it in.
 */
interface SeasonServiceInterface
{
    /**
     * @return Collection<int, Season>
     */
    public function getSeasons(?Expansion $expansion = null, ?GameServerRegion $region = null): Collection;

    /**
     * @return Collection<int, Season>
     */
    public function getAllSeasons(): Collection;

    public function getFirstSeason(): Season;

    public function getSeasonAt(Carbon $date, ?Expansion $expansion = null, ?GameServerRegion $region = null): ?Season;

    public function getNextSeason(Season $season, ?GameServerRegion $region = null): ?Season;

    /**
     * Every week of the given season that has already started, keyed by its week number. Week 1 is the week the
     * season starts in; the list stops at the start of the next season - of any expansion, seasons run back to
     * back across them - or at the current week, whichever comes first.
     *
     * @return Collection<int, SeasonWeek>
     */
    public function getSeasonWeeks(Season $season, GameServerRegion $region): Collection;

    /**
     * The given number of most recent weeks, regardless of any season, keyed by their week number. Week 1 is the
     * oldest; the last week is the current one.
     *
     * @return Collection<int, SeasonWeek>
     */
    public function getRecentWeeks(GameServerRegion $region, int $weekCount): Collection;

    /**
     * The moment the given season ends: the start of the next season - of any expansion, seasons run back to back
     * across them - whether or not that one has started yet. Null when no later season exists.
     */
    public function getSeasonEnd(Season $season, GameServerRegion $region): ?Carbon;

    public function getCurrentSeason(?Expansion $expansion = null, ?GameServerRegion $region = null): ?Season;

    public function getNextSeasonOfExpansion(?Expansion $expansion = null, ?GameServerRegion $region = null): ?Season;

    public function getMostRecentSeasonForDungeon(Dungeon $dungeon): ?Season;

    public function getUpcomingSeasonForDungeon(Dungeon $dungeon): ?Season;

    /**
     * The current season, but only if the given dungeon is part of it. Returns null for dungeons
     * that are not in the currently active season (such as legacy dungeons).
     */
    public function getCurrentSeasonForDungeon(Dungeon $dungeon, ?GameServerRegion $region = null): ?Season;

    /**
     * The season that is active for the given dungeon right now: its upcoming season when the current and next
     * season overlap, else its most recent season, else the current season of its expansion (timewalking).
     */
    public function getActiveSeasonForDungeon(Dungeon $dungeon, ?GameServerRegion $region = null): ?Season;

    public function getSeasonFromShortString(string $season): ?Season;

    /**
     * Find the season active at a given date across all expansions, skipping seasons with no affix groups defined.
     * Unlike getSeasonAt(), this is not scoped to a single expansion and filters out placeholder seasons.
     */
    public function findSeasonWithAffixGroupsAt(Carbon $date, GameServerRegion $region): ?Season;
}
