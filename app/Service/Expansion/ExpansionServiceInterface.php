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
 * Every nullable `$gameServerRegion` means the system default region when null, never the viewer's; callers serving a
 * request resolve the viewer's region and pass it in.
 */
interface ExpansionServiceInterface
{
    public function getExpansionAt(Carbon $carbon, ?GameServerRegion $gameServerRegion = null): ?Expansion;

    public function getCurrentExpansion(?GameServerRegion $gameServerRegion = null): Expansion;

    public function getNextExpansion(?GameServerRegion $gameServerRegion = null): ?Expansion;

    /**
     * @param  SeasonAffixGroupServiceInterface $seasonAffixGroupService Required to prevent circular dependencies
     * @param  Expansion                        $expansion
     * @param  GameServerRegion|null            $gameServerRegion
     * @return ExpansionData
     */
    public function getData(
        SeasonAffixGroupServiceInterface $seasonAffixGroupService,
        Expansion                        $expansion,
        ?GameServerRegion                $gameServerRegion = null,
    ): ExpansionData;

    public function getCurrentSeason(Expansion $expansion, ?GameServerRegion $gameServerRegion = null): ?Season;

    public function getNextSeason(Expansion $expansion, ?GameServerRegion $gameServerRegion = null): ?Season;

    /**
     * @return Collection<int, Dungeon>
     */
    public function getActiveDungeons(Expansion $expansion): Collection;

    public function getCurrentAffixGroup(Expansion $expansion, ?GameServerRegion $gameServerRegion = null): ?AffixGroup;

    public function getNextAffixGroup(Expansion $expansion, ?GameServerRegion $gameServerRegion = null): ?AffixGroup;

    /**
     * @return Collection<int, AffixGroup>
     */
    public function getCurrentSeasonAffixGroups(
        Expansion         $expansion,
        ?GameServerRegion $gameServerRegion = null,
    ): Collection;
}
