<?php

namespace Tests\Feature\Controller\DungeonRouteController;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteUpgradeDraftServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
class DungeonRouteControllerUpgradeDraftTest extends PublicTestCase
{
    use ProvidesDungeon;

    /**
     * Every model created by a test, torn down newest first.
     *
     * @var array<int, Model>
     */
    private array $cleanup = [];

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        $this->cleanup[] = $user;

        return $user;
    }

    /**
     * Creates a route on a mapping version that is no longer its dungeon's current one, which is the
     * state that offers the author the Upgrade button.
     */
    private function createOutdatedRoute(User $owner): DungeonRoute
    {
        $dungeon        = $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true)[0];
        $mappingVersion = self::currentMappingVersion($dungeon);

        $newMappingVersion = MappingVersion::create([
            'game_version_id'                 => $mappingVersion->game_version_id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => $mappingVersion->version + 1000,
            'enemy_forces_required'           => $mappingVersion->enemy_forces_required,
            'enemy_forces_required_teeming'   => $mappingVersion->enemy_forces_required_teeming,
            'enemy_forces_shrouded'           => $mappingVersion->enemy_forces_shrouded,
            'enemy_forces_shrouded_zul_gamux' => $mappingVersion->enemy_forces_shrouded_zul_gamux,
            'timer_max_seconds'               => $mappingVersion->timer_max_seconds,
            'facade_enabled'                  => false,
        ]);
        $this->cleanup[] = $newMappingVersion;

        $route = DungeonRoute::factory()->create([
            'author_id'          => $owner->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
        ]);
        array_unshift($this->cleanup, $route);

        return $route;
    }

    /**
     * Satisfies the required-enemies invariant Apply enforces against a published original (mirroring
     * DungeonRoutePolicy::publish()) by killing every required enemy on the draft's mapping version.
     */
    private function killRequiredEnemiesOn(DungeonRoute $draft): void
    {
        $killZone = KillZone::create([
            'dungeon_route_id' => $draft->id,
            'floor_id'         => null,
            'color'            => '#00ff00',
            'index'            => 1,
        ]);

        $requiredEnemies = Enemy::query()
            ->where('mapping_version_id', $draft->mapping_version_id)
            ->where('required', true)
            ->get();

        foreach ($requiredEnemies as $requiredEnemy) {
            KillZoneEnemy::create([
                'kill_zone_id' => $killZone->id,
                'enemy_id'     => $requiredEnemy->id,
            ]);
        }
    }

    private function tearDownCleanup(): void
    {
        foreach ($this->cleanup as $model) {
            $model->refresh();
            $model->delete();
        }
        $this->cleanup = [];
    }

    #[Test]
    public function upgrade_givenGetRequest_createsNoDraft(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);

            // Act
            $this->actingAs($owner)->get(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert - a GET falls through to the read-only view-floor route, which takes "upgrade" for a floor index
            $this->assertSame('dungeonroute.view.floor', Route::currentRouteName());
            $this->assertSame(0, DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->count());
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function upgrade_givenOutdatedRoute_redirectsToDraftEditPage(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);

            // Act
            $response = $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $draft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();
            $response->assertRedirect(route('dungeonroute.edit', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function upgrade_givenRouteWithExistingDraft_redirectsToExistingDraft(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);

            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));
            $firstDraft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();

            // Act
            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route->refresh(),
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $this->assertSame(1, DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->count());
            $this->assertNotNull(DungeonRoute::find($firstDraft->id));
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function upgrade_givenDraftRoute_redirectsToDraftWithWarningInsteadOfThrowing(): void
    {
        try {
            // Arrange - a draft cannot itself have an upgrade draft (findOrCreateDraft() refuses this),
            // but the URL is not gated on is_upgrade_draft, only on edit rights - so a direct hit must
            // still land gracefully rather than 500
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);

            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));
            $draft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();

            // Act
            $response = $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertRedirect(route('dungeonroute.edit', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));
            $response->assertSessionHas('warning');
            $this->assertNotNull(DungeonRoute::find($draft->id), 'The draft itself must not be deleted or mutated');
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function applyUpgrade_givenDraft_redirectsToOriginalEditPage(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);
            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));
            $draft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();
            $this->killRequiredEnemiesOn($draft);

            // Act
            $response = $this->actingAs($owner)->post(route('dungeonroute.upgrade.apply', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $original = DungeonRoute::findOrFail($route->id);
            $response->assertRedirect(route('dungeonroute.edit', [
                'dungeon'      => $original->dungeon,
                'dungeonroute' => $original,
                'title'        => $original->getTitleSlug(),
            ]));
            $this->assertNull(DungeonRoute::find($draft->id), 'Apply deletes the draft');
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function applyUpgrade_givenDraftOfAnAiManagedRoute_handsTheOriginalOverToItsUser(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);
            DungeonRoute::query()->whereKey($route->id)->update([
                'ai_provider' => DungeonRouteAiProvider::Anthropic->value,
                'ai_managed'  => true,
            ]);
            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));
            $draft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();
            $this->killRequiredEnemiesOn($draft);

            // Act
            $response = $this->actingAs($owner)->post(route('dungeonroute.upgrade.apply', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertRedirect();
            $this->assertNull(DungeonRoute::find($draft->id), 'Apply deletes the draft');
            $original = DungeonRoute::findOrFail($route->id);
            $this->assertFalse($original->isManagedByAi());
            $this->assertSame(DungeonRouteAiProvider::Anthropic, $original->ai_provider);
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function applyUpgrade_givenDraftMissingRequiredEnemy_redirectsToDraftWithWarningAndDoesNotDeleteDraft(): void
    {
        $newMappingVersionId = null;

        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);
            DungeonRoute::query()->whereKey($route->id)->update([
                'ai_provider' => DungeonRouteAiProvider::Anthropic->value,
                'ai_managed'  => true,
            ]);
            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));
            $draft               = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();
            $newMappingVersionId = $draft->mapping_version_id;

            Enemy::create([
                'mapping_version_id' => $newMappingVersionId,
                'floor_id'           => $draft->dungeon->floors->firstOrFail()->id,
                'npc_id'             => null,
                'teeming'            => null,
                'required'           => true,
                'lat'                => 0,
                'lng'                => 0,
            ]);

            // Act
            $response = $this->actingAs($owner)->post(route('dungeonroute.upgrade.apply', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertRedirect(route('dungeonroute.edit', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));
            $response->assertSessionHas('warning');
            $this->assertNotNull(DungeonRoute::find($draft->id), 'A rejected Apply must not delete the draft');
            $this->assertSame(
                PublishedState::ALL[PublishedState::WORLD],
                DungeonRoute::findOrFail($route->id)->published_state_id,
                'A rejected Apply must not mutate the original',
            );
            $this->assertTrue(
                DungeonRoute::findOrFail($route->id)->isManagedByAi(),
                'A rejected Apply must not hand the original over to its user',
            );
        } finally {
            if ($newMappingVersionId !== null) {
                Enemy::query()->where('mapping_version_id', $newMappingVersionId)->delete();
            }
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function applyUpgrade_givenUnauthenticatedUser_returnsRedirectToLogin(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);
            // Deliberately NOT through the upgrade endpoint: actingAs() persists for the rest of the
            // test, which would leave this request authenticated after all
            $draft = app(DungeonRouteUpgradeDraftServiceInterface::class)->findOrCreateDraft($route);

            // Act
            $response = $this->post(route('dungeonroute.upgrade.apply', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertRedirect(route('login'));
            $this->assertNotNull(DungeonRoute::find($draft->id), 'The draft must survive an unauthenticated attempt');
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function discardUpgrade_givenDraft_redirectsToOriginalEditPage(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);
            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));
            $draft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();

            // Act
            $response = $this->actingAs($owner)->post(route('dungeonroute.upgrade.discard', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $original = DungeonRoute::findOrFail($route->id);
            $response->assertRedirect(route('dungeonroute.edit', [
                'dungeon'      => $original->dungeon,
                'dungeonroute' => $original,
                'title'        => $original->getTitleSlug(),
            ]));
            $this->assertNull(DungeonRoute::find($draft->id));
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function upgrade_givenNonOwner_returnsForbiddenAndCreatesNoDraft(): void
    {
        try {
            // Arrange
            $owner    = $this->createUser();
            $nonOwner = $this->createUser();
            $route    = $this->createOutdatedRoute($owner);

            // Act
            $response = $this->actingAs($nonOwner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertForbidden();
            $this->assertSame(0, DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->count());
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function applyUpgrade_givenNonOwner_returnsForbiddenAndKeepsDraft(): void
    {
        try {
            // Arrange
            $owner    = $this->createUser();
            $nonOwner = $this->createUser();
            $route    = $this->createOutdatedRoute($owner);
            $draft    = app(DungeonRouteUpgradeDraftServiceInterface::class)->findOrCreateDraft($route);
            $this->killRequiredEnemiesOn($draft);

            // Act
            $response = $this->actingAs($nonOwner)->post(route('dungeonroute.upgrade.apply', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertForbidden();
            $this->assertNotNull(DungeonRoute::find($draft->id), 'A forbidden Apply must not delete the draft');
            $this->assertSame(
                $route->mapping_version_id,
                DungeonRoute::findOrFail($route->id)->mapping_version_id,
                'A forbidden Apply must not move the original onto the new mapping version',
            );
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function applyUpgrade_givenJsonRequest_returnsTheOriginalsEditUrl(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);
            $draft = app(DungeonRouteUpgradeDraftServiceInterface::class)->findOrCreateDraft($route);
            $this->killRequiredEnemiesOn($draft);

            // Act
            $response = $this->actingAs($owner)->postJson(route('dungeonroute.upgrade.apply', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $original = DungeonRoute::findOrFail($route->id);
            $response->assertOk();
            $response->assertJson([
                'redirect_url' => route('dungeonroute.edit', [
                    'dungeon'      => $original->dungeon,
                    'dungeonroute' => $original,
                    'title'        => $original->getTitleSlug(),
                ]),
                'status' => __('controller.dungeonroute.flash.draft_applied'),
            ]);
            $this->assertNull(DungeonRoute::find($draft->id), 'Apply deletes the draft');
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function applyUpgrade_givenJsonRequestForDraftMissingRequiredEnemy_returnsWarningAndKeepsDraft(): void
    {
        $newMappingVersionId = null;

        try {
            // Arrange
            $owner               = $this->createUser();
            $route               = $this->createOutdatedRoute($owner);
            $draft               = app(DungeonRouteUpgradeDraftServiceInterface::class)->findOrCreateDraft($route);
            $newMappingVersionId = $draft->mapping_version_id;
            Enemy::create([
                'mapping_version_id' => $newMappingVersionId,
                'floor_id'           => $draft->dungeon->floors->firstOrFail()->id,
                'npc_id'             => null,
                'teeming'            => null,
                'required'           => true,
                'lat'                => 0,
                'lng'                => 0,
            ]);

            // Act
            $response = $this->actingAs($owner)->postJson(route('dungeonroute.upgrade.apply', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $response->assertJson([
                'warning' => __('policy.apply_draft_not_all_required_enemies_killed'),
            ]);
            $response->assertJsonMissingPath('status');
            $this->assertNotNull(DungeonRoute::find($draft->id), 'A rejected Apply must not delete the draft');
        } finally {
            if ($newMappingVersionId !== null) {
                Enemy::query()->where('mapping_version_id', $newMappingVersionId)->delete();
            }
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function discardUpgrade_givenNonOwner_returnsForbiddenAndKeepsDraft(): void
    {
        try {
            // Arrange
            $owner    = $this->createUser();
            $nonOwner = $this->createUser();
            $route    = $this->createOutdatedRoute($owner);
            $draft    = app(DungeonRouteUpgradeDraftServiceInterface::class)->findOrCreateDraft($route);

            // Act
            $response = $this->actingAs($nonOwner)->post(route('dungeonroute.upgrade.discard', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertForbidden();
            $this->assertNotNull(DungeonRoute::find($draft->id), 'A forbidden Discard must not delete the draft');
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function editFloor_givenUpgradeDraft_rendersTheWhatChangedModal(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);
            $this->actingAs($owner)->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));
            $draft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();
            // The upgrade's flash would otherwise survive into the next request and auto-open the modal
            $this->flushSession();

            // Act
            $response = $this->actingAs($owner)->followingRedirects()->get(route('dungeonroute.edit', [
                'dungeon'      => $draft->dungeon,
                'dungeonroute' => $draft,
                'title'        => $draft->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $response->assertSee('mapping_version_upgrade_diff_modal');
            // Landed on the draft directly rather than straight off Upgrade, so the modal waits to be opened
            $response->assertDontSee('{"id":"#mapping_version_upgrade_diff_modal"}', false);
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function editFloor_givenRouteThatIsNotAnUpgradeDraft_doesNotRenderTheWhatChangedModal(): void
    {
        try {
            // Arrange
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);

            // Act
            $response = $this->actingAs($owner)->followingRedirects()->get(route('dungeonroute.edit', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            $response->assertDontSee('mapping_version_upgrade_diff_modal');
        } finally {
            $this->tearDownCleanup();
        }
    }

    #[Test]
    public function editFloor_givenTheRedirectStraightAfterUpgrading_opensTheWhatChangedModalByItself(): void
    {
        try {
            // Arrange - the upgrade redirects to dungeonroute.edit, which redirects on to the floor URL, so the
            // flash that opens the modal has to survive a redirect it is not the target of
            $owner = $this->createUser();
            $route = $this->createOutdatedRoute($owner);

            $newMappingVersion = MappingVersion::query()
                ->where('dungeon_id', $route->dungeon_id)
                ->orderByDesc('version')
                ->firstOrFail();
            $requiredEnemy = Enemy::create([
                'mapping_version_id' => $newMappingVersion->id,
                'floor_id'           => $route->dungeon->floors()->where('facade', false)->value('id'),
                'npc_id'             => null,
                'teeming'            => null,
                'required'           => true,
                'lat'                => -100.0,
                'lng'                => 100.0,
            ]);
            array_unshift($this->cleanup, $requiredEnemy);

            // Act
            $response = $this->actingAs($owner)->followingRedirects()->post(route('dungeonroute.upgrade', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
            ]));

            // Assert
            $response->assertOk();
            // The options the 'modal/active' inline code is handed - i.e. this modal, opened on load
            $response->assertSee('{"id":"#mapping_version_upgrade_diff_modal"}', false);

            $draft = DungeonRoute::query()->where('upgrade_of_dungeon_route_id', $route->id)->firstOrFail();
            array_unshift($this->cleanup, $draft);
        } finally {
            $this->tearDownCleanup();
        }
    }
}
