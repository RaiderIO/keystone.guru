<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Covers the map sidebar's authorization-driven controls, which moved from direct model calls
 * ($dungeonroute->mayUserEdit(Auth::user()), ->isOwnedByUser()) to @can/@cannot directives.
 * Rendering the real Blade is the only way to catch a directive typo or an inverted condition.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteViewSidebarTest extends PublicTestCase
{
    #[Test]
    public function view_givenOwner_rendersTheEditButton(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);

        try {
            $this->be($owner);

            // Act
            $response = $this->followingRedirects()->get($this->viewUrl($route));

            // Assert
            $response->assertOk();
            $response->assertSee(route('dungeonroute.edit', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]), false);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function view_givenAnyRoute_showsThePullKeysWithoutTheClickShortcuts(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);

        try {
            $this->be($owner);

            // Act
            $response = $this->followingRedirects()->get($this->viewUrl($route));

            // Assert
            $response->assertOk();
            $response->assertSee(__('view_common.maps.controls.pulls.cycle_pulls_hotkey_title'));
            $response->assertDontSee(__('view_common.maps.controls.pulls.shift_click_enemy_hint'));
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function view_givenNonOwner_hidesTheEditButton(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $nonOwner = User::factory()->create();
        $route    = $this->createRoute($owner);

        try {
            $this->be($nonOwner);

            // Act
            $response = $this->followingRedirects()->get($this->viewUrl($route));

            // Assert
            $response->assertOk();
            $response->assertDontSee(route('dungeonroute.edit', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]), false);
        } finally {
            $route->delete();
            $owner->delete();
            $nonOwner->delete();
        }
    }

    #[Test]
    public function view_givenOwner_showsTheCannotRateOwnRouteNotice(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute($owner);

        try {
            $this->be($owner);

            // Act
            $response = $this->followingRedirects()->get($this->viewUrl($route));

            // Assert
            $response->assertOk();
            $response->assertSee(__('view_common.maps.controls.elements.rating.unable_to_rate_own_route'));
            $ratingDropdown = $this->ratingDropdownHtml((string)$response->getContent());
            $this->assertStringContainsString(e(__('view_common.maps.controls.elements.rating.unable_to_rate_own_route')), $ratingDropdown);
            $this->assertStringNotContainsString(e(__('view_common.maps.controls.elements.rating.your_rating')), $ratingDropdown);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function view_givenNonOwner_showsTheRatingOptions(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $nonOwner = User::factory()->create();
        $route    = $this->createRoute($owner);

        try {
            $this->be($nonOwner);

            // Act
            $response = $this->followingRedirects()->get($this->viewUrl($route));

            // Assert
            $response->assertOk();
            $response->assertDontSee(__('view_common.maps.controls.elements.rating.unable_to_rate_own_route'));
            $response->assertSee(__('view_common.maps.controls.elements.rating.your_rating'));
        } finally {
            $route->delete();
            $owner->delete();
            $nonOwner->delete();
        }
    }

    /**
     * The header's live-session notice repeats the rating notice's text, so the rating dropdown is asserted on by itself.
     */
    private function ratingDropdownHtml(string $content): string
    {
        $start = strpos($content, 'id="map_rating_dropdown"');
        $this->assertNotFalse($start, 'The page must render the rating dropdown.');

        $end = strpos($content, '</div>', $start);
        $this->assertNotFalse($end);

        return substr($content, $start, $end - $start);
    }

    /**
     * A published, non-sandbox route owned by $owner. Sandbox routes (which the factory creates by
     * default) are editable by anyone, so expires_at must be null here. The view page is public, so
     * plain factory users suffice - no role is needed to reach it.
     */
    private function createRoute(User $owner): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }

    /**
     * dungeonroute.view always redirects to the default floor, so tests follow redirects.
     */
    private function viewUrl(DungeonRoute $route): string
    {
        return route('dungeonroute.view', [
            'dungeon'      => $route->dungeon,
            'dungeonroute' => $route,
            'title'        => $route->getTitleSlug(),
        ]);
    }
}
