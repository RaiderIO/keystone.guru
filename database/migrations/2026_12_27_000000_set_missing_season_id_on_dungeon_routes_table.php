<?php

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\SeasonDungeon;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Collection;

return new class extends Migration {
    private const int CHUNK_SIZE = 1000;

    /**
     * Gives a route without a season the season of its affix groups, when they all belong to one season and that season
     * contains the route's dungeon. Any other route has no unambiguous season and is left alone.
     */
    public function up(): void
    {
        $dungeonIdsBySeasonId = SeasonDungeon::query()
            ->get(['season_id', 'dungeon_id'])
            ->groupBy('season_id')
            ->map(static fn(Collection $seasonDungeons): Collection => $seasonDungeons->pluck('dungeon_id'));

        DungeonRoute::query()
            ->select('id')
            ->whereNull('season_id')
            ->whereHas('affixGroups')
            ->toBase()
            // By id: setting season_id takes rows out of this query, so an offset would skip the rows that move up
            ->chunkById(self::CHUNK_SIZE, function (Collection $dungeonRoutes) use ($dungeonIdsBySeasonId): void {
                foreach ($this->getDungeonRouteIdsBySeasonId($dungeonRoutes->pluck('id')) as $seasonId => $dungeonRouteIds) {
                    DungeonRoute::query()
                        ->whereIn('id', $dungeonRouteIds)
                        ->whereIn('dungeon_id', $dungeonIdsBySeasonId->get($seasonId, collect()))
                        // Someone may have saved the route since it was read
                        ->whereNull('season_id')
                        // The base query leaves updated_at alone
                        ->toBase()
                        ->update(['season_id' => $seasonId]);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Nothing records which routes were filled in, so they keep their season
    }

    /**
     * @param  Collection<int, int>                                  $dungeonRouteIds
     * @return Collection<int|string, Collection<int|string, mixed>> Only the routes whose affix groups all belong to one season.
     */
    private function getDungeonRouteIdsBySeasonId(Collection $dungeonRouteIds): Collection
    {
        return DungeonRouteAffixGroup::query()
            ->join('affix_groups', 'affix_groups.id', '=', 'dungeon_route_affix_groups.affix_group_id')
            ->whereIn('dungeon_route_affix_groups.dungeon_route_id', $dungeonRouteIds)
            ->groupBy('dungeon_route_affix_groups.dungeon_route_id')
            ->havingRaw('COUNT(DISTINCT affix_groups.season_id) = 1')
            ->selectRaw('dungeon_route_affix_groups.dungeon_route_id, MIN(affix_groups.season_id) AS season_id')
            ->toBase()
            ->get()
            ->groupBy('season_id')
            ->map(static fn(Collection $rows): Collection => $rows->pluck('dungeon_route_id'));
    }
};
