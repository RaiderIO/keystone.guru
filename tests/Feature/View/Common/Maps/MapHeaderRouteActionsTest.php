<?php

namespace Tests\Feature\View\Common\Maps;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\Response;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The route header keeps one accent action visible next to Route settings; every other action sits in the "More"
 * menu.
 */
#[Group('View')]
#[Group(Tier::FULL)]
final class MapHeaderRouteActionsTest extends PublicTestCase
{
    use ProvidesDungeon;

    private const string DESKTOP_ACTIONS_START = 'col-auto d-none d-lg-flex align-items-center gap-2 ms-2';
    private const string DESKTOP_ACTIONS_END   = 'col-auto d-lg-none';
    private const string COPY_MDT_STRING       = 'id="copy_mdt_string_button"';
    private const string MORE_BUTTON           = 'id="route_actions_more_button"';

    #[Test]
    public function edit_givenOwner_rendersCopyMdtStringAsTheOnlyAccentAction(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute(['author_id' => $owner->id]);

        try {
            // Act
            $response = $this->actingAs($owner)->followingRedirects()->get($this->routeUrl('dungeonroute.edit', $route));

            // Assert
            $response->assertOk();
            $actions = $this->desktopActions($response);
            $this->assertSame(1, substr_count($actions, 'btn-success'));
            $this->assertStringContainsString(self::COPY_MDT_STRING, $actions);
            $this->assertStringContainsString('class="btn btn-success btn-sm copy_mdt_string_button"', $actions);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function edit_givenOwner_rendersRouteSettingsAndMovesTheOtherActionsIntoTheMoreMenu(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $route = $this->createRoute(['author_id' => $owner->id]);

        try {
            // Act
            $response = $this->actingAs($owner)->followingRedirects()->get($this->routeUrl('dungeonroute.edit', $route));

            // Assert
            $response->assertOk();
            $actions = $this->desktopActions($response);
            $this->assertStringContainsString('id="edit_route_settings_button" class="btn btn-primary btn-sm"', $actions);
            $this->assertStringContainsString(self::MORE_BUTTON, $actions);
            $menu = Str::after($actions, self::MORE_BUTTON);
            foreach (['#share_modal', '#simulate_modal', '#start_live_session_modal', '#mdt_import_overwrite_modal'] as $modal) {
                $this->assertSame(
                    1,
                    substr_count($actions, sprintf('data-bs-target="%s"', $modal)),
                    sprintf('%s is offered more than once', $modal),
                );
                $this->assertStringContainsString(
                    sprintf('class="dropdown-item" href="#" data-bs-toggle="modal" data-bs-target="%s"', $modal),
                    $menu,
                );
            }
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    /**
     * Claiming the sandbox route is what matters there, so Copy MDT string steps down to a default button.
     */
    #[Test]
    public function edit_givenSandboxRouteAndLoggedInUser_rendersSaveToProfileAsTheOnlyAccentAction(): void
    {
        // Arrange
        $user  = User::factory()->create();
        $route = $this->createRoute(['author_id' => -1, 'expires_at' => Carbon::now()->addDay()]);

        try {
            // Act
            $response = $this->actingAs($user)->followingRedirects()->get($this->routeUrl('dungeonroute.edit', $route));

            // Assert
            $response->assertOk();
            $actions = $this->desktopActions($response);
            $this->assertSame(1, substr_count($actions, 'btn-success'));
            $this->assertStringContainsString('<button type="submit" class="btn btn-success btn-sm">', $actions);
            $this->assertStringContainsString('class="btn btn-primary btn-sm copy_mdt_string_button"', $actions);
        } finally {
            $route->delete();
            $user->delete();
        }
    }

    #[Test]
    public function liveSession_givenRunningSession_doesNotOfferStartingAnotherOne(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $owner->addRole(Role::ROLE_USER);
        $route       = $this->createRoute(['author_id' => $owner->id]);
        $liveSession = LiveSession::factory()->create(['dungeon_route_id' => $route->id, 'user_id' => $owner->id]);

        try {
            // Act
            $response = $this->actingAs($owner)->followingRedirects()->get(route('dungeonroute.livesession.view', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
                'liveSession'  => $liveSession,
            ]));

            // Assert
            $response->assertOk();
            $actions = $this->desktopActions($response);
            $this->assertStringContainsString('id="stop_live_session"', $actions);
            $this->assertStringContainsString('data-bs-target="#simulate_modal"', $actions);
            $response->assertDontSee('data-bs-target="#start_live_session_modal"', false);
        } finally {
            $liveSession->delete();
            $route->delete();
            $owner->delete();
        }
    }

    /**
     * The header's desktop button row, without the mobile overflow menu that repeats its actions.
     *
     * @param TestResponse<Response> $response
     */
    private function desktopActions(TestResponse $response): string
    {
        $html = (string)$response->getContent();
        $this->assertStringContainsString(self::DESKTOP_ACTIONS_START, $html, 'The header renders no desktop action row');

        $actions = Str::after($html, self::DESKTOP_ACTIONS_START);
        $this->assertStringContainsString(self::DESKTOP_ACTIONS_END, $actions, 'The header renders no mobile action menu');

        return Str::before($actions, self::DESKTOP_ACTIONS_END);
    }

    /**
     * A route in an active, MDT-supported dungeon, published unless the attributes say otherwise.
     *
     * @param array<string, mixed> $attributes
     */
    private function createRoute(array $attributes): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled:       false,
            dungeonActive:       true,
            requireDefaultFloor: true,
            resolve:             static fn(Dungeon $dungeon) => $dungeon->mdt_supported ? true : null,
        );

        return DungeonRoute::factory()->create(array_merge([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ], $attributes));
    }

    private function routeUrl(string $routeName, DungeonRoute $route): string
    {
        return route($routeName, [
            'dungeon'      => $route->dungeon,
            'dungeonroute' => $route,
            'title'        => $route->getTitleSlug(),
        ]);
    }
}
