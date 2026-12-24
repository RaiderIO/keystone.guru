<?php

namespace Tests\Feature\App\Models\Team;

use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Every actor here is a plain site user, so the outcome comes from the team role alone and never from the
 * site admin bypass.
 */
#[Group('Team')]
#[Group(Tier::FULL)]
final class TeamUserRoleAuthorizationTest extends PublicTestCase
{
    #[Test]
    public function getUserRole_givenAStoredModerator_returnsTheModeratorCase(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);

            // Act
            $result = $team->getUserRole($moderator);

            // Assert
            $this->assertSame(TeamUserRole::Moderator, $result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canChangeRole_givenAModeratorPromotingAMemberToModerator_returnsTrue(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);
            $users[] = $member = $this->addMember($team, TeamUserRole::Member);

            // Act
            $result = $team->canChangeRole($moderator, $member, TeamUserRole::Moderator);

            // Assert
            $this->assertTrue($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canChangeRole_givenAModeratorPromotingAMemberToAdmin_returnsFalse(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);
            $users[] = $member = $this->addMember($team, TeamUserRole::Member);

            // Act
            $result = $team->canChangeRole($moderator, $member, TeamUserRole::Admin);

            // Assert
            $this->assertFalse($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canChangeRole_givenAModeratorDemotingAnotherModerator_returnsFalse(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);
            $users[] = $otherModerator = $this->addMember($team, TeamUserRole::Moderator);

            // Act
            $result = $team->canChangeRole($moderator, $otherModerator, TeamUserRole::Member);

            // Assert
            $this->assertFalse($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canChangeRole_givenACollaboratorDemotingAMember_returnsFalse(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $collaborator = $this->addMember($team, TeamUserRole::Collaborator);
            $users[] = $member = $this->addMember($team, TeamUserRole::Member);

            // Act
            $result = $team->canChangeRole($collaborator, $member, TeamUserRole::Member);

            // Assert
            $this->assertFalse($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function getAssignableRoles_givenAModeratorAndAMember_returnsModeratorDownToMember(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);
            $users[] = $member = $this->addMember($team, TeamUserRole::Member);

            // Act
            $result = $team->getAssignableRoles($moderator, $member);

            // Assert
            $this->assertSame([TeamUserRole::Moderator, TeamUserRole::Collaborator, TeamUserRole::Member], $result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function getAssignableRoles_givenATeamAdminAndAModerator_returnsAdminDownToMember(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $teamAdmin = $this->addMember($team, TeamUserRole::Admin);
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);

            // Act
            $result = $team->getAssignableRoles($teamAdmin, $moderator);

            // Assert
            $this->assertSame([TeamUserRole::Admin, TeamUserRole::Moderator, TeamUserRole::Collaborator, TeamUserRole::Member], $result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canAddRoute_givenACollaborator_returnsTrue(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $collaborator = $this->addMember($team, TeamUserRole::Collaborator);

            // Act
            $result = $team->canAddRoute($collaborator);

            // Assert
            $this->assertTrue($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canAddRoute_givenAMember_returnsFalse(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $member = $this->addMember($team, TeamUserRole::Member);

            // Act
            $result = $team->canAddRoute($member);

            // Assert
            $this->assertFalse($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canRemoveMember_givenAModeratorRemovingACollaborator_returnsTrue(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);
            $users[] = $collaborator = $this->addMember($team, TeamUserRole::Collaborator);

            // Act
            $result = $team->canRemoveMember($moderator, $collaborator);

            // Assert
            $this->assertTrue($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function canRemoveMember_givenAModeratorRemovingAnotherModerator_returnsFalse(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);
            $users[] = $otherModerator = $this->addMember($team, TeamUserRole::Moderator);

            // Act
            $result = $team->canRemoveMember($moderator, $otherModerator);

            // Assert
            $this->assertFalse($result);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    #[Test]
    public function getNewAdminUponAdminAccountDeletion_givenAMemberAndAModerator_returnsTheModerator(): void
    {
        $team  = null;
        $users = [];

        try {
            // Arrange
            $team    = $this->createTeam();
            $users[] = $teamAdmin = $this->addMember($team, TeamUserRole::Admin);
            $users[] = $this->addMember($team, TeamUserRole::Member);
            $users[] = $moderator = $this->addMember($team, TeamUserRole::Moderator);
            $users[] = $this->addMember($team, TeamUserRole::Collaborator);

            // Act
            $result = $team->getNewAdminUponAdminAccountDeletion($teamAdmin);

            // Assert
            $this->assertSame($moderator->id, $result?->id);
        } finally {
            $this->cleanUp($team, $users);
        }
    }

    private function createTeam(): Team
    {
        return Team::create([
            'public_key'  => fake()->unique()->uuid(),
            'name'        => sprintf('test-team-%s', fake()->uuid()),
            'description' => 'Created by TeamUserRoleAuthorizationTest',
            'invite_code' => fake()->unique()->uuid(),
        ]);
    }

    private function addMember(Team $team, TeamUserRole $role): User
    {
        $user = User::factory()->create();
        $team->addMember($user, $role);

        return $user;
    }

    /**
     * @param list<User> $users
     */
    private function cleanUp(?Team $team, array $users): void
    {
        if ($team !== null) {
            TeamUser::where('team_id', $team->id)->delete();
            Team::where('id', $team->id)->delete();
        }

        foreach ($users as $user) {
            $user->delete();
        }
    }
}
