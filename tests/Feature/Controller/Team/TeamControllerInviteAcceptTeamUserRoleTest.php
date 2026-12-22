<?php

namespace Tests\Feature\Controller\Team;

use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCases\PublicTestCase;

#[Group('Team')]
final class TeamControllerInviteAcceptTeamUserRoleTest extends PublicTestCase
{
    #[Test]
    #[TestWith([TeamUserRole::Collaborator])]
    #[TestWith([TeamUserRole::Moderator])]
    #[TestWith([TeamUserRole::Admin])]
    public function inviteaccept_givenATeamStoredWithAHigherDefaultRole_addsThemAsMember(TeamUserRole $storedDefaultRole): void
    {
        $team    = null;
        $invitee = null;

        try {
            // Arrange
            $team = Team::create([
                'public_key'  => Team::generateRandomPublicKey(),
                'name'        => sprintf('test-team-%s', fake()->uuid()),
                'description' => '',
                'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
            ]);
            Team::query()->whereKey($team->id)->toBase()->update(['default_role' => $storedDefaultRole->value]);
            $this->assertDatabaseHas('teams', ['id' => $team->id, 'default_role' => $storedDefaultRole->value]);

            $invitee = User::factory()->create();
            $invitee->addRole(Role::ROLE_USER);
            $this->actingAs($invitee);

            // Act
            $response = $this->post(route('team.invite.accept', ['invitecode' => $team->invite_code]));

            // Assert
            $response->assertRedirect(route('team.edit', ['team' => $team]));
            $this->assertSame(
                TeamUserRole::Member,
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
}
