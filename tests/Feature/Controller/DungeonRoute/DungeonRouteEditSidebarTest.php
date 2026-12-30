<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\User;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Covers issue #3704 - the route edit page must show the Blizzard/MDT floor-style (facade) toggle
 * whenever the route's mapping version supports it, mirroring the route view page's sidebar. The
 * admin mapping-version editor renders through the same `common.maps.controls.draw` partial but
 * must never show the toggle (per the issue's explicit scope), so that page is covered too.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteEditSidebarTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function editFloor_givenMappingVersionWithFacadeEnabled_rendersTheFacadeToggle(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $this->be($owner);

        [$dungeon, $mappingVersion] = $this->dungeonWithFacadeEnabled(true);
        $route                      = $this->createRoute($owner, $dungeon, $mappingVersion);

        try {
            // Act
            $response = $this->followingRedirects()->get($this->editUrl($route));

            // Assert
            $response->assertOk();
            $response->assertSee('map_controls_element_facade_toggle_btn', false);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function editFloor_givenMappingVersionWithFacadeDisabled_hidesTheFacadeToggle(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $this->be($owner);

        [$dungeon, $mappingVersion] = $this->dungeonWithFacadeEnabled(false);
        $route                      = $this->createRoute($owner, $dungeon, $mappingVersion);

        try {
            // Act
            $response = $this->followingRedirects()->get($this->editUrl($route));

            // Assert
            $response->assertOk();
            $response->assertDontSee('map_controls_element_facade_toggle_btn', false);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function editFloor_givenOwnRoute_showsTheClickShortcutsInTheTooltipAndTheEmptyPullList(): void
    {
        // Arrange
        $owner = User::factory()->create();
        $this->be($owner);

        [$dungeon, $mappingVersion] = $this->dungeonWithFacadeEnabled(true);
        $route                      = $this->createRoute($owner, $dungeon, $mappingVersion);

        try {
            // Act
            $response = $this->followingRedirects()->get($this->editUrl($route));

            // Assert
            $response->assertOk();
            $document  = HTMLDocument::createFromString((string)$response->getContent(), LIBXML_NOERROR);
            $shortcuts = $document->querySelector('#killzones_shortcuts');
            $noPulls   = $document->querySelector('#killzones_no_pulls_hints');
            $this->assertNotNull($shortcuts);
            $this->assertNotNull($noPulls);
            $tooltip = (string)$shortcuts->getAttribute('title');
            foreach (['click_enemy_hint', 'shift_click_enemy_hint', 'ctrl_click_enemy_hint'] as $key) {
                $hint = __(sprintf('view_common.maps.controls.pulls.%s', $key));
                $this->assertStringContainsString(sprintf('%s<br>', $hint), $tooltip);
                $this->assertStringContainsString($hint, (string)$noPulls->textContent);
            }
            $this->assertStringContainsString(sprintf('<br>%s', __('view_common.maps.controls.pulls.cycle_pulls_hotkey_title')), $tooltip);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function mapping_givenMappingVersionWithFacadeEnabled_hidesTheFacadeToggle(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must be admin (seed the DB).');

        // Switch to the admin user *before* resolving the dungeon's mapping version: it is resolved
        // against the acting user's game version (see Dungeon::getCurrentMappingVersion(null, null)), so resolving it
        // beforehand (as an unauthenticated visitor) could hand the request below a different,
        // possibly facade-disabled mapping version than the one just verified here.
        $this->be($admin);

        [$dungeon, $mappingVersion] = $this->dungeonWithFacadeEnabled(true);
        $floor                      = $dungeon->floors()->first();

        $this->assertTrue(
            (bool)$mappingVersion->facade_enabled,
            'Mapping version under test must be facade-enabled, otherwise this test proves nothing.',
        );
        $this->assertNotNull($floor, 'Dungeon used for this test must have at least one floor.');

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => $mappingVersion->id,
        ]));

        // Assert
        $response->assertOk();
        $response->assertDontSee('map_controls_element_facade_toggle_btn', false);
    }

    /**
     * Finds a seeded dungeon whose *current* mapping version matches the requested facade_enabled
     * state, along with that exact mapping version.
     *
     * Must be called after switching to the acting user (`$this->be(...)`): the mapping version is
     * resolved against the acting user's game version (see `Dungeon::getCurrentMappingVersion(null, null)`),
     * and the row returned here is the one the request
     * under test must end up using.
     *
     * Restricted to Mythic+ dungeons (`challenge_mode_id` not null) with a default floor: non-Mythic+
     * dungeons (e.g. Horrific Visions) aren't valid `DungeonRoute` targets, and `dungeonroute.edit`'s
     * redirect chain requires a default floor.
     *
     * @return array{0: Dungeon, 1: MappingVersion}
     */
    private function dungeonWithFacadeEnabled(bool $facadeEnabled): array
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled:       $facadeEnabled,
            challengeMode:       true,
            requireDefaultFloor: true,
        );

        return [$dungeon, $mappingVersion];
    }

    /**
     * A published, non-sandbox route owned by $owner, pinned to $mappingVersion. Sandbox routes
     * (which the factory creates by default) are editable by anyone, so expires_at must be null
     * here.
     */
    private function createRoute(User $owner, Dungeon $dungeon, MappingVersion $mappingVersion): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
    }

    private function editUrl(DungeonRoute $route): string
    {
        return route('dungeonroute.edit', [
            'dungeon'      => $route->dungeon,
            'dungeonroute' => $route,
            'title'        => $route->getTitleSlug(),
        ]);
    }
}
