<?php

namespace Tests\Feature\Controller;

use App\Logic\MapContext\Map\MapContextLiveSession;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('LiveSession')]
#[Group(Tier::FULL)]
final class LiveSessionControllerMayMarkOverpullsTest extends DungeonRouteTestBase
{
    #[Test]
    public function view_givenTheSessionCreator_tellsTheMapTheyMayMarkOverpulls(): void
    {
        // Arrange
        $creator     = $this->createUserWithUserRole();
        $liveSession = $this->createLiveSessionStartedBy($creator);

        try {
            $this->actingAs($creator);

            // Act
            $response = $this->get($this->liveSessionUrl($liveSession));

            // Assert
            $response->assertOk();
            $response->assertViewHas('mapContext', static fn(MapContextLiveSession $mapContext): bool => $mapContext->toArray()['mayMarkOverpulls'] === true);
        } finally {
            $liveSession->delete();
            $creator->delete();
        }
    }

    #[Test]
    public function view_givenAnotherViewer_tellsTheMapTheyMayNotMarkOverpulls(): void
    {
        // Arrange
        $creator     = $this->createUserWithUserRole();
        $viewer      = $this->createUserWithUserRole();
        $liveSession = $this->createLiveSessionStartedBy($creator);

        try {
            $this->actingAs($viewer);

            // Act
            $response = $this->get($this->liveSessionUrl($liveSession));

            // Assert
            $response->assertOk();
            $response->assertViewHas('mapContext', static fn(MapContextLiveSession $mapContext): bool => $mapContext->toArray()['mayMarkOverpulls'] === false);
        } finally {
            $liveSession->delete();
            $viewer->delete();
            $creator->delete();
        }
    }

    private function liveSessionUrl(LiveSession $liveSession): string
    {
        return route('dungeonroute.livesession.view', [
            'dungeon'      => $this->dungeonRoute->dungeon,
            'dungeonroute' => $this->dungeonRoute,
            'title'        => $this->dungeonRoute->getTitleSlug(),
            'liveSession'  => $liveSession,
        ]);
    }

    private function createLiveSessionStartedBy(User $user): LiveSession
    {
        return LiveSession::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $user->id,
            'public_key'       => LiveSession::generateRandomPublicKey(),
        ]);
    }

    private function createUserWithUserRole(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        return $user;
    }
}
