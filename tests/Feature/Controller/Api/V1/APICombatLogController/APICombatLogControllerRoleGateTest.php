<?php

namespace Tests\Feature\Controller\Api\V1\APICombatLogController;

use App\Models\Laratrust\Role;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\TestCases\APIPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('API')]
#[Group('APICombatLog')]
#[Group(Tier::FULL)]
final class APICombatLogControllerRoleGateTest extends APIPublicTestCase
{
    #[Test]
    #[DataProvider('post_givenRoute_dataProvider')]
    public function post_givenPlainUser_returnsForbidden(string $routeName): void
    {
        $this->assertRoleIsForbidden($routeName, Role::ROLE_USER);
    }

    #[Test]
    #[DataProvider('post_givenRoute_dataProvider')]
    public function post_givenAiAgent_returnsForbidden(string $routeName): void
    {
        $this->assertRoleIsForbidden($routeName, Role::ROLE_AI_AGENT);
    }

    #[Test]
    #[DataProvider('post_givenRoute_dataProvider')]
    public function post_givenInternalTeamUser_returnsValidationErrors(string $routeName): void
    {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create();
            $user->addRole(Role::ROLE_INTERNAL_TEAM);
            $this->actingAs($user);

            // Act - an empty body passes the gate and then fails validation, so nothing is stored
            $response = $this->postJson(route($routeName), []);

            // Assert
            $response->assertUnprocessable();
            $this->assertArrayHasKey('metadata.runId', $response->json('data'));
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    #[DataProvider('post_givenRoute_dataProvider')]
    public function post_givenAdmin_returnsValidationErrors(string $routeName): void
    {
        // Arrange
        $admin = User::findOrFail(1);
        $this->assertTrue($admin->hasRole(Role::ROLE_ADMIN), 'User id=1 must be admin (seed the DB).');
        $this->assertFalse($admin->hasRole(Role::ROLE_INTERNAL_TEAM), 'The admin must pass on its own role, not internal_team.');
        $this->actingAs($admin);

        // Act
        $response = $this->postJson(route($routeName), []);

        // Assert
        $response->assertUnprocessable();
        $this->assertArrayHasKey('metadata.runId', $response->json('data'));
    }

    /**
     * @return array<string, array{string}>
     */
    public static function post_givenRoute_dataProvider(): array
    {
        return [
            'route.store'   => ['api.v1.combatlog.route.store'],
            'event.correct' => ['api.v1.combatlog.event.correct'],
        ];
    }

    private function assertRoleIsForbidden(string $routeName, string $role): void
    {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create();
            $user->addRole($role);
            $this->actingAs($user);

            // Act
            $response = $this->postJson(route($routeName), []);

            // Assert
            $response->assertStatus(StatusCode::FORBIDDEN);
            $response->assertJsonStructure(['error']);
        } finally {
            $user?->delete();
        }
    }
}
