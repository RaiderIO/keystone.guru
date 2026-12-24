<?php

namespace App\Repositories\Database;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\Season;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class SeasonRepository extends DatabaseRepository implements SeasonRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(Season::class);
    }

    public function getActiveSeasonsForExpansion(Expansion $expansion): Collection
    {
        return Season::query()
            ->with(['expansion'])
            ->where('expansion_id', $expansion->id)
            ->where('active', true)
            ->orderByDesc('start')
            ->get();
    }

    public function getMostRecentSeasonForDungeon(Dungeon $dungeon): ?Season
    {
        /**
         * SELECT seasons .*
         * FROM seasons
         * INNER JOIN season_dungeons ON seasons . id = season_dungeons . season_id
         * WHERE season_dungeons . dungeon_id = 77
         * AND seasons . start <= '2023-08-28 14:00:00'
         * ORDER BY seasons . start DESC
         * LIMIT 1
         */

        /** @var Season|null $season */
        $season = Season::selectRaw('seasons.*')
            ->join('season_dungeons', 'seasons.id', 'season_dungeons.season_id')
            ->where('season_dungeons.dungeon_id', $dungeon->id)
            ->where('seasons.start', '<=', now())
            ->orderBy('seasons.start', 'desc')
            ->first();

        return $season;
    }

    public function getUpcomingSeasonForDungeon(Dungeon $dungeon): ?Season
    {
        /**
         * SELECT seasons .*
         * FROM seasons
         * INNER JOIN season_dungeons ON seasons . id = season_dungeons . season_id
         * WHERE season_dungeons . dungeon_id = 77
         * AND seasons . start > '2023-08-28 14:00:00'
         * ORDER BY seasons . start ASC
         * LIMIT 1
         */

        /** @var Season|null $season */
        $season = Season::selectRaw('seasons.*')
            ->join('season_dungeons', 'seasons.id', 'season_dungeons.season_id')
            ->where('season_dungeons.dungeon_id', $dungeon->id)
            ->where('seasons.start', '>', now())
            // A deliberately far-future placeholder start date exists in the data (Season::SEASON_LEGION_TW_S1,
            // seeded for 2050) to keep it out of "upcoming" resolution for its dungeons - so this cannot be
            // dropped outright. Widened well past a year (#3868: King's Rest's real Season 2 assignment was
            // being lost by the old 1-year cap) while staying nowhere near that placeholder.
            ->where('seasons.start', '<', now()->addYears(3))
            ->orderBy('seasons.start')
            ->first();

        return $season;
    }

    public function getStartedSeasonsForDungeon(Dungeon $dungeon, ?Carbon $startedFrom = null): Collection
    {
        return Season::query()
            ->with(['expansion'])
            ->whereHas('seasonDungeons', static fn(Builder $query) => $query->where('dungeon_id', $dungeon->id))
            ->where('start', '<=', now())
            ->when($startedFrom !== null, static fn(Builder $query) => $query->where('start', '>=', $startedFrom))
            ->orderByDesc('start')
            ->get();
    }

    public function getNextSeasonForDungeon(Dungeon $dungeon, Season $season): ?Season
    {
        return Season::query()
            ->whereHas('seasonDungeons', static fn(Builder $query) => $query->where('dungeon_id', $dungeon->id))
            ->where('start', '>', $season->start)
            ->orderBy('start')
            ->first();
    }

    public function getNewestSeasonsForDungeons(Collection $dungeonIds): Collection
    {
        if ($dungeonIds->isEmpty()) {
            return collect();
        }

        $now = now();

        // Same bounds as getUpcomingSeasonForDungeon() ?? getMostRecentSeasonForDungeon(): the first season that has
        // yet to start, else the last one that started
        return Season::selectRaw('seasons.*, season_dungeons.dungeon_id as season_dungeon_id')
            ->with(['expansion'])
            ->join('season_dungeons', 'seasons.id', 'season_dungeons.season_id')
            ->whereIn('season_dungeons.dungeon_id', $dungeonIds)
            ->where('seasons.start', '<', $now->copy()->addYears(3))
            ->orderBy('seasons.start')
            ->get()
            ->groupBy(static fn(Season $season): int => (int)$season->getAttribute('season_dungeon_id'))
            ->map(static function (Collection $seasons) use ($now): Season {
                /** @var Season $season groupBy() never yields an empty group */
                $season = $seasons->first(
                    static fn(Season $season): bool => $season->start->greaterThan($now),
                ) ?? $seasons->last();

                return $season->makeHidden(['season_dungeon_id']);
            });
    }

    public function getSeasonsByIds(Collection $seasonIds): Collection
    {
        if ($seasonIds->isEmpty()) {
            return collect();
        }

        return Season::query()
            ->whereIn('id', $seasonIds)
            ->get()
            ->keyBy('id');
    }

    public function findForExpansion(int $expansionId, int $seasonId): ?Season
    {
        return Season::query()
            ->where('expansion_id', $expansionId)
            ->find($seasonId);
    }

    /**
     * @return Collection<int, Season>
     */
    public function getInActiveExpansionsWithDungeonsAndAffixGroups(): Collection
    {
        return Season::query()
            ->whereHas('expansion', static fn($query) => $query->where('active', true))
            ->with(['expansion', 'dungeons', 'affixGroups.affixes'])
            ->orderBy('id')
            ->get();
    }
}
