<?php

namespace Tests\Feature\Controller\Ajax;

use App\Features\WalkGraphAggroReachability;
use App\Features\WalkGraphKillZonePaths;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\KillZonePath\KillZonePathServiceInterface;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Controller\DungeonRouteTestBase;

#[Group('Controller')]
#[Group('KillZone')]
final class AjaxKillZonePathsControllerTest extends DungeonRouteTestBase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->dungeonRoute->delete();
        $this->dungeonRoute = $this->createNonFacadeDungeonRouteWithEnemies();
    }

    #[Test]
    #[DataProvider('paths_givenUserWithWalkGraphFeature_dataProvider')]
    public function paths_givenUserWithWalkGraphFeature_followsTheWalkGraphOnlyWhenTheyWantTheWalkedLine(bool $killZonePathWalked): void
    {
        // Arrange
        $user = User::factory()->create(['kill_zone_path_walked' => $killZonePathWalked]);
        $this->actingAs($user->refresh());
        Feature::for($user)->activate(WalkGraphKillZonePaths::class);

        $killZonePathService = $this->createMock(KillZonePathServiceInterface::class);
        $killZonePathService->expects($this->once())
            ->method('calculateForRoute')
            ->with($this->anything(), $this->anything(), $killZonePathWalked)
            ->willReturn([]);
        $this->app->instance(KillZonePathServiceInterface::class, $killZonePathService);

        try {
            // Act
            $response = $this->get(sprintf('/ajax/%s/killzone/paths', $this->dungeonRoute->public_key));

            // Assert
            $response->assertOk();
            $this->assertSame([], $response->json('killzone_paths'));
        } finally {
            Feature::for($user)->forget(WalkGraphKillZonePaths::class);
            $user->delete();
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function paths_givenUserWithWalkGraphFeature_dataProvider(): array
    {
        return [
            'walked'   => [true],
            'straight' => [false],
        ];
    }

    #[Test]
    #[DataProvider('paths_givenUserWithAggroReachabilityFeature_dataProvider')]
    public function paths_givenUserFollowingTheWalkGraph_avoidsAggroOnlyWithTheAggroReachabilityFeature(bool $aggroReachabilityActive): void
    {
        // Arrange
        $user = User::factory()->create(['kill_zone_path_walked' => true]);
        $this->actingAs($user->refresh());
        Feature::for($user)->activate(WalkGraphKillZonePaths::class);
        if ($aggroReachabilityActive) {
            Feature::for($user)->activate(WalkGraphAggroReachability::class);
        } else {
            Feature::for($user)->deactivate(WalkGraphAggroReachability::class);
        }

        $killZonePathService = $this->createMock(KillZonePathServiceInterface::class);
        $killZonePathService->expects($this->once())
            ->method('calculateForRoute')
            ->with($this->anything(), $this->anything(), true, $aggroReachabilityActive)
            ->willReturn([]);
        $this->app->instance(KillZonePathServiceInterface::class, $killZonePathService);

        try {
            // Act
            $response = $this->get(sprintf('/ajax/%s/killzone/paths', $this->dungeonRoute->public_key));

            // Assert
            $response->assertOk();
        } finally {
            Feature::for($user)->forget([WalkGraphKillZonePaths::class, WalkGraphAggroReachability::class]);
            $user->delete();
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function paths_givenUserWithAggroReachabilityFeature_dataProvider(): array
    {
        return [
            'aggro reachability active'   => [true],
            'aggro reachability inactive' => [false],
        ];
    }

    #[Test]
    public function paths_givenRouteWithNoKillZones_returnsEmptyPaths(): void
    {
        // Act
        $response = $this->get(sprintf('/ajax/%s/killzone/paths', $this->dungeonRoute->public_key));

        // Assert
        $response->assertOk();
        $response->assertJsonStructure(['killzone_paths']);
        $this->assertEmpty($response->json('killzone_paths'));
    }

    #[Test]
    public function paths_givenRouteWithKillZones_returnsPathsWithPoints(): void
    {
        // Arrange
        /** @var Floor $floor */
        $floor = $this->dungeonRoute->dungeon->floors()
            ->where('facade', false)
            ->orderBy('id')
            ->first();

        $killZone1 = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $floor->id,
            'lat'              => -128.0,
            'lng'              => 128.0,
            'index'            => 1,
        ]);
        $killZone2 = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $floor->id,
            'lat'              => -64.0,
            'lng'              => 192.0,
            'index'            => 2,
        ]);

        try {
            // Act
            $response = $this->get(sprintf('/ajax/%s/killzone/paths', $this->dungeonRoute->public_key));

            // Assert
            $response->assertOk();
            $paths = $response->json('killzone_paths');
            $this->assertNotEmpty($paths);
            $firstSegment = $paths[0];
            $this->assertNotEmpty($firstSegment);
            $firstPoint = $firstSegment[0];
            $this->assertArrayHasKey('lat', $firstPoint);
            $this->assertArrayHasKey('lng', $firstPoint);
            $this->assertArrayHasKey('floor_id', $firstPoint);
        } finally {
            $killZone1->delete();
            $killZone2->delete();
        }
    }

    #[Test]
    public function paths_givenUnpublishedRouteAndUnauthorizedUser_returnsForbidden(): void
    {
        // Arrange
        $nonAdmin         = User::factory()->create();
        $unpublishedRoute = DungeonRoute::factory()->create([
            'author_id'          => 1,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            'expires_at'         => null,
        ]);

        try {
            $this->actingAs($nonAdmin);

            // Act
            $response = $this->get(sprintf('/ajax/%s/killzone/paths', $unpublishedRoute->public_key));

            // Assert
            $response->assertStatus(StatusCode::FORBIDDEN);
        } finally {
            $unpublishedRoute->delete();
            $nonAdmin->delete();
        }
    }
}
