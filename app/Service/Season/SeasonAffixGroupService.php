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
use Illuminate\Support\Facades\Log;

/**
 * Handles all affix group calculations for seasons: which affix is active at a given time,
 * iteration counts, presets, featured affixes, and affix group display logic.
 *
 * @author Wouter
 *
 * @since 28/05/2026
 */
class SeasonAffixGroupService implements SeasonAffixGroupServiceInterface
{
    public function __construct(
        private readonly SeasonServiceInterface $seasonService,
    ) {
    }

    /**
     * Get which affix group is active on this region at a specific point in time.
     *
     * @param  Season          $season The season for which you want to know the affix group.
     * @param  Carbon          $date   The date at which you want to know the affix group.
     * @return AffixGroup|null The affix group that is active at that point in time for your passed timezone.
     *
     * @throws Exception
     */
    public function getAffixGroupAt(Season $season, Carbon $date, GameServerRegion $region): ?AffixGroup
    {
        $affixGroupIndex = $this->getAffixGroupIndexAt($date, $region, $season->expansion);

        if ($affixGroupIndex === null) {
            return null;
        }

        return $affixGroupIndex < $season->affixGroups->count() ? $season->affixGroups[$affixGroupIndex] : null;
    }

    /**
     * @throws Exception
     */
    public function getAffixGroupIndexAt(
        Carbon           $date,
        GameServerRegion $region,
        ?Expansion       $expansion = null,
    ): ?int {
        $season = $this->seasonService->getSeasonAt($date, $region, $expansion);

        if ($season === null || $season->affix_group_count <= 0) {
            return null;
        }

        $seasonStart = $season->start($region);

        if ($seasonStart->gt($date)) {
            throw new Exception('Season at calculation is wrong; cannot find the affix group at a specific time
            because the season start date is past the target date!');
        }

        $elapsedWeeks = (int)$seasonStart->diffInWeeks($date, true);

        return ($season->start_affix_group_index + $elapsedWeeks) % $season->affix_group_count;
    }

    /**
     * Get the amount of weeks that have passed since the start of the M+ season, on a specific date.
     *
     * @param  Season           $season
     * @param  Carbon           $date
     * @param  GameServerRegion $region
     * @return int
     */
    public function getWeeksSinceStartAt(Season $season, Carbon $date, GameServerRegion $region): int
    {
        $start = $season->start($region);

        $targetTime = Carbon::create($date->year, $date->month, $date->day, $date->hour, null, null, $date->timezone);

        return (int)$start->diffInWeeks($targetTime, true);
    }

    /**
     * Get the amount of full iterations of the entire list of affix groups that this season has done, since the start
     * of the season.
     *
     * @param  Season           $season
     * @param  GameServerRegion $region
     * @return int
     */
    public function getAffixGroupIterations(Season $season, GameServerRegion $region): int
    {
        return $this->getAffixGroupIterationsAt($season, Carbon::now(), $region);
    }

    /**
     * Get the amount of full iterations of the entire list of affix groups
     *
     * @param  Season           $season
     * @param  Carbon           $date
     * @param  GameServerRegion $region
     * @return int
     */
    public function getAffixGroupIterationsAt(Season $season, Carbon $date, GameServerRegion $region): int
    {
        $weeksSinceStart = $this->getWeeksSinceStartAt($season, $date, $region);

        return (int)($weeksSinceStart / $season->affixGroups->count());
    }

    /**
     * Get the affix group that is currently active in the region's timezone.
     *
     * @throws Exception
     */
    public function getCurrentAffixGroupInRegion(Season $season, GameServerRegion $region): ?AffixGroup
    {
        try {
            return $this->getAffixGroupAt($season, Carbon::now(), $region);
        } catch (Exception $exception) {
            Log::error('Error getting current affix group', [
                'exception' => $exception,
                'region'    => $region->key,
            ]);

            throw $exception;
        }
    }

    /**
     * Get the affix group that will be active next week in the region's timezone.
     *
     * @throws Exception
     */
    public function getNextAffixGroupInRegion(Season $season, GameServerRegion $region): ?AffixGroup
    {
        try {
            return $this->getAffixGroupAt($season, Carbon::now()->addWeek(), $region);
        } catch (Exception $exception) {
            Log::error('Error getting next affix group in region', [
                'exception' => $exception,
                'region'    => $region->key,
            ]);

            throw $exception;
        }
    }

    /**
     * Get the affix group that is currently active in the given region.
     *
     * @throws Exception
     */
    public function getCurrentAffixGroup(Season $season, GameServerRegion $region): ?AffixGroup
    {
        try {
            return $this->getAffixGroupAt($season, Carbon::now(), $region);
        } catch (Exception $exception) {
            Log::error('Error getting current affix group', [
                'exception' => $exception,
                'region'    => $region->key,
            ]);

            throw $exception;
        }
    }

    public function getMostRelevantAffixGroup(DungeonRoute $dungeonRoute, GameServerRegion $region): ?AffixGroup
    {
        /** @var AffixGroup|null $result */
        $result = null;

        if ($dungeonRoute->dungeon->hasMappingVersionWithSeasons() && $dungeonRoute->affixes->isNotEmpty()) {
            $result = $dungeonRoute->affixes->first();

            $currentSeason     = $this->seasonService->getCurrentSeason($region);
            $currentAffixGroup = $currentSeason !== null ? $this->getCurrentAffixGroup($currentSeason, $region) : null;

            if ($currentAffixGroup !== null) {
                foreach ($dungeonRoute->affixes as $affixGroup) {
                    if ($affixGroup->id === $currentAffixGroup->id) {
                        $result = $affixGroup;
                        break;
                    }
                }
            }
        }

        return $result;
    }

    public function getDefaultAffixGroup(Season $season, GameServerRegion $region): ?AffixGroup
    {
        $affixGroups       = $season->getSelectableAffixGroups();
        $currentAffixGroup = $this->getCurrentAffixGroup($season, $region);

        return $affixGroups->firstWhere('id', $currentAffixGroup?->id) ?? $affixGroups->first();
    }

    /**
     * Get the affix group that will be active in the given region next week.
     *
     * @throws Exception
     */
    public function getNextAffixGroup(Season $season, GameServerRegion $region): ?AffixGroup
    {
        try {
            return $this->getAffixGroupAt($season, Carbon::now()->addDays(7), $region);
        } catch (Exception $exception) {
            Log::error('Error getting next affix group', [
                'exception' => $exception,
                'region'    => $region->key,
            ]);

            throw new Exception('Error getting next affix group');
        }
    }

    /**
     * @throws Exception
     */
    public function getPresetForAffixGroup(Season $season, AffixGroup $affixGroup, GameServerRegion $region): int
    {
        $startAffix = $this->getAffixGroupAt($season, $season->start($region), $region);

        $startIndex = $season->affixGroups->search(
            static fn(AffixGroup $g) => $startAffix !== null && $g->id === $startAffix->id,
        );
        $affixGroupIndex = $season->affixGroups->search(static fn(
            AffixGroup $affixGroupCandidate,
        ) => $affixGroupCandidate->id === $affixGroup->id);

        return $season->presets !== 0 ? ($startIndex + $affixGroupIndex % $season->affixGroups->count()) % $season->presets + 1 : 0;
    }

    /**
     * Get the current preset (if any) at a specific date.
     *
     * @return int The preset at the passed date.
     */
    public function getPresetAtDate(Season $season, Carbon $date, GameServerRegion $region): int
    {
        return $season->presets !== 0 ? $this->getWeeksSinceStartAt($season, $date, $region) % $season->presets : 0;
    }

    /**
     * Get a list of unique affixes found in this season.
     *
     * @return Collection<int, Affix>
     */
    public function getFeaturedAffixes(Season $season): Collection
    {
        return Affix::query()
            ->selectRaw('affixes.*')
            ->join('affix_group_couplings', 'affix_group_couplings.affix_id', '=', 'affixes.id')
            ->join('affix_groups', 'affix_groups.id', '=', 'affix_group_couplings.affix_group_id')
            ->where('affix_groups.season_id', $season->id)
            ->get()
            ->unique('id');
    }

    /**
     * Get the affix groups to display on the affix overview page for the given iteration offset.
     *
     * The list is anchored to a full affix iteration of the current season (all `affix_group_count` weeks),
     * plus one spillover week before and one after, so the previous and next week are always visible without
     * paging. As weeks pass, the current week walks through the iteration and resets when the next iteration
     * begins. Each row shows the authoritative affix for its date, so it matches the page's "current affix".
     *
     * @return Collection<int, array{date_start: Carbon, affix_group: AffixGroup}>
     * @throws Exception
     */
    public function getDisplayedAffixGroups(GameServerRegion $region, int $iterationOffset): Collection
    {
        $affixGroups = new Collection();

        $now           = Carbon::now();
        $currentSeason = $this->seasonService->findSeasonWithAffixGroupsAt($now, $region);

        if ($currentSeason === null || $currentSeason->affix_group_count <= 0) {
            return $affixGroups;
        }

        $count = $currentSeason->affix_group_count;
        // Stepped in UTC, like SeasonService::getSeasonWeeks(): in the region's timezone the reset moves an hour with DST
        $currentSeasonStart = $currentSeason->start($region)->setTimezone('UTC');

        $weeksSinceStart = (int)$currentSeasonStart->diffInWeeks($now, true);
        $iterationIndex  = intdiv($weeksSinceStart, $count) + $iterationOffset;
        $anchorWeek      = $iterationIndex * $count;

        // Show the full iteration, plus one week before and one week after for context.
        for ($week = $anchorWeek - 1; $week <= $anchorWeek + $count; $week++) {
            $date   = $currentSeasonStart->copy()->addWeeks($week);
            $season = $this->seasonService->findSeasonWithAffixGroupsAt($date, $region);

            if ($season === null || $season->affix_group_count <= 0) {
                continue;
            }

            $elapsedWeeks = (int)$season->start($region)->diffInWeeks($date, true);
            $index        = ($season->start_affix_group_index + $elapsedWeeks) % $season->affix_group_count;

            if ($index >= $season->affixGroups->count()) {
                continue;
            }

            $affixGroups->push([
                'date_start'  => $date->copy()->setTimezone($region->timezone),
                'affix_group' => $season->affixGroups[$index],
            ]);
        }

        return $affixGroups;
    }

    /**
     * @return Collection<int, WeeklyAffixGroup>
     * @throws Exception
     */
    public function getWeeklyAffixGroupsSinceStart(Season $season, GameServerRegion $region): Collection
    {
        $result = collect();

        // Stepped in UTC, like SeasonService::getSeasonWeeks(): in the region's timezone the reset moves an hour with DST
        $currentDate = $season->start($region)->setTimezone('UTC');
        $now         = Carbon::now();
        $seasonEnd   = $this->seasonService->getSeasonEnd($season, $region);
        $lastWeekEnd = $seasonEnd === null || $seasonEnd->greaterThan($now) ? $now : $seasonEnd;

        $week = 1;
        while ($currentDate->lt($lastWeekEnd)) {
            $affixGroup = $this->getAffixGroupAt($season, $currentDate, $region);

            if ($affixGroup !== null) {
                $result->push(
                    new WeeklyAffixGroup(
                        $affixGroup,
                        $week,
                        $currentDate->copy()->setTimezone($region->timezone),
                    ),
                );
            } else {
                break;
            }

            $currentDate->addWeek();
            $week++;
        }

        return $result;
    }
}
