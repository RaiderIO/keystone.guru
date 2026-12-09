<?php

namespace Tests\Feature\Controller\Team;

use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Team')]
final class TeamControllerInviteAcceptTeamUserRoleTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('inviteaccept_givenATeamDefaultRole_dataProvider')]
    public function inviteaccept_givenATeamDefaultRole_returnsAMembershipWithThatRole(TeamUserRole $defaultRole): void
    {
        $team    = null;
        $invitee = null;

        try {
            // Arrange
            $team = Team::create([
                'public_key'   => Team::generateRandomPublicKey(),
                'name'         => sprintf('test-team-%s', fake()->uuid()),
                'description'  => '',
                'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
                'default_role' => $defaultRole,
            ]);
            $invitee = User::factory()->create();
            $invitee->addRole(Role::ROLE_USER);
            $this->actingAs($invitee);

            // Act
            $response = $this->post(route('team.invite.accept', ['invitecode' => $team->invite_code]));

            // Assert
            $response->assertRedirect(route('team.edit', ['team' => $team]));
            $this->assertSame(
                $defaultRole,
                TeamUser::query()->where('team_id', $team->id)->where('user_id', $invitee->id)->value('role'),
            );
        } finally {
            if ($team !== null) {
                TeamUser::where('team_id', $team->id)->delete();
                Team::where('id', $team->id)->delete();
            }

            $invitee?->delete();
        }
    }

    /**
     * @return array<string, array{TeamUserRole}>
     */
    public static function inviteaccept_givenATeamDefaultRole_dataProvider(): array
    {
        return [
            'collaborator' => [TeamUserRole::Collaborator],
            'moderator'    => [TeamUserRole::Moderator],
        ];
    }
}
