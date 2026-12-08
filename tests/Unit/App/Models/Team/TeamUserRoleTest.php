<?php

namespace Tests\Unit\App\Models\Team;

use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use Illuminate\Database\Eloquent\Model;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Team')]
final class TeamUserRoleTest extends PublicTestCase
{
    /**
     * @param class-string<Model> $modelClass
     */
    #[Test]
    #[DataProvider('teamUserRoleColumnProvider')]
    public function getAttribute_givenAStoredTeamUserRole_returnsTheEnumCase(string $modelClass, string $column, string $storedValue, TeamUserRole $expectedRole): void
    {
        // Arrange
        $model = new $modelClass();
        $model->setRawAttributes([$column => $storedValue]);

        // Act
        $result = $model->getAttribute($column);

        // Assert
        $this->assertSame($expectedRole, $result);
    }

    /**
     * @param class-string<Model> $modelClass
     */
    #[Test]
    #[DataProvider('teamUserRoleColumnProvider')]
    public function attributesToArray_givenAStoredTeamUserRole_returnsTheStoredString(string $modelClass, string $column, string $storedValue, TeamUserRole $expectedRole): void
    {
        // Arrange
        $model = new $modelClass();
        $model->setRawAttributes([$column => $storedValue]);
        $model->makeVisible($column);

        // Act
        $result = $model->attributesToArray();

        // Assert
        $this->assertSame($storedValue, $result[$column]);
    }

    /**
     * @return array<string, array{class-string<Model>, string, string, TeamUserRole}>
     */
    public static function teamUserRoleColumnProvider(): array
    {
        return [
            'team user member'       => [TeamUser::class, 'role', 'member', TeamUserRole::Member],
            'team user collaborator' => [TeamUser::class, 'role', 'collaborator', TeamUserRole::Collaborator],
            'team user moderator'    => [TeamUser::class, 'role', 'moderator', TeamUserRole::Moderator],
            'team user admin'        => [TeamUser::class, 'role', 'admin', TeamUserRole::Admin],
            'team default role'      => [Team::class, 'default_role', 'collaborator', TeamUserRole::Collaborator],
        ];
    }

    #[Test]
    public function getAttribute_givenANewTeam_returnsMemberAsTheDefaultRole(): void
    {
        // Arrange
        $team = new Team();

        // Act
        $result = $team->default_role;

        // Assert
        $this->assertSame(TeamUserRole::Member, $result);
    }

    #[Test]
    #[DataProvider('rankProvider')]
    public function rank_givenARole_returnsTheRankStoredInTheChangeLog(TeamUserRole $role, int $expectedRank): void
    {
        // Act
        $result = $role->rank();

        // Assert
        $this->assertSame($expectedRank, $result);
    }

    /**
     * @return array<string, array{TeamUserRole, int}>
     */
    public static function rankProvider(): array
    {
        return [
            'member'       => [TeamUserRole::Member, 1],
            'collaborator' => [TeamUserRole::Collaborator, 2],
            'moderator'    => [TeamUserRole::Moderator, 3],
            'admin'        => [TeamUserRole::Admin, 4],
        ];
    }

    #[Test]
    #[DataProvider('rankBoundaryProvider')]
    public function isAtLeast_givenARoleAndARequiredRole_returnsWhetherTheRoleIsHighEnough(TeamUserRole $role, TeamUserRole $requiredRole, bool $expectedAtLeast, bool $expectedOutranks): void
    {
        // Act
        $result = $role->isAtLeast($requiredRole);

        // Assert
        $this->assertSame($expectedAtLeast, $result);
    }

    #[Test]
    #[DataProvider('rankBoundaryProvider')]
    public function outranks_givenARoleAndAnotherRole_returnsWhetherTheRoleIsStrictlyHigher(TeamUserRole $role, TeamUserRole $requiredRole, bool $expectedAtLeast, bool $expectedOutranks): void
    {
        // Act
        $result = $role->outranks($requiredRole);

        // Assert
        $this->assertSame($expectedOutranks, $result);
    }

    /**
     * @return array<string, array{TeamUserRole, TeamUserRole, bool, bool}>
     */
    public static function rankBoundaryProvider(): array
    {
        return [
            'member below collaborator'      => [TeamUserRole::Member, TeamUserRole::Collaborator, false, false],
            'member equals member'           => [TeamUserRole::Member, TeamUserRole::Member, true, false],
            'collaborator above member'      => [TeamUserRole::Collaborator, TeamUserRole::Member, true, true],
            'collaborator below moderator'   => [TeamUserRole::Collaborator, TeamUserRole::Moderator, false, false],
            'collaborator equals itself'     => [TeamUserRole::Collaborator, TeamUserRole::Collaborator, true, false],
            'moderator above collaborator'   => [TeamUserRole::Moderator, TeamUserRole::Collaborator, true, true],
            'moderator below admin'          => [TeamUserRole::Moderator, TeamUserRole::Admin, false, false],
            'moderator equals moderator'     => [TeamUserRole::Moderator, TeamUserRole::Moderator, true, false],
            'admin above moderator'          => [TeamUserRole::Admin, TeamUserRole::Moderator, true, true],
            'admin equals admin'             => [TeamUserRole::Admin, TeamUserRole::Admin, true, false],
        ];
    }

    #[Test]
    public function casesByRankDescending_givenAllRoles_returnsAdminDownToMember(): void
    {
        // Act
        $result = TeamUserRole::casesByRankDescending();

        // Assert
        $this->assertSame([
            TeamUserRole::Admin,
            TeamUserRole::Moderator,
            TeamUserRole::Collaborator,
            TeamUserRole::Member,
        ], $result);
    }
}
