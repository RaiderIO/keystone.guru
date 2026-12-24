<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\DungeonRoute\DungeonRouteRating;
use App\Models\PageView;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The route view page shows the favorite, the rating and records the page view of the user making the request.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteViewViewerStateTest extends PublicTestCase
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
        $this->dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $this->author->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            if (isset($this->dungeonRoute)) {
                DungeonRouteFavorite::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
                DungeonRouteRating::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
                PageView::query()
                    ->where('model_class', DungeonRoute::class)
                    ->where('model_id', $this->dungeonRoute->id)
                    ->delete();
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
    public function view_givenAUserWhoFavoritedTheRoute_rendersTheRouteAsFavorited(): void
    {
        // Arrange
        DungeonRouteFavorite::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $this->viewer->id,
        ]);
        $this->be($this->viewer);

        // Act
        $response = $this->followingRedirects()->get($this->viewUrl());

        // Assert
        $response->assertOk();
        $this->assertMatchesRegularExpression(
            '/<input[^>]*name="favorite"[^>]*value="1"/',
            (string)$response->getContent(),
        );
    }

    #[Test]
    public function view_givenAUserWhoRatedTheRoute_preselectsTheirRating(): void
    {
        // Arrange
        DungeonRouteRating::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $this->viewer->id,
            'rating'           => 7,
        ]);
        $this->be($this->viewer);

        // Act
        $response = $this->followingRedirects()->get($this->viewUrl());

        // Assert
        $response->assertOk();
        $content = (string)$response->getContent();
        $this->assertMatchesRegularExpression('/<option\s+value="7"\s+selected>/', $content);
        $this->assertStringContainsString('<i class="fas fa-star"></i>', $this->ratingButtonHtml($content));
    }

    #[Test]
    public function view_givenAUser_tracksThePageViewForThatUser(): void
    {
        // Arrange
        $this->be($this->viewer);

        // Act
        $response = $this->followingRedirects()->get($this->viewUrl());

        // Assert
        $response->assertOk();
        $this->assertSame(
            [$this->viewer->id],
            PageView::query()
                ->where('model_class', DungeonRoute::class)
                ->where('model_id', $this->dungeonRoute->id)
                ->pluck('user_id')
                ->all(),
        );
    }

    /**
     * The favorite toggle in the header also renders a "fas fa-star", so the rating button is asserted on by itself.
     */
    private function ratingButtonHtml(string $content): string
    {
        $start = strpos($content, '<!-- Rating -->');
        $this->assertNotFalse($start, 'The page must render the rating element.');

        $end = strpos($content, 'id="map_rating_dropdown"', $start);
        $this->assertNotFalse($end);

        return substr($content, $start, $end - $start);
    }

    /**
     * dungeonroute.view always redirects to the default floor, so tests follow redirects.
     */
    private function viewUrl(): string
    {
        return route('dungeonroute.view', [
            'dungeon'      => $this->dungeonRoute->dungeon,
            'dungeonroute' => $this->dungeonRoute,
            'title'        => $this->dungeonRoute->getTitleSlug(),
        ]);
    }
}
