<?php

namespace Tests\Feature\Database\Migrations;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteRating;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * MySQL commits every ALTER on its own, so each test removes its rows and puts the indexes back itself, without the
 * migration under test.
 */
#[Group('Migrations')]
#[Group('DungeonRouteRating')]
#[Group(Tier::FULL)]
final class AddUniqueIndexToDungeonRouteRatingsTableTest extends PublicTestCase
{
    private const string MIGRATION = 'migrations/2026_12_22_000000_add_unique_index_to_dungeon_route_ratings_table.php';

    private const string TABLE = 'dungeon_route_ratings';

    private const string UNIQUE_INDEX = 'dr_ratings_route_user_unique';

    private const string LOOKUP_INDEX = 'dungeon_route_ratings_dungeon_route_id_user_id_index';

    private const array INDEX_COLUMNS = ['dungeon_route_id', 'user_id'];

    private const int ROUTE_ID       = 999999901;
    private const int OTHER_ROUTE_ID = 999999902;

    private const int USER_ID        = 999999911;
    private const int SECOND_USER_ID = 999999912;
    private const int THIRD_USER_ID  = 999999913;

    #[Test]
    public function up_givenSeveralRowsPerRouteAndUser_keepsTheLowestIdOfEachPair(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $this->useOldIndexes();
            $different = $this->insertRating(self::ROUTE_ID, self::USER_ID, 5);
            $this->insertRating(self::ROUTE_ID, self::USER_ID, 9);
            $this->insertRating(self::ROUTE_ID, self::USER_ID, 3);
            $same = $this->insertRating(self::ROUTE_ID, self::SECOND_USER_ID, 6);
            $this->insertRating(self::ROUTE_ID, self::SECOND_USER_ID, 6);
            $single     = $this->insertRating(self::ROUTE_ID, self::THIRD_USER_ID, 4);
            $otherRoute = $this->insertRating(self::OTHER_ROUTE_ID, self::USER_ID, 8);

            // Act
            $migration->up();

            // Assert
            $this->assertEquals(
                [$different => 5, $same => 6, $single => 4, $otherRoute => 8],
                DB::table(self::TABLE)
                    ->whereIn('user_id', [self::USER_ID, self::SECOND_USER_ID, self::THIRD_USER_ID])
                    ->pluck('rating', 'id')
                    ->all(),
            );
            $this->assertMigratedIndexes();
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function up_givenARatingChangedWhileThePairHasTwoRows_keepsTheChangedRating(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);
        $pair      = ['dungeon_route_id' => self::ROUTE_ID, 'user_id' => self::USER_ID];

        try {
            $this->useOldIndexes();
            $this->insertRating(self::ROUTE_ID, self::USER_ID, 3);
            $this->insertRating(self::ROUTE_ID, self::USER_ID, 9);
            $dungeonRouteRating         = DungeonRouteRating::firstOrNew($pair);
            $dungeonRouteRating->rating = 6;
            $dungeonRouteRating->save();

            // Act
            $migration->up();

            // Assert
            $this->assertEquals(
                [$dungeonRouteRating->id => 6],
                DB::table(self::TABLE)->where($pair)->pluck('rating', 'id')->all(),
            );
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function up_givenARouteRatedBySeveralUsers_leavesTheRowsTheScheduledRecalculationNeeds(): void
    {
        // Arrange
        $migration    = require database_path(self::MIGRATION);
        $dungeonRoute = null;

        try {
            $this->useOldIndexes();
            $dungeonRoute = DungeonRoute::factory()->create(['rating' => 5, 'rating_count' => 4]);
            $this->insertRating($dungeonRoute->id, self::USER_ID, 1);
            $this->insertRating($dungeonRoute->id, self::USER_ID, 10);
            $this->insertRating($dungeonRoute->id, self::SECOND_USER_ID, 6);
            $this->insertRating($dungeonRoute->id, self::THIRD_USER_ID, 5);

            // Act
            $migration->up();
            $this->artisan('dungeonroute:updaterating')->assertSuccessful();

            // Assert
            $dungeonRoute->refresh();
            $this->assertEquals(4, $dungeonRoute->rating);
            $this->assertSame(3, $dungeonRoute->rating_count);
        } finally {
            $this->cleanUp();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function up_givenARowWrittenBeforeTheIndexIsBuilt_repeatsBothSteps(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);
        $writtenId = null;

        try {
            $this->useOldIndexes();
            $lowestId = $this->insertRating(self::ROUTE_ID, self::USER_ID, 3);
            $this->insertRating(self::ROUTE_ID, self::USER_ID, 9);

            DB::listen(function (QueryExecuted $query) use (&$writtenId): void {
                if ($writtenId === null && str_starts_with($query->sql, sprintf('delete from `%s`', self::TABLE))) {
                    $writtenId = 0;
                    $writtenId = $this->insertRating(self::ROUTE_ID, self::USER_ID, 7);
                }
            });

            // Act
            try {
                $migration->up();
            } catch (UniqueConstraintViolationException $e) {
                $this->fail(sprintf('The migration must repeat itself after: %s', $e->getMessage()));
            }

            // Assert
            $this->assertGreaterThan(0, $writtenId, 'The row must have been written during the migration');
            $this->assertSame([$lowestId], DB::table(self::TABLE)->where('dungeon_route_id', self::ROUTE_ID)->pluck('id')->all());
            $this->assertMigratedIndexes();
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function up_givenTheUniqueIndexExistsAlready_finishesTheRemainingStep(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            $this->addLookupIndex();

            // Act
            try {
                $migration->up();
                $migration->up();
            } catch (QueryException $e) {
                $this->fail(sprintf('The migration must be repeatable, got: %s', $e->getMessage()));
            }

            // Assert
            $this->assertMigratedIndexes();
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function down_givenTheMigratedSchema_restoresTheLookupIndex(): void
    {
        // Arrange
        $migration = require database_path(self::MIGRATION);

        try {
            // Act
            $migration->down();

            // Assert
            $this->assertFalse(Schema::hasIndex(self::TABLE, self::UNIQUE_INDEX));
            $this->assertTrue(Schema::hasIndex(self::TABLE, self::LOOKUP_INDEX));
            $this->assertFalse(Schema::hasIndex(self::TABLE, self::INDEX_COLUMNS, 'unique'));
        } finally {
            $this->cleanUp();
        }
    }

    #[Test]
    public function schema_givenASecondRowForTheSameRouteAndUser_refusesIt(): void
    {
        // Arrange
        $exception = null;

        try {
            $first = DungeonRouteRating::create(['dungeon_route_id' => self::ROUTE_ID, 'user_id' => self::USER_ID, 'rating' => 3]);

            // Act
            try {
                DungeonRouteRating::create(['dungeon_route_id' => self::ROUTE_ID, 'user_id' => self::USER_ID, 'rating' => 9]);
            } catch (UniqueConstraintViolationException $e) {
                $exception = $e;
            }

            // Assert
            $this->assertNotNull($exception, 'The second row must be refused');
            $this->assertStringContainsString(self::UNIQUE_INDEX, $exception->getMessage());
            $this->assertEquals(
                [$first->id => 3],
                DB::table(self::TABLE)->where('dungeon_route_id', self::ROUTE_ID)->pluck('rating', 'id')->all(),
            );
        } finally {
            $this->cleanUp();
        }
    }

    private function assertMigratedIndexes(): void
    {
        $this->assertTrue(Schema::hasIndex(self::TABLE, self::INDEX_COLUMNS, 'unique'), 'The unique index must exist');
        $this->assertFalse(Schema::hasIndex(self::TABLE, self::LOOKUP_INDEX), 'The lookup index must be gone');
    }

    private function insertRating(int $dungeonRouteId, int $userId, int $rating): int
    {
        return DB::table(self::TABLE)->insertGetId([
            'dungeon_route_id' => $dungeonRouteId,
            'user_id'          => $userId,
            'rating'           => $rating,
        ]);
    }

    private function useOldIndexes(): void
    {
        $this->addLookupIndex();

        if (Schema::hasIndex(self::TABLE, self::UNIQUE_INDEX)) {
            Schema::table(self::TABLE, static fn(Blueprint $table) => $table->dropUnique(self::UNIQUE_INDEX));
        }
    }

    private function addLookupIndex(): void
    {
        if (!Schema::hasIndex(self::TABLE, self::LOOKUP_INDEX)) {
            Schema::table(self::TABLE, static fn(Blueprint $table) => $table->index(self::INDEX_COLUMNS, self::LOOKUP_INDEX));
        }
    }

    private function cleanUp(): void
    {
        DB::table(self::TABLE)
            ->whereIn('user_id', [self::USER_ID, self::SECOND_USER_ID, self::THIRD_USER_ID])
            ->delete();

        if (!Schema::hasIndex(self::TABLE, self::UNIQUE_INDEX)) {
            Schema::table(self::TABLE, static fn(Blueprint $table) => $table->unique(self::INDEX_COLUMNS, self::UNIQUE_INDEX));
        }

        if (Schema::hasIndex(self::TABLE, self::LOOKUP_INDEX)) {
            Schema::table(self::TABLE, static fn(Blueprint $table) => $table->dropIndex(self::LOOKUP_INDEX));
        }
    }
}
