<?php

namespace Tests\Feature\Controller\Ajax;

use App\Events\Models\KillZone\KillZoneChangedEvent;
use App\Events\Models\KillZone\KillZoneDeletedEvent;
use App\Http\Requests\KillZone\AjaxKillZoneFormRequest;
use App\Http\Requests\KillZone\AjaxKillZoneMassFormRequest;
use App\Logic\Structs\LatLng;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\Spell\Spell;
use App\Models\User;
use App\Service\Coordinates\CoordinatesService;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Exception;
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Controller\DungeonRouteTestBase;
use Tests\Feature\Traits\ProvidesDungeon;

#[Group('Controller')]
#[Group('KillZone')]
final class AjaxKillZoneControllerTest extends DungeonRouteTestBase
{
    use ProvidesDungeon;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        // Replace with a non-facade dungeon route so KillZonePathService doesn't fail
        // on facade floor-switch markers when calculateForRoute is called.
        $this->dungeonRoute->delete();
        $this->dungeonRoute = $this->createNonFacadeDungeonRouteWithEnemies();
        // MySQL can recycle IDs after a restart, leaving orphaned kill_zones rows from a previous
        // test run attached to this newly created route ID. Delete them to start from a clean state.
        $this->dungeonRoute->killZones()->delete();
    }

    #[Test]
    public function storeAll_givenExistingKillZoneId_shouldUpdateKillZone(): void
    {
        // Arrange
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    [
                        'id'    => $killZone->id,
                        'color' => '#ff0000',
                        'index' => 1,
                    ],
                ],
            ]);

            // Assert
            $response->assertOk();
            $this->assertDatabaseHas('kill_zones', ['id' => $killZone->id, 'color' => '#ff0000']);
        } finally {
            $killZone->delete();
        }
    }

    #[Test]
    public function storeAll_givenNewKillZone_shouldCreateKillZone(): void
    {
        // Act
        $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
            'killzones' => [
                [
                    'color' => '#00ff00',
                    'index' => 1,
                ],
            ],
        ]);

        // Assert
        $response->assertOk();
        $this->assertEquals(1, $this->dungeonRoute->killZones()->count());
    }

    #[Test]
    public function storeAll_givenNonexistentKillZoneId_savesTheOtherPullsAndCreatesNothing(): void
    {
        // Arrange - an id no kill zone has, as a client that lost the race against a concurrent
        // delete would still submit
        $clientSuppliedId = 2_000_000_000;
        $this->assertNull(KillZone::find($clientSuppliedId));
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    [
                        'id'    => $clientSuppliedId,
                        'color' => '#00ff00',
                        'index' => 1,
                    ],
                    [
                        'id'    => $killZone->id,
                        'color' => '#ff0000',
                        'index' => 2,
                    ],
                ],
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame([null, $killZone->id], $response->json('killzone_ids'));
            $this->assertSame([$killZone->id => '#ff0000'], $this->dungeonRoute->killZones()->pluck('color', 'id')->all());
            $this->assertNull(KillZone::find($clientSuppliedId));
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenMultipleNewKillZonesWithEnemies_attachesTheEnemiesToTheirOwnKillZone(): void
    {
        // Arrange
        $enemies      = $this->getRouteEnemies(2);
        $firstEnemyId = $enemies->firstOrFail()->id;
        self::assertNotNull($enemies->last());
        $secondEnemyId = $enemies->last()->id;

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    [
                        'color'   => '#00ff00',
                        'index'   => 1,
                        'enemies' => [$firstEnemyId],
                    ],
                    [
                        'color'   => '#0000ff',
                        'index'   => 2,
                        'enemies' => [$secondEnemyId],
                    ],
                ],
            ]);

            // Assert
            $response->assertOk();
            $killZones = $this->dungeonRoute->killZones()->orderBy('index')->get();
            $this->assertCount(2, $killZones);
            $this->assertSame($killZones->pluck('id')->toArray(), $response->json('killzone_ids'));

            $this->assertSame([$firstEnemyId], KillZoneEnemy::where('kill_zone_id', self::itemAt($killZones, 0)->id)->pluck('enemy_id')->toArray());
            $this->assertSame([$secondEnemyId], KillZoneEnemy::where('kill_zone_id', self::itemAt($killZones, 1)->id)->pluck('enemy_id')->toArray());
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function store_givenEnemyIds_shouldSetEnemyIdOnKillZoneEnemies(): void
    {
        // Arrange
        /** @var Enemy $enemy */
        $enemy = Enemy::where('mapping_version_id', $this->dungeonRoute->mapping_version_id)
            ->orderBy('id')
            ->first();

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [$enemy->id],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();

            /** @var KillZone $killZone */
            $killZone = $this->dungeonRoute->killZones()->first();
            /** @var KillZoneEnemy|null $killZoneEnemy */
            $killZoneEnemy = KillZoneEnemy::where('kill_zone_id', $killZone->id)->first();

            $this->assertNotNull($killZoneEnemy);
            $this->assertEquals($enemy->id, $killZoneEnemy->enemy_id);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenDescriptionOfTheColumnsSize_savesIt(): void
    {
        // Arrange
        $description = str_repeat('a', KillZone::DESCRIPTION_MAX_LENGTH);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'       => '#ff0000',
                'description' => $description,
                'index'       => 1,
                'enemies'     => [],
                'spells'      => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertSame($description, $this->dungeonRoute->killZones()->firstOrFail()->description);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenDescriptionLongerThanItsColumn_returnsValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        $description = str_repeat('a', KillZone::DESCRIPTION_MAX_LENGTH + 1);

        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'       => '#ff0000',
                'description' => $description,
                'index'       => 1,
                'enemies'     => [],
                'spells'      => [],
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['description']);
            $this->assertSame(0, $this->dungeonRoute->killZones()->count());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenNoColor_returnsAColorErrorAndCreatesNothing(): void
    {
        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['color']);
            $this->assertSame(0, $this->dungeonRoute->killZones()->count());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenNewKillZoneWithAnIdInTheBodyAndNoColor_returnsAColorErrorAndCreatesNothing(): void
    {
        // Arrange
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);

        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'id'    => $killZone->id,
                'index' => 2,
            ]);

            // Assert
            $this->assertSame(422, $response->status());
            $response->assertJsonValidationErrors(['color']);
            $this->assertSame(1, $this->dungeonRoute->killZones()->count());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenExistingKillZoneWithoutColor_keepsItsColor(): void
    {
        // Arrange
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1, 'color' => '#00ff00']);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/%d', $this->dungeonRoute->public_key, $killZone->id), [
                'description' => 'Changed',
            ]);

            // Assert
            $this->assertSame([200, '#00ff00'], [$response->status(), $response->json('color')]);
            $savedKillZone = self::freshModel($killZone);
            $this->assertSame(['#00ff00', 'Changed'], [$savedKillZone->color, $savedKillZone->description]);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenNewKillZoneOnAnotherUsersRoute_returnsForbidden(): void
    {
        // Arrange
        $nonOwner = User::factory()->create();
        $route    = $this->createRouteOwnedByAnotherUser();

        try {
            $this->actingAs($nonOwner);

            // Act
            $response = $this->post(sprintf('/ajax/%s/killzone', $route->public_key), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert - a new kill zone previously bypassed the edit gate entirely
            $response->assertStatus(StatusCode::FORBIDDEN);
            $this->assertSame(0, $route->killZones()->count());
        } finally {
            $route->killZones()->delete();
            $route->delete();
            $nonOwner->delete();
        }
    }

    /**
     * Guards #3916: store()'s catch(Exception) fallback assigned a plain Response to $result while
     * the method's return type was declared as the non-nullable KillZone, so the fallback itself
     * threw a TypeError instead of ever reaching the client as the intended 404 (this specific
     * trigger - getKillZonePaths() throwing - is #3917's facade-floor crash in practice).
     *
     * Also guards the cold-review follow-up on #3927: the kill zone is already saved and broadcast
     * by the time getKillZonePaths() runs, so a failure there must not be reported as a total
     * failure - the client would never learn the save succeeded, and would retry with an id-less
     * payload, creating a duplicate kill zone.
     */
    #[Test]
    public function store_givenGetKillZonePathsThrows_savesTheKillZoneAndReturnsEmptyPathsInsteadOfFailingTheWholeRequest(): void
    {
        // Arrange
        $killZonePathServiceMock = Mockery::mock(KillZonePathServiceInterface::class);
        /** @var Mockery\Expectation $expectation */
        $expectation = $killZonePathServiceMock->shouldReceive('calculateForRoute');
        $expectation->andThrow(new \Exception('boom'));
        app()->instance(KillZonePathServiceInterface::class, $killZonePathServiceMock);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert - no TypeError, no 404: the save itself succeeded, only the cosmetic paths
            // add-on degrades
            $response->assertSuccessful();
            $response->assertJsonPath('killzone_paths', []);
            $this->assertSame(1, $this->dungeonRoute->killZones()->count());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function storeAll_givenPathCalculationThatThrowsAfterTheCommit_returnsTheSavedPullsWithoutPaths(): void
    {
        // Arrange
        $killZone                = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);
        $killZonePathServiceMock = Mockery::mock(KillZonePathServiceInterface::class);
        /** @var Mockery\Expectation $expectation */
        $expectation = $killZonePathServiceMock->shouldReceive('calculateForRoute');
        $expectation->andThrow(new \Exception('boom'));
        app()->instance(KillZonePathServiceInterface::class, $killZonePathServiceMock);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [['id' => $killZone->id, 'color' => '#ff0000', 'index' => 2]],
            ]);

            // Assert
            $this->assertSame(200, $response->status());
            $this->assertSame([[$killZone->id], []], [$response->json('killzone_ids'), $response->json('killzone_paths')]);
            $this->assertSame(2, self::freshModel($killZone)->index);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function storeAll_givenAnotherUsersRoute_returnsForbidden(): void
    {
        // Arrange
        $nonOwner = User::factory()->create();
        $route    = $this->createRouteOwnedByAnotherUser();

        try {
            $this->actingAs($nonOwner);

            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $route->public_key), [
                'killzones' => [
                    [
                        'color' => '#00ff00',
                        'index' => 1,
                    ],
                ],
            ]);

            // Assert
            $response->assertStatus(StatusCode::FORBIDDEN);
            $this->assertSame(0, $route->killZones()->count());
        } finally {
            $route->killZones()->delete();
            $route->delete();
            $nonOwner->delete();
        }
    }

    #[Test]
    public function storeAll_givenKillZoneOfAnotherUsersRoute_returnsNotFound(): void
    {
        // Arrange - the actor may edit $this->dungeonRoute but targets a kill zone that belongs to
        // someone else's route
        $nonOwner      = User::factory()->create();
        $otherRoute    = $this->createRouteOwnedByAnotherUser();
        $otherKillZone = KillZone::factory()->create([
            'dungeon_route_id' => $otherRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            $this->actingAs($nonOwner);

            // Act - $this->dungeonRoute is a sandbox route, so the outer edit gate lets us in
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    [
                        'id'    => $otherKillZone->id,
                        'color' => '#ff0000',
                        'index' => 1,
                    ],
                ],
            ]);

            // Assert
            $response->assertStatus(StatusCode::NOT_FOUND);
            $this->assertSame('#000000', self::freshModel($otherKillZone)->color);
        } finally {
            $otherKillZone->delete();
            $otherRoute->delete();
            $nonOwner->delete();
        }
    }

    #[Test]
    public function delete_givenKillZoneOfAnotherUsersRoute_returnsNotFound(): void
    {
        // Arrange
        $nonOwner      = User::factory()->create();
        $otherRoute    = $this->createRouteOwnedByAnotherUser();
        $otherKillZone = KillZone::factory()->create([
            'dungeon_route_id' => $otherRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            $this->actingAs($nonOwner);

            // Act - named through the sandbox route, which anyone may edit
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $otherKillZone->id));

            // Assert
            $response->assertStatus(StatusCode::NOT_FOUND);
            $this->assertDatabaseHas('kill_zones', ['id' => $otherKillZone->id]);
        } finally {
            KillZone::query()->where('id', $otherKillZone->id)->delete();
            DungeonRouteChange::query()->where('dungeon_route_id', $otherRoute->id)->delete();
            $otherRoute->delete();
            $nonOwner->delete();
        }
    }

    #[Test]
    public function delete_givenKillZoneOfAnotherSandboxRoute_returnsNotFoundAndKeepsIt(): void
    {
        // Arrange
        $otherRoute    = $this->createNonFacadeDungeonRouteWithEnemies();
        $otherKillZone = $this->createKillZoneOnRoute($otherRoute);

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $otherKillZone->id));

            // Assert
            $response->assertStatus(StatusCode::NOT_FOUND);
            $this->assertDatabaseHas('kill_zones', ['id' => $otherKillZone->id, 'dungeon_route_id' => $otherRoute->id]);
        } finally {
            KillZone::query()->where('id', $otherKillZone->id)->delete();
            DungeonRouteChange::query()->whereIn('dungeon_route_id', [$otherRoute->id, $this->dungeonRoute->id])->delete();
            $otherRoute->delete();
        }
    }

    #[Test]
    public function store_givenKillZoneOfAnotherSandboxRoute_returnsNotFoundAndLeavesItOnItsRoute(): void
    {
        // Arrange
        $otherRoute    = $this->createNonFacadeDungeonRouteWithEnemies();
        $otherKillZone = $this->createKillZoneOnRoute($otherRoute);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $otherKillZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertStatus(StatusCode::NOT_FOUND);
            $this->assertDatabaseHas('kill_zones', [
                'id'               => $otherKillZone->id,
                'dungeon_route_id' => $otherRoute->id,
                'color'            => '#000000',
            ]);
        } finally {
            KillZone::query()->where('id', $otherKillZone->id)->delete();
            DungeonRouteChange::query()->whereIn('dungeon_route_id', [$otherRoute->id, $this->dungeonRoute->id])->delete();
            $otherRoute->delete();
        }
    }

    #[Test]
    public function storeAll_givenKillZoneOfAnotherSandboxRoute_returnsNotFoundAndLeavesItOnItsRoute(): void
    {
        // Arrange
        $otherRoute    = $this->createNonFacadeDungeonRouteWithEnemies();
        $otherKillZone = $this->createKillZoneOnRoute($otherRoute);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    [
                        'id'    => $otherKillZone->id,
                        'color' => '#ff0000',
                        'index' => 1,
                    ],
                ],
            ]);

            // Assert
            $response->assertStatus(StatusCode::NOT_FOUND);
            $this->assertDatabaseHas('kill_zones', [
                'id'               => $otherKillZone->id,
                'dungeon_route_id' => $otherRoute->id,
                'color'            => '#000000',
            ]);
        } finally {
            KillZone::query()->where('id', $otherKillZone->id)->delete();
            DungeonRouteChange::query()->whereIn('dungeon_route_id', [$otherRoute->id, $this->dungeonRoute->id])->delete();
            $otherRoute->delete();
        }
    }

    #[Test]
    public function store_givenOwnKillZoneOfASandboxRouteAsGuest_updatesIt(): void
    {
        // Arrange
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);
        Auth::logout();

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('kill_zones', [
                'id'               => $killZone->id,
                'dungeon_route_id' => $this->dungeonRoute->id,
                'color'            => '#ff0000',
            ]);
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function store_givenLoggedInUser_returnsSuccessAndBroadcastsChangeByThatUser(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user     = User::factory()->create();
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);

        try {
            $this->actingAs($user);

            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();
            Event::assertDispatched(
                KillZoneChangedEvent::class,
                static fn(KillZoneChangedEvent $event): bool => $event->broadcastWith()['user']['public_key'] === $user->public_key,
            );
        } finally {
            $this->deleteKillZones();
            $user->delete();
        }
    }

    #[Test]
    public function store_givenExistingPullWithoutItsIndex_keepsItsPlaceAndNumbersTheSave(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user     = User::factory()->create();
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 4]);

        try {
            $this->actingAs($user);

            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertSame(4, self::freshModel($killZone)->index);
            $this->assertSame(4, $response->json('index'));
            $this->assertIsInt($response->json('order_revision'));
            Event::assertDispatched(
                KillZoneChangedEvent::class,
                static fn(KillZoneChangedEvent $event): bool => $event->broadcastWith()['order_revision'] === $response->json('order_revision'),
            );
        } finally {
            $this->deleteKillZones();
            $user->delete();
        }
    }

    #[Test]
    public function delete_givenLoggedInUser_returnsSuccessAndBroadcastsDeleteByThatUser(): void
    {
        // Arrange
        Event::fake([KillZoneDeletedEvent::class]);
        $user     = User::factory()->create();
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);

        try {
            $this->actingAs($user);

            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id));

            // Assert
            $response->assertSuccessful();
            Event::assertDispatched(
                KillZoneDeletedEvent::class,
                static fn(KillZoneDeletedEvent $event): bool => $event->broadcastWith()['user']['public_key'] === $user->public_key,
            );
        } finally {
            $this->deleteKillZones();
            $user->delete();
        }
    }

    #[Test]
    public function delete_givenOwnKillZoneOfASandboxRouteAsGuest_deletesIt(): void
    {
        // Arrange
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);
        Auth::logout();

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id));

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function deleteAll_givenAnotherUsersRoute_returnsForbidden(): void
    {
        // Arrange
        $nonOwner      = User::factory()->create();
        $otherRoute    = $this->createRouteOwnedByAnotherUser();
        $otherKillZone = KillZone::factory()->create([
            'dungeon_route_id' => $otherRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            $this->actingAs($nonOwner);

            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone', $otherRoute->public_key), [
                'confirm' => 'yes',
            ]);

            // Assert
            $response->assertStatus(StatusCode::FORBIDDEN);
            $this->assertDatabaseHas('kill_zones', ['id' => $otherKillZone->id]);
        } finally {
            KillZone::query()->where('id', $otherKillZone->id)->delete();
            DungeonRouteChange::query()->where('dungeon_route_id', $otherRoute->id)->delete();
            $otherRoute->delete();
            $nonOwner->delete();
        }
    }

    #[Test]
    public function storeAll_givenEnemyIds_shouldSetEnemyIdOnKillZoneEnemies(): void
    {
        // Arrange
        /** @var Enemy $enemy */
        $enemy    = Enemy::where('mapping_version_id', $this->dungeonRoute->mapping_version_id)->orderBy('id')->first();
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    [
                        'id'      => $killZone->id,
                        'color'   => '#ff0000',
                        'index'   => 1,
                        'enemies' => [$enemy->id],
                    ],
                ],
            ]);

            // Assert
            $response->assertOk();

            $killZoneEnemy = KillZoneEnemy::where('kill_zone_id', $killZone->id)->first();
            $this->assertNotNull($killZoneEnemy);
            $this->assertEquals($enemy->id, $killZoneEnemy->enemy_id);
        } finally {
            $killZone->delete();
        }
    }

    /**
     * Guards #3873: deleteAll() used to mass-delete the killZones relation via the query builder,
     * which never fires {@see KillZone::deleting} and silently orphaned its killZoneEnemies rows.
     */
    #[Test]
    public function deleteAll_givenKillZoneWithEnemies_deletesItThroughItsOwnDeletingHook(): void
    {
        // Arrange
        /** @var Enemy $enemy */
        $enemy    = Enemy::where('mapping_version_id', $this->dungeonRoute->mapping_version_id)->orderBy('id')->first();
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);
        $killZoneEnemy = KillZoneEnemy::create([
            'kill_zone_id' => $killZone->id,
            'enemy_id'     => $enemy->id,
        ]);

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'confirm' => 'yes',
            ]);

            // Assert
            $response->assertOk();
            $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
            $this->assertDatabaseMissing('kill_zone_enemies', ['id' => $killZoneEnemy->id]);
        } finally {
            KillZoneEnemy::query()->where('id', $killZoneEnemy->id)->delete();
            KillZone::query()->where('id', $killZone->id)->delete();
        }
    }

    /**
     * Guards #3917: the client places a pull's kill area in whatever plane the map it rendered was
     * using, so on a facade (combined multi-floor) map it submits the facade floor and facade-plane
     * coordinates. saveKillZone() used to convert those only when the *acting user's* map facade
     * style said facade - state the save request need not share with the request that rendered the
     * map (it leaks across requests on an Octane worker) - and stored the facade floor verbatim
     * otherwise. The conversion must be driven by the submitted floor instead.
     */
    #[Test]
    public function store_givenAFacadeLocationWhileTheMapFacadeStyleSaysSplitFloors_persistsTheLocationOnItsRealFloor(): void
    {
        // Arrange
        /** @var CoordinatesServiceInterface $coordinatesService */
        $coordinatesService = app(CoordinatesServiceInterface::class);

        // Floor union areas cover only part of a floor, so an arbitrary enemy need not sit inside
        // one - and taking the first enemy and asserting that it did made this test fail for
        // whichever facade dungeon the shuffle happened to pick (lowerkarazhan, 1 of 53). The
        // conversion is therefore a *requirement* on the fixture: reject any dungeon with no enemy
        // that converts onto the facade floor, and hand back the enemy that does.
        [$dungeon, $mappingVersion, $enemy] = $this->findDungeon(
            facadeEnabled: true,
            minEnemies:    1,
            resolve:       static function (Dungeon $dungeon, MappingVersion $mappingVersion) use ($coordinatesService): ?Enemy {
                // `floor` is eager loaded because the coordinate conversion reads it, and these
                // enemies are hydrated as a collection - where preventLazyLoading does enforce
                $enemies = $mappingVersion->enemies()
                    ->with('floor')
                    ->whereHas('floor', static fn($query) => $query->where('facade', false))
                    ->whereNotNull('lat')
                    ->get();

                foreach ($enemies as $enemy) {
                    /** @var Enemy $enemy */
                    $facadeLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation($mappingVersion, $enemy->getLatLng());

                    self::assertNotNull($facadeLatLng->getFloor());
                    if ((bool)$facadeLatLng->getFloor()->facade) {
                        return $enemy;
                    }
                }

                return null;
            },
        );

        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', true)->firstOrFail();

        // Exactly the location the client would submit for a kill area placed on top of that enemy
        // while the facade map is rendered
        $facadeLatLng = $coordinatesService->convertMapLocationToFacadeMapLocation($mappingVersion, $enemy->getLatLng());

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // A persisted preference - this is the surviving mismatch: the user flipped the setting in another tab while this map
        // tab kept rendering the facade, so the client still submits facade coordinates
        /** @var User $user */
        $user                   = User::findOrFail(1);
        $originalMapFacadeStyle = $user->map_facade_style;
        $user->update(['map_facade_style' => MapFacadeStyle::SplitFloors]);
        $this->actingAs(self::freshModel($user));

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/killzone', $dungeonRoute->public_key), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $facadeFloor->id,
                'lat'      => $facadeLatLng->getLat(),
                'lng'      => $facadeLatLng->getLng(),
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert
            $response->assertSuccessful();

            /** @var KillZone $killZone */
            $killZone = $dungeonRoute->killZones()->firstOrFail();
            $this->assertNotEquals($facadeFloor->id, $killZone->floor_id);
            $this->assertFalse((bool)$killZone->floor->facade);
            // Converting the enemy's own location and back must land on the enemy's floor again
            $this->assertEquals($enemy->floor_id, $killZone->floor_id);

            // ...but the response still echoes the location back in the plane the client renders,
            // so the marker the user just placed does not jump
            $response->assertJsonPath('floor_id', $facadeFloor->id);
        } finally {
            $user->update(['map_facade_style' => $originalMapFacadeStyle]);
            $dungeonRoute->killZones()->delete();
            $dungeonRoute->delete();
        }
    }

    /**
     * Guards #3917: a location the user just placed on a facade map that belongs to no real floor -
     * the dead space of the combined image - must be refused with feedback rather than persisted as
     * a facade floor or silently dropped. This is the only branch that can hard-fail a save, so it
     * must stay reachable only for a genuinely new location (see the sibling test below).
     */
    #[Test]
    public function store_givenANewFacadeLocationThatBelongsToNoRealFloor_refusesTheSave(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', true)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // The dead space is 0.003% of a facade map, so no seeded location reliably hits it: the
        // conversion is made to hand the facade location straight back, as it does for dead space
        $coordinatesService = Mockery::mock(CoordinatesService::class)->makePartial();
        $coordinatesService->shouldReceive('convertFacadeMapLocationToMapLocation')
            ->once()
            ->andReturnUsing(static fn(MappingVersion $mappingVersion, LatLng $latLng): LatLng => $latLng);
        $this->app->instance(CoordinatesServiceInterface::class, $coordinatesService);
        // The event carries the coordinates service, and a mock cannot be serialized for the broadcast
        Event::fake([KillZoneChangedEvent::class]);

        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/%s/killzone', $dungeonRoute->public_key), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $facadeFloor->id,
                'lat'      => -100.0,
                'lng'      => 100.0,
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert - refused, and nothing was written
            $response->assertStatus(422);
            $response->assertJsonMissingValidationErrors(['lat']);
            $this->assertSame(0, $dungeonRoute->killZones()->count());
        } finally {
            $dungeonRoute->killZones()->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenTheKillZonesOwnFacadeLocationThatBelongsToNoRealFloor_dropsTheLocationAndSavesTheOtherChanges(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', true)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $facadeFloor->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        $coordinatesService = Mockery::mock(CoordinatesService::class)->makePartial();
        $coordinatesService->shouldReceive('convertFacadeMapLocationToMapLocation')
            ->andReturnUsing(static fn(MappingVersion $mappingVersion, LatLng $latLng): LatLng => $latLng);
        $this->app->instance(CoordinatesServiceInterface::class, $coordinatesService);
        // The event carries the coordinates service, and a mock cannot be serialized for the broadcast
        Event::fake([KillZoneChangedEvent::class]);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/%s', $dungeonRoute->public_key, $killZone->id), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $facadeFloor->id,
                'lat'      => -100.0,
                'lng'      => 100.0,
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('kill_zones', [
                'id'       => $killZone->id,
                'color'    => '#ff0000',
                'floor_id' => null,
                'lat'      => null,
                'lng'      => null,
            ]);
        } finally {
            $dungeonRoute->killZones()->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenANewLocationOutsideTheMap_returnsValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        /** @var Floor $floor */
        $floor = $this->dungeonRoute->dungeon->floors()->where('facade', false)->firstOrFail();

        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $floor->id,
                'lat'      => -164.69528911935,
                'lng'      => CoordinatesService::MAP_MAX_LNG + 30.66,
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['lat' => __('controller.killzone.error.location_outside_map')]);
            $this->assertSame(0, $this->dungeonRoute->killZones()->count());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    #[DataProvider('store_givenALocationOnTheMapsEdge_savesIt_dataProvider')]
    public function store_givenALocationOnTheMapsEdge_savesIt(float $lat, float $lng): void
    {
        // Arrange
        /** @var Floor $floor */
        $floor = $this->dungeonRoute->dungeon->floors()->where('facade', false)->firstOrFail();

        try {
            // Act
            $response = $this->postJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $floor->id,
                'lat'      => $lat,
                'lng'      => $lng,
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $killZone = $this->dungeonRoute->killZones()->firstOrFail();
            $this->assertSame($floor->id, $killZone->floor_id);
            $this->assertEqualsWithDelta($lat, $killZone->lat, KillZone::LOCATION_TOLERANCE);
            $this->assertEqualsWithDelta($lng, $killZone->lng, KillZone::LOCATION_TOLERANCE);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    /**
     * @return array<string, array{float, float}>
     */
    public static function store_givenALocationOnTheMapsEdge_savesIt_dataProvider(): array
    {
        return [
            'top left corner'     => [0.0, 0.0],
            'bottom right corner' => [(float)CoordinatesService::MAP_MAX_LAT, (float)CoordinatesService::MAP_MAX_LNG],
        ];
    }

    #[Test]
    public function store_givenTheKillZonesOwnLocationOutsideTheMap_savesTheOtherChanges(): void
    {
        // Arrange
        /** @var Floor $floor */
        $floor    = $this->dungeonRoute->dungeon->floors()->where('facade', false)->firstOrFail();
        $lng      = CoordinatesService::MAP_MAX_LNG + 30.66;
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $floor->id,
            'lat'              => -100.0,
            'lng'              => $lng,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $floor->id,
                'lat'      => -100.0,
                'lng'      => $lng,
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertSame('#ff0000', $killZone->refresh()->color);
            $this->assertEqualsWithDelta($lng, $killZone->lng, KillZone::LOCATION_TOLERANCE);
        } finally {
            KillZone::query()->where('id', $killZone->id)->delete();
        }
    }

    /**
     * @param array<string, float> $submittedLocation
     */
    #[Test]
    #[DataProvider('store_givenOnlyOneCoordinateMovedOutsideTheMap_returnsValidationErrorAndKeepsItsLocation_dataProvider')]
    public function store_givenOnlyOneCoordinateMovedOutsideTheMap_returnsValidationErrorAndKeepsItsLocation(array $submittedLocation): void
    {
        // Arrange
        /** @var Floor $floor */
        $floor    = $this->dungeonRoute->dungeon->floors()->where('facade', false)->firstOrFail();
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $floor->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
                ...$submittedLocation,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['lat' => __('controller.killzone.error.location_outside_map')]);
            $killZone->refresh();
            $this->assertSame('#000000', $killZone->color);
            $this->assertEqualsWithDelta(-100.0, $killZone->lat, KillZone::LOCATION_TOLERANCE);
            $this->assertEqualsWithDelta(100.0, $killZone->lng, KillZone::LOCATION_TOLERANCE);
        } finally {
            KillZone::query()->where('id', $killZone->id)->delete();
        }
    }

    /**
     * @return array<string, array{array<string, float>}>
     */
    public static function store_givenOnlyOneCoordinateMovedOutsideTheMap_returnsValidationErrorAndKeepsItsLocation_dataProvider(): array
    {
        return [
            'only an off-map lat' => [['lat' => 12.5]],
            'only an off-map lng' => [['lng' => CoordinatesService::MAP_MAX_LNG + 30.66]],
        ];
    }

    #[Test]
    public function store_givenOnlyAnOnMapCoordinateForALocatedKillZone_savesIt(): void
    {
        // Arrange
        /** @var Floor $floor */
        $floor    = $this->dungeonRoute->dungeon->floors()->where('facade', false)->firstOrFail();
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $floor->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'lat'     => -50.0,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $killZone->refresh();
            $this->assertEqualsWithDelta(-50.0, $killZone->lat, KillZone::LOCATION_TOLERANCE);
            $this->assertEqualsWithDelta(100.0, $killZone->lng, KillZone::LOCATION_TOLERANCE);
        } finally {
            KillZone::query()->where('id', $killZone->id)->delete();
        }
    }

    #[Test]
    public function store_givenAnExistingKillZoneMovedOutsideTheMap_returnsValidationErrorAndKeepsItsLocation(): void
    {
        // Arrange
        /** @var Floor $floor */
        $floor    = $this->dungeonRoute->dungeon->floors()->where('facade', false)->firstOrFail();
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $floor->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $floor->id,
                'lat'      => 12.5,
                'lng'      => 100.0,
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['lat' => __('controller.killzone.error.location_outside_map')]);
            $killZone->refresh();
            $this->assertSame('#000000', $killZone->color);
            $this->assertEqualsWithDelta(-100.0, $killZone->lat, KillZone::LOCATION_TOLERANCE);
        } finally {
            KillZone::query()->where('id', $killZone->id)->delete();
        }
    }

    /**
     * Guards #3917: a kill zone that already carries a facade floor_id on a route whose mapping
     * version does not render a facade cannot be converted - convertFacadeMapLocationToMapLocation()
     * hands the facade floor straight back. Rejecting the save would make every such already-corrupted
     * pull uneditable, which is worse than the bug; the location is dropped instead so the save lands.
     */
    #[Test]
    public function store_givenAFacadeFloorOnARouteThatDoesNotRenderAFacade_dropsTheLocationInsteadOfFailingTheSave(): void
    {
        // Arrange - a facade floor that has nothing to do with this (non-facade) route's dungeon,
        // exactly the shape of a row corrupted before this fix
        /** @var Floor $foreignFacadeFloor */
        $foreignFacadeFloor = Floor::where('facade', true)->firstOrFail();
        self::assertNotNull($this->dungeonRoute->mappingVersion);
        $this->assertFalse((bool)$this->dungeonRoute->mappingVersion->facade_enabled);

        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $foreignFacadeFloor->id,
            'lat'              => -100.0,
            'lng'              => 100.0,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act - the client echoes the stored location back while changing something else
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'    => '#ff0000',
                'index'    => 1,
                'floor_id' => $foreignFacadeFloor->id,
                'lat'      => -100.0,
                'lng'      => 100.0,
                'enemies'  => [],
                'spells'   => [],
            ]);

            // Assert - the save succeeds, and the unusable location is gone rather than re-persisted
            $response->assertSuccessful();
            $this->assertDatabaseHas('kill_zones', [
                'id'       => $killZone->id,
                'color'    => '#ff0000',
                'floor_id' => null,
                'lat'      => null,
                'lng'      => null,
            ]);
        } finally {
            KillZone::query()->where('id', $killZone->id)->delete();
        }
    }

    /**
     * Guards #4260: saveKillZone() wrote a pull's enemies as `killZoneEnemies()->delete()` followed
     * by `KillZoneEnemy::insert()` with nothing wrapping the pair, so a failure in the gap committed
     * the delete and never ran the insert - the pull was permanently emptied while the client was
     * told the save had failed.
     */
    #[Test]
    public function store_givenAFailureAfterTheEnemiesWereRewritten_leavesThePullsPreviousContentsIntact(): void
    {
        // Arrange - a pull that already holds two enemies, and a third one to swap them out for
        $enemies = $this->getRouteEnemies(3);

        $killZone = $this->createKillZoneWithEnemies($enemies->take(2));

        // The last write of the unit, so everything the save did is already in place by the time it
        // throws - the exact window in which the pull used to end up with no enemies at all
        DungeonRouteChange::creating(static function (): never {
            throw new Exception('Simulated failure recording the route change');
        });

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [self::itemAt($enemies, 2)->id],
                'spells'  => [],
            ]);

            // Assert - the client is told it failed, and the pull still holds exactly what it did
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertEqualsCanonicalizing(
                $enemies->take(2)->pluck('id')->all(),
                KillZoneEnemy::query()->where('kill_zone_id', $killZone->id)->pluck('enemy_id')->all(),
            );
            $this->assertSame('#000000', self::freshModel($killZone)->color);
        } finally {
            // Remove only the listener registered above - flushEventListeners() would also wipe the
            // model's own boot() listeners for the rest of the PHPUnit process
            Event::forget('eloquent.creating: ' . DungeonRouteChange::class);
            $this->deleteKillZones();
        }
    }

    /**
     * Guards #4260: storeAll()'s writes spanned the whole batch, so a failure on any one pull left
     * every pull the loop had already saved committed while the client was told the batch failed -
     * and the client resubmits the batch it thinks was never applied.
     */
    #[Test]
    public function storeAll_givenAFailureOnTheSecondPull_rollsBackTheFirstOneToo(): void
    {
        // Arrange
        $enemies = $this->getRouteEnemies(2);

        $firstKillZone  = $this->createKillZoneWithEnemies($enemies->take(1), 1);
        $secondKillZone = $this->createKillZoneWithEnemies($enemies->skip(1), 2);

        // Fail on the second pull only, once the first one is fully written
        $changes = 0;
        DungeonRouteChange::creating(static function () use (&$changes): void {
            $changes++;

            if ($changes > 1) {
                throw new Exception('Simulated failure recording the route change');
            }
        });

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $firstKillZone->id, 'color' => '#ff0000', 'index' => 1],
                    ['id' => $secondKillZone->id, 'color' => '#ff0000', 'index' => 2],
                ],
            ]);

            // Assert - the whole batch is rolled back, not just the pull that failed
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertSame('#000000', self::freshModel($firstKillZone)->color);
            $this->assertSame('#000000', self::freshModel($secondKillZone)->color);
        } finally {
            Event::forget('eloquent.creating: ' . DungeonRouteChange::class);
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenAnOrderThatIsAlreadyStored_answersWithNumbersButBroadcastsNothing(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $killZones = [
            KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 2]),
            KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 3]),
        ];
        $renumber = fn(): TestResponse => $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
            'killzones' => array_map(static fn(KillZone $killZone, int $position): array => [
                'id'    => (string)$killZone->id,
                'color' => $killZone->color,
                'index' => (string)($position + 1),
            ], $killZones, array_keys($killZones)),
        ]);

        try {
            // Act
            $first           = $renumber();
            $broadcastsFirst = Event::dispatched(KillZoneChangedEvent::class)->count();
            $second          = $renumber();

            // Assert
            $first->assertOk();
            $second->assertOk();
            $this->assertSame(2, $broadcastsFirst);
            Event::assertDispatchedTimes(KillZoneChangedEvent::class, 2);
            $this->assertSame(['integer', 'integer'], array_map(gettype(...), $second->json('killzone_order_revisions')));
            $this->assertGreaterThan(max($first->json('killzone_order_revisions')), min($second->json('killzone_order_revisions')));
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenOnlyNewEnemies_broadcastsEveryPullOfTheBatch(): void
    {
        // Arrange - one pull with enemies makes the request replace those of the other pull too
        Event::fake([KillZoneChangedEvent::class]);
        $enemies = $this->getRouteEnemies(3)->values();
        $first   = $this->createKillZoneWithEnemies($enemies->slice(0, 1), 1);
        $second  = $this->createKillZoneWithEnemies($enemies->slice(1, 1), 2);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $first->id, 'color' => $first->color, 'index' => 1, 'enemies' => [$enemies[2]->id]],
                    ['id' => $second->id, 'color' => $second->color, 'index' => 2],
                ],
            ]);

            // Assert
            $response->assertOk();
            $broadcastIds = Event::dispatched(KillZoneChangedEvent::class)
                ->map(static fn(array $arguments): int => $arguments[0]->broadcastWith()['model']->id)
                ->all();
            $this->assertSame([$first->id, $second->id], $broadcastIds);
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenAPullDeletedAfterValidation_savesTheOtherPullsAndSkipsIt(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $enemies  = $this->getRouteEnemies(3)->values();
        $first    = $this->createKillZoneWithEnemies($enemies->slice(0, 1), 1);
        $deleted  = $this->createKillZoneWithEnemies($enemies->slice(1, 1), 2);
        $third    = $this->createKillZoneWithEnemies($enemies->slice(2, 1), 3);
        $enemyIds = $enemies->pluck('id');
        $this->deleteAfterValidationOf(AjaxKillZoneMassFormRequest::class, $deleted);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $first->id, 'color' => '#ff0000', 'index' => 3, 'enemies' => [$enemyIds[0]]],
                    ['id' => $deleted->id, 'color' => '#ff0000', 'index' => 2, 'enemies' => [$enemyIds[1]]],
                    ['id' => $third->id, 'color' => '#ff0000', 'index' => 1, 'enemies' => [$enemyIds[2]]],
                    ['color' => '#00ff00', 'index' => 4],
                ],
            ]);

            // Assert
            $response->assertOk();
            $killZones = $this->dungeonRoute->killZones()->orderBy('index')->get();
            $this->assertSame([$third->id, $first->id], $killZones->take(2)->pluck('id')->all());
            $this->assertSame(['#ff0000', '#ff0000', '#00ff00'], $killZones->pluck('color')->all());
            $this->assertSame([$first->id, null, $third->id, $killZones->last()?->id], $response->json('killzone_ids'));
            $this->assertSame(['integer', 'NULL', 'integer', 'integer'], array_map(gettype(...), $response->json('killzone_order_revisions')));
            $this->assertEqualsCanonicalizing(
                [[$first->id, $enemyIds[0]], [$third->id, $enemyIds[2]]],
                KillZoneEnemy::query()->whereIn('kill_zone_id', [$deleted->id, ...$killZones->pluck('id')])->get()
                    ->map(static fn(KillZoneEnemy $killZoneEnemy): array => [$killZoneEnemy->kill_zone_id, $killZoneEnemy->enemy_id])->all(),
            );
            Event::assertDispatchedTimes(KillZoneChangedEvent::class, 3);
            $this->assertSame(3, DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->count());
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenADeleteWhileTheBatchIsBeingSaved_makesTheDeleteWait(): void
    {
        // Arrange
        $enemies = $this->getRouteEnemies(2)->values();
        $first   = $this->createKillZoneWithEnemies($enemies->slice(0, 1), 1);
        $second  = $this->createKillZoneWithEnemies($enemies->slice(1, 1), 2);

        // Another request deletes the second pull right after the first one was saved
        config(['database.connections.other_request' => config(sprintf('database.connections.%s', config('database.default')))]);
        $errorCodes = [];
        KillZone::updated(static function (KillZone $killZone) use ($first, $second, &$errorCodes): void {
            if ($killZone->id !== $first->id) {
                return;
            }

            try {
                DB::connection('other_request')->transaction(static function () use ($second): void {
                    DB::connection('other_request')->select('select id from kill_zones where id = ? for update nowait', [$second->id]);
                    DB::connection('other_request')->table('kill_zones')->where('id', $second->id)->delete();
                });
                $errorCodes[] = null;
            } catch (QueryException $exception) {
                $errorCodes[] = $exception->errorInfo[1] ?? 0;
            }
        });

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $first->id, 'color' => '#ff0000', 'index' => 2],
                    ['id' => $second->id, 'color' => '#ff0000', 'index' => 1],
                ],
            ]);

            // Assert - 3572 is MySQL's "lock(s) could not be acquired immediately and NOWAIT is set"
            $response->assertOk();
            $this->assertSame([3572], $errorCodes);
            $this->assertSame([$first->id, $second->id], $response->json('killzone_ids'));
        } finally {
            Event::forget('eloquent.updated: ' . KillZone::class);
            DB::purge('other_request');
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenAPullThatNoLongerExists_locksOnlyTheOtherPulls(): void
    {
        // Arrange
        $killZone       = $this->createKillZoneWithEnemies($this->getRouteEnemies(1));
        $goneId         = 2_000_000_000;
        $lockingQueries = [];
        DB::listen(static function (QueryExecuted $query) use (&$lockingQueries): void {
            if (str_contains($query->sql, '`kill_zones`') && str_contains($query->sql, 'for update')) {
                $lockingQueries[] = $query->toRawSql();
            }
        });

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $killZone->id, 'color' => '#ff0000', 'index' => 1],
                    ['id' => $goneId, 'color' => '#ff0000', 'index' => 2],
                ],
            ]);

            // Assert
            $response->assertOk();
            $this->assertStringContainsString((string)$killZone->id, implode("\n", $lockingQueries));
            $this->assertStringNotContainsString((string)$goneId, implode("\n", $lockingQueries));
            $this->assertSame([$killZone->id, null], $response->json('killzone_ids'));
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenAPullDeletedJustBeforeItIsLocked_savesTheOtherPullsAndSkipsIt(): void
    {
        // Arrange
        $enemies   = $this->getRouteEnemies(2)->values();
        $first     = $this->createKillZoneWithEnemies($enemies->slice(0, 1), 1);
        $deleted   = $this->createKillZoneWithEnemies($enemies->slice(1, 1), 2);
        $deletions = [];
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use ($deleted, &$deletions): void {
            if ($event->connectionName !== 'other_request' && $deletions === []) {
                $deletions[] = null;
                $deletions   = [$this->runInOtherRequest(
                    static fn(Connection $connection): int => $connection->table('kill_zones')->where('id', $deleted->id)->delete(),
                )];
            }
        });

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $first->id, 'color' => '#ff0000', 'index' => 2],
                    ['id' => $deleted->id, 'color' => '#ff0000', 'index' => 1],
                ],
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame([null], $deletions);
            $this->assertSame([$first->id, null], $response->json('killzone_ids'));
            $this->assertSame([$first->id => '#ff0000'], $this->dungeonRoute->killZones()->pluck('color', 'id')->all());
        } finally {
            Event::forget(TransactionBeginning::class);
            DB::purge('other_request');
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function delete_givenAPullAddedWhileTheDeleteWaitedForItsTurn_countsTheEnemyForcesOfThatPull(): void
    {
        // Arrange
        $enemies    = $this->useRouteWithEnemyForces(2);
        $deleted    = $this->createKillZoneWithEnemies($enemies->slice(0, 1), 1);
        $addedEnemy = $enemies->slice(1)->firstOrFail();

        // Right after the first read of the delete, which is where it waits for a save that has locked the pull
        $errorCodes = [];
        KillZone::retrieved(function (KillZone $killZone) use ($deleted, $addedEnemy, &$errorCodes): void {
            if ($killZone->id === $deleted->id && DB::transactionLevel() > 0 && $errorCodes === []) {
                $errorCodes[] = $this->runInOtherRequest(fn(Connection $connection) => $this->addPullThrough($connection, 2, $addedEnemy));
            }
        });

        try {
            // Act
            $response = $this->deleteJson(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $deleted->id));

            // Assert
            $response->assertOk();
            $this->assertSame([null], $errorCodes);
            $enemyForces = self::freshModel($this->dungeonRoute)->getEnemyForces();
            $this->assertGreaterThan(0, $enemyForces);
            $this->assertSame($enemyForces, $response->json('enemy_forces'));
            $this->assertDatabaseHas('dungeon_routes', ['id' => $this->dungeonRoute->id, 'enemy_forces' => $enemyForces]);
        } finally {
            Event::forget('eloquent.retrieved: ' . KillZone::class);
            DB::purge('other_request');
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function delete_givenAnotherRequestDeletedThePullJustBefore_returnsNotFoundAndWritesAndBroadcastsNothing(): void
    {
        // Arrange
        Event::fake([KillZoneDeletedEvent::class]);
        $enemies = $this->getRouteEnemies(2)->values();
        $deleted = $this->createKillZoneWithEnemies($enemies->slice(0, 1), 1);
        $other   = $this->createKillZoneWithEnemies($enemies->slice(1, 1), 2);
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->update(['enemy_forces' => 123]);

        // After the route binding has found the pull, and before the delete locks it
        $deletions = [];
        Event::listen(TransactionBeginning::class, function (TransactionBeginning $event) use ($deleted, &$deletions): void {
            if ($event->connectionName !== 'other_request' && $deletions === []) {
                $deletions[] = null;
                $deletions   = [$this->runInOtherRequest(
                    static fn(Connection $connection): int => $connection->table('kill_zones')->where('id', $deleted->id)->delete(),
                )];
            }
        });

        try {
            // Act
            $response = $this->deleteJson(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $deleted->id));

            // Assert
            $response->assertNotFound();
            $response->assertJson(['message' => __('controller.killzone.error.pull_no_longer_exists')]);
            $this->assertSame([null], $deletions);
            Event::assertNotDispatched(KillZoneDeletedEvent::class);
            $this->assertSame([$other->id => 2], $this->dungeonRoute->killZones()->pluck('index', 'id')->all());
            $this->assertDatabaseHas('dungeon_routes', ['id' => $this->dungeonRoute->id, 'enemy_forces' => 123]);
            $this->assertDatabaseMissing('dungeon_route_changes', ['dungeon_route_id' => $this->dungeonRoute->id]);
        } finally {
            Event::forget(TransactionBeginning::class);
            DB::purge('other_request');
            KillZoneEnemy::query()->where('kill_zone_id', $deleted->id)->delete();
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function deleteAll_givenADeleteOfOneOfItsPulls_makesThatDeleteWait(): void
    {
        // Arrange
        Event::fake([KillZoneDeletedEvent::class]);
        $killZone   = $this->createKillZoneWithEnemies($this->getRouteEnemies(1));
        $errorCodes = [];
        KillZone::retrieved(function () use ($killZone, &$errorCodes): void {
            if (DB::transactionLevel() > 0 && $errorCodes === []) {
                $errorCodes[] = $this->runInOtherRequest(static function (Connection $connection) use ($killZone): int {
                    $connection->select('select id from kill_zones where id = ? for update nowait', [$killZone->id]);

                    return $connection->table('kill_zones')->where('id', $killZone->id)->delete();
                });
            }
        });

        try {
            // Act
            $response = $this->deleteJson(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), ['confirm' => 'yes']);

            // Assert - 3572 is MySQL's "lock(s) could not be acquired immediately and NOWAIT is set"
            $response->assertOk();
            $this->assertSame([3572], $errorCodes);
            Event::assertDispatchedTimes(KillZoneDeletedEvent::class, 1);
        } finally {
            Event::forget('eloquent.retrieved: ' . KillZone::class);
            DB::purge('other_request');
            $this->deleteKillZones();
        }
    }

    /**
     * Runs a transaction on a second connection, while one of the request under test is open.
     *
     * @param  callable(Connection): mixed $callback
     * @return int|null                    The MySQL error code, null when it went through
     */
    private function runInOtherRequest(callable $callback): ?int
    {
        config(['database.connections.other_request' => config(sprintf('database.connections.%s', config('database.default')))]);
        $connection = DB::connection('other_request');
        $connection->statement('set session innodb_lock_wait_timeout = 1');

        try {
            $connection->transaction(static fn(): mixed => $callback($connection));
        } catch (QueryException $exception) {
            return $exception->errorInfo[1] ?? 0;
        }

        return null;
    }

    private function addPullThrough(Connection $connection, int $index, Enemy $enemy): void
    {
        $killZoneId = $connection->table('kill_zones')->insertGetId([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'color'            => '#00ff00',
            'index'            => $index,
        ]);

        $connection->table('kill_zone_enemies')->insert([
            'kill_zone_id' => $killZoneId,
            'npc_id'       => $enemy->mdt_npc_id ?? $enemy->npc_id,
            'mdt_id'       => $enemy->mdt_id,
            'enemy_id'     => $enemy->id,
        ]);
    }

    /**
     * Moves the test to a route of a dungeon with this many enemies that count towards the enemy forces: not every dungeon
     * has them.
     *
     * @return Collection<int, Enemy>
     */
    private function useRouteWithEnemyForces(int $count): Collection
    {
        [$dungeon, $mappingVersion, $enemies] = $this->findDungeon(
            facadeEnabled: false,
            challengeMode: true,
            resolve:       static function (Dungeon $dungeon, MappingVersion $mappingVersion) use ($count): ?Collection {
                $enemies = $mappingVersion->enemies()
                    ->whereHas('npc.npcEnemyForces', static fn($query) => $query
                        ->where('mapping_version_id', $mappingVersion->id)
                        ->where('enemy_forces', '>', 0))
                    ->limit($count)
                    ->get();

                return $enemies->count() === $count ? $enemies : null;
            },
        );

        $this->dungeonRoute->delete();
        $this->dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
        $this->dungeonRoute->killZones()->delete();

        return $enemies;
    }

    #[Test]
    public function store_givenAPullDeletedAfterValidation_returnsNotFoundAndCreatesNothing(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $enemies  = $this->getRouteEnemies(1);
        $killZone = $this->createKillZoneWithEnemies($enemies);
        $this->deleteAfterValidationOf(AjaxKillZoneFormRequest::class, $killZone);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => $enemies->pluck('id')->all(),
                'spells'  => [],
            ]);

            // Assert
            $this->assertSame(0, $this->dungeonRoute->killZones()->count());
            $response->assertNotFound();
            $response->assertJson(['message' => __('controller.killzone.error.pull_no_longer_exists')]);
            $this->assertSame(0, KillZoneEnemy::query()->where('kill_zone_id', $killZone->id)->count());
            Event::assertNotDispatched(KillZoneChangedEvent::class);
        } finally {
            $this->deleteKillZones();
        }
    }

    /**
     * Guards #4260: delete() is six writes - KillZone::deleting cascading into kill_zone_enemies and
     * kill_zone_spells, the row itself, the route's enemy_forces, a change log row and a touch() -
     * none of which were wrapped, so a failure part-way through left the pull and its enemies gone
     * while responding 404.
     */
    #[Test]
    public function delete_givenAFailureAfterThePullWasDeleted_leavesThePullAndItsEnemiesIntact(): void
    {
        // Arrange
        $killZone = $this->createKillZoneWithEnemies($this->getRouteEnemies(1));

        DungeonRouteChange::creating(static function (): never {
            throw new Exception('Simulated failure recording the route change');
        });

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id));

            // Assert
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertDatabaseHas('kill_zones', ['id' => $killZone->id]);
            $this->assertSame(1, KillZoneEnemy::query()->where('kill_zone_id', $killZone->id)->count());
        } finally {
            Event::forget('eloquent.creating: ' . DungeonRouteChange::class);
            $this->deleteKillZones();
        }
    }

    /**
     * Guards #4260: a deadlock is retried, and Model::delete() flips `exists` to false on the PHP
     * object - which a rollback does not undo. Reusing the same instance on the second attempt
     * therefore made delete() return null without issuing any SQL, so the pull survived while the
     * request reported it as an unrecoverable failure.
     */
    #[Test]
    public function delete_givenADeadlockOnTheFirstAttempt_deletesThePullOnTheRetry(): void
    {
        // Arrange
        $killZone = $this->createKillZoneWithEnemies($this->getRouteEnemies(1));

        // The message is what Laravel's concurrency detector matches on, so this drives the real
        // DB::transaction() retry path rather than a simulation of it
        $attempts = 0;
        DungeonRouteChange::creating(static function () use (&$attempts): void {
            $attempts++;

            if ($attempts === 1) {
                throw new Exception('Deadlock found when trying to get lock; try restarting transaction');
            }
        });

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id));

            // Assert - the retry actually deleted, rather than reporting success (or a 500) over a no-op
            $response->assertOk();
            $this->assertSame(2, $attempts);
            $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
            $this->assertSame(0, KillZoneEnemy::query()->where('kill_zone_id', $killZone->id)->count());
        } finally {
            Event::forget('eloquent.creating: ' . DungeonRouteChange::class);
            $this->deleteKillZones();
        }
    }

    /**
     * Guards #4260: deleteAll() looped a six-write delete over every pull with nothing wrapping it,
     * so a failure part-way through left the route half-cleared - some pulls gone, some still there,
     * and the client told the whole thing failed.
     */
    #[Test]
    public function deleteAll_givenAFailurePartWayThrough_leavesEveryPullIntact(): void
    {
        // Arrange
        $enemies = $this->getRouteEnemies(2);

        $firstKillZone  = $this->createKillZoneWithEnemies($enemies->take(1), 1);
        $secondKillZone = $this->createKillZoneWithEnemies($enemies->skip(1), 2);

        // Fail once the first pull is already deleted, which is what used to get committed
        $changes = 0;
        DungeonRouteChange::creating(static function () use (&$changes): void {
            $changes++;

            if ($changes > 1) {
                throw new Exception('Simulated failure recording the route change');
            }
        });

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'confirm' => 'yes',
            ]);

            // Assert
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertDatabaseHas('kill_zones', ['id' => $firstKillZone->id]);
            $this->assertDatabaseHas('kill_zones', ['id' => $secondKillZone->id]);
            $this->assertSame(2, KillZoneEnemy::query()->whereIn('kill_zone_id', [$firstKillZone->id, $secondKillZone->id])->count());
        } finally {
            Event::forget('eloquent.creating: ' . DungeonRouteChange::class);
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function store_givenTheRouteOwnerUpdatingAKillZone_updatesIt(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $route    = $this->createUnpublishedRouteOwnedBy($owner);
        $killZone = $this->createKillZoneOn($route);

        try {
            $this->actingAs($owner);

            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $route->public_key, $killZone->id), [
                'color'   => '#00ff00',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame('#00ff00', $killZone->refresh()->color);
        } finally {
            $this->deleteRouteWithKillZones($route);
            $owner->delete();
        }
    }

    #[Test]
    public function store_givenAnotherUserUpdatingAKillZone_returnsForbiddenAndKeepsIt(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $stranger = User::factory()->create();
        $route    = $this->createUnpublishedRouteOwnedBy($owner);
        $killZone = $this->createKillZoneOn($route);

        try {
            $this->actingAs($stranger);

            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $route->public_key, $killZone->id), [
                'color'   => '#00ff00',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertSame('#000000', $killZone->refresh()->color);
        } finally {
            $this->deleteRouteWithKillZones($route);
            $stranger->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function delete_givenTheRouteOwner_deletesTheKillZone(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $route    = $this->createUnpublishedRouteOwnedBy($owner);
        $killZone = $this->createKillZoneOn($route);

        try {
            $this->actingAs($owner);

            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $route->public_key, $killZone->id));

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
        } finally {
            $this->deleteRouteWithKillZones($route);
            $owner->delete();
        }
    }

    #[Test]
    public function delete_givenAnotherUser_returnsForbiddenAndKeepsTheKillZone(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $stranger = User::factory()->create();
        $route    = $this->createUnpublishedRouteOwnedBy($owner);
        $killZone = $this->createKillZoneOn($route);

        try {
            $this->actingAs($stranger);

            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $route->public_key, $killZone->id));

            // Assert
            $response->assertForbidden();
            $this->assertDatabaseHas('kill_zones', ['id' => $killZone->id]);
        } finally {
            $this->deleteRouteWithKillZones($route);
            $stranger->delete();
            $owner->delete();
        }
    }

    /**
     * @return Collection<int, Enemy>
     */
    private function getRouteEnemies(int $count): Collection
    {
        /** @var Collection<int, Enemy> $enemies */
        $enemies = Enemy::query()
            ->where('mapping_version_id', $this->dungeonRoute->mapping_version_id)
            ->limit($count)
            ->get();

        $this->assertCount($count, $enemies, 'The fixture route does not have enough enemies for this test');

        return $enemies;
    }

    /**
     * @param Collection<int, Enemy> $enemies
     */
    private function createKillZoneWithEnemies(Collection $enemies, int $index = 1): KillZone
    {
        /** @var KillZone $killZone */
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => $index,
        ]);

        foreach ($enemies as $enemy) {
            KillZoneEnemy::create([
                'kill_zone_id' => $killZone->id,
                'npc_id'       => $enemy->mdt_npc_id ?? $enemy->npc_id,
                'mdt_id'       => $enemy->mdt_id,
                'enemy_id'     => $enemy->id,
            ]);
        }

        return $killZone;
    }

    #[Test]
    public function store_givenANewKillZoneWithEnemies_savesTheRoutesEnemyForcesAndMovesItsContentUpdatedAt(): void
    {
        // Arrange
        // A dungeon of which the enemies count: the random one of setUp() may have none that do
        $this->dungeonRoute->delete();
        $this->dungeonRoute = $this->createDungeonRouteForCurrentMappingVersion(DungeonKey::ATAL_DAZAR);
        /** @var Enemy $enemy */
        $enemy = Enemy::query()
            ->where('mapping_version_id', $this->dungeonRoute->mapping_version_id)
            ->whereNotNull('mdt_id')
            ->whereNull(['mdt_npc_id', 'seasonal_type', 'enemy_forces_override'])
            ->whereHas('npc.npcEnemyForces', fn(Builder $builder) => $builder
                ->where('mapping_version_id', $this->dungeonRoute->mapping_version_id)
                ->where('enemy_forces', '>', 0))
            ->firstOrFail();
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->toBase()->update(['enemy_forces' => 0]);
        $this->backdateRouteTimestamps();

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [$enemy->id],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $enemyForces = $this->dungeonRoute->getEnemyForces();
            $this->assertGreaterThan(0, $enemyForces);
            $this->assertDatabaseHas('dungeon_routes', ['id' => $this->dungeonRoute->id, 'enemy_forces' => $enemyForces]);
            $this->assertRouteContentUpdatedNow();
        } finally {
            Carbon::setTestNow();
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenOnlyColors_leavesTheEnemyForcesOfTheRouteToWhoeverChangesEnemies(): void
    {
        // Arrange
        // Stands for the total of a pull that somebody added after this save read the route
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->toBase()->update(['enemy_forces' => 123]);
        $this->backdateRouteTimestamps();

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [['id' => $killZone->id, 'color' => '#ff0000']],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertSame('#ff0000', self::freshModel($killZone)->color);
            $this->assertDatabaseHas('dungeon_routes', ['id' => $this->dungeonRoute->id, 'enemy_forces' => 123]);
            $this->assertRouteContentUpdatedNow();
        } finally {
            Carbon::setTestNow();
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function storeAll_givenEnemies_savesTheRoutesEnemyForces(): void
    {
        // Arrange
        $enemies  = $this->getRouteEnemies(3);
        $killZone = $this->createKillZoneWithEnemies($enemies);
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->toBase()->update(['enemy_forces' => 12345]);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [['id' => $killZone->id, 'color' => '#ff0000', 'enemies' => $enemies->pluck('id')->toArray()]],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('dungeon_routes', ['id' => $this->dungeonRoute->id, 'enemy_forces' => $this->dungeonRoute->getEnemyForces()]);
        } finally {
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function store_givenAnExistingKillZone_movesTheRoutesContentUpdatedAt(): void
    {
        // Arrange
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);
        $this->backdateRouteTimestamps();

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseHas('kill_zones', ['id' => $killZone->id, 'color' => '#ff0000']);
            $this->assertRouteContentUpdatedNow();
        } finally {
            Carbon::setTestNow();
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function storeAll_givenAnExistingKillZone_movesTheRoutesContentUpdatedAt(): void
    {
        // Arrange
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);
        $this->backdateRouteTimestamps();

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    [
                        'id'    => $killZone->id,
                        'color' => '#ff0000',
                        'index' => 1,
                    ],
                ],
            ]);

            // Assert
            $response->assertOk();
            $this->assertDatabaseHas('kill_zones', ['id' => $killZone->id, 'color' => '#ff0000']);
            $this->assertRouteContentUpdatedNow();
        } finally {
            Carbon::setTestNow();
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function delete_givenAnExistingKillZone_movesTheRoutesContentUpdatedAt(): void
    {
        // Arrange
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);
        $this->backdateRouteTimestamps();

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone/%s', $this->dungeonRoute->public_key, $killZone->id));

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
            $this->assertRouteContentUpdatedNow();
        } finally {
            Carbon::setTestNow();
            $this->deleteKillZones();
        }
    }

    #[Test]
    public function deleteAll_givenAnExistingKillZone_movesTheRoutesContentUpdatedAt(): void
    {
        // Arrange
        $killZone = $this->createKillZoneOnRoute($this->dungeonRoute);
        $this->backdateRouteTimestamps();

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'confirm' => 'yes',
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
            $this->assertRouteContentUpdatedNow();
        } finally {
            Carbon::setTestNow();
            $this->deleteKillZones();
        }
    }

    private function backdateRouteTimestamps(): void
    {
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->toBase()->update([
            'updated_at'         => '2026-01-01 00:00:00',
            'content_updated_at' => '2026-01-01 00:00:00',
        ]);
        Carbon::setTestNow(Carbon::parse('2026-06-01 12:00:00'));
    }

    private function assertRouteContentUpdatedNow(): void
    {
        $this->assertSame(
            '2026-06-01 12:00:00',
            DungeonRoute::query()->findOrFail($this->dungeonRoute->id)->content_updated_at?->toDateTimeString(),
        );
    }

    private function createKillZoneOnRoute(DungeonRoute $dungeonRoute): KillZone
    {
        /** @var KillZone $killZone */
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        return $killZone;
    }

    /**
     * Another request deletes the kill zone once the form request has passed, right before the controller saves.
     *
     * @param class-string $formRequestClass
     */
    private function deleteAfterValidationOf(string $formRequestClass, KillZone $killZone): void
    {
        app()->afterResolving($formRequestClass, static function () use ($killZone): void {
            KillZone::query()->whereKey($killZone->id)->firstOrFail()->delete();
        });
    }

    private function deleteKillZones(): void
    {
        $killZoneIds = KillZone::query()->where('dungeon_route_id', $this->dungeonRoute->id)->pluck('id');

        KillZoneEnemy::query()->whereIn('kill_zone_id', $killZoneIds)->delete();
        KillZone::query()->whereIn('id', $killZoneIds)->delete();

        // DungeonRoute::deleting does not cascade these, so tearDown's route delete would leave the
        // rows these tests' saves and deletes recorded behind
        DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
    }

    /**
     * A published, non-sandbox route authored by user 1. Sandbox routes (expires_at set, which the
     * factory does by default) are editable by anyone by design, so expires_at must be null for an
     * authorization assertion to mean anything.
     */
    private function createRouteOwnedByAnotherUser(): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);
    }

    private function createUnpublishedRouteOwnedBy(User $owner): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => $owner->id,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'expires_at'         => null,
        ]);
    }

    private function createKillZoneOn(DungeonRoute $route): KillZone
    {
        /** @var KillZone $killZone */
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $route->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        return $killZone;
    }

    private function deleteRouteWithKillZones(DungeonRoute $route): void
    {
        KillZone::query()->where('dungeon_route_id', $route->id)->delete();
        DungeonRouteChange::query()->where('dungeon_route_id', $route->id)->delete();
        $route->delete();
    }

    #[Test]
    public function store_givenChained_savesAndReturnsIt(): void
    {
        // Arrange
        $killZone = $this->createChainableKillZone(2, false);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%d', $this->dungeonRoute->public_key, $killZone->id), [
                'color'   => '#ff0000',
                'index'   => 2,
                'chained' => '1',
            ]);

            // Assert
            $response->assertOk();
            $response->assertJsonPath('chained', true);
            $this->assertTrue(self::freshModel($killZone)->chained);
        } finally {
            $killZone->delete();
        }
    }

    #[Test]
    public function store_givenNoChained_keepsTheFlagOfThePull(): void
    {
        // Arrange - a page that was loaded before the flag existed does not send it
        $killZone = $this->createChainableKillZone(2, true);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/%d', $this->dungeonRoute->public_key, $killZone->id), [
                'color' => '#ff0000',
                'index' => 2,
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame('#ff0000', self::freshModel($killZone)->color);
            $this->assertTrue(self::freshModel($killZone)->chained);
        } finally {
            $killZone->delete();
        }
    }

    #[Test]
    public function storeAll_givenChained_savesIt(): void
    {
        // Arrange - what the map sends after a pull was deleted
        $chainedKillZone   = $this->createChainableKillZone(3, false);
        $unchainedKillZone = $this->createChainableKillZone(4, true);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $chainedKillZone->id, 'color' => '#ff0000', 'index' => 2, 'chained' => '1'],
                    ['id' => $unchainedKillZone->id, 'color' => '#ff0000', 'index' => 3, 'chained' => '0'],
                ],
            ]);

            // Assert
            $response->assertOk();
            $this->assertTrue(self::freshModel($chainedKillZone)->chained);
            $this->assertFalse(self::freshModel($unchainedKillZone)->chained);
        } finally {
            $chainedKillZone->delete();
            $unchainedKillZone->delete();
        }
    }

    #[Test]
    public function storeAll_givenAReorder_keepsTheFlagOfAChainedPullThatBecomesFirst(): void
    {
        // Arrange
        $firstKillZone   = $this->createChainableKillZone(1, false);
        $chainedKillZone = $this->createChainableKillZone(2, true);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $chainedKillZone->id, 'color' => '#ff0000', 'index' => 1],
                    ['id' => $firstKillZone->id, 'color' => '#ff0000', 'index' => 2],
                ],
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame(1, self::freshModel($chainedKillZone)->index);
            $this->assertTrue(self::freshModel($chainedKillZone)->chained);
            $this->assertFalse(self::freshModel($firstKillZone)->chained);
        } finally {
            $firstKillZone->delete();
            $chainedKillZone->delete();
        }
    }

    #[Test]
    public function storeAll_givenChainedThatIsNoBoolean_returnsValidationError(): void
    {
        // Arrange
        $killZone = $this->createChainableKillZone(2, false);

        try {
            // Act
            $response = $this->putJson(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [
                    ['id' => $killZone->id, 'color' => '#ff0000', 'index' => 2, 'chained' => 'sometimes'],
                ],
            ]);

            // Assert
            $response->assertJsonValidationErrorFor('killzones.0.chained');
            $this->assertFalse(self::freshModel($killZone)->chained);
        } finally {
            $killZone->delete();
        }
    }

    #[Test]
    public function storeAll_givenOnlyIndexAndColor_keepsEverythingElseOfThePull(): void
    {
        // Arrange - what the map sends for the pulls after a deleted one
        $enemy    = $this->dungeonRoute->getMappingVersionOrFail()->enemies()->firstOrFail();
        $spellId  = Spell::query()->where('selectable', true)->orderBy('id')->firstOrFail()->id;
        $killZone = KillZone::factory()->withEnemies($enemy)->withSpells($spellId)->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $enemy->floor_id,
            'lat'              => -100.5,
            'lng'              => 150.5,
            'description'      => 'Kept',
            'index'            => 3,
            'chained'          => true,
        ]);

        try {
            // Act
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [['id' => $killZone->id, 'color' => '#ff0000', 'index' => 2]],
            ]);

            // Assert
            $response->assertOk();
            $savedKillZone = self::freshModel($killZone);
            $this->assertSame(
                [2, '#ff0000', true, 'Kept', $enemy->floor_id, -100.5, 150.5],
                [$savedKillZone->index, $savedKillZone->color, $savedKillZone->chained, $savedKillZone->description, $savedKillZone->floor_id, $savedKillZone->lat, $savedKillZone->lng],
            );
            $this->assertSame([$enemy->id], $savedKillZone->killZoneEnemies()->pluck('enemy_id')->all());
            $this->assertSame([$spellId], $savedKillZone->killZoneSpells()->pluck('spell_id')->all());
        } finally {
            $killZone->delete();
        }
    }

    /**
     * @param array{before: int, after: int}|null $expectedChange
     */
    #[Test]
    #[DataProvider('storeAll_givenChainedAsTheBrowserSendsIt_logsOnlyARealChangeOfTheFlag_dataProvider')]
    public function storeAll_givenChainedAsTheBrowserSendsIt_logsOnlyARealChangeOfTheFlag(bool $stored, string $submitted, ?array $expectedChange): void
    {
        // Arrange
        $killZone = $this->createChainableKillZone(2, $stored);

        try {
            // Act - the color changes as well, so that there is an entry to look at either way
            $response = $this->put(sprintf('/ajax/%s/killzone/mass', $this->dungeonRoute->public_key), [
                'killzones' => [['id' => $killZone->id, 'color' => '#123456', 'index' => 2, 'chained' => $submitted]],
            ]);

            // Assert
            $response->assertOk();
            $change = DungeonRouteChange::query()->where('model_class', KillZone::class)->where('model_id', $killZone->id)->sole();
            // The change log encodes both columns itself and the model's cast encodes them again
            [$before, $after] = array_map(
                static fn(string $column): array => json_decode(json_decode((string)$change->getRawOriginal($column)), true),
                ['before', 'after'],
            );
            $this->assertSame('#123456', $after['color']);
            $this->assertSame(
                $expectedChange,
                array_key_exists('chained', $after) ? ['before' => $before['chained'], 'after' => $after['chained']] : null,
            );
        } finally {
            DungeonRouteChange::query()->where('model_class', KillZone::class)->where('model_id', $killZone->id)->delete();
            $killZone->delete();
        }
    }

    /**
     * @return array<string, array{bool, string, array{before: int, after: int}|null}>
     */
    public static function storeAll_givenChainedAsTheBrowserSendsIt_logsOnlyARealChangeOfTheFlag_dataProvider(): array
    {
        return [
            'still not chained' => [false, '0', null],
            'still chained'     => [true, '1', null],
            'chained'           => [false, '1', ['before' => 0, 'after' => 1]],
            'unchained'         => [true, '0', ['before' => 1, 'after' => 0]],
        ];
    }

    private function createChainableKillZone(int $index, bool $chained): KillZone
    {
        return KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'index'            => $index,
            'chained'          => $chained,
        ]);
    }
}
