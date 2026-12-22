<?php

namespace Tests\Feature\App\Logic\Echo;

use App\Logic\Echo\EchoIdentity;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Echo')]
final class EchoIdentityTest extends PublicTestCase
{
    private User $owner;

    private User $user;

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->owner        = User::factory()->create();
        $this->user         = User::factory()->create(['echo_anonymous' => true, 'echo_color' => '#12ab9f']);
        $this->dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->owner->id, 'team_id' => null]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->dungeonRoute->delete();
        $this->user->delete();
        $this->owner->delete();

        parent::tearDown();
    }

    #[Test]
    public function forUser_givenUserWhoShowsTheirName_returnsTheirNameAndColor(): void
    {
        // Arrange
        $this->user->echo_anonymous = false;

        // Act
        $result = EchoIdentity::forUser($this->user, $this->dungeonRoute);

        // Assert
        $this->assertFalse($result->anonymous);
        $this->assertSame($this->user->name, $result->name);
        $this->assertSame($this->user->initials, $result->initials);
        $this->assertSame('#12ab9f', $result->color);
    }

    #[Test]
    public function forUser_givenAnonymousUserOnSomeoneElsesRoute_returnsAnAnonymousNameAndColor(): void
    {
        // Act
        $result = EchoIdentity::forUser($this->user, $this->dungeonRoute);

        // Assert
        $this->assertTrue($result->anonymous);
        $this->assertStringStartsWith('Anonymous ', $result->name);
        $this->assertContains(substr($result->name, strlen('Anonymous ')), config('keystoneguru.reverb.randomsuffixes'));
        $this->assertMatchesRegularExpression('/^#[a-f0-9]{6}$/D', $result->color);
        $this->assertNotSame('#12ab9f', $result->color);
    }

    #[Test]
    public function forUser_givenAnonymousAuthorOfTheRoute_returnsTheirName(): void
    {
        // Arrange
        $this->dungeonRoute->update(['author_id' => $this->user->id]);

        // Act
        $result = EchoIdentity::forUser($this->user, $this->dungeonRoute);

        // Assert
        $this->assertFalse($result->anonymous);
        $this->assertSame($this->user->name, $result->name);
    }

    #[Test]
    public function forUser_givenAnonymousUserOnATeamRoute_returnsTheirNameToTheirOwnTeamOnly(): void
    {
        // Arrange
        $team = Team::create([
            'name'         => 'Echo identity team',
            'description'  => '',
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'public_key'   => Team::generateRandomPublicKey(),
            'default_role' => TeamUserRole::Member,
        ]);
        $outsider = User::factory()->create(['echo_anonymous' => true]);

        try {
            TeamUser::create(['team_id' => $team->id, 'user_id' => $this->user->id, 'role' => TeamUserRole::Member]);
            $this->dungeonRoute->update(['team_id' => $team->id]);

            // Act
            $memberResult   = EchoIdentity::forUser($this->user, $this->dungeonRoute);
            $outsiderResult = EchoIdentity::forUser($outsider, $this->dungeonRoute);

            // Assert
            $this->assertSame($this->user->name, $memberResult->name);
            $this->assertFalse($memberResult->anonymous);
            $this->assertTrue($outsiderResult->anonymous);
        } finally {
            TeamUser::query()->where('team_id', $team->id)->delete();
            Team::query()->whereKey($team->id)->delete();
            $outsider->delete();
        }
    }

    #[Test]
    public function forUser_givenAnonymousUserOnTheSameRouteAgain_returnsTheSameIdentityOnItsLiveSession(): void
    {
        // Arrange
        $liveSession = $this->createLiveSession($this->dungeonRoute->id);

        try {
            $expected = EchoIdentity::forUser($this->user, $this->dungeonRoute);

            // Act
            $onRoute       = EchoIdentity::forUser(User::findOrFail($this->user->id), DungeonRoute::findOrFail($this->dungeonRoute->id));
            $onLiveSession = EchoIdentity::forUser($this->user, $liveSession);

            // Assert
            $this->assertTrue($expected->anonymous);
            $this->assertEquals($expected, $onRoute);
            $this->assertEquals($expected, $onLiveSession);
        } finally {
            LiveSession::query()->whereKey($liveSession->id)->delete();
        }
    }

    #[Test]
    public function forUser_givenAnotherRouteOrAnotherUser_returnsAnotherColor(): void
    {
        // Arrange
        $otherUser         = User::factory()->create(['echo_anonymous' => true]);
        $otherDungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->owner->id, 'team_id' => null]);

        try {
            // Act
            $colors = [
                EchoIdentity::forUser($this->user, $this->dungeonRoute)->color,
                EchoIdentity::forUser($this->user, $otherDungeonRoute)->color,
                EchoIdentity::forUser($otherUser, $this->dungeonRoute)->color,
            ];

            // Assert
            $this->assertCount(3, array_unique($colors));
        } finally {
            $otherDungeonRoute->delete();
            $otherUser->delete();
        }
    }

    #[Test]
    public function forUser_givenLiveSessionWhoseRouteIsGone_returnsAnAnonymousName(): void
    {
        // Arrange
        $liveSession = $this->createLiveSession((int)DungeonRoute::query()->max('id') + 100000);

        try {
            // Act
            $result = EchoIdentity::forUser($this->user, $liveSession);

            // Assert
            $this->assertTrue($result->anonymous);
        } finally {
            LiveSession::query()->whereKey($liveSession->id)->delete();
        }
    }

    #[Test]
    public function forUser_givenAnonymousUserOnAMappingVersion_returnsTheirName(): void
    {
        // Act
        $result = EchoIdentity::forUser($this->user, Dungeon::query()->firstOrFail());

        // Assert
        $this->assertFalse($result->anonymous);
        $this->assertSame($this->user->name, $result->name);
    }

    private function createLiveSession(int $dungeonRouteId): LiveSession
    {
        return LiveSession::create([
            'dungeon_route_id' => $dungeonRouteId,
            'user_id'          => $this->owner->id,
            'public_key'       => LiveSession::generateRandomPublicKey(),
        ]);
    }
}
