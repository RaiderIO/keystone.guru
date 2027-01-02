<?php

namespace App\Service\Season;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Repositories\Interfaces\SeasonRepositoryInterface;
use App\Service\Cache\Traits\RemembersToFile;
use App\Service\Expansion\ExpansionService;
use App\Service\Season\Dtos\SeasonWeek;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use UnexpectedValueException;

/**
 * This service provides functionality for reading the current laravel echo service and parsing its contents.
 *
 * @author Wouter
 *
 * @since 17/06/2019
 */
class SeasonService implements SeasonServiceInterface
{
    use RemembersToFile;

    /**
     * @var Collection<int, Season>
     */
    private Collection $seasonCache;

    private ?Season $firstSeasonCache = null;

    /** @var Collection<int, Collection<int, Season>> Seasons of an expansion, keyed by expansion id */
    private Collection $seasonsPerExpansionCache;

    /** @var array<string, Season|null> Active season of a dungeon, keyed by dungeon id and region key */
    private array $activeSeasonForDungeonCache = [];

    public function __construct(
        private readonly ExpansionService          $expansionService,
        private readonly SeasonRepositoryInterface $seasonRepository,
    ) {
        $this->seasonCache              = collect();
        $this->firstSeasonCache         = null;
        $this->seasonsPerExpansionCache = collect();
    }

    /**
     * @return Collection<int, Season>
     */
    public function getSeasons(GameServerRegion $region, ?Expansion $expansion = null): Collection
    {
        $expansion ??= $this->expansionService->getCurrentExpansion($region);

        return $this->getAllSeasons()->where('expansion_id', $expansion->id);
    }

    /**
     * @return Collection<int, Season>
     */
    public function getAllSeasons(): Collection
    {
        $this->ensureSeasonCacheLoaded();

        return $this->seasonCache;
    }

    public function getStartedSeasons(GameServerRegion $region): Collection
    {
        return $this->getAllSeasons()
            ->filter(static fn(Season $season): bool => $season->start($region)->isPast())
            ->sortByDesc(static fn(Season $season): int => $season->start($region)->getTimestamp())
            ->values();
    }

    public function getFirstSeason(): Season
    {
        if ($this->firstSeasonCache === null) {
            $this->firstSeasonCache = Season::query()
                ->orderBy('start')
                ->first() ?? throw new UnexpectedValueException('No seasons exist');
        }

        return $this->firstSeasonCache;
    }

    public function getNextSeason(Season $season, GameServerRegion $region): ?Season
    {
        $seasons = $this->getSeasons($region, $season->expansion);

        foreach ($seasons as $seasonCandidate) {
            if ($seasonCandidate->start->isAfter($season->start)) {
                return $seasonCandidate;
            }
        }

        return null;
    }

    /**
     * @return Collection<int, SeasonWeek>
     */
    public function getSeasonWeeks(Season $season, GameServerRegion $region): Collection
    {
        $result = collect();

        $now = Carbon::now();
        // Weeks are stepped in UTC: a region timezone keeps the reset at the same local hour, so adding weeks in
        // it shifts the absolute moment by an hour across a DST change - enough to land a week in its neighbour's
        // period, since getKeystoneLeaderboardPeriod() counts fixed 7 day blocks from a UTC epoch.
        $seasonStart = $season->start($region)->setTimezone('UTC');

        if ($seasonStart->greaterThan($now)) {
            return $result;
        }

        $nextSeasonStart = $this->getSeasonEnd($season, $region)?->setTimezone('UTC');

        $seasonEnd = $nextSeasonStart === null || $nextSeasonStart->greaterThan($now) ? $now : $nextSeasonStart;

        $date = $seasonStart->copy();
        $week = 1;

        while ($date->lessThan($seasonEnd)) {
            $result->put($week, new SeasonWeek(
                $week,
                // Halfway into the week rather than at its very start: the reset the season start is aligned to
                // drifts up to an hour from the epoch's fixed blocks across DST, which flips the period of a date
                // sitting right on the boundary.
                $region->getKeystoneLeaderboardPeriod($date->copy()->addDays(3)),
                $date->copy(),
            ));

            $date->addWeek();
            $week++;
        }

        return $result;
    }

    public function getSeasonEnd(Season $season, GameServerRegion $region): ?Carbon
    {
        $seasonStart = $season->start($region);

        // getNextSeason() is scoped to a single expansion, which is the wrong lens here: seasons run back to back
        // across expansions, so the next season to start - whichever expansion it belongs to - is what ends this one.
        return $this->getAllSeasons()
            ->map(static fn(Season $candidate): Carbon => $candidate->start($region))
            ->filter(static fn(Carbon $candidateStart): bool => $candidateStart->greaterThan($seasonStart))
            ->sortBy(static fn(Carbon $candidateStart): int => $candidateStart->getTimestamp())
            ->first();
    }

    /**
     * Find the season active at a given date across all expansions, skipping seasons with no affix groups defined.
     * Unlike getSeasonAt(), this is not scoped to a single expansion and filters out placeholder seasons that have
     * not yet had their affix groups assigned, so an upcoming season never blanks the rotation display.
     */
    public function findSeasonWithAffixGroupsAt(Carbon $date, GameServerRegion $region): ?Season
    {
        $result = null;

        foreach ($this->getAllSeasons() as $season) {
            if ($season->start($region)->gt($date)) {
                break;
            }

            if ($season->affix_group_count <= 0 || $season->affixGroups->isEmpty()) {
                continue;
            }

            $result = $season;
        }

        return $result;
    }

    /**
     * Get the season that was active at a specific date.
     */
    public function getSeasonAt(Carbon $date, GameServerRegion $region, ?Expansion $expansion = null): ?Season
    {
        $expansion ??= $this->expansionService->getCurrentExpansion($region);

        // An expansion has a handful of seasons and they never change during a request, while callers
        // ask for one date after another - `SeasonAffixGroupService::getWeeklyAffixGroupsSinceStart()`
        // walks every week since the season started. Resolving the date against the loaded rows keeps
        // that at one query per expansion instead of one per date. The boundary is the season's
        // first reset, `HasStart::start()`, which the affix group index is counted from as well.
        /** @var Season|null $season */
        $season = $this->getSeasonsOfExpansion($expansion)
            ->last(static fn(Season $season): bool => $season->start($region)->lessThanOrEqualTo($date));

        return $season;
    }

    /**
     * Every season of an expansion, oldest first, with its dungeons loaded.
     *
     * @return Collection<int, Season>
     */
    private function getSeasonsOfExpansion(Expansion $expansion): Collection
    {
        $seasons = $this->seasonsPerExpansionCache->get($expansion->id);
        if ($seasons === null) {
            // The header resolves the current season on every page. Kept out of Redis on purpose: the
            // serialized tree is ~340 KB, which made it the largest single source of Redis traffic.
            $seasons = $this->rememberLocal(
                sprintf('season_service:seasons_of_expansion:%d', $expansion->id),
                config('keystoneguru.cache.seasons_of_expansion.ttl'),
                static fn(): Collection => Season::where('expansion_id', $expansion->id)
                    ->with(['expansion', 'affixGroups', 'dungeons'])
                    ->orderBy('start')
                    ->get(),
                config('keystoneguru.cache.seasons_of_expansion.enabled'),
            );
            $this->seasonsPerExpansionCache->put($expansion->id, $seasons);
        }

        return $seasons;
    }

    /**
     * @param  Expansion|null $expansion The expansion you want the current season for - or null to get it for the current expansion.
     * @return Season|null    The season that's currently active, or null if the expansion is not the current one and none of its seasons has started.
     */
    public function getCurrentSeason(GameServerRegion $region, ?Expansion $expansion = null): ?Season
    {
        $season = $this->getSeasonAt(Carbon::now(), $region, $expansion);
        if ($season !== null) {
            return $season;
        }

        return $expansion === null || $expansion->id === $this->expansionService->getCurrentExpansion($region)->id
            ? $this->getMostRecentlyStartedSeason($region)
            : null;
    }

    public function getNextSeasonOfExpansion(GameServerRegion $region, ?Expansion $expansion = null): ?Season
    {
        $expansion ??= $this->expansionService->getCurrentExpansion($region);

        return $expansion->nextSeason($region);
    }

    public function getMostRecentSeasonForDungeon(Dungeon $dungeon): ?Season
    {
        if (!$dungeon->hasMappingVersionWithSeasons()) {
            return null;
        }

        return $this->seasonRepository->getMostRecentSeasonForDungeon($dungeon);
    }

    public function getUpcomingSeasonForDungeon(Dungeon $dungeon): ?Season
    {
        if (!$dungeon->hasMappingVersionWithSeasons()) {
            return null;
        }

        return $this->seasonRepository->getUpcomingSeasonForDungeon($dungeon);
    }

    public function getNewestSeasonsForDungeons(Collection $dungeonIds): Collection
    {
        // As hasMappingVersionWithSeasons(), without loading every mapping version of every dungeon
        $dungeonIdsWithSeasons = Dungeon::query()
            ->whereIn('id', $dungeonIds)
            ->whereHas('mappingVersions.gameVersion', static fn(Builder $query) => $query->where('has_seasons', true))
            ->pluck('id');

        $seasonsByDungeonId = $this->seasonRepository->getNewestSeasonsForDungeons($dungeonIdsWithSeasons);
        $seasonsById        = new EloquentCollection($seasonsByDungeonId->unique('id')->values())
            ->load(['affixGroups'])
            ->keyBy('id');

        return $seasonsByDungeonId->map(static fn(Season $season): Season => $seasonsById->get($season->id) ?? $season);
    }

    public function getCurrentSeasonForDungeon(Dungeon $dungeon, GameServerRegion $region): ?Season
    {
        if (!$dungeon->hasMappingVersionWithSeasons()) {
            return null;
        }

        $currentSeason = $this->getCurrentSeason($region);
        if ($currentSeason === null) {
            return null;
        }

        return $currentSeason->dungeons()->where('dungeons.id', $dungeon->id)->exists()
            ? $currentSeason
            : null;
    }

    public function getActiveSeasonForDungeon(Dungeon $dungeon, GameServerRegion $region): ?Season
    {
        return $this->activeSeasonForDungeonCache[sprintf('%d-%s', $dungeon->id, $region->key)] ??= $this->getUpcomingSeasonForDungeon($dungeon) ??
            $this->getMostRecentSeasonForDungeon($dungeon) ??
            $this->getCurrentSeason($region, $dungeon->expansion);
    }

    public function getSeasonForDungeonAt(Dungeon $dungeon, Carbon $date, GameServerRegion $region): ?Season
    {
        $season = $this->getLatestStartedSeasonForDungeon($dungeon, $date, $region);
        if ($season === null) {
            return null;
        }

        $seasonEnd = $this->getSeasonEnd($season, $region);

        return $seasonEnd === null || $date->lessThan($seasonEnd) ? $season : null;
    }

    public function getLatestStartedSeasonForDungeon(Dungeon $dungeon, Carbon $date, GameServerRegion $region): ?Season
    {
        $seasonIds = array_fill_keys(
            SeasonDungeon::query()->where('dungeon_id', $dungeon->id)->pluck('season_id')->all(),
            true,
        );

        /** @var Season|null $season */
        $season = $this->getAllSeasons()
            ->filter(static fn(Season $season): bool => isset($seasonIds[$season->id]) && $season->start($region)->lessThanOrEqualTo($date))
            ->sortBy(static fn(Season $season): int => $season->start($region)->getTimestamp())
            ->last();

        return $season;
    }

    public function getSeasonFromShortString(?string $season): ?Season
    {
        if ($season === null) {
            return null;
        }

        $result = null;

        $split = explode('-', $season);
        if (count($split) === 3) {
            $expansionShortName = $split[1];
            $seasonIndex        = (int)$split[2];

            $expansion = Expansion::where('key', $expansionShortName)->first();
            if ($expansion !== null) {
                $result = Season::where('expansion_id', $expansion->id)
                    ->where('index', $seasonIndex)
                    ->first();
            }
        }

        return $result;
    }

    /**
     * The season that started last, whichever expansion it belongs to.
     */
    private function getMostRecentlyStartedSeason(GameServerRegion $region): ?Season
    {
        $now    = Carbon::now();
        $season = $this->getAllSeasons()
            ->last(static fn(Season $season): bool => $season->start($region)->lessThanOrEqualTo($now));

        // Callers rely on the dungeons being loaded, which only the seasons of an expansion have
        return $season === null ? null : $this->getSeasonAt($now, $region, $season->expansion);
    }

    private function ensureSeasonCacheLoaded(): void
    {
        if ($this->seasonCache->isEmpty()) {
            $this->seasonCache = Season::query()
                ->with(['expansion', 'affixGroups'])
                ->orderBy('start')
                ->get();
        }
    }
}
