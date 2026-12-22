<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\AjaxPublicTestCase;

/**
 * The team settings endpoints: the invite link refresh.
 */
#[Group('Controller')]
#[Group('Team')]
final class AjaxTeamControllerSettingsTest extends AjaxPublicTestCase
{
    private Team $team;

    private User $teamAdmin;

    private User $moderator;

    private User $member;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->team = Team::create([
            'name'         => sprintf('Ajax team settings test %s', uniqid()),
            'public_key'   => Team::generateRandomPublicKey(),
            'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
            'description'  => 'Created by AjaxTeamControllerSettingsTest',
            'icon_file_id' => -1,
            'default_role' => TeamUserRole::Member,
        ]);

        $this->teamAdmin = $this->createTeamMember(TeamUserRole::Admin);
        $this->moderator = $this->createTeamMember(TeamUserRole::Moderator);
        $this->member    = $this->createTeamMember(TeamUserRole::Member);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->team->delete();
            $this->member->delete();
            $this->moderator->delete();
            $this->teamAdmin->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function changeRoutePublishing_givenSiteAdmin_returnsMethodNotAllowed(): void
    {
        // Arrange - AjaxPublicTestCase acts as the seeded site admin; the GET-only fallback route
        // matches every unknown path, so a PUT to one answers 405 rather than 404

        // Act
        $response = $this->putJson($this->teamUrl('routepublishing'), ['enabled' => 1]);

        // Assert
        $response->assertMethodNotAllowed();
    }

    #[Test]
    #[DataProvider('refreshInviteLink_givenModeratorOrHigher_dataProvider')]
    public function refreshInviteLink_givenModeratorOrHigher_returnsNewInviteLink(string $actor): void
    {
        // Arrange
        $this->actingAs($this->{$actor});
        $oldInviteCode = $this->team->invite_code;

        // Act
        $response = $this->postJson($this->teamUrl('refreshlink'));

        // Assert
        $response->assertOk();
        $newInviteCode = self::freshModel($this->team)->invite_code;
        $this->assertNotSame($oldInviteCode, $newInviteCode);
        $response->assertExactJson(['new_invite_link' => route('team.invite', ['invitecode' => $newInviteCode])]);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function refreshInviteLink_givenModeratorOrHigher_dataProvider(): array
    {
        return [
            'team admin' => ['teamAdmin'],
            'moderator'  => ['moderator'],
        ];
    }

    #[Test]
    public function refreshInviteLink_givenGetRequestFromModerator_returnsMethodNotAllowedAndKeepsInviteCode(): void
    {
        // Arrange
        $this->actingAs($this->moderator);
        $oldInviteCode = $this->team->invite_code;

        // Act
        $response = $this->getJson($this->teamUrl('refreshlink'));

        // Assert
        $response->assertMethodNotAllowed();
        $this->assertSame($oldInviteCode, self::freshModel($this->team)->invite_code);
    }

    #[Test]
    public function refreshInviteLink_givenPlainMember_returnsForbiddenAndKeepsInviteCode(): void
    {
        // Arrange
        $this->actingAs($this->member);

        // Act
        $response = $this->postJson($this->teamUrl('refreshlink'));

        // Assert
        $response->assertForbidden();
        $this->assertSame($this->team->invite_code, self::freshModel($this->team)->invite_code);
    }

    #[Test]
    public function refreshInviteLink_givenSiteAdminWhoIsNotInTheTeam_returnsNewInviteLink(): void
    {
        // Arrange - AjaxPublicTestCase acts as the seeded site admin, who is not a member of this team
        $oldInviteCode = $this->team->invite_code;

        // Act
        $response = $this->postJson($this->teamUrl('refreshlink'));

        // Assert
        $response->assertOk();
        $this->assertNotSame($oldInviteCode, self::freshModel($this->team)->invite_code);
    }

    #[Test]
    public function refreshInviteLink_givenUserOutsideTheTeam_returnsForbiddenAndKeepsInviteCode(): void
    {
        // Arrange
        $outsider = User::factory()->create();
        $outsider->addRole(Role::ROLE_USER);

        try {
            $this->actingAs($outsider);

            // Act
            $response = $this->postJson($this->teamUrl('refreshlink'));

            // Assert
            $response->assertForbidden();
            $this->assertSame($this->team->invite_code, self::freshModel($this->team)->invite_code);
        } finally {
            $outsider->delete();
        }
    }

    #[Test]
    public function refreshInviteLink_givenGuest_returnsUnauthorized(): void
    {
        // Arrange
        auth()->logout();

        // Act
        $response = $this->postJson($this->teamUrl('refreshlink'));

        // Assert
        $response->assertUnauthorized();
        $this->assertSame($this->team->invite_code, self::freshModel($this->team)->invite_code);
    }

    private function createTeamMember(TeamUserRole $role): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        TeamUser::create(['team_id' => $this->team->id, 'user_id' => $user->id, 'role' => $role]);

        return $user;
    }

    private function teamUrl(string $action): string
    {
        return sprintf('/ajax/team/%s/%s', $this->team->getRouteKey(), $action);
    }
}
