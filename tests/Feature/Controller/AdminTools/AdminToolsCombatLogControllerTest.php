<?php

namespace Tests\Feature\Controller\AdminTools;

use App\Jobs\RegenerateCombatLogRoute;
use App\Models\CombatLog\ChallengeModeRun;
use App\Models\CombatLog\ChallengeModeRunData;
use App\Models\CombatLog\CombatLogRouteEnemyFailure;
use App\Models\CombatLog\CombatLogRouteEnemyResolution;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\GameServerRegion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Season;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Testing\Fakes\QueueFake;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('AdminTools')]
final class AdminToolsCombatLogControllerTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    /** @var array<int, int> */
    private array $createdDungeonRouteIds = [];

    /** @var array<int, int> */
    private array $createdEnemyFailureIds = [];

    /** @var array<int, int> */
    private array $createdEnemyResolutionIds = [];

    private ?MapFacadeStyle $originalAdminMapFacadeStyle = null;

    private ?int $originalAdminDungeonId = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The persisted preference on the user row is what the controller sees. The
        // default facade style collapses floors onto the facade floor, which makes floor
        // selection assertions non-deterministic depending on the dungeon picked below.
        // MapContextMappingVersionData memoises the enemy/floor payload through RemembersToFile, whose
        // tmp_file store is a file cache with a 24h TTL. phpunit.xml redirects it to /tmp/phpunit_cache but
        // never clears it, so without this the rendered map can come from a previous run's mapping data -
        // the one cache these tests inherit that CACHE_STORE=array does not cover
        Cache::store('tmp_file')->flush();

        $admin                             = User::findOrFail(1);
        $this->originalAdminMapFacadeStyle = $admin->map_facade_style;
        $admin->update(['map_facade_style' => MapFacadeStyle::SplitFloors]);

        // Dungeon::getUserOrDefaultDungeon(), used throughout this class and by the controllers
        // under test, resolves from the persisted `users.dungeon_id` column - shared, non-refreshed
        // test DB state that many other tests write. Pinning it here to a dungeon guaranteed to have
        // a second active non-facade floor (rather than reading whatever dungeon a prior test left
        // behind) is what makes `->where('facade', 0)->where('index', '!=', 1)->firstOrFail()` below
        // deterministic instead of order-dependent (#4389).
        $this->originalAdminDungeonId = $admin->dungeon_id;
        [$pinnedDungeon]              = $this->findDungeon(facadeEnabled: false, minActiveFloors: 2);
        $admin->update(['dungeon_id' => $pinnedDungeon->id]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            User::findOrFail(1)->update([
                'map_facade_style' => $this->originalAdminMapFacadeStyle,
                'dungeon_id'       => $this->originalAdminDungeonId,
            ]);
            ChallengeModeRunData::query()
                ->whereIn(
                    'challenge_mode_run_id',
                    ChallengeModeRun::query()->whereIn('dungeon_route_id', $this->createdDungeonRouteIds)->pluck('id'),
                )
                ->delete();
            ChallengeModeRun::query()->whereIn('dungeon_route_id', $this->createdDungeonRouteIds)->delete();
            DungeonRoute::query()->whereIn('id', $this->createdDungeonRouteIds)->delete();
            CombatLogRouteEnemyFailure::query()->whereIn('id', $this->createdEnemyFailureIds)->delete();
            CombatLogRouteEnemyResolution::query()->whereIn('id', $this->createdEnemyResolutionIds)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function combatLogRouteEnemyFailures_givenAdmin_redirectsToDefaultFloor(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::findOrFail(1)->map_facade_style)->first();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view'));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => $defaultFloor->index,
        ]));
    }

    #[Test]
    public function combatLogRouteEnemyFailures_givenAdmin_returnsOkAfterFollowingRedirect(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        // Act
        $response = $this->followingRedirects()->get(route('admin.tools.combatlog.route.enemy_failures.view'));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function combatLogRouteEnemyFailures_givenGuest_redirectsToLogin(): void
    {
        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view'));

        // Assert
        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function combatLogRouteEnemyFailures_givenDungeonIdOtherThanTheDungeonContext_redirectsToTheContextDungeon(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon      = Dungeon::getUserOrDefaultDungeon($admin);
        $otherDungeon = Dungeon::query()->where('id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view', ['dungeon_id' => $otherDungeon->id]));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_failures.view', ['dungeon_id' => $dungeon->id]));
    }

    #[Test]
    public function combatLogRouteEnemyFailures_givenMappingVersionOfOtherDungeon_returns404(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon             = Dungeon::getUserOrDefaultDungeon($admin);
        $otherMappingVersion = MappingVersion::query()->where('dungeon_id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view', [
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $otherMappingVersion->id,
        ]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function combatLogRouteEnemyFailures_givenMappingVersionId_rendersThatMappingVersionSelected(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon = Dungeon::getUserOrDefaultDungeon($admin);
        // Prefer a non-current mapping version so the assertion proves the parameter was honoured, not the default
        $mappingVersion = $dungeon->mappingVersions()->orderBy('version')->firstOrFail();

        // Act
        $response = $this->followingRedirects()->get(route('admin.tools.combatlog.route.enemy_failures.view', [
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]));

        // Assert
        $response->assertOk();
        $this->assertMatchesRegularExpression(
            sprintf('/<option value="%d"\s+selected="selected"\s*>/', $mappingVersion->id),
            $response->content(),
        );
    }

    /**
     * The sidebar writes its npc selection into the URL comma joined, so that is the shape a shared or refreshed
     * link arrives in - the page must take it rather than reject what it produced itself.
     */
    #[Test]
    public function combatLogRouteEnemyFailures_givenCommaJoinedNpcIds_keepsThemOnTheRedirect(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::findOrFail(1)->map_facade_style)->first();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view', ['npc_id' => '123,456']));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => $defaultFloor->index,
            'npc_id'     => '123,456',
        ]));
    }

    #[Test]
    public function combatLogRouteEnemyFailures_givenFailuresForUnmappedNpc_listsNpcFlaggedNotMapped(): void
    {
        $createdFailureIds = [];
        $npcEnemyForcesId  = null;

        try {
            // Arrange
            $admin = User::findOrFail(1);
            $this->be($admin);

            $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
            $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
            $mappedNpcIds   = $mappingVersion->enemies()->reorder('npc_id')->whereNotNull('npc_id')->distinct()->pluck('npc_id');
            /** @var Npc $unmappedNpc */
            $unmappedNpc = Npc::query()->whereNotIn('id', $mappedNpcIds)->firstOrFail();
            /** @var Floor $floor */
            $floor = $dungeon->floors()->where('facade', 0)->firstOrFail();

            // Once any npc of the mapping version is worth enemy forces, failures of npcs that are not are filtered
            // out (#4475). setUp() pins a shuffled dungeon, so without this row the outcome depends on the pick.
            $npcEnemyForcesId = NpcEnemyForces::query()->create([
                'mapping_version_id' => $mappingVersion->id,
                'npc_id'             => $unmappedNpc->id,
                'enemy_forces'       => 10,
            ])->id;

            // The rendered count covers every failure row for this (dungeon, mapping version, npc), not just
            // the one created below, so it is read rather than assumed to be 1 - a row left behind by an
            // aborted earlier run would otherwise make the expected string never appear
            $failureCountBefore = CombatLogRouteEnemyFailure::query()
                ->where('dungeon_id', $dungeon->id)
                ->where('mapping_version_id', $mappingVersion->id)
                ->where('npc_id', $unmappedNpc->id)
                ->count();

            $createdFailureIds[] = CombatLogRouteEnemyFailure::create([
                'dungeon_id'         => $dungeon->id,
                'floor_id'           => $floor->id,
                'mapping_version_id' => $mappingVersion->id,
                'npc_id'             => $unmappedNpc->id,
                'lat'                => -50.0,
                'lng'                => 100.0,
            ])->id;

            // Act
            $response = $this->followingRedirects()->get(route('admin.tools.combatlog.route.enemy_failures.view', [
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
            ]));

            // Assert — the unmapped npc is offered in the filter, with its count and the not-mapped flag
            $response->assertOk();
            $response->assertSee(sprintf(
                '(%d) — %d ⚠ %s',
                $unmappedNpc->id,
                $failureCountBefore + 1,
                __('view_common.maps.controls.combatlogrouteenemyfailures.not_mapped'),
            ));
        } finally {
            CombatLogRouteEnemyFailure::query()->whereIn('id', $createdFailureIds)->delete();

            if ($npcEnemyForcesId !== null) {
                NpcEnemyForces::query()->whereKey($npcEnemyForcesId)->delete();
            }
        }
    }

    #[Test]
    public function combatLogRouteEnemyFailuresFloor_givenValidFloorIndex_returnsOkForThatFloor(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $floor */
        $floor = $dungeon->floors()->where('facade', 0)->where('index', '!=', 1)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => $floor->index,
        ]));

        // Assert
        $response->assertOk();
        $response->assertViewHas('floor', static fn(Floor $viewedFloor): bool => $viewedFloor->id === $floor->id);
    }

    #[Test]
    public function combatLogRouteEnemyFailuresFloor_givenNonExistentFloorIndex_redirectsToDefaultFloor(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::findOrFail(1)->map_facade_style)->first();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => 999999,
        ]));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => $defaultFloor->index,
        ]));
    }

    #[Test]
    public function combatLogRouteEnemyFailuresFloor_givenNonNumericFloorIndex_behavesAsFloorIndexOne(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        // Act - a non-numeric floorIndex is treated exactly like an explicit "1", per the same
        // `!is_numeric($floorIndex)` fallback used by DungeonExploreController/DungeonRouteController
        $expectedResponse = $this->get(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => 1,
        ]));
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => 'not-a-number',
        ]));

        // Assert
        $this->assertContains($expectedResponse->getStatusCode(), [200, 302]);
        $response->assertStatus($expectedResponse->getStatusCode());
        if ($expectedResponse->isRedirect()) {
            $response->assertRedirect($expectedResponse->headers->get('Location'));
        }
    }

    #[Test]
    public function combatLogRouteEnemyFailuresFloor_givenGuest_redirectsToLogin(): void
    {
        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex' => 1,
        ]));

        // Assert
        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function combatLogRouteEnemyFailuresFloor_givenDungeonIdOtherThanTheDungeonContext_redirectsToTheContextDungeon(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon      = Dungeon::getUserOrDefaultDungeon($admin);
        $otherDungeon = Dungeon::query()->where('id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view.floor', ['floorIndex' => 1, 'dungeon_id' => $otherDungeon->id]));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_failures.view', ['dungeon_id' => $dungeon->id]));
    }

    #[Test]
    public function combatLogRouteEnemyFailuresFloor_givenMappingVersionOfOtherDungeon_returns404(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon             = Dungeon::getUserOrDefaultDungeon($admin);
        $otherMappingVersion = MappingVersion::query()->where('dungeon_id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_failures.view.floor', [
            'floorIndex'         => 1,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $otherMappingVersion->id,
        ]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenAdmin_redirectsToDefaultFloor(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::findOrFail(1)->map_facade_style)->first();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view'));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => $defaultFloor->index,
        ]));
    }

    /**
     * The sidebar's own filters mean nothing to this controller, but the redirect to the default floor is what a
     * shared link hits first - dropping them there would land the reader on the page with the defaults, looking at
     * something other than what the link was meant to show.
     */
    #[Test]
    public function combatLogRouteEnemyResolutions_givenSidebarFilters_keepsThemOnTheRedirect(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::findOrFail(1)->map_facade_style)->first();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view', [
            'metric'       => 'max',
            'min_distance' => 45,
        ]));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex'   => $defaultFloor->index,
            'metric'       => 'max',
            'min_distance' => 45,
        ]));
    }

    /**
     * The sidebar writes its npc selection into the URL comma joined, so that is the shape a shared or refreshed
     * link arrives in - the page must take it rather than reject what it produced itself.
     */
    #[Test]
    public function combatLogRouteEnemyResolutions_givenCommaJoinedNpcIds_keepsThemOnTheRedirect(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::findOrFail(1)->map_facade_style)->first();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view', ['npc_id' => '123,456']));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => $defaultFloor->index,
            'npc_id'     => '123,456',
        ]));
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenUnknownMetric_returnsValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view', ['metric' => 'sideways']));

        // Assert
        $response->assertSessionHasErrors('metric');
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenAdmin_returnsOkAfterFollowingRedirect(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        // Act
        $response = $this->followingRedirects()->get(route('admin.tools.combatlog.route.enemy_resolutions.view'));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenGuest_redirectsToLogin(): void
    {
        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view'));

        // Assert
        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $nonAdmin = User::factory()->create();

        try {
            $this->be($nonAdmin);

            // Act
            $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view'));

            // Assert
            $response->assertForbidden();
        } finally {
            $nonAdmin->delete();
        }
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenDungeonIdOtherThanTheDungeonContext_redirectsToTheContextDungeon(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon      = Dungeon::getUserOrDefaultDungeon($admin);
        $otherDungeon = Dungeon::query()->where('id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view', ['dungeon_id' => $otherDungeon->id]));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_resolutions.view', ['dungeon_id' => $dungeon->id]));
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenMappingVersionOfOtherDungeon_returns404(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon             = Dungeon::getUserOrDefaultDungeon($admin);
        $otherMappingVersion = MappingVersion::query()->where('dungeon_id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view', [
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $otherMappingVersion->id,
        ]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenMappingVersionId_rendersThatMappingVersionSelected(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon = Dungeon::getUserOrDefaultDungeon($admin);
        // Prefer a non-current mapping version so the assertion proves the parameter was honoured, not the default
        $mappingVersion = $dungeon->mappingVersions()->orderBy('version')->firstOrFail();

        // Act
        $response = $this->followingRedirects()->get(route('admin.tools.combatlog.route.enemy_resolutions.view', [
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]));

        // Assert
        $response->assertOk();
        $this->assertMatchesRegularExpression(
            sprintf('/<option value="%d"\s+selected="selected"\s*>/', $mappingVersion->id),
            $response->content(),
        );
    }

    #[Test]
    public function combatLogRouteEnemyResolutions_givenResolutionsForNpc_listsNpcWithItsResolutionCount(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Npc $npc */
        $npc = Npc::query()->firstOrFail();

        // The rendered count covers every resolution row for this (dungeon, mapping version, npc), not just the one
        // created below, so it is read rather than assumed to be 1 - a row left behind by an aborted earlier run
        // would otherwise make the expected string never appear
        $resolutionCountBefore = CombatLogRouteEnemyResolution::query()
            ->where('dungeon_id', $dungeon->id)
            ->where('mapping_version_id', $mappingVersion->id)
            ->where('npc_id', $npc->id)
            ->count();

        $this->createEnemyResolutionForDungeon($dungeon, $npc->id);

        // Act
        $response = $this->followingRedirects()->get(route('admin.tools.combatlog.route.enemy_resolutions.view', [
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]));

        // Assert - the npc is offered in the filter, with its recorded match count
        $response->assertOk();
        $response->assertSee(sprintf('(%d) — %s', $npc->id, number_format($resolutionCountBefore + 1)));
    }

    #[Test]
    public function combatLogRouteEnemyResolutionsFloor_givenValidFloorIndex_returnsOkForThatFloor(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon = Dungeon::getUserOrDefaultDungeon($admin);
        /** @var Floor $floor */
        $floor = $dungeon->floors()->where('facade', 0)->where('index', '!=', 1)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => $floor->index,
        ]));

        // Assert
        $response->assertOk();
        $response->assertViewHas('floor', static fn(Floor $viewedFloor): bool => $viewedFloor->id === $floor->id);
    }

    #[Test]
    public function combatLogRouteEnemyResolutionsFloor_givenNonExistentFloorIndex_redirectsToDefaultFloor(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon        = Dungeon::getUserOrDefaultDungeon($admin);
        $mappingVersion = $dungeon->getCurrentMappingVersionOrFail(null, $admin);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::findOrFail(1)->map_facade_style)->first();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => 999999,
        ]));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => $defaultFloor->index,
        ]));
    }

    #[Test]
    public function combatLogRouteEnemyResolutionsFloor_givenNonNumericFloorIndex_behavesAsFloorIndexOne(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        // Act - a non-numeric floorIndex is treated exactly like an explicit "1", per the same
        // `!is_numeric($floorIndex)` fallback used by DungeonExploreController/DungeonRouteController
        $expectedResponse = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => 1,
        ]));
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => 'not-a-number',
        ]));

        // Assert
        $this->assertContains($expectedResponse->getStatusCode(), [200, 302]);
        $response->assertStatus($expectedResponse->getStatusCode());
        if ($expectedResponse->isRedirect()) {
            $response->assertRedirect($expectedResponse->headers->get('Location'));
        }
    }

    #[Test]
    public function combatLogRouteEnemyResolutionsFloor_givenGuest_redirectsToLogin(): void
    {
        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex' => 1,
        ]));

        // Assert
        $response->assertRedirect(route('login'));
    }

    #[Test]
    public function combatLogRouteEnemyResolutionsFloor_givenNonAdmin_returnsForbidden(): void
    {
        // Arrange
        $nonAdmin = User::factory()->create();

        try {
            $this->be($nonAdmin);

            // Act
            $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
                'floorIndex' => 1,
            ]));

            // Assert
            $response->assertForbidden();
        } finally {
            $nonAdmin->delete();
        }
    }

    #[Test]
    public function combatLogRouteEnemyResolutionsFloor_givenDungeonIdOtherThanTheDungeonContext_redirectsToTheContextDungeon(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon      = Dungeon::getUserOrDefaultDungeon($admin);
        $otherDungeon = Dungeon::query()->where('id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', ['floorIndex' => 1, 'dungeon_id' => $otherDungeon->id]));

        // Assert
        $response->assertRedirect(route('admin.tools.combatlog.route.enemy_resolutions.view', ['dungeon_id' => $dungeon->id]));
    }

    #[Test]
    public function combatLogRouteEnemyResolutionsFloor_givenMappingVersionOfOtherDungeon_returns404(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->be($admin);

        $dungeon             = Dungeon::getUserOrDefaultDungeon($admin);
        $otherMappingVersion = MappingVersion::query()->where('dungeon_id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.tools.combatlog.route.enemy_resolutions.view.floor', [
            'floorIndex'         => 1,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $otherMappingVersion->id,
        ]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function getEnemyResolutions_givenAdmin_returnsDungeonRoutesKey(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true);

        // Act
        $response = $this->getJson(
            route('ajax.admin.combatlogroute.enemy_resolutions', ['dungeon_id' => $dungeon->id, 'mapping_version_id' => $mappingVersion->id]),
            ['X-Requested-With' => 'XMLHttpRequest'],
        );

        // Assert
        $response->assertOk();
        $response->assertJsonStructure(['data', 'data_type', 'weight_max', 'resolution_count', 'drawn_count', 'metric', 'min_samples', 'grid_size_x', 'grid_size_y', 'dungeon_routes']);
    }

    #[Test]
    public function getEnemyFailures_givenAdmin_returnsDungeonRoutesKey(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true);

        // Act
        $response = $this->getJson(
            route('ajax.admin.combatlogroute.enemy_failures', ['dungeon_id' => $dungeon->id, 'mapping_version_id' => $mappingVersion->id]),
            ['X-Requested-With' => 'XMLHttpRequest'],
        );

        // Assert
        $response->assertOk();
        $response->assertJsonStructure(['data', 'data_type', 'weight_max', 'failure_count', 'grid_size_x', 'grid_size_y', 'dungeon_routes']);
    }

    #[Test]
    public function combatlogregenerate_givenAdmin_returnsOk(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));

        // Act
        $response = $this->get(route('admin.tools.combatlog.regenerate.view'));

        // Assert
        $response->assertOk();
        $response->assertViewHas('seasons', static fn(array $seasons): bool => $seasons[''] === __('view_admin.tools.combatlog.regenerate.season_any') &&
            count($seasons) === Season::query()->count() + 1);
        $response->assertViewHas('periods', static fn(array $periods): bool => $periods !== []);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenSingleDungeon_dispatchesOnlyThatDungeonsRoutes(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        $queue = Queue::fake();

        [$season, $dungeons] = $this->findSeasonWithDungeons();

        $includedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id);
        $excludedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 1), $season->id);

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
        ]);

        // Assert
        $response->assertOk();

        $dispatchedDungeonRouteIds = $this->getDispatchedDungeonRouteIds($queue);
        $this->assertContains($includedDungeonRoute->id, $dispatchedDungeonRouteIds);
        $this->assertNotContains($excludedDungeonRoute->id, $dispatchedDungeonRouteIds);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenSeasonDungeonSelection_dispatchesEveryDungeonOfThatSeason(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        $queue = Queue::fake();

        [$season, $dungeons] = $this->findSeasonWithDungeons();

        $firstDungeonRoute  = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id);
        $secondDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 1), $season->id);

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => sprintf('season-%d', $season->id),
        ]);

        // Assert
        $response->assertOk();

        $dispatchedDungeonRouteIds = $this->getDispatchedDungeonRouteIds($queue);
        $this->assertContains($firstDungeonRoute->id, $dispatchedDungeonRouteIds);
        $this->assertContains($secondDungeonRoute->id, $dispatchedDungeonRouteIds);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenSeasonId_dispatchesOnlyRoutesCreatedInThatSeason(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        $queue = Queue::fake();

        [$season, $dungeons] = $this->findSeasonWithDungeons();
        $otherSeason         = Season::query()->where('id', '!=', $season->id)->orderByDesc('id')->firstOrFail();

        $includedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id);
        $excludedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $otherSeason->id);

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
            'season_id'  => $season->id,
        ]);

        // Assert
        $response->assertOk();

        $dispatchedDungeonRouteIds = $this->getDispatchedDungeonRouteIds($queue);
        $this->assertContains($includedDungeonRoute->id, $dispatchedDungeonRouteIds);
        $this->assertNotContains($excludedDungeonRoute->id, $dispatchedDungeonRouteIds);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenPeriods_dispatchesOnlyRoutesRunInThoseWeeks(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        $queue = Queue::fake();

        [$season, $periods, $dungeons] = $this->findSeasonWithWeeklyPeriods();

        $includedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id, $periods->firstOrFail());
        $excludedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id, self::itemAt($periods, 1));

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
            'periods'    => [$periods->first()],
        ]);

        // Assert
        $response->assertOk();

        $dispatchedDungeonRouteIds = $this->getDispatchedDungeonRouteIds($queue);
        $this->assertContains($includedDungeonRoute->id, $dispatchedDungeonRouteIds);
        $this->assertNotContains($excludedDungeonRoute->id, $dispatchedDungeonRouteIds);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenPeriodsAndRunWithoutPostBody_doesNotDispatchThatRun(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        $queue = Queue::fake();

        [$season, $periods, $dungeons] = $this->findSeasonWithWeeklyPeriods();

        $prunedDungeonRoute   = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id);
        $includedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id, $periods->firstOrFail());

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
            'periods'    => [$periods->first()],
        ]);

        // Assert
        $response->assertOk();

        $dispatchedDungeonRouteIds = $this->getDispatchedDungeonRouteIds($queue);
        $this->assertContains($includedDungeonRoute->id, $dispatchedDungeonRouteIds);
        $this->assertNotContains($prunedDungeonRoute->id, $dispatchedDungeonRouteIds);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenNoPeriods_dispatchesRunsOfEveryWeek(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        $queue = Queue::fake();

        [$season, $periods, $dungeons] = $this->findSeasonWithWeeklyPeriods();

        $firstDungeonRoute  = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id, $periods->firstOrFail());
        $secondDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id, self::itemAt($periods, 1));

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
        ]);

        // Assert
        $response->assertOk();

        $dispatchedDungeonRouteIds = $this->getDispatchedDungeonRouteIds($queue);
        $this->assertContains($firstDungeonRoute->id, $dispatchedDungeonRouteIds);
        $this->assertContains($secondDungeonRoute->id, $dispatchedDungeonRouteIds);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenPeriodOutsideSelectedSeason_returnsValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        [$season, $periods, $dungeons] = $this->findSeasonWithWeeklyPeriods();

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
            'season_id'  => $season->id,
            'periods'    => [$periods->max() + 1],
        ]);

        // Assert
        $response->assertSessionHasErrors('periods');
    }

    #[Test]
    public function combatlogregeneratesubmit_givenPeriodInsideSelectedSeason_passesValidation(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        [$season, $periods, $dungeons] = $this->findSeasonWithWeeklyPeriods();

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
            'season_id'  => $season->id,
            'periods'    => [$periods->first()],
        ]);

        // Assert
        $response->assertSessionHasNoErrors();
        $response->assertOk();
    }

    /**
     * The week select and its validation resolve the acting user's own region. Every seeded season currently
     * yields the same period numbers for eu as for us, so this covers the resolution path rather than a
     * difference in the numbers themselves - a period valid in one region must not be rejected in the other.
     */
    #[Test]
    public function combatlogregeneratesubmit_givenAdminWithNonDefaultRegion_usesThatRegionsWeeks(): void
    {
        // Arrange
        $region = GameServerRegion::query()->where('key', GameServerRegion::EUROPE)->firstOrFail();
        $admin  = User::findOrFail(1);
        User::query()->whereKey($admin->id)->update(['game_server_region_id' => $region->id]);

        try {
            $this->be(User::findOrFail(1));
            $queue = Queue::fake();

            [$season, $periods, $dungeons] = $this->findSeasonWithWeeklyPeriods($region);

            $includedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id, $periods->firstOrFail());
            $excludedDungeonRoute = $this->createDungeonRouteWithChallengeModeRun(self::itemAt($dungeons, 0), $season->id, self::itemAt($periods, 1));

            // Act
            $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
                'dungeon_id' => self::itemAt($dungeons, 0)->id,
                'season_id'  => $season->id,
                'periods'    => [$periods->first()],
            ]);

            // Assert
            $response->assertSessionHasNoErrors();
            $response->assertOk();

            $dispatchedDungeonRouteIds = $this->getDispatchedDungeonRouteIds($queue);
            $this->assertContains($includedDungeonRoute->id, $dispatchedDungeonRouteIds);
            $this->assertNotContains($excludedDungeonRoute->id, $dispatchedDungeonRouteIds);
        } finally {
            User::query()->whereKey($admin->id)->update(['game_server_region_id' => $admin->game_server_region_id]);
        }
    }

    #[Test]
    public function combatlogregenerate_givenAdminWithNonDefaultRegion_returnsOk(): void
    {
        // Arrange
        $region = GameServerRegion::query()->where('key', GameServerRegion::EUROPE)->firstOrFail();
        $admin  = User::findOrFail(1);
        User::query()->whereKey($admin->id)->update(['game_server_region_id' => $region->id]);

        try {
            $this->be(User::findOrFail(1));

            // Act
            $response = $this->get(route('admin.tools.combatlog.regenerate.view'));

            // Assert
            $response->assertOk();
        } finally {
            User::query()->whereKey($admin->id)->update(['game_server_region_id' => $admin->game_server_region_id]);
        }
    }

    #[Test]
    public function combatlogregeneratesubmit_givenNonNumericPeriod_returnsValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        [, $dungeons] = $this->findSeasonWithDungeons();

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
            'periods'    => ['not-a-period'],
        ]);

        // Assert
        $response->assertSessionHasErrors('periods.0');
    }

    #[Test]
    public function combatlogregeneratesubmit_givenUnknownSeasonId_returnsValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => -1,
            'season_id'  => 999999,
        ]);

        // Assert
        $response->assertSessionHasErrors('season_id');
        Queue::assertNotPushed(RegenerateCombatLogRoute::class);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenUnknownDungeonId_returnsValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => 999999,
        ]);

        // Assert
        $response->assertSessionHasErrors('dungeon_id');
        Queue::assertNotPushed(RegenerateCombatLogRoute::class);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenUnknownSeasonInDungeonSelection_returnsValidationError(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => 'season-999999',
        ]);

        // Assert
        $response->assertSessionHasErrors('dungeon_id');
        Queue::assertNotPushed(RegenerateCombatLogRoute::class);
    }

    #[Test]
    public function combatlogregeneratesubmit_givenDeleteEnemyFailuresUnchecked_leavesFailuresUntouched(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        [$season, $dungeons] = $this->findSeasonWithDungeons();
        $failure             = $this->createEnemyFailureForDungeon(self::itemAt($dungeons, 0));

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id' => self::itemAt($dungeons, 0)->id,
        ]);

        // Assert
        $response->assertOk();
        $this->assertTrue(CombatLogRouteEnemyFailure::query()->whereKey($failure->id)->exists());
    }

    #[Test]
    public function combatlogregeneratesubmit_givenDeleteEnemyFailuresCheckedWithSingleDungeon_deletesOnlyThatDungeonsFailures(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        [$season, $dungeons] = $this->findSeasonWithDungeons();
        $includedFailure     = $this->createEnemyFailureForDungeon(self::itemAt($dungeons, 0));
        $excludedFailure     = $this->createEnemyFailureForDungeon(self::itemAt($dungeons, 1));

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id'            => self::itemAt($dungeons, 0)->id,
            'delete_enemy_failures' => 1,
        ]);

        // Assert
        $response->assertOk();
        $this->assertFalse(CombatLogRouteEnemyFailure::query()->whereKey($includedFailure->id)->exists());
        $this->assertTrue(CombatLogRouteEnemyFailure::query()->whereKey($excludedFailure->id)->exists());
    }

    #[Test]
    public function combatlogregeneratesubmit_givenDeleteEnemyFailuresCheckedWithAllDungeons_deletesFailuresForEveryDungeon(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        [$season, $dungeons] = $this->findSeasonWithDungeons();
        $firstFailure        = $this->createEnemyFailureForDungeon(self::itemAt($dungeons, 0));
        $secondFailure       = $this->createEnemyFailureForDungeon(self::itemAt($dungeons, 1));

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id'            => '-1',
            'delete_enemy_failures' => 1,
        ]);

        // Assert
        $response->assertOk();
        $this->assertFalse(CombatLogRouteEnemyFailure::query()->whereKey($firstFailure->id)->exists());
        $this->assertFalse(CombatLogRouteEnemyFailure::query()->whereKey($secondFailure->id)->exists());
    }

    #[Test]
    public function combatlogregeneratesubmit_givenDeleteEnemyFailuresCheckedWithSeasonDungeonSelection_deletesOnlyThatSeasonsDungeonsFailures(): void
    {
        // Arrange
        $this->be(User::findOrFail(1));
        Queue::fake();

        [$season, $dungeons] = $this->findSeasonWithDungeons();
        // A dungeon of our own is outside every season, which is what proves the scoping
        $otherDungeon = $this->createDungeon();

        $includedFailure = $this->createEnemyFailureForDungeon(self::itemAt($dungeons, 0));
        $excludedFailure = $this->createEnemyFailureForDungeon($otherDungeon);

        // Act
        $response = $this->post(route('admin.tools.combatlog.regenerate.submit'), [
            'dungeon_id'            => sprintf('season-%d', $season->id),
            'delete_enemy_failures' => 1,
        ]);

        // Assert
        $response->assertOk();
        $this->assertFalse(CombatLogRouteEnemyFailure::query()->whereKey($includedFailure->id)->exists());
        $this->assertTrue(CombatLogRouteEnemyFailure::query()->whereKey($excludedFailure->id)->exists());
    }

    /**
     * A season that has at least two dungeons which can hold a dungeon route, together with those dungeons.
     *
     * @return array{0: Season, 1: Collection<int, Dungeon>}
     */
    private function findSeasonWithDungeons(): array
    {
        /** @var Collection<int, Season> $seasons */
        $seasons = Season::with(['dungeons'])->orderByDesc('id')->get();

        foreach ($seasons as $season) {
            $dungeons = $season->dungeons
                ->filter(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null)
                ->values();

            if ($dungeons->count() >= 2) {
                return [$season, $dungeons];
            }
        }

        $this->fail('Unable to find a season with at least two dungeons to create dungeon routes for!');
    }

    /**
     * @param int|null $period The leaderboard period to store in the run's post body - null creates no run data
     *                         at all, mimicking a run whose post body was pruned.
     */
    private function createDungeonRouteWithChallengeModeRun(Dungeon $dungeon, int $seasonId, ?int $period = null): DungeonRoute
    {
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => self::currentMappingVersion($dungeon)->id,
            'season_id'          => $seasonId,
        ]);

        $this->createdDungeonRouteIds[] = $dungeonRoute->id;

        $challengeModeRun = ChallengeModeRun::create([
            'dungeon_id'       => $dungeon->id,
            'dungeon_route_id' => $dungeonRoute->id,
            'level'            => 10,
            'success'          => 1,
            'total_time_ms'    => 1000,
            'duplicate'        => 0,
        ]);

        if ($period !== null) {
            ChallengeModeRunData::create([
                'challenge_mode_run_id' => $challengeModeRun->id,
                'run_id'                => sprintf('run-%d', $challengeModeRun->id),
                'correlation_id'        => sprintf('correlation-%d', $challengeModeRun->id),
                'post_body'             => json_encode(['metadata' => ['period' => $period]]),
                'processed'             => 0,
            ]);
        }

        return $dungeonRoute;
    }

    /**
     * A season that has at least two weeks behind it, together with the leaderboard periods of those weeks as
     * counted from $region's weekly reset - the default region when none is given.
     *
     * @return array{0: Season, 1: Collection<int, int>, 2: Collection<int, Dungeon>}
     */
    private function findSeasonWithWeeklyPeriods(?GameServerRegion $region = null): array
    {
        $seasonService = app(SeasonServiceInterface::class);
        $region ??= GameServerRegion::query()->where('key', GameServerRegion::DEFAULT_REGION)->firstOrFail();

        /** @var Collection<int, Season> $seasons */
        $seasons = Season::with(['dungeons'])->orderByDesc('start')->get();

        foreach ($seasons as $season) {
            $dungeons = $season->dungeons
                ->filter(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersion(null, null) !== null)
                ->values();

            $periods = $seasonService->getSeasonWeeks($season, $region)->pluck('period')->values();

            if ($dungeons->isNotEmpty() && $periods->count() >= 2) {
                return [$season, $periods, $dungeons];
            }
        }

        $this->fail('Unable to find a season with at least two weeks and a dungeon to create dungeon routes for!');
    }

    private function createEnemyFailureForDungeon(Dungeon $dungeon): CombatLogRouteEnemyFailure
    {
        $mappingVersion = self::currentMappingVersion($dungeon);
        /** @var Floor $floor */
        $floor = $dungeon->floors()->where('facade', 0)->firstOrFail();
        /** @var Npc $npc */
        $npc = Npc::query()->firstOrFail();

        $failure = CombatLogRouteEnemyFailure::create([
            'dungeon_id'         => $dungeon->id,
            'floor_id'           => $floor->id,
            'mapping_version_id' => $mappingVersion->id,
            'npc_id'             => $npc->id,
            'lat'                => -50.0,
            'lng'                => 100.0,
        ]);

        $this->createdEnemyFailureIds[] = $failure->id;

        return $failure;
    }

    private function createEnemyResolutionForDungeon(Dungeon $dungeon, ?int $npcId = null): CombatLogRouteEnemyResolution
    {
        $mappingVersion = self::currentMappingVersion($dungeon);
        /** @var Floor $floor */
        $floor = $dungeon->floors()->where('facade', 0)->firstOrFail();

        $resolution = CombatLogRouteEnemyResolution::create([
            'dungeon_id'         => $dungeon->id,
            'floor_id'           => $floor->id,
            'mapping_version_id' => $mappingVersion->id,
            'npc_id'             => $npcId,
            // enemy_id is NOT NULL but carries no foreign key - any enemy the row claims to have resolved to does
            'enemy_id'          => 1,
            'lat'               => -50.0,
            'lng'               => 100.0,
            'enemy_lat'         => -49.0,
            'enemy_lng'         => 101.0,
            'distance'          => 60.0,
            'weighted_distance' => 60.0,
        ]);

        $this->createdEnemyResolutionIds[] = $resolution->id;

        return $resolution;
    }

    /**
     * The dungeon route ids of every RegenerateCombatLogRoute job that was pushed onto the faked queue.
     *
     * @return array<int, int>
     */
    private function getDispatchedDungeonRouteIds(QueueFake $queue): array
    {
        return $queue->pushed(RegenerateCombatLogRoute::class)
            ->map(static function (RegenerateCombatLogRoute $job): int {
                $property = new ReflectionProperty($job, 'dungeonRouteId');

                return (int)$property->getValue($job);
            })
            ->toArray();
    }
}
