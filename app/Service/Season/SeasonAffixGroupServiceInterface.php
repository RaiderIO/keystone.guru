<?php

namespace App\Service\Season;

use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\Dtos\WeeklyAffixGroup;
use Exception;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every nullable `$region` means the system default region when null, never the viewer's; callers serving a request
 * resolve the viewer's region and pass it in.
 */
interface SeasonAffixGroupServiceInterface
{
    /**
     * @throws Exception
     */
    public function getAffixGroupAt(Season $season, Carbon $date, ?GameServerRegion $region = null): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getAffixGroupIndexAt(Carbon $date, ?GameServerRegion $region = null, ?Expansion $expansion = null): ?int;

    public function getWeeksSinceStartAt(Season $season, Carbon $date, ?GameServerRegion $region = null): int;

    public function getAffixGroupIterations(Season $season, ?GameServerRegion $region = null): int;

    public function getAffixGroupIterationsAt(Season $season, Carbon $date, ?GameServerRegion $region = null): int;

    /**
     * @throws Exception
     */
    public function getCurrentAffixGroupInRegion(Season $season, GameServerRegion $region): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getNextAffixGroupInRegion(Season $season, ?GameServerRegion $region = null): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getCurrentAffixGroup(Season $season, ?GameServerRegion $region = null): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getNextAffixGroup(Season $season, ?GameServerRegion $region = null): ?AffixGroup;

    /**
     * @throws Exception
     */
    public function getPresetForAffixGroup(Season $season, AffixGroup $affixGroup, ?GameServerRegion $region = null): int;

    public function getPresetAtDate(Season $season, Carbon $date, ?GameServerRegion $region = null): int;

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
