<?php

namespace Tests\Feature\View\Common\Maps;

use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;
use Tests\Tier\Tier;

#[Group('LiveSession')]
#[Group('MapHeader')]
#[Group(Tier::FULL)]
final class MapHeaderStopLiveSessionTest extends DungeonRouteTestBase
{
    #[Test]
    #[DataProvider('header_stopButton_dataProvider')]
    public function header_givenAViewerOfALiveSession_offersStopOnlyToWhoeverMayEndIt(
        string $viewerKey,
        bool   $isStopped,
        int    $expectedStopButtons,
    ): void {
        // Arrange
        $creator = $this->createUserWithRole(Role::ROLE_USER);
        $viewers = [
            'creator' => $creator,
            'viewer'  => $this->createUserWithRole(Role::ROLE_USER),
            'admin'   => $this->createUserWithRole(Role::ROLE_ADMIN),
        ];
        $liveSession = LiveSession::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'user_id'          => $creator->id,
            'public_key'       => LiveSession::generateRandomPublicKey(),
            'expires_at'       => $isStopped ? now()->addHour() : null,
        ]);

        try {
            $this->actingAs($viewers[$viewerKey]);

            // Act
            $response = $this->get(route('dungeonroute.livesession.view', [
                'dungeon'      => $this->dungeonRoute->dungeon,
                'dungeonroute' => $this->dungeonRoute,
                'title'        => $this->dungeonRoute->getTitleSlug(),
                'liveSession'  => $liveSession,
            ]));

            // Assert - one button in the desktop header, one item in the mobile menu
            $response->assertOk();
            $this->assertSame($expectedStopButtons, substr_count((string)$response->getContent(), 'data-bs-target="#stop_live_session_modal"'));
            // Everyone gets the dialog: it also tells a viewer that somebody else stopped the session
            $response->assertSee('id="stop_live_session_modal"', false);
        } finally {
            $liveSession->delete();
            foreach ($viewers as $viewer) {
                $viewer->delete();
            }
        }
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: int}>
     */
    public static function header_stopButton_dataProvider(): array
    {
        return [
            'the creator'                      => ['creator', false, 2],
            'an admin'                         => ['admin', false, 2],
            'another viewer'                   => ['viewer', false, 0],
            'the creator of a stopped session' => ['creator', true, 0],
        ];
    }

    private function createUserWithRole(string $role): User
    {
        $user = User::factory()->create();
        $user->addRole($role);

        return $user;
    }
}
