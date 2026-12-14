<?php

namespace Tests\Feature\Controller;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('Controller')]
#[Group('LiveSession')]
final class LiveSessionControllerFloorResolutionTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function view_givenNoFloorIndex_rendersTheDefaultFloor(): void
    {
        // Arrange
        [$owner, $route, $liveSession] = $this->createLiveSession();
        /** @var Floor $defaultFloor */
        $defaultFloor = $route->dungeon->floors()->where('default', true)->first();

        try {
            $this->be($owner);

            // Act
            $response = $this->get(route('dungeonroute.livesession.view', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
                'liveSession'  => $liveSession,
            ]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('liveSession', static fn(LiveSession $renderedLiveSession) => $renderedLiveSession->id === $liveSession->id);
            $response->assertViewHas('floor', static fn(Floor $renderedFloor) => $renderedFloor->index === $defaultFloor->index);
        } finally {
            $this->cleanupLiveSession($liveSession, $route, $owner);
        }
    }

    #[Test]
    public function viewFloor_givenExistingFloorIndex_returnsOk(): void
    {
        // Arrange
        [$owner, $route, $liveSession] = $this->createLiveSession();
        /** @var Floor $floor */
        $floor = Floor::where('dungeon_id', $route->dungeon_id)->defaultOrFacade($route->getMappingVersionOrFail(), User::DEFAULT_MAP_FACADE_STYLE)->firstOrFail();

        try {
            $this->be($owner);

            // Act
            $response = $this->get(route('dungeonroute.livesession.viewfloor', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
                'liveSession'  => $liveSession,
                'floorIndex'   => $floor->index,
            ]));

            // Assert
            $response->assertOk();
            $response->assertViewHas('floor', static fn(Floor $renderedFloor) => $renderedFloor->id === $floor->id);
            $response->assertViewHas('liveSession', static fn(LiveSession $renderedLiveSession) => $renderedLiveSession->id === $liveSession->id);
        } finally {
            $this->cleanupLiveSession($liveSession, $route, $owner);
        }
    }

    #[Test]
    public function viewFloor_givenExpiredLiveSession_returnsGone(): void
    {
        // Arrange
        [$owner, $route, $liveSession] = $this->createLiveSession();
        LiveSession::query()->whereKey($liveSession->id)->update(['expires_at' => now()->subMinute()]);

        try {
            $this->be($owner);

            // Act
            $response = $this->get(route('dungeonroute.livesession.viewfloor', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
                'liveSession'  => $liveSession,
                'floorIndex'   => 1,
            ]));

            // Assert
            $response->assertGone();
        } finally {
            $this->cleanupLiveSession($liveSession, $route, $owner);
        }
    }

    #[Test]
    public function viewFloor_givenLiveSessionOfAnotherRoute_returnsNotFound(): void
    {
        // Arrange
        [$owner, $route, $liveSession] = $this->createLiveSession();
        $otherRoute                    = null;

        try {
            $otherRoute = DungeonRoute::factory()->create([
                'dungeon_id'         => $route->dungeon_id,
                'author_id'          => $owner->id,
                'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
                'expires_at'         => null,
            ]);
            $this->be($owner);

            // Act
            $response = $this->get(route('dungeonroute.livesession.viewfloor', [
                'dungeon'      => $otherRoute->dungeon,
                'dungeonroute' => $otherRoute,
                'title'        => $otherRoute->getTitleSlug(),
                'liveSession'  => $liveSession,
                'floorIndex'   => 1,
            ]));

            // Assert
            $response->assertNotFound();
        } finally {
            $otherRoute?->delete();
            $this->cleanupLiveSession($liveSession, $route, $owner);
        }
    }

    #[Test]
    public function viewFloor_givenRouteTheUserMayNotView_returnsForbidden(): void
    {
        // Arrange
        [$owner, $route, $liveSession] = $this->createLiveSession();
        DungeonRoute::query()->whereKey($route->id)->update(['published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED]]);
        $stranger = User::factory()->create();
        $stranger->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        try {
            $this->be($stranger);

            // Act
            $response = $this->get(route('dungeonroute.livesession.viewfloor', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
                'liveSession'  => $liveSession,
                'floorIndex'   => 1,
            ]));

            // Assert
            $response->assertForbidden();
        } finally {
            $stranger->delete();
            $this->cleanupLiveSession($liveSession, $route, $owner);
        }
    }

    #[Test]
    public function viewFloor_givenNonExistentFloorIndex_rendersDefaultFloorWithoutRedirecting(): void
    {
        // Arrange
        [$owner, $route, $liveSession] = $this->createLiveSession();
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $route->dungeon_id)->defaultOrFacade($route->getMappingVersionOrFail(), User::DEFAULT_MAP_FACADE_STYLE)->firstOrFail();

        try {
            $this->be($owner);

            // Act
            $response = $this->get(route('dungeonroute.livesession.viewfloor', [
                'dungeon'      => $route->dungeon,
                'dungeonroute' => $route,
                'title'        => $route->getTitleSlug(),
                'liveSession'  => $liveSession,
                'floorIndex'   => 999999,
            ]));

            // Assert - unlike DungeonExploreController/DungeonHeatmapController/AdminToolsCombatLogController,
            // this does NOT redirect to a canonical URL. Floor::indexOrFacade()'s query always falls
            // back to the floor flagged `default` via an `orWhere('default', 1)`, so a mismatched
            // numeric index still resolves to a non-null Floor (the default one) and the page renders
            // directly under the requested (non-canonical) URL.
            $response->assertOk();
            $response->assertViewHas('floor', static fn(Floor $floor) => $floor->id === $defaultFloor->id);
        } finally {
            $this->cleanupLiveSession($liveSession, $route, $owner);
        }
    }

    /**
     * @return array{0: User, 1: DungeonRoute, 2: LiveSession}
     */
    private function createLiveSession(): array
    {
        $owner = User::factory()->create();
        $owner->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        [$dungeon] = $this->findDungeon(facadeEnabled: false, minActiveFloors: 1, requireDefaultFloor: true);

        $route = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'author_id'          => $owner->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'expires_at'         => null,
        ]);

        $liveSession = LiveSession::create([
            'dungeon_route_id' => $route->id,
            'user_id'          => $owner->id,
            'public_key'       => LiveSession::generateRandomPublicKey(),
        ]);

        return [$owner, $route, $liveSession];
    }

    private function cleanupLiveSession(LiveSession $liveSession, DungeonRoute $route, User $owner): void
    {
        // Mass delete on purpose: LiveSession's "deleting" hook cascades into overpulled_enemies,
        // a table no migration creates, so $liveSession->delete() throws on a migrated database.
        LiveSession::query()->whereKey($liveSession->id)->delete();
        $route->delete();
        $owner->delete();
    }
}
