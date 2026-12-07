<?php

namespace App\Service\Expansion;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Every `$gameServerRegion` is required: callers serving a request pass the viewer's region, console commands and jobs
 * pass `GameServerRegion::getDefaultRegion()`.
 */
interface ExpansionServiceInterface
{
    public function getExpansionAt(Carbon $carbon, GameServerRegion $gameServerRegion): ?Expansion;

    public function getCurrentExpansion(GameServerRegion $gameServerRegion): Expansion;

    public function getNextExpansion(GameServerRegion $gameServerRegion): ?Expansion;

    /**
     * @param  SeasonAffixGroupServiceInterface $seasonAffixGroupService Required to prevent circular dependencies
     * @param  Expansion                        $expansion
     * @param  GameServerRegion                 $gameServerRegion
     * @return ExpansionData
     */
    public function getData(
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        Expansion                        $expansion,
        GameServerRegion                 $gameServerRegion,
    ): ExpansionData;

    public function getCurrentSeason(Expansion $expansion, GameServerRegion $gameServerRegion): ?Season;

    public function getNextSeason(Expansion $expansion, GameServerRegion $gameServerRegion): ?Season;

    /**
     * @return Collection<int, Dungeon>
     */
    public function getActiveDungeons(Expansion $expansion): Collection;

    public function getCurrentAffixGroup(Expansion $expansion, GameServerRegion $gameServerRegion): ?AffixGroup;

    public function getNextAffixGroup(Expansion $expansion, GameServerRegion $gameServerRegion): ?AffixGroup;

    /**
     * @return Collection<int, AffixGroup>
     */
    public function getCurrentSeasonAffixGroups(
        Expansion        $expansion,
        GameServerRegion $gameServerRegion,
    ): Collection;
}
