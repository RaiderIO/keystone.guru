<?php

namespace App\Service\Season;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Provides a simple non-working implementation for the SeasonServiceInterface - in case we don't need the actual implementation
 *
 * @author Wouter
 *
 * @since 04/03/2025
 */
class SeasonServiceStub implements SeasonServiceInterface
{
    public function getSeasons(GameServerRegion $region, ?Expansion $expansion = null): Collection
    {
        return collect();
    }

    public function getAllSeasons(): Collection
    {
        return collect();
    }

    public function getStartedSeasons(GameServerRegion $region): Collection
    {
        return collect();
    }

    public function getFirstSeason(): Season
    {
        return new Season();
    }

    public function getNextSeason(Season $season, GameServerRegion $region): ?Season
    {
        return null;
    }

    public function getSeasonWeeks(Season $season, GameServerRegion $region): Collection
    {
        return collect();
    }

    public function getSeasonEnd(Season $season, GameServerRegion $region): ?Carbon
    {
        return null;
    }

    public function getSeasonAt(Carbon $date, GameServerRegion $region, ?Expansion $expansion = null): ?Season
    {
        return null;
    }

    public function getCurrentSeason(GameServerRegion $region, ?Expansion $expansion = null): ?Season
    {
        return null;
    }

    public function getNextSeasonOfExpansion(GameServerRegion $region, ?Expansion $expansion = null): ?Season
    {
        return null;
    }

    public function getMostRecentSeasonForDungeon(Dungeon $dungeon): ?Season
    {
        return null;
    }

    public function getUpcomingSeasonForDungeon(Dungeon $dungeon): ?Season
    {
        return null;
    }

    public function getNewestSeasonsForDungeons(Collection $dungeonIds): Collection
    {
        return collect();
    }

    public function getCurrentSeasonForDungeon(Dungeon $dungeon, GameServerRegion $region): ?Season
    {
        return null;
    }

    public function getActiveSeasonForDungeon(Dungeon $dungeon, GameServerRegion $region): ?Season
    {
        return null;
    }

    public function getSeasonForDungeonAt(Dungeon $dungeon, Carbon $date, GameServerRegion $region): ?Season
    {
        return null;
    }

    public function getLatestStartedSeasonForDungeon(Dungeon $dungeon, Carbon $date, GameServerRegion $region): ?Season
    {
        return null;
    }

    public function getSeasonFromShortString(string $season): ?Season
    {
        return null;
    }

    public function findSeasonWithAffixGroupsAt(Carbon $date, GameServerRegion $region): ?Season
    {
        return null;
    }
}
