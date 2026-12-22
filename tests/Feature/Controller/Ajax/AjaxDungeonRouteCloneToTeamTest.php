<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Controller\DungeonRouteTestBase;

#[Group('Controller')]
#[Group('DungeonRoute')]
final class AjaxDungeonRouteCloneToTeamTest extends DungeonRouteTestBase
{
    private Team $team;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::create([
            'name'         => sprintf('Clone to team test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxDungeonRouteCloneToTeamTest',
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);

        /** @var User $user */
        $user = Auth::user();

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $user->id, 'role' => TeamUserRole::Admin]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->get()->each->delete();

            $this->team->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function cloneToTeam_givenAValidTeam_clonesTheRouteIntoThatTeam(): void
    {
        // Act
        $response = $this->post($this->cloneToTeamUrl());

        // Assert
        $response->assertNoContent();

        /** @var DungeonRoute|null $clone */
        $clone = DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->first();

        $this->assertNotNull($clone);
        $this->assertSame($this->team->id, $clone->team_id);
    }

    #[Test]
    #[DataProvider('sourcePublishedStateProvider')]
    public function cloneToTeam_givenSourcePublishedState_returnsCloneInExpectedState(
        string $sourcePublishedState,
        string $expectedPublishedState,
    ): void {
        // Arrange
        $this->dungeonRoute->update(['published_state_id' => PublishedState::ALL[$sourcePublishedState]]);

        // Act
        $response = $this->post($this->cloneToTeamUrl());

        // Assert
        $response->assertNoContent();

        /** @var DungeonRoute $clone */
        $clone = DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->firstOrFail();
        $this->assertSame($expectedPublishedState, $clone->published);
        $this->assertSame($this->team->id, $clone->team_id);
        $this->assertSame(0, $clone->published_at->getTimestamp(), 'A clone that was never public has no publish date');
        $this->assertSame($sourcePublishedState, $this->dungeonRoute->refresh()->published);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function sourcePublishedStateProvider(): array
    {
        return [
            'unpublished stays unpublished'     => [PublishedState::UNPUBLISHED, PublishedState::UNPUBLISHED],
            'team stays team'                   => [PublishedState::TEAM, PublishedState::TEAM],
            'unlisted is shared with the team'  => [PublishedState::WORLD_WITH_LINK, PublishedState::TEAM],
            'published is shared with the team' => [PublishedState::WORLD, PublishedState::TEAM],
        ];
    }

    #[Test]
    public function cloneToTeam_givenAUserWhoMayNotAddRoutesToTheTeam_returnsAnErrorAndClonesNothing(): void
    {
        // Arrange - a plain member may not add routes; that takes a collaborator or higher. Not the
        // default user 1, whose site admin role may add routes to any team
        $user = null;

        try {
            $user = $this->createTeamUserWithRoutes(TeamUserRole::Member, 0);
            $this->actingAs($user);

            // Act
            $response = $this->post($this->cloneToTeamUrl());

            // Assert
            $response->assertOk();
            $response->assertExactJson(['result' => 'error']);
            $this->assertEquals(0, DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->count());
        } finally {
            $this->deleteTeamUserWithRoutes($user);
        }
    }

    #[Test]
    public function cloneToTeam_givenACollaborator_clonesTheRouteIntoThatTeam(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createTeamUserWithRoutes(TeamUserRole::Collaborator, 0);
            $this->actingAs($user);

            // Act
            $response = $this->post($this->cloneToTeamUrl());

            // Assert
            $response->assertNoContent();

            /** @var DungeonRoute $clone */
            $clone = DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->firstOrFail();
            $this->assertSame($user->id, $clone->author_id);
            $this->assertSame($this->team->id, $clone->team_id);
        } finally {
            $this->deleteTeamUserWithRoutes($user);
        }
    }

    #[Test]
    public function cloneToTeam_givenARouteTheUserMayNotView_returnsForbidden(): void
    {
        // Arrange
        $otherUser = null;

        try {
            $this->dungeonRoute->update([
                'expires_at'         => null,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $otherUser = User::factory()->create();
            $otherUser->addRole(Role::ROLE_USER);
            TeamUser::create(['team_id' => $this->team->id, 'user_id' => $otherUser->id, 'role' => TeamUserRole::Admin]);
            $this->actingAs($otherUser);

            // Act
            $response = $this->post($this->cloneToTeamUrl());

            // Assert
            $response->assertForbidden();
            $this->assertEquals(0, DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->count());
        } finally {
            if ($otherUser !== null) {
                TeamUser::query()->where('user_id', $otherUser->id)->delete();
                $otherUser->delete();
            }
        }
    }

    #[Test]
    public function cloneToTeam_givenAGuest_returnsForbiddenAndClonesNothing(): void
    {
        // Arrange
        Auth::logout();

        // Act
        $response = $this->post($this->cloneToTeamUrl());

        // Assert
        $response->assertForbidden();
        $this->assertEquals(0, DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->count());
    }

    #[Test]
    public function cloneToTeam_givenAUserAtTheirRouteLimit_returnsAnErrorAndClonesNothing(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createTeamUserWithRoutes(TeamUserRole::Admin, 1);
            config(['keystoneguru.registered_user_dungeonroute_limit' => 1]);
            $this->actingAs($user);

            // Act
            $response = $this->post($this->cloneToTeamUrl());

            // Assert
            $response->assertOk();
            $response->assertExactJson(['result' => 'error']);
            $this->assertEquals(0, DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->count());
        } finally {
            $this->deleteTeamUserWithRoutes($user);
        }
    }

    #[Test]
    public function cloneToTeam_givenAUserUnderTheirRouteLimit_clonesTheRouteIntoThatTeam(): void
    {
        // Arrange
        $user = null;

        try {
            $user = $this->createTeamUserWithRoutes(TeamUserRole::Admin, 1);
            config(['keystoneguru.registered_user_dungeonroute_limit' => 2]);
            $this->actingAs($user);

            // Act
            $response = $this->post($this->cloneToTeamUrl());

            // Assert
            $response->assertNoContent();

            /** @var DungeonRoute $clone */
            $clone = DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->firstOrFail();
            $this->assertSame($user->id, $clone->author_id);
            $this->assertSame($this->team->id, $clone->team_id);
        } finally {
            $this->deleteTeamUserWithRoutes($user);
        }
    }

    /**
     * Guards #4264: DungeonRouteSaveService::cloneRoute() is transacted, but the
     * $team->addRoute($newRoute) that follows it was not part of that transaction. A failure there
     * committed the clone anyway, leaving it assigned to no team at all - not drift, but a visibly
     * wrong outcome, since picking the team is the entire point of the request.
     */
    #[Test]
    public function cloneToTeam_givenTheTeamAssignmentFails_rollsBackTheWholeClone(): void
    {
        // Arrange - fail specifically the team assignment write, which is the only save on a
        // DungeonRoute that makes team_id dirty. By that point the clone and all of its relations
        // have already been inserted inside the same transaction.
        DungeonRoute::updating(static function (DungeonRoute $dungeonRoute): bool {
            if ($dungeonRoute->isDirty('team_id')) {
                throw new Exception('Simulated failure assigning the clone to the team');
            }

            return true;
        });

        try {
            // Act
            $response = $this->post($this->cloneToTeamUrl());

            // Assert - no half-cloned route was left behind for the user to stumble over
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertEquals(0, DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->count());
        } finally {
            // Remove only the listener registered above - DungeonRoute::flushEventListeners() would
            // also wipe DungeonRoute::boot()'s own listeners for the rest of the PHPUnit process
            Event::forget('eloquent.updating: ' . DungeonRoute::class);
        }
    }

    /**
     * Guards #4264: not every failed write throws. Team::addRoute() used to hardcode its return to
     * true and ignore save()'s result, so a 'saving' listener vetoing the assignment left the
     * transaction to commit normally - the same orphan clone as above, reached without an exception
     * and therefore invisible to the test that only covers the throwing path.
     */
    #[Test]
    public function cloneToTeam_givenTheTeamAssignmentIsVetoed_rollsBackTheWholeClone(): void
    {
        // Arrange - veto rather than throw: returning false from 'saving' aborts the write silently.
        // Scoped to an update (exists === true), because on the clone's own insert every attribute
        // counts as dirty and this would veto the creation instead of the team assignment
        DungeonRoute::saving(static fn(DungeonRoute $dungeonRoute): bool => !$dungeonRoute->exists ||
            !$dungeonRoute->isDirty('team_id'));

        try {
            // Act
            $response = $this->post($this->cloneToTeamUrl());

            // Assert - no half-cloned route was left behind for the user to stumble over
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertEquals(0, DungeonRoute::query()->where('clone_of', $this->dungeonRoute->public_key)->count());
        } finally {
            // Remove only the listener registered above - DungeonRoute::flushEventListeners() would
            // also wipe DungeonRoute::boot()'s own listeners for the rest of the PHPUnit process
            Event::forget('eloquent.saving: ' . DungeonRoute::class);
        }
    }

    private function createTeamUserWithRoutes(TeamUserRole $role, int $routeCount): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);
        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $user->id, 'role' => $role]);

        DungeonRoute::factory()->count($routeCount)->create(['author_id' => $user->id, 'expires_at' => null]);

        return $user;
    }

    private function deleteTeamUserWithRoutes(?User $user): void
    {
        if ($user === null) {
            return;
        }

        DungeonRoute::query()->where('author_id', $user->id)->get()->each->delete();
        TeamUser::query()->where('user_id', $user->id)->delete();
        $user->delete();
    }

    private function cloneToTeamUrl(): string
    {
        return sprintf(
            '/ajax/%s/clone/team/%s',
            $this->dungeonRoute->getRouteKey(),
            $this->team->getRouteKey(),
        );
    }
}
