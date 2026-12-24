<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The migration sweeps both tables, not just the fixtures, so each test runs inside a transaction that is always
 * rolled back.
 */
#[Group('Migrations')]
#[Group('User')]
#[Group(Tier::FULL)]
final class DeleteRatingsAndFavoritesOfDeletedUsersTest extends PublicTestCase
{
    private const string MIGRATION = 'migrations/2026_12_22_200000_delete_ratings_and_favorites_of_deleted_users.php';

    private const int DELETED_USER_ID = 999999999;

    #[Test]
    public function up_givenRatingsOfDeletedUsers_deletesThemAndUpdatesTheRatingOfTheRoutes(): void
    {
        // Arrange
        DB::beginTransaction();

        try {
            $user           = User::factory()->create();
            $routeRated     = DungeonRoute::factory()->create(['author_id' => $user->id, 'rating' => 6, 'rating_count' => 2]);
            $routeUnrated   = DungeonRoute::factory()->create(['author_id' => $user->id, 'rating' => 2, 'rating_count' => 1]);
            $routeUntouched = DungeonRoute::factory()->create(['author_id' => $user->id, 'rating' => 3, 'rating_count' => 9]);
            $keptIds        = [
                $this->insertRating($routeRated->id, $user->id, 10),
                $this->insertRating($routeUntouched->id, $user->id, 5),
            ];
            $this->insertRating($routeRated->id, self::DELETED_USER_ID, 2);
            $this->insertRating($routeUnrated->id, self::DELETED_USER_ID, 2);
            $migration = require database_path(self::MIGRATION);

            // Act
            $migration->up();

            // Assert
            $this->assertSame($keptIds, DB::table('dungeon_route_ratings')
                ->whereIn('dungeon_route_id', [$routeRated->id, $routeUnrated->id, $routeUntouched->id])
                ->orderBy('id')
                ->pluck('id')
                ->all());
            $this->assertRouteRating(10, 1, $routeRated);
            $this->assertRouteRating(0, 0, $routeUnrated);
            $this->assertRouteRating(3, 9, $routeUntouched);
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function up_givenMoreRowsOfDeletedUsersThanOneChunk_deletesAllOfThem(): void
    {
        // Arrange
        DB::beginTransaction();

        try {
            $routeIds = range(900000001, 900000501);
            $rows     = array_map(static fn(int $routeId): array => ['dungeon_route_id' => $routeId, 'user_id' => self::DELETED_USER_ID], $routeIds);
            DB::table('dungeon_route_favorites')->insert($rows);
            DB::table('dungeon_route_ratings')->insert(array_map(static fn(array $row): array => [...$row, 'rating' => 5], $rows));
            $migration = require database_path(self::MIGRATION);

            // Act
            $migration->up();

            // Assert
            $this->assertSame(0, DB::table('dungeon_route_ratings')->where('user_id', self::DELETED_USER_ID)->count());
            $this->assertSame(0, DB::table('dungeon_route_favorites')->where('user_id', self::DELETED_USER_ID)->count());
        } finally {
            DB::rollBack();
        }
    }

    #[Test]
    public function up_givenAFavoriteOfAnExistingUser_keepsIt(): void
    {
        // Arrange
        DB::beginTransaction();

        try {
            $user      = User::factory()->create();
            $keptId    = DB::table('dungeon_route_favorites')->insertGetId(['dungeon_route_id' => 900000001, 'user_id' => $user->id]);
            $deletedId = DB::table('dungeon_route_favorites')->insertGetId(['dungeon_route_id' => 900000001, 'user_id' => self::DELETED_USER_ID]);
            $migration = require database_path(self::MIGRATION);

            // Act - twice, because it can be run again
            $migration->up();
            $migration->up();

            // Assert
            $this->assertSame([$keptId], DB::table('dungeon_route_favorites')->whereIn('id', [$keptId, $deletedId])->pluck('id')->all());
        } finally {
            DB::rollBack();
        }
    }

    private function insertRating(int $dungeonRouteId, int $userId, int $rating): int
    {
        return DB::table('dungeon_route_ratings')->insertGetId([
            'dungeon_route_id' => $dungeonRouteId,
            'user_id'          => $userId,
            'rating'           => $rating,
        ]);
    }

    private function assertRouteRating(float $rating, int $ratingCount, DungeonRoute $dungeonRoute): void
    {
        $dungeonRoute->refresh();

        $this->assertEqualsWithDelta($rating, $dungeonRoute->rating, 0.001);
        $this->assertSame($ratingCount, $dungeonRoute->rating_count);
    }
}
