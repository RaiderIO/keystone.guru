<?php

namespace Tests\Feature\Policy;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use App\Policies\TeamPolicy;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCases\PublicTestCase;

/**
 * changeRole() absorbed Team::canChangeRole(), which AjaxTeamController used to call inline after
 * the (coarser) moderator gate. These tests pin the rank ordering that logic enforces.
 */
#[Group('Policy')]
#[Group('TeamPolicy')]
final class TeamPolicyTest extends PublicTestCase
{
    private TeamPolicy $policy;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->policy = new TeamPolicy();
    }

    #[Test]
    #[DataProvider('changeRoleProvider')]
    public function changeRole_givenRanks_returnsExpected(
        TeamUserRole $actorRole,
        TeamUserRole $targetRole,
        TeamUserRole $newRole,
        bool         $expected,
    ): void {
        // Arrange
        $actor  = User::factory()->create();
        $target = User::factory()->create();
        $team   = $this->createTeam();
        $this->addMember($team, $actor, $actorRole);
        $this->addMember($team, $target, $targetRole);

        try {
            // Act & Assert
            $this->assertSame($expected, $this->policy->changeRole($actor, self::freshModel($team), $target, $newRole));
        } finally {
            $team->delete();
            $target->delete();
            $actor->delete();
        }
    }

    /**
     * @return array<string, array{0: TeamUserRole, 1: TeamUserRole, 2: TeamUserRole, 3: bool}>
     */
    public static function changeRoleProvider(): array
    {
        return [
            'admin promotes a member to moderator'          => [TeamUserRole::Admin, TeamUserRole::Member, TeamUserRole::Moderator, true],
            'moderator promotes a member to collaborator'   => [TeamUserRole::Moderator, TeamUserRole::Member, TeamUserRole::Collaborator, true],
            'moderator may not promote past their own rank' => [TeamUserRole::Moderator, TeamUserRole::Member, TeamUserRole::Admin, false],
            'moderator may not change an admin'             => [TeamUserRole::Moderator, TeamUserRole::Admin, TeamUserRole::Member, false],
            'a plain member may not change anyone'          => [TeamUserRole::Member, TeamUserRole::Member, TeamUserRole::Moderator, false],
            'a collaborator may not change anyone'          => [TeamUserRole::Collaborator, TeamUserRole::Member, TeamUserRole::Moderator, false],
        ];
    }

    #[Test]
    public function changeRole_givenNonMemberActor_returnsDenied(): void
    {
        // Arrange
        $outsider = User::factory()->create();
        $target   = User::factory()->create();
        $team     = $this->createTeam();
        $this->addMember($team, $target, TeamUserRole::Member);

        try {
            // Act & Assert
            $this->assertFalse(
                $this->policy->changeRole($outsider, self::freshModel($team), $target, TeamUserRole::Moderator),
            );
        } finally {
            $team->delete();
            $target->delete();
            $outsider->delete();
        }
    }

    #[Test]
    #[DataProvider('changeRoleSiteAdminProvider')]
    public function changeRole_givenASiteAdminOutsideTheTeam_returnsExpected(
        TeamUserRole $targetRole,
        TeamUserRole $newRole,
        bool         $withSecondAdmin,
        bool         $expected,
    ): void {
        // Arrange
        $siteAdmin   = $this->createSiteAdmin();
        $target      = User::factory()->create();
        $secondAdmin = User::factory()->create();
        $team        = $this->createTeam();
        $this->addMember($team, $target, $targetRole);
        if ($withSecondAdmin) {
            $this->addMember($team, $secondAdmin, TeamUserRole::Admin);
        }

        try {
            // Act
            $result = $this->policy->changeRole($siteAdmin, self::freshModel($team), $target, $newRole);

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $team->delete();
            $secondAdmin->delete();
            $target->delete();
            $siteAdmin->delete();
        }
    }

    /**
     * @return array<string, array{0: TeamUserRole, 1: TeamUserRole, 2: bool, 3: bool}>
     */
    public static function changeRoleSiteAdminProvider(): array
    {
        return [
            'promotes a member to admin'                   => [TeamUserRole::Member, TeamUserRole::Admin, false, true],
            'demotes a moderator to member'                => [TeamUserRole::Moderator, TeamUserRole::Member, false, true],
            'demotes an admin while another admin remains' => [TeamUserRole::Admin, TeamUserRole::Moderator, true, true],
            'may not demote the team\'s only admin'        => [TeamUserRole::Admin, TeamUserRole::Moderator, false, false],
        ];
    }

    #[Test]
    public function removeMember_givenASiteAdminOutsideTheTeamRemovingTheTeamAdmin_returnsAllowed(): void
    {
        // Arrange
        $siteAdmin = $this->createSiteAdmin();
        $target    = User::factory()->create();
        $team      = $this->createTeam();
        $this->addMember($team, $target, TeamUserRole::Admin);

        try {
            // Act
            $result = $this->policy->removeMember($siteAdmin, self::freshModel($team), $target);

            // Assert
            $this->assertTrue($result);
        } finally {
            $team->delete();
            $target->delete();
            $siteAdmin->delete();
        }
    }

    #[Test]
    public function removeMember_givenASiteAdminAndATargetOutsideTheTeam_returnsDenied(): void
    {
        // Arrange
        $siteAdmin = $this->createSiteAdmin();
        $target    = User::factory()->create();
        $team      = $this->createTeam();

        try {
            // Act
            $result = $this->policy->removeMember($siteAdmin, self::freshModel($team), $target);

            // Assert
            $this->assertFalse($result);
        } finally {
            $team->delete();
            $target->delete();
            $siteAdmin->delete();
        }
    }

    #[Test]
    public function removeRoute_givenAModeratorAndAnotherMembersRoute_returnsAllowed(): void
    {
        // Arrange
        $user   = User::factory()->create();
        $author = User::factory()->create();
        $team   = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Moderator);
        $this->addMember($team, $author, TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $author->id, 'team_id' => $team->id]);

        try {
            // Act
            $result = $this->policy->removeRoute($user, self::freshModel($team), $dungeonRoute);

            // Assert
            $this->assertTrue($result);
        } finally {
            $dungeonRoute->delete();
            $team->delete();
            $author->delete();
            $user->delete();
        }
    }

    #[Test]
    public function removeRoute_givenAPlainMemberAndTheirOwnRoute_returnsAllowed(): void
    {
        // Arrange - a member demoted from collaborator still holds the routes they added before
        $user = User::factory()->create();
        $team = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Member);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $user->id, 'team_id' => $team->id]);

        try {
            // Act
            $result = $this->policy->removeRoute($user, self::freshModel($team), $dungeonRoute);

            // Assert
            $this->assertTrue($result);
        } finally {
            $dungeonRoute->delete();
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function removeRoute_givenAPlainMemberAndAnotherMembersRoute_returnsDenied(): void
    {
        // Arrange
        $user   = User::factory()->create();
        $author = User::factory()->create();
        $team   = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Member);
        $this->addMember($team, $author, TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $author->id, 'team_id' => $team->id]);

        try {
            // Act
            $result = $this->policy->removeRoute($user, self::freshModel($team), $dungeonRoute);

            // Assert
            $this->assertFalse($result);
        } finally {
            $dungeonRoute->delete();
            $team->delete();
            $author->delete();
            $user->delete();
        }
    }

    #[Test]
    public function removeRoute_givenAnOutsiderAndTheirOwnRouteOnTheTeam_returnsDenied(): void
    {
        // Arrange - authorship alone is not enough; the remover must still be part of the team
        $user         = User::factory()->create();
        $team         = $this->createTeam();
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $user->id, 'team_id' => $team->id]);

        try {
            // Act
            $result = $this->policy->removeRoute($user, self::freshModel($team), $dungeonRoute);

            // Assert
            $this->assertFalse($result);
        } finally {
            $dungeonRoute->delete();
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function removeRoute_givenACollaboratorAndTheirOwnRoute_returnsAllowed(): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $user->id, 'team_id' => $team->id]);

        try {
            // Act
            $result = $this->policy->removeRoute($user, self::freshModel($team), $dungeonRoute);

            // Assert
            $this->assertTrue($result);
        } finally {
            $dungeonRoute->delete();
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function removeRoute_givenACollaboratorAndAnotherMembersRoute_returnsDenied(): void
    {
        // Arrange
        $user   = User::factory()->create();
        $author = User::factory()->create();
        $team   = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Collaborator);
        $this->addMember($team, $author, TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $author->id, 'team_id' => $team->id]);

        try {
            // Act
            $result = $this->policy->removeRoute($user, self::freshModel($team), $dungeonRoute);

            // Assert
            $this->assertFalse($result);
        } finally {
            $dungeonRoute->delete();
            $team->delete();
            $author->delete();
            $user->delete();
        }
    }

    #[Test]
    public function removeRoute_givenASiteAdminOutsideTheTeam_returnsAllowed(): void
    {
        // Arrange
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_ADMIN);
        $author = User::factory()->create();
        $team   = $this->createTeam();
        $this->addMember($team, $author, TeamUserRole::Collaborator);
        $dungeonRoute = DungeonRoute::factory()->create(['author_id' => $author->id, 'team_id' => $team->id]);

        try {
            // Act
            $result = $this->policy->removeRoute($user, self::freshModel($team), $dungeonRoute);

            // Assert
            $this->assertTrue($result);
        } finally {
            $dungeonRoute->delete();
            $team->delete();
            $author->delete();
            $user->delete();
        }
    }

    #[Test]
    #[TestWith([TeamUserRole::Admin, true])]
    #[TestWith([TeamUserRole::Moderator, true])]
    #[TestWith([TeamUserRole::Collaborator, true])]
    #[TestWith([TeamUserRole::Member, false])]
    public function addRoute_givenTeamRole_returnsAllowedForCollaboratorsAndUp(TeamUserRole $role, bool $expected): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();
        $this->addMember($team, $user, $role);

        try {
            // Act
            $result = $this->policy->addRoute($user, self::freshModel($team));

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function addRoute_givenANonMember_returnsDenied(): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();

        try {
            // Act
            $result = $this->policy->addRoute($user, self::freshModel($team));

            // Assert
            $this->assertFalse($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function addRoute_givenASiteAdminOutsideTheTeam_returnsDenied(): void
    {
        // Arrange - a site admin's own routes do not belong on a team they are not part of
        $user = $this->createSiteAdmin();
        $team = $this->createTeam();

        try {
            // Act
            $result = $this->policy->addRoute($user, self::freshModel($team));

            // Assert
            $this->assertFalse($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function addRoute_givenASiteAdminWhoIsACollaborator_returnsAllowed(): void
    {
        // Arrange - positive control: the site admin role neither grants nor blocks the team role's right
        $user = $this->createSiteAdmin();
        $team = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Collaborator);

        try {
            // Act
            $result = $this->policy->addRoute($user, self::freshModel($team));

            // Assert
            $this->assertTrue($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function edit_givenASiteAdminOutsideTheTeam_returnsAllowed(): void
    {
        // Arrange
        $user = $this->createSiteAdmin();
        $team = $this->createTeam();

        try {
            // Act
            $result = $this->policy->edit($user, self::freshModel($team));

            // Assert
            $this->assertTrue($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[TestWith(['delete'])]
    #[TestWith(['refreshInviteLink'])]
    public function teamAdminAbilities_givenASiteAdminOutsideTheTeam_returnsAllowed(string $ability): void
    {
        // Arrange
        $user = $this->createSiteAdmin();
        $team = $this->createTeam();

        try {
            // Act
            $result = $this->policy->{$ability}($user, $team->fresh());

            // Assert
            $this->assertTrue($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[TestWith(['delete'])]
    #[TestWith(['refreshInviteLink'])]
    public function teamAdminAbilities_givenANonMember_returnsDenied(string $ability): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();

        try {
            // Act
            $result = $this->policy->{$ability}($user, $team->fresh());

            // Assert
            $this->assertFalse($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[TestWith([TeamUserRole::Admin, true])]
    #[TestWith([TeamUserRole::Moderator, false])]
    #[TestWith([TeamUserRole::Member, false])]
    public function delete_givenTeamRole_returnsAllowedOnlyForTeamAdmins(TeamUserRole $role, bool $expected): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();
        $this->addMember($team, $user, $role);

        try {
            // Act
            $result = $this->policy->delete($user, self::freshModel($team));

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[TestWith([TeamUserRole::Admin, true])]
    #[TestWith([TeamUserRole::Moderator, true])]
    #[TestWith([TeamUserRole::Collaborator, false])]
    #[TestWith([TeamUserRole::Member, false])]
    #[TestWith([null, false])]
    public function manageTags_givenTeamRole_returnsAllowedOnlyForModerators(?TeamUserRole $role, bool $expected): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();
        if ($role !== null) {
            $this->addMember($team, $user, $role);
        }

        try {
            // Act
            $result = $this->policy->manageTags($user, self::freshModel($team));

            // Assert
            $this->assertSame($expected, $result->allowed());
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[TestWith([TeamUserRole::Moderator, true])]
    #[TestWith([TeamUserRole::Collaborator, false])]
    #[TestWith([TeamUserRole::Member, false])]
    public function refreshInviteLink_givenTeamRole_returnsAllowedOnlyForModerators(TeamUserRole $role, bool $expected): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();
        $this->addMember($team, $user, $role);

        try {
            // Act
            $result = $this->policy->refreshInviteLink($user, self::freshModel($team));

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    #[TestWith([TeamUserRole::Admin, true])]
    #[TestWith([TeamUserRole::Moderator, true])]
    #[TestWith([TeamUserRole::Collaborator, false])]
    #[TestWith([TeamUserRole::Member, false])]
    public function update_givenTeamRole_returnsAllowedOnlyForModerators(TeamUserRole $role, bool $expected): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();
        $this->addMember($team, $user, $role);

        try {
            // Act
            $result = $this->policy->update($user, self::freshModel($team));

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function update_givenSiteAdminWhoIsAPlainTeamMember_returnsAllowed(): void
    {
        // Arrange
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_ADMIN);
        $team = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Member);

        try {
            // Act
            $result = $this->policy->update($user, self::freshModel($team));

            // Assert
            $this->assertTrue($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function edit_givenMemberAndOutsider_returnsAllowedOnlyForTheMember(): void
    {
        // Arrange
        $member   = User::factory()->create();
        $outsider = User::factory()->create();
        $team     = $this->createTeam();
        $this->addMember($team, $member, TeamUserRole::Member);

        try {
            // Act
            $memberResult   = $this->policy->edit($member, self::freshModel($team));
            $outsiderResult = $this->policy->edit($outsider, self::freshModel($team));

            // Assert
            $this->assertTrue($memberResult);
            $this->assertFalse($outsiderResult);
        } finally {
            $team->delete();
            $outsider->delete();
            $member->delete();
        }
    }

    #[Test]
    #[DataProvider('removeMemberProvider')]
    public function removeMember_givenRanks_returnsExpected(TeamUserRole $actorRole, TeamUserRole $targetRole, bool $expected): void
    {
        // Arrange
        $actor  = User::factory()->create();
        $target = User::factory()->create();
        $team   = $this->createTeam();
        $this->addMember($team, $actor, $actorRole);
        $this->addMember($team, $target, $targetRole);

        try {
            // Act
            $result = $this->policy->removeMember($actor, self::freshModel($team), $target);

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            $team->delete();
            $target->delete();
            $actor->delete();
        }
    }

    /**
     * @return array<string, array{0: TeamUserRole, 1: TeamUserRole, 2: bool}>
     */
    public static function removeMemberProvider(): array
    {
        return [
            'admin removes a moderator'            => [TeamUserRole::Admin, TeamUserRole::Moderator, true],
            'moderator removes a collaborator'     => [TeamUserRole::Moderator, TeamUserRole::Collaborator, true],
            'moderator may not remove an admin'    => [TeamUserRole::Moderator, TeamUserRole::Admin, false],
            'moderator may not remove a moderator' => [TeamUserRole::Moderator, TeamUserRole::Moderator, false],
            'collaborator may not remove a member' => [TeamUserRole::Collaborator, TeamUserRole::Member, false],
        ];
    }

    #[Test]
    public function removeMember_givenAPlainMemberRemovingThemselves_returnsAllowed(): void
    {
        // Arrange
        $user = User::factory()->create();
        $team = $this->createTeam();
        $this->addMember($team, $user, TeamUserRole::Member);

        try {
            // Act
            $result = $this->policy->removeMember($user, self::freshModel($team), $user);

            // Assert
            $this->assertTrue($result);
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function removeMember_givenAnOutsider_returnsDenied(): void
    {
        // Arrange - the outsider has no role at all, so no rank comparison can allow it
        $outsider = User::factory()->create();
        $target   = User::factory()->create();
        $team     = $this->createTeam();
        $this->addMember($team, $target, TeamUserRole::Member);

        try {
            // Act
            $result = $this->policy->removeMember($outsider, self::freshModel($team), $target);

            // Assert
            $this->assertFalse($result);
        } finally {
            $team->delete();
            $target->delete();
            $outsider->delete();
        }
    }

    private function createSiteAdmin(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_ADMIN);

        return $user;
    }

    private function createTeam(): Team
    {
        return Team::create([
            'name'         => sprintf('Policy test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by TeamPolicyTest',
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);
    }

    private function addMember(Team $team, User $user, TeamUserRole $role): void
    {
        TeamUser::create([
            'team_id' => $team->id,
            'user_id' => $user->id,
            'role'    => $role,
        ]);
    }
}
