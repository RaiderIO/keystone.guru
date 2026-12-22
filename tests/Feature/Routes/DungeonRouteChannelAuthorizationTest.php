<?php

namespace Tests\Feature\Routes;

use App\Events\ContextEvent;
use App\Events\LiveSession\InviteEvent;
use App\Events\LiveSession\LiveSessionStateChangedEvent;
use App\Events\LiveSession\RouteReplacedEvent;
use App\Events\LiveSession\StopEvent;
use App\Events\Models\Npc\NpcChangedEvent;
use App\Events\Models\Path\PathDeletedEvent;
use App\Events\UserColorChangedEvent;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\Npc\Npc;
use App\Models\Path;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Closure;
use Illuminate\Broadcasting\Broadcasters\Broadcaster;
use Illuminate\Support\Facades\Broadcast;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionProperty;
use Tests\TestCases\PublicTestCase;

#[Group('Routes')]
#[Group('DungeonRoute')]
final class DungeonRouteChannelAuthorizationTest extends PublicTestCase
{
    #[Test]
    public function routeEditChannel_givenUserWhoMayNotViewTheRoute_returnsFalse(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $outsider = $this->createUserWithUserRole();
        $route    = $this->createRoute($owner, PublishedState::UNPUBLISHED);

        try {
            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($outsider, $route);

            // Assert
            $this->assertFalse($result);
        } finally {
            $route->delete();
            $outsider->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function routeEditChannel_givenTheAuthorOfAnUnpublishedRoute_returnsPresenceData(): void
    {
        // Arrange
        $owner = $this->createUserWithUserRole();
        $route = $this->createRoute($owner, PublishedState::UNPUBLISHED);

        try {
            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($owner, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame($owner->public_key, $result['public_key']);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function routeEditChannel_givenTeamMemberOfATeamPublishedRoute_returnsPresenceData(): void
    {
        // Arrange
        $owner  = User::factory()->create();
        $member = $this->createUserWithUserRole();
        $team   = null;
        $route  = null;

        try {
            $team = Team::create([
                'public_key'   => Team::generateRandomPublicKey(),
                'name'         => 'Channel authorization team',
                'description'  => '',
                'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
                'default_role' => TeamUserRole::Member,
            ]);
            TeamUser::create(['team_id' => $team->id, 'user_id' => $owner->id, 'role' => TeamUserRole::Admin]);
            TeamUser::create(['team_id' => $team->id, 'user_id' => $member->id, 'role' => TeamUserRole::Member]);

            $route = $this->createRoute($owner, PublishedState::TEAM, ['team_id' => $team->id]);

            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($member, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame($member->public_key, $result['public_key']);
        } finally {
            $route?->delete();
            if ($team !== null) {
                TeamUser::query()->where('team_id', $team->id)->delete();
                Team::query()->whereKey($team->id)->delete();
            }
            $member->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function routeEditChannel_givenAViewerWhoMayNotEditAWorldPublishedRoute_returnsPresenceData(): void
    {
        // Arrange
        $owner  = User::factory()->create();
        $viewer = $this->createUserWithUserRole();
        $route  = $this->createRoute($owner, PublishedState::WORLD);

        try {
            $this->assertTrue($route->mayUserView($viewer));
            $this->assertFalse($route->mayUserEdit($viewer));

            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($viewer, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame($viewer->public_key, $result['public_key']);
        } finally {
            $route->delete();
            $viewer->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function routeEditChannel_givenAuthorOfATeamPublishedRouteWithoutATeam_returnsPresenceData(): void
    {
        // Arrange - Team::removeMember() and team deletion both null team_id in bulk without touching the
        // published state, leaving a route that only its author's edit rights keep reachable
        $owner = $this->createUserWithUserRole();
        $route = $this->createRoute($owner, PublishedState::TEAM, ['team_id' => null]);

        try {
            $this->assertTrue($route->mayUserView($owner));
            $this->assertTrue($route->mayUserEdit($owner));

            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($owner, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame($owner->public_key, $result['public_key']);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function liveSessionChannel_givenUserWhoMayNotViewTheRoute_returnsFalse(): void
    {
        // Arrange
        $owner       = User::factory()->create();
        $outsider    = $this->createUserWithUserRole();
        $route       = $this->createRoute($owner, PublishedState::UNPUBLISHED);
        $liveSession = $this->createLiveSession($route, $owner);

        try {
            // Act
            $result = $this->getChannelCallback($this->liveSessionChannel())($outsider, $liveSession);

            // Assert
            $this->assertFalse($result);
        } finally {
            LiveSession::query()->whereKey($liveSession->id)->delete();
            $route->delete();
            $outsider->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function liveSessionChannel_givenAnyUserOnAWorldPublishedRoute_returnsPresenceData(): void
    {
        // Arrange
        $owner       = User::factory()->create();
        $participant = $this->createUserWithUserRole();
        $route       = $this->createRoute($owner, PublishedState::WORLD);
        $liveSession = $this->createLiveSession($route, $owner);

        try {
            // Act
            $result = $this->getChannelCallback($this->liveSessionChannel())($participant, $liveSession);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame($participant->public_key, $result['public_key']);
        } finally {
            LiveSession::query()->whereKey($liveSession->id)->delete();
            $route->delete();
            $participant->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function routeEditChannel_givenAnAnonymousViewerOfSomeoneElsesRoute_hidesTheirName(): void
    {
        // Arrange
        $owner  = User::factory()->create();
        $viewer = $this->createUserWithUserRole(['echo_anonymous' => true]);
        $route  = $this->createRoute($owner, PublishedState::WORLD);

        try {
            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($viewer, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame($viewer->public_key, $result['public_key']);
            $this->assertTrue($result['anonymous']);
            $this->assertStringStartsWith('Anonymous ', $result['name']);
            $this->assertStringNotContainsString($viewer->name, $result['name']);
            $this->assertSame('#', $result['url']);
        } finally {
            $route->delete();
            $viewer->delete();
            $owner->delete();
        }
    }

    /**
     * @param Closure(DungeonRoute, LiveSession, User): ContextEvent $createEvent
     */
    #[Test]
    #[DataProvider('contextEventProvider')]
    public function broadcastWith_givenAnAnonymousViewer_returnsTheNameAndColorOfThePresenceList(Closure $createEvent): void
    {
        // Arrange
        $owner       = User::factory()->create();
        $viewer      = $this->createUserWithUserRole(['echo_anonymous' => true, 'echo_color' => '#12ab9f']);
        $route       = $this->createRoute($owner, PublishedState::WORLD);
        $liveSession = $this->createLiveSession($route, $owner);

        try {
            $routeMember       = $this->getChannelCallback($this->routeEditChannel())($viewer, $route);
            $liveSessionMember = $this->getChannelCallback($this->liveSessionChannel())($viewer, $liveSession);

            // Act
            $result = $createEvent($route, $liveSession, $viewer)->broadcastWith();

            // Assert
            $this->assertStringStartsWith('Anonymous ', $result['user']['name']);
            $this->assertSame($routeMember['name'], $result['user']['name']);
            $this->assertSame($routeMember['color'], $result['user']['color']);
            $this->assertSame($liveSessionMember, $routeMember);

            $payload = json_encode($result, JSON_THROW_ON_ERROR);
            $this->assertStringNotContainsString($viewer->name, $payload);
            $this->assertStringNotContainsString('#12ab9f', $payload);
        } finally {
            LiveSession::query()->whereKey($liveSession->id)->delete();
            $route->delete();
            $viewer->delete();
            $owner->delete();
        }
    }

    /**
     * @return array<string, array{Closure(DungeonRoute, LiveSession, User): ContextEvent}>
     */
    public static function contextEventProvider(): array
    {
        return [
            'model changed'      => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new NpcChangedEvent($route, $user, new Npc(['id' => 1]))],
            'model deleted'      => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new PathDeletedEvent($route, $user, new Path()->forceFill(['id' => 1]))],
            'color changed'      => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new UserColorChangedEvent($route, $user)],
            'live session color' => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new UserColorChangedEvent($liveSession, $user)],
            'live session state' => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new LiveSessionStateChangedEvent($liveSession, $user, ['killed' => [], 'in_combat' => [], 'obsolete' => [], 'overpulled' => [], 'players' => []])],
            'live session stop'  => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new StopEvent($liveSession, $user)],
            'invite'             => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new InviteEvent($liveSession, $user, collect())],
            'route replaced'     => [static fn(DungeonRoute $route, LiveSession $liveSession, User $user) => new RouteReplacedEvent($liveSession, $user)],
        ];
    }

    #[Test]
    public function routeEditChannel_givenAnAnonymousAuthorOfTheirOwnRoute_showsTheirName(): void
    {
        // Arrange
        $owner = $this->createUserWithUserRole(['echo_anonymous' => true]);
        $route = $this->createRoute($owner, PublishedState::WORLD);

        try {
            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($owner, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertFalse($result['anonymous']);
            $this->assertSame($owner->name, $result['name']);
            $this->assertSame(route('profile.view', $owner), $result['url']);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function mappingVersionEditChannel_givenNonAdmin_returnsFalse(): void
    {
        // Arrange
        $user    = $this->createUserWithUserRole();
        $dungeon = Dungeon::query()->firstOrFail();

        try {
            // Act
            $result = $this->getChannelCallback($this->mappingVersionEditChannel())($user, $dungeon);

            // Assert
            $this->assertFalse($result);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function mappingVersionEditChannel_givenAdmin_returnsPresenceData(): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must be admin (seed the DB).');
        $dungeon = Dungeon::query()->firstOrFail();

        // Act
        $result = $this->getChannelCallback($this->mappingVersionEditChannel())($admin, $dungeon);

        // Assert
        $this->assertIsArray($result);
        $this->assertSame($admin->public_key, $result['public_key']);
    }

    #[Test]
    public function routeEditChannel_givenUserWithNonHexEchoColor_returnsHexColor(): void
    {
        // Arrange
        $owner = $this->createUserWithUserRole(['echo_color' => 'red;}</style><script>alert(1)</script>']);
        $route = $this->createRoute($owner, PublishedState::UNPUBLISHED);

        try {
            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($owner, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertFalse($result['anonymous']);
            $this->assertMatchesRegularExpression('/^#[a-f0-9]{6}$/D', $result['color']);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function routeEditChannel_givenUserWithHexEchoColor_returnsThatColor(): void
    {
        // Arrange
        $owner = $this->createUserWithUserRole(['echo_color' => '#12ab9f']);
        $route = $this->createRoute($owner, PublishedState::UNPUBLISHED);

        try {
            // Act
            $result = $this->getChannelCallback($this->routeEditChannel())($owner, $route);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame('#12ab9f', $result['color']);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function mappingVersionEditChannel_givenAdminWithNonHexEchoColor_returnsHexColor(): void
    {
        // Arrange
        $admin = User::factory()->create(['echo_color' => 'red;}</style><script>alert(1)</script>']);
        $admin->addRole(Role::ROLE_ADMIN);
        $dungeon = Dungeon::query()->firstOrFail();

        try {
            // Act
            $result = $this->getChannelCallback($this->mappingVersionEditChannel())($admin, $dungeon);

            // Assert
            $this->assertIsArray($result);
            $this->assertSame($admin->public_key, $result['public_key']);
            $this->assertMatchesRegularExpression('/^#[a-f0-9]{6}$/D', $result['color']);
        } finally {
            $admin->delete();
        }
    }

    private function routeEditChannel(): string
    {
        return sprintf('%s-route-edit.{dungeonRoute}', config('app.type'));
    }

    private function liveSessionChannel(): string
    {
        return sprintf('%s-live-session.{liveSession}', config('app.type'));
    }

    private function mappingVersionEditChannel(): string
    {
        return sprintf('%s-mapping-version-edit.{dungeon}', config('app.type'));
    }

    /**
     * The configured broadcast driver in tests is `log`, whose auth() is a no-op - so the callbacks
     * routes/channels.php registers cannot be reached over /broadcasting/auth and are invoked
     * directly here instead, with the route model binding already resolved.
     */
    private function getChannelCallback(string $channelName): callable
    {
        /** @var array<string, callable> $channels */
        $channels = new ReflectionProperty(Broadcaster::class, 'channels')->getValue(Broadcast::driver());

        $this->assertArrayHasKey($channelName, $channels, sprintf('Channel %s is not registered', $channelName));

        return $channels[$channelName];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createUserWithUserRole(array $attributes = []): User
    {
        $user = User::factory()->create($attributes);
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createRoute(User $owner, string $publishedState, array $overrides = []): DungeonRoute
    {
        return DungeonRoute::factory()->create(array_merge([
            'author_id' => $owner->id,
            // Sandbox routes (expires_at set, which the factory does by default) are viewable by
            // anyone by design, so a view assertion on one would mean nothing
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[$publishedState],
        ], $overrides));
    }

    private function createLiveSession(DungeonRoute $dungeonRoute, User $creator): LiveSession
    {
        return LiveSession::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'user_id'          => $creator->id,
            'public_key'       => LiveSession::generateRandomPublicKey(),
        ]);
    }
}
