<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    private const string TABLE = 'dungeon_route_ratings';

    private const string UNIQUE_INDEX = 'dr_ratings_route_user_unique';

    private const string LOOKUP_INDEX = 'dungeon_route_ratings_dungeon_route_id_user_id_index';

    private const int MAX_ATTEMPTS = 5;

    private const int DELETE_CHUNK_SIZE = 1000;

    /**
     * Run the migrations.
     *
     * dungeonroute:updaterating recalculates the rating of every rated route each fifteen minutes, so the routes are
     * not updated here.
     */
    public function up(): void
    {
        // MySQL commits every ALTER on its own, so each step checks whether an earlier run already did it
        if (!Schema::hasIndex(self::TABLE, self::UNIQUE_INDEX)) {
            $this->addUniqueIndex();
        }

        // The unique index covers the same columns in the same order
        if (Schema::hasIndex(self::TABLE, self::LOOKUP_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropIndex(self::LOOKUP_INDEX);
            });
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (!Schema::hasIndex(self::TABLE, self::LOOKUP_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->index(['dungeon_route_id', 'user_id'], self::LOOKUP_INDEX);
            });
        }

        if (Schema::hasIndex(self::TABLE, self::UNIQUE_INDEX)) {
            Schema::table(self::TABLE, function (Blueprint $table) {
                $table->dropUnique(self::UNIQUE_INDEX);
            });
        }
    }

    /**
     * The table stays writable while the index is built, and a row written meanwhile can fail the build with a
     * duplicate key error. The build then leaves no index behind, so both steps can be repeated.
     */
    private function addUniqueIndex(): void
    {
        for ($attempt = 1; ; $attempt++) {
            $this->keepLowestIdPerRouteAndUser();

            try {
                Schema::table(self::TABLE, function (Blueprint $table) {
                    $table->unique(['dungeon_route_id', 'user_id'], self::UNIQUE_INDEX);
                });

                return;
            } catch (UniqueConstraintViolationException $e) {
                if ($attempt === self::MAX_ATTEMPTS) {
                    throw $e;
                }
            }
        }
    }

    /**
     * The lowest id is the row the application reads and changes when a user has more than one for a route.
     *
     * Selects the ids first: a DELETE joined on the grouped table would lock every row it reads.
     */
    private function keepLowestIdPerRouteAndUser(): void
    {
        $lowestIds = DB::table(self::TABLE)
            ->select(['dungeon_route_id', 'user_id'])
            ->selectRaw('MIN(id) AS lowest_id')
            ->groupBy('dungeon_route_id', 'user_id')
            ->havingRaw('COUNT(*) > 1');

        DB::table(self::TABLE, 'ratings')
            ->joinSub($lowestIds, 'lowest', static function ($join) {
                $join->on('lowest.dungeon_route_id', '=', 'ratings.dungeon_route_id')
                    ->on('lowest.user_id', '=', 'ratings.user_id')
                    ->on('lowest.lowest_id', '<', 'ratings.id');
            })
            ->pluck('ratings.id')
            ->chunk(self::DELETE_CHUNK_SIZE)
            ->each(static fn($ids) => DB::table(self::TABLE)->whereIn('id', $ids)->delete());
    }
};
