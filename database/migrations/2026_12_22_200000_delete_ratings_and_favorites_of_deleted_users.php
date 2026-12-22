<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

return new class extends Migration {
    private const int CHUNK_SIZE = 500;

    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $this->rowsWithoutUser('dungeon_route_ratings')
            ->chunkById(self::CHUNK_SIZE, function (Collection $rows): void {
                // Together, so a run that stops halfway leaves no route behind with the rating of a deleted row
                DB::transaction(function () use ($rows): void {
                    DB::table('dungeon_route_ratings')->whereIn('id', $rows->pluck('id'))->delete();
                    $this->updateRouteRatings($rows->pluck('dungeon_route_id')->unique());
                }, 3);
            });

        $this->rowsWithoutUser('dungeon_route_favorites')
            ->chunkById(self::CHUNK_SIZE, static function (Collection $rows): void {
                DB::table('dungeon_route_favorites')->whereIn('id', $rows->pluck('id'))->delete();
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // The rows cannot be restored
    }

    private function rowsWithoutUser(string $table): Builder
    {
        return DB::table($table)
            ->select(['id', 'dungeon_route_id'])
            ->whereNotExists(static fn(Builder $query) => $query
                ->from('users')
                ->whereColumn('users.id', sprintf('%s.user_id', $table)));
    }

    /**
     * dungeonroute:updaterating skips a route without any rating left, so it cannot do this.
     *
     * @param Collection<int, int> $dungeonRouteIds
     */
    private function updateRouteRatings(Collection $dungeonRouteIds): void
    {
        $ratings = DB::table('dungeon_route_ratings')
            ->whereIn('dungeon_route_id', $dungeonRouteIds)
            ->groupBy('dungeon_route_id')
            ->selectRaw('dungeon_route_id, ROUND(AVG(rating), 2) AS average, COUNT(*) AS rating_count')
            ->get()
            ->keyBy('dungeon_route_id');

        foreach ($dungeonRouteIds as $dungeonRouteId) {
            DB::table('dungeon_routes')->where('id', $dungeonRouteId)->update([
                'rating'       => $ratings->get($dungeonRouteId)->average ?? 0,
                'rating_count' => $ratings->get($dungeonRouteId)->rating_count ?? 0,
            ]);
        }
    }
};
