<?php

namespace Tests\Feature\Controller\Team;

use App\Models\Laratrust\Role;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\TeamUser;
use App\Models\User;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

/**
 * The team page's inline script and default role selector read team roles as their stored strings.
 */
#[Group('Team')]
final class TeamControllerEditTeamUserRoleTest extends PublicTestCase
{
    #[Test]
    public function edit_givenATeamModeratorAndAMember_rendersTheRolesAsStrings(): void
    {
        $team      = null;
        $moderator = null;
        $member    = null;

        try {
            // Arrange
            $team = Team::create([
                'public_key'   => Team::generateRandomPublicKey(),
                'name'         => sprintf('test-team-%s', fake()->uuid()),
                'description'  => '',
                'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
                'default_role' => TeamUserRole::Collaborator,
            ]);
            $moderator = $this->createUser();
            $member    = $this->createUser();
            $team->addMember($moderator, TeamUserRole::Moderator);
            $team->addMember($member, TeamUserRole::Member);
            $this->actingAs($moderator);

            // Act
            $response = $this->get(route('team.edit', $team));

            // Assert
            $response->assertOk();
            $response->assertSee('"currentUserRole":"moderator"', false);
            $response->assertSee(sprintf('"user_id":%d,"name":"%s"', $member->id, $member->name), false);
            $response->assertSee('"role":"member","assignable_roles":["moderator","collaborator","member"]', false);
            $response->assertSee('<option value="collaborator" selected="selected">', false);
        } finally {
            if ($team !== null) {
                TeamUser::where('team_id', $team->id)->delete();
                Team::where('id', $team->id)->delete();
            }

            $moderator?->delete();
            $member?->delete();
        }
    }

    private function createUser(): User
    {
        // A faker name may hold an apostrophe, which @json writes as '
        $user = User::factory()->create(['name' => sprintf('Team role test %s', Str::random(8))]);
        $user->addRole(Role::ROLE_USER);
        $user->legal_agreed = true;
        $user->save();

        return $user;
    }
}
