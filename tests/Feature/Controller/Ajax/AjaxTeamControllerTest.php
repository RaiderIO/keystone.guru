<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use ArrayObject;
use Exception;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\TestCases\AjaxPublicTestCase;

/**
 * changeRole() used to read `role` straight off the request with no validation, so a missing or
 * array `role` reached TeamPolicy::changeRole()'s `string $role` parameter and 500'd instead of
 * returning a clean validation error. These tests pin the validation gap shut.
 */
#[Group('Controller')]
#[Group('Team')]
final class AjaxTeamControllerTest extends AjaxPublicTestCase
{
    private Team $team;

    private User $moderator;

    private User $member;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = $this->createTeam();

        $this->moderator = User::factory()->create();
        $this->moderator->addRole(Role::ROLE_USER);

        $this->member = User::factory()->create();
        $this->member->addRole(Role::ROLE_USER);

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $this->moderator->id, 'role' => TeamUserRole::Moderator]);
        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $this->member->id, 'role' => TeamUserRole::Member]);

        $this->actingAs($this->moderator);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->team->delete();
            $this->member->delete();
            $this->moderator->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function changeRole_givenValidRoleAndUsername_returnsNoContentAndUpdatesRole(): void
    {
        // Act
        $response = $this->put($this->changeRoleUrl(), [
            'username' => $this->member->name,
            'role'     => TeamUserRole::Collaborator->value,
        ]);

        // Assert
        $response->assertNoContent();
        $this->assertSame(
            TeamUserRole::Collaborator,
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->member->id)->value('role'),
        );
    }

    #[Test]
    public function changeRole_givenMissingRole_returnsValidationError(): void
    {
        // Act
        $response = $this->put($this->changeRoleUrl(), [
            'username' => $this->member->name,
        ]);

        // Assert
        $response->assertStatus(StatusCode::FOUND);
        $response->assertSessionHasErrors(['role']);
    }

    #[Test]
    public function changeRole_givenRoleAsArray_returnsValidationError(): void
    {
        // Act - this exact shape used to TypeError past validation and 500
        $response = $this->put($this->changeRoleUrl(), [
            'username' => $this->member->name,
            'role'     => ['not', 'a', 'string'],
        ]);

        // Assert
        $response->assertStatus(StatusCode::FOUND);
        $response->assertSessionHasErrors(['role']);
    }

    #[Test]
    public function changeRole_givenInvalidRoleValue_returnsValidationError(): void
    {
        // Act
        $response = $this->put($this->changeRoleUrl(), [
            'username' => $this->member->name,
            'role'     => 'not_a_real_role',
        ]);

        // Assert
        $response->assertStatus(StatusCode::FOUND);
        $response->assertSessionHasErrors(['role']);
    }

    #[Test]
    public function changeRole_givenUnknownUsername_returnsValidationError(): void
    {
        // Act
        $response = $this->put($this->changeRoleUrl(), [
            'username' => 'this_user_does_not_exist',
            'role'     => TeamUserRole::Collaborator->value,
        ]);

        // Assert
        $response->assertStatus(StatusCode::FOUND);
        $response->assertSessionHasErrors(['username']);
    }

    /**
     * Guards #4264: isUserAdmin() and getNewAdminUponAdminAccountDeletion() both answer from
     * getUserRole(), which re-queries team_users. Asking them *after* removeMember() had deleted
     * the row - as the controller used to - made isUserAdmin() always false, so no successor was
     * ever promoted and the team was left with no admin whatsoever.
     */
    #[Test]
    public function removeMember_givenTheAdminRemovesThemselves_promotesTheHighestRankedMember(): void
    {
        // Arrange - the moderator outranks the plain member, so they are the successor
        $admin = User::factory()->create();
        $admin->addRole(Role::ROLE_USER);

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $admin->id, 'role' => TeamUserRole::Admin]);

        $this->actingAs($admin);

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/team/%s/member/%s', $this->team->getRouteKey(), $admin->getRouteKey()));

            // Assert - the team is left with an admin who can still administrate it
            $response->assertNoContent();
            $this->assertSame(
                TeamUserRole::Admin,
                TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->moderator->id)->value('role'),
            );
        } finally {
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $admin->id)->delete();
            $admin->delete();
        }
    }

    /**
     * Guards #4264: removeMember() is transacted internally, but the admin promotion that follows
     * it was not part of that transaction. An admin removing themselves whose promotion of a
     * successor then failed left a team with no admin at all - a state
     * Team::getNewAdminUponAdminAccountDeletion() throws on, so nothing could repair it afterwards.
     */
    #[Test]
    public function removeMember_givenTheAdminPromotionFails_rollsBackTheMemberRemoval(): void
    {
        // Arrange - an admin who is about to remove themselves, leaving the moderator to promote
        $admin = User::factory()->create();
        $admin->addRole(Role::ROLE_USER);

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $admin->id, 'role' => TeamUserRole::Admin]);

        $this->actingAs($admin);

        // Fail the promotion, which is a TeamUser role update. The member removal itself is a query
        // builder delete and fires no model events, so this only trips the write that follows it
        TeamUser::updating(static function (): never {
            throw new Exception('Simulated failure promoting the new admin');
        });

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/team/%s/member/%s', $this->team->getRouteKey(), $admin->getRouteKey()));

            // Assert - the removal is undone, so the team still has an admin who can retry
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $this->assertSame(
                TeamUserRole::Admin,
                TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $admin->id)->value('role'),
            );
        } finally {
            // Remove only the listener registered above - TeamUser::flushEventListeners() would also
            // wipe its own boot() listeners for the rest of the PHPUnit process
            Event::forget('eloquent.updating: ' . TeamUser::class);

            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $admin->id)->delete();
            $admin->delete();
        }
    }

    #[Test]
    public function removeMember_givenMemberWithGiveawayFromTheFirstListedMember_revokesTheGiveaway(): void
    {
        // Arrange - setUp() added the moderator first, so they are at index 0 of the team's members
        $giveaway = PatreonAdFreeGiveaway::create([
            'giver_user_id'    => $this->moderator->id,
            'receiver_user_id' => $this->member->id,
        ]);

        try {
            $this->assertSame($this->moderator->id, $this->team->members->firstOrFail()->id, 'Arrange failed: the giver must be listed first');
            $this->team->unsetRelation('members');

            // Act
            $response = $this->delete(sprintf('/ajax/team/%s/member/%s', $this->team->getRouteKey(), $this->member->getRouteKey()));

            // Assert
            $response->assertNoContent();
            $this->assertDatabaseMissing('patreon_ad_free_giveaways', ['id' => $giveaway->id]);
        } finally {
            PatreonAdFreeGiveaway::where('id', $giveaway->id)->delete();
        }
    }

    #[Test]
    public function addRoute_givenARouteAuthoredOutsideTheTeam_returnsForbiddenAndLeavesItUnassigned(): void
    {
        // Arrange - a route with no team yet, authored by someone who is not in this team at all
        $outsider = User::factory()->create();
        $outsider->addRole(Role::ROLE_USER);

        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $outsider->id, 'team_id' => null]);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $outsider->delete();
        }
    }

    #[Test]
    public function addRoute_givenARouteAuthoredByAnotherTeamMember_returnsForbiddenAndLeavesItUnassigned(): void
    {
        // Arrange - authored by a teammate rather than by the caller, who moderates the team
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => null]);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function addRoute_givenTheCallersOwnRoute_assignsItToTheTeam(): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->moderator->id, 'team_id' => null]);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertSame($this->team->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function addRoute_givenARouteAlreadyOnAnotherTeam_returnsNotFoundAndLeavesItAssigned(): void
    {
        // Arrange - the caller's own route, which another team already holds
        $otherTeam    = $this->createTeam();
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->moderator->id, 'team_id' => $otherTeam->id]);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNotFound();
            $this->assertSame($otherTeam->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $otherTeam->delete();
        }
    }

    #[Test]
    public function addRoute_givenARouteAlreadyOnThisTeam_returnsNoContent(): void
    {
        // Arrange - a repeated request, as a double click produces
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->moderator->id, 'team_id' => $this->team->id]);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertSame($this->team->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function removeRoute_givenARouteOfAnotherTeam_returnsNotFoundAndLeavesItAssigned(): void
    {
        // Arrange - the caller moderates $this->team, but the route sits on a different team
        $otherTeam    = $this->createTeam();
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->moderator->id, 'team_id' => $otherTeam->id]);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNotFound();
            $this->assertSame($otherTeam->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $otherTeam->delete();
        }
    }

    #[Test]
    public function removeRoute_givenARouteOfThisTeam_unassignsIt(): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->moderator->id, 'team_id' => $this->team->id]);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function removeRoute_givenARouteOnNoTeam_returnsNoContent(): void
    {
        // Arrange - a repeated request, as a double click produces
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => null]);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function addAdFreeGiveaway_givenReceiverNotInTeam_returnsNotFound(): void
    {
        // Arrange - an admin giver, since User::hasPatreonBenefit() grants admins every benefit
        $giver    = $this->createAdFreeGiveawayGiver();
        $receiver = User::factory()->create();
        $receiver->addRole(Role::ROLE_USER);

        try {
            // Act
            $response = $this->actingAs($giver)->post($this->adFreeGiveawayUrl($receiver));

            // Assert
            $response->assertNotFound();
            $this->assertFalse(PatreonAdFreeGiveaway::query()->where('receiver_user_id', $receiver->id)->exists());
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $receiver->id)->delete();
            $receiver->delete();
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $giver->id)->delete();
            $giver->delete();
        }
    }

    #[Test]
    public function addAdFreeGiveaway_givenReceiverInTeam_returnsCreated(): void
    {
        // Arrange
        $giver = $this->createAdFreeGiveawayGiver();

        try {
            // Act
            $response = $this->actingAs($giver)->post($this->adFreeGiveawayUrl($this->member));

            // Assert
            $response->assertCreated();
            $this->assertTrue(
                PatreonAdFreeGiveaway::query()
                    ->where('giver_user_id', $giver->id)
                    ->where('receiver_user_id', $this->member->id)
                    ->exists(),
            );
        } finally {
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $this->member->id)->delete();
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $giver->id)->delete();
            $giver->delete();
        }
    }

    #[Test]
    public function changeRole_givenAPlainMember_returnsForbiddenAndKeepsTheRole(): void
    {
        // Arrange
        $this->actingAs($this->member);

        // Act
        $response = $this->put($this->changeRoleUrl(), [
            'username' => $this->moderator->name,
            'role'     => TeamUserRole::Member->value,
        ]);

        // Assert
        $response->assertForbidden();
        $this->assertSame(
            TeamUserRole::Moderator,
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->moderator->id)->value('role'),
        );
    }

    #[Test]
    public function changeRole_givenAModeratorPromotingPastTheirOwnRank_returnsForbiddenAndKeepsTheRole(): void
    {
        // Act
        $response = $this->put($this->changeRoleUrl(), [
            'username' => $this->member->name,
            'role'     => TeamUserRole::Admin->value,
        ]);

        // Assert
        $response->assertForbidden();
        $this->assertSame(
            TeamUserRole::Member,
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->member->id)->value('role'),
        );
    }

    #[Test]
    public function changeRole_givenASiteAdminOutsideTheTeamPromotingAMemberToAdmin_returnsNoContentAndUpdatesTheRole(): void
    {
        // Arrange
        $siteAdmin = User::factory()->create();
        $siteAdmin->addRole(Role::ROLE_ADMIN);
        $this->actingAs($siteAdmin);

        try {
            // Act
            $response = $this->put($this->changeRoleUrl(), [
                'username' => $this->member->name,
                'role'     => TeamUserRole::Admin->value,
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertSame(
                TeamUserRole::Admin,
                TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->member->id)->value('role'),
            );
        } finally {
            $siteAdmin->delete();
        }
    }

    #[Test]
    public function changeRole_givenASiteAdminDemotingTheOnlyTeamAdmin_returnsForbiddenAndKeepsTheRole(): void
    {
        // Arrange
        $siteAdmin = User::factory()->create();
        $siteAdmin->addRole(Role::ROLE_ADMIN);
        TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->moderator->id)->update(['role' => TeamUserRole::Admin]);
        $this->actingAs($siteAdmin);

        try {
            // Act
            $response = $this->put($this->changeRoleUrl(), [
                'username' => $this->moderator->name,
                'role'     => TeamUserRole::Member->value,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertSame(
                TeamUserRole::Admin,
                TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->moderator->id)->value('role'),
            );
        } finally {
            $siteAdmin->delete();
        }
    }

    #[Test]
    public function changeRole_givenAUserOutsideTheTeam_returnsForbiddenAndKeepsTheRole(): void
    {
        // Arrange
        $outsider = User::factory()->create();
        $outsider->addRole(Role::ROLE_USER);
        $this->actingAs($outsider);

        try {
            // Act
            $response = $this->put($this->changeRoleUrl(), [
                'username' => $this->member->name,
                'role'     => TeamUserRole::Collaborator->value,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertSame(
                TeamUserRole::Member,
                TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->member->id)->value('role'),
            );
        } finally {
            $outsider->delete();
        }
    }

    /**
     * The last-admin check reads team_users; two concurrent demotions only serialise on it when it runs
     * after the team row lock is taken, inside the same transaction.
     */
    #[Test]
    public function changeRole_givenASiteAdminDemotingOneOfTwoTeamAdmins_locksTheTeamBeforeReadingItsMembers(): void
    {
        // Arrange
        $siteAdmin = User::factory()->create();
        $siteAdmin->addRole(Role::ROLE_ADMIN);
        $otherAdmin = $this->createTeamUser(TeamUserRole::Admin);
        TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->moderator->id)->update(['role' => TeamUserRole::Admin]);
        $this->actingAs($siteAdmin);
        $queries = $this->recordQueries();

        try {
            // Act
            $response = $this->put($this->changeRoleUrl(), [
                'username' => $this->moderator->name,
                'role'     => TeamUserRole::Member->value,
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertTeamLockedBeforeTeamUsersRead($queries->getArrayCopy());
        } finally {
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $otherAdmin->id)->delete();
            $otherAdmin->delete();
            $siteAdmin->delete();
        }
    }

    /**
     * The successor is picked from team_users; two admins removed at once only see each other's removal
     * when that read runs after the team row lock is taken, inside the same transaction.
     */
    #[Test]
    public function removeMember_givenASiteAdminRemovingOneOfTwoTeamAdmins_locksTheTeamBeforeReadingItsMembers(): void
    {
        // Arrange
        $siteAdmin = User::factory()->create();
        $siteAdmin->addRole(Role::ROLE_ADMIN);
        $otherAdmin = $this->createTeamUser(TeamUserRole::Admin);
        TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $this->moderator->id)->update(['role' => TeamUserRole::Admin]);
        $this->actingAs($siteAdmin);
        $queries = $this->recordQueries();

        try {
            // Act
            $response = $this->delete(sprintf('/ajax/team/%s/member/%s', $this->team->getRouteKey(), $this->moderator->getRouteKey()));

            // Assert
            $response->assertNoContent();
            $this->assertTeamLockedBeforeTeamUsersRead($queries->getArrayCopy());
        } finally {
            TeamUser::query()->where('team_id', $this->team->id)->where('user_id', $otherAdmin->id)->delete();
            $otherAdmin->delete();
            $siteAdmin->delete();
        }
    }

    #[Test]
    public function addRoute_givenAPlainMember_returnsForbiddenAndLeavesItUnassigned(): void
    {
        // Arrange - the member's own route, so only the moderator requirement can refuse it
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => null]);
        $this->actingAs($this->member);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function removeRoute_givenAPlainMembersOwnRoute_unassignsIt(): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => $this->team->id]);
        $this->actingAs($this->member);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function removeRoute_givenAPlainMemberAndAnotherMembersRoute_returnsForbiddenAndLeavesItAssigned(): void
    {
        // Arrange
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->moderator->id, 'team_id' => $this->team->id]);
        $this->actingAs($this->member);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertSame($this->team->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function addRoute_givenACollaboratorsOwnRoute_assignsItToTheTeam(): void
    {
        // Arrange
        $collaborator = $this->createTeamUser(TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $collaborator->id, 'team_id' => null]);
        $this->actingAs($collaborator);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertSame($this->team->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $collaborator->delete();
        }
    }

    #[Test]
    public function addRoute_givenASiteAdminOutsideTheTeam_returnsForbiddenAndLeavesItUnassigned(): void
    {
        // Arrange - the site admin's own route, so only the missing team role stands in the way
        $siteAdmin = User::factory()->create();
        $siteAdmin->addRole(Role::ROLE_ADMIN);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $siteAdmin->id, 'team_id' => null]);
        $this->actingAs($siteAdmin);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $siteAdmin->delete();
        }
    }

    #[Test]
    public function addRoute_givenASiteAdminModeratorAddingAnotherMembersRoute_returnsForbiddenAndLeavesItUnassigned(): void
    {
        // Arrange - the team role allows adding, so only the route's authorship stands in the way
        $siteAdmin = User::factory()->create();
        $siteAdmin->addRole(Role::ROLE_ADMIN);
        $teamUser     = TeamUser::create(['team_id' => $this->team->id, 'user_id' => $siteAdmin->id, 'role' => TeamUserRole::Moderator]);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => null]);
        $this->actingAs($siteAdmin);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $teamUser->delete();
            $siteAdmin->delete();
        }
    }

    #[Test]
    public function removeRoute_givenACollaboratorsOwnRoute_unassignsIt(): void
    {
        // Arrange
        $collaborator = $this->createTeamUser(TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $collaborator->id, 'team_id' => $this->team->id]);
        $this->actingAs($collaborator);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $collaborator->delete();
        }
    }

    #[Test]
    public function removeRoute_givenACollaboratorAndAnotherMembersRoute_returnsForbiddenAndLeavesItAssigned(): void
    {
        // Arrange - the collaborator may remove routes, so only the route's authorship can refuse it
        $collaborator = $this->createTeamUser(TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => $this->team->id]);
        $this->actingAs($collaborator);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertSame($this->team->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $collaborator->delete();
        }
    }

    #[Test]
    public function addRoute_givenAUserOutsideTheTeamAddingTheirOwnRoute_returnsForbiddenAndLeavesItUnassigned(): void
    {
        // Arrange
        $outsider = User::factory()->create();
        $outsider->addRole(Role::ROLE_USER);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $outsider->id, 'team_id' => null]);
        $this->actingAs($outsider);

        try {
            // Act
            $response = $this->post($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $outsider->delete();
        }
    }

    #[Test]
    public function removeRoute_givenAUserOutsideTheTeam_returnsForbiddenAndLeavesItAssigned(): void
    {
        // Arrange
        $outsider = User::factory()->create();
        $outsider->addRole(Role::ROLE_USER);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => $this->team->id]);
        $this->actingAs($outsider);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertForbidden();
            $this->assertSame($this->team->id, DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $outsider->delete();
        }
    }

    #[Test]
    public function removeRoute_givenASiteAdminOutsideTheTeam_unassignsIt(): void
    {
        // Arrange
        $siteAdmin = User::factory()->create();
        $siteAdmin->addRole(Role::ROLE_ADMIN);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $this->member->id, 'team_id' => $this->team->id]);
        $this->actingAs($siteAdmin);

        try {
            // Act
            $response = $this->delete($this->teamRouteUrl($this->team, $dungeonRoute));

            // Assert
            $response->assertNoContent();
            $this->assertNull(DungeonRoute::query()->whereKey($dungeonRoute->id)->value('team_id'));
        } finally {
            $dungeonRoute->delete();
            $siteAdmin->delete();
        }
    }

    /**
     * @return ArrayObject<int, array{sql: string, transactionLevel: int}> Every SQL statement run from here on, in order.
     */
    private function recordQueries(): ArrayObject
    {
        /** @var ArrayObject<int, array{sql: string, transactionLevel: int}> $queries */
        $queries = new ArrayObject();
        DB::listen(static function (QueryExecuted $query) use ($queries): void {
            $queries->append(['sql' => $query->sql, 'transactionLevel' => $query->connection->transactionLevel()]);
        });

        return $queries;
    }

    /**
     * @param array<int, array{sql: string, transactionLevel: int}> $queries
     */
    private function assertTeamLockedBeforeTeamUsersRead(array $queries): void
    {
        $lockIndex = null;
        foreach ($queries as $index => ['sql' => $sql]) {
            if (str_contains($sql, 'from `teams`') && str_contains($sql, 'for update')) {
                $lockIndex = $index;
                break;
            }
        }

        $firstTeamUsersReadIndex = null;
        foreach ($queries as $index => ['sql' => $sql]) {
            if (str_starts_with($sql, 'select') && str_contains($sql, '`team_users`')) {
                $firstTeamUsersReadIndex = $index;
                break;
            }
        }

        $this->assertNotNull($lockIndex, 'The team row was never locked');
        $this->assertGreaterThan(0, $queries[$lockIndex]['transactionLevel'], 'The team row lock was released as soon as it was taken');
        $this->assertNotNull($firstTeamUsersReadIndex, 'The team\'s members were never read');
        $this->assertLessThan($firstTeamUsersReadIndex, $lockIndex, 'The team\'s members were read before its row was locked');
    }

    private function createTeamUser(TeamUserRole $role): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    private function createAdFreeGiveawayGiver(): User
    {
        $giver = User::factory()->create();
        $giver->addRole(Role::ROLE_ADMIN);

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $giver->id, 'role' => TeamUserRole::Member]);

        return $giver;
    }

    private function createTeam(): Team
    {
        return Team::create([
            'name'         => sprintf('Ajax team test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxTeamControllerTest',
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);
    }

    private function teamRouteUrl(Team $team, DungeonRoute $dungeonRoute): string
    {
        return sprintf('/ajax/team/%s/route/%s', $team->getRouteKey(), $dungeonRoute->getRouteKey());
    }

    private function adFreeGiveawayUrl(User $receiver): string
    {
        return sprintf('/ajax/team/%s/member/%s/adfree', $this->team->getRouteKey(), $receiver->getRouteKey());
    }

    private function changeRoleUrl(): string
    {
        return sprintf('/ajax/team/%s/changerole', $this->team->getRouteKey());
    }
}
