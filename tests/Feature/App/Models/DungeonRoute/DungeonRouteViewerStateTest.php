<?php

namespace Tests\Feature\App\Models\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\DungeonRoute\DungeonRouteRating;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Ownership, favorite and rating lookups answer for the user that is passed in, never for whoever
 * happens to be authenticated.
 */
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteViewerStateTest extends PublicTestCase
{
    private User $author;

    private User $viewer;

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->author       = User::factory()->create();
        $this->viewer       = User::factory()->create();
        $this->dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->author->id]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            if (isset($this->dungeonRoute)) {
                DungeonRouteFavorite::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
                DungeonRouteRating::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
                $this->dungeonRoute->delete();
            }

            if (isset($this->viewer)) {
                $this->viewer->delete();
            }

            if (isset($this->author)) {
                $this->author->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function isOwnedByUser_givenTheAuthor_returnsTrue(): void
    {
        // Act
        $result = $this->dungeonRoute->isOwnedByUser($this->author);

        // Assert
        $this->assertTrue($result);
    }

    #[Test]
    public function isOwnedByUser_givenNoUserWhileTheAuthorIsAuthenticated_returnsFalse(): void
    {
        // Arrange
        $this->actingAs($this->author);

        // Act
        $result = $this->dungeonRoute->isOwnedByUser(null);

        // Assert
        $this->assertFalse($result);
    }

    #[Test]
    public function isFavoritedByUser_givenTheUserWhoFavorited_returnsTrue(): void
    {
        // Arrange
        DungeonRouteFavorite::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $this->viewer->id,
        ]);

        // Act
        $result = $this->dungeonRoute->isFavoritedByUser($this->viewer);

        // Assert
        $this->assertTrue($result);
    }

    #[Test]
    public function isFavoritedByUser_givenAnotherUserWhileTheFavoritingUserIsAuthenticated_returnsFalse(): void
    {
        // Arrange
        DungeonRouteFavorite::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $this->viewer->id,
        ]);
        $this->actingAs($this->viewer);

        // Act
        $result = $this->dungeonRoute->isFavoritedByUser($this->author);

        // Assert
        $this->assertFalse($result);
    }

    #[Test]
    public function getRatingByUser_givenTheRaterWhileAnotherUserIsAuthenticated_returnsTheRatersRating(): void
    {
        // Arrange
        DungeonRouteRating::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $this->viewer->id,
            'rating'           => 7,
        ]);
        $this->actingAs($this->author);

        // Act
        $result = $this->dungeonRoute->getRatingByUser($this->viewer);

        // Assert
        $this->assertEquals(7.0, $result);
    }

    #[Test]
    public function getRatingByUser_givenNoUserWhileTheRaterIsAuthenticated_returnsNull(): void
    {
        // Arrange
        DungeonRouteRating::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $this->viewer->id,
            'rating'           => 7,
        ]);
        $this->actingAs($this->viewer);

        // Act
        $result = $this->dungeonRoute->getRatingByUser(null);

        // Assert
        $this->assertNull($result);
    }
}
