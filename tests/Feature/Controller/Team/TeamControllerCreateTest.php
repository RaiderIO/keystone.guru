<?php

namespace Tests\Feature\Controller\Team;

use App\Models\Laratrust\Role;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Team')]
#[Group(Tier::FULL)]
final class TeamControllerCreateTest extends PublicTestCase
{
    #[Test]
    public function create_givenUser_returnsNewTeamForm(): void
    {
        // Arrange
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        try {
            // Act
            $response = $this->actingAs($user)->get(route('team.new'));

            // Assert
            $response->assertOk();
            $response->assertViewIs('team.new');
            $response->assertSee(__('view_team.new.header'));
            $response->assertSee(route('team.savenew'), false);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function create_givenGuest_redirectsToLogin(): void
    {
        // Act
        $response = $this->get(route('team.new'));

        // Assert
        $response->assertRedirect(route('login'));
    }
}
