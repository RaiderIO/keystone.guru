<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ActsAsNonAdmin;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('User')]
#[Group(Tier::FULL)]
final class AjaxUserControllerTest extends AjaxPublicTestCase
{
    use ActsAsNonAdmin;

    #[Test]
    public function get_givenColumnEntryWithNameOnly_returnsOk(): void
    {
        // Arrange - a columns[] entry that carries a name but neither 'searchable' nor 'orderable',
        // as seen in PHP-LARAVEL-S9 (#4438): a partial datatables columns payload from the client
        $query = http_build_query([
            'draw'    => 1,
            'start'   => 0,
            'length'  => 25,
            'columns' => [
                [
                    'data' => 0,
                    'name' => 'name',
                ],
            ],
            'search' => ['value' => '', 'regex' => 'false'],
        ]);

        // Act
        $response = $this->get(sprintf('/ajax/admin/user?%s', $query));

        // Assert
        $response->assertOk();
        $this->assertUserRowsAreDecorated($response);
    }

    #[Test]
    public function get_givenOrderWithoutDirection_returnsOk(): void
    {
        // Arrange - an order[] entry that names a column but omits 'dir'
        $query = http_build_query([
            'draw'    => 1,
            'start'   => 0,
            'length'  => 25,
            'columns' => [
                [
                    'data'       => 0,
                    'name'       => 'name',
                    'searchable' => 'true',
                    'orderable'  => 'true',
                    'search'     => ['value' => '', 'regex' => 'false'],
                ],
            ],
            'order'  => [['column' => 0]],
            'search' => ['value' => '', 'regex' => 'false'],
        ]);

        // Act
        $response = $this->get(sprintf('/ajax/admin/user?%s', $query));

        // Assert
        $response->assertOk();
        $this->assertUserRowsAreDecorated($response);
    }

    #[Test]
    public function get_givenUserWithRoutes_returnsRouteCountWithoutLoadingTheRoutes(): void
    {
        $author        = null;
        $dungeonRoutes = collect();

        try {
            // Arrange
            $author        = User::factory()->create(['name' => sprintf('RouteCountAuthor%s', uniqid())]);
            $dungeonRoutes = DungeonRoute::factory()->count(2)->create(['author_id' => $author->id]);

            $retrievedDungeonRoutes = 0;
            Event::listen(sprintf('eloquent.retrieved: %s', DungeonRoute::class), static function () use (&$retrievedDungeonRoutes) {
                $retrievedDungeonRoutes++;
            });

            $query = http_build_query([
                'draw'    => 1,
                'start'   => 0,
                'length'  => 25,
                'columns' => [
                    [
                        'data'       => 0,
                        'name'       => 'name',
                        'searchable' => 'true',
                        'orderable'  => 'true',
                        'search'     => ['value' => $author->name, 'regex' => 'false'],
                    ],
                ],
                'search' => ['value' => '', 'regex' => 'false'],
            ]);

            // Act
            $response = $this->get(sprintf('/ajax/admin/user?%s', $query));

            // Assert
            $response->assertOk();
            $response->assertJsonCount(1, 'data');
            $response->assertJsonPath('data.0.id', $author->id);
            $response->assertJsonPath('data.0.routes', 2);
            $this->assertSame(0, $retrievedDungeonRoutes);
        } finally {
            $dungeonRoutes->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->delete());
            $author?->delete();
        }
    }

    #[Test]
    public function store_givenAMapFacadeStyle_updatesIt(): void
    {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create(['map_facade_style' => MapFacadeStyle::Facade]);
            $user->addRole(Role::ROLE_USER);
            $this->actingAs($user);

            // Act
            $response = $this->putJson(sprintf('/ajax/user/%s', $user->public_key), [
                'map_facade_style' => MapFacadeStyle::SplitFloors->value,
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame(MapFacadeStyle::SplitFloors, $user->refresh()->map_facade_style);
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function store_givenAnEmptyMapFacadeStyle_returnsValidationErrorAndKeepsIt(): void
    {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create(['map_facade_style' => MapFacadeStyle::Facade]);
            $user->addRole(Role::ROLE_USER);
            $this->actingAs($user);

            // Act
            $response = $this->putJson(sprintf('/ajax/user/%s', $user->public_key), [
                'map_facade_style' => '',
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['map_facade_style']);
            $this->assertSame(MapFacadeStyle::Facade, $user->refresh()->map_facade_style);
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function store_givenAnEmptyKillZonePathWeight_returnsValidationErrorAndKeepsIt(): void
    {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create(['kill_zone_path_weight' => 3]);
            $user->addRole(Role::ROLE_USER);
            $this->actingAs($user);

            // Act
            $response = $this->putJson(sprintf('/ajax/user/%s', $user->public_key), [
                'kill_zone_path_weight' => '',
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['kill_zone_path_weight']);
            $this->assertSame(3, (int)$user->refresh()->kill_zone_path_weight);
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function store_givenKillZonePathWalkedOff_updatesAndReturnsIt(): void
    {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create(['kill_zone_path_walked' => true]);
            $user->addRole(Role::ROLE_USER);
            $this->actingAs($user);

            // Act
            $response = $this->putJson(sprintf('/ajax/user/%s', $user->public_key), [
                'kill_zone_path_walked' => 0,
            ]);

            // Assert
            $response->assertOk();
            $response->assertJsonPath('kill_zone_path_walked', false);
            $this->assertFalse($user->refresh()->kill_zone_path_walked);
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function store_givenAnotherUsersPublicKey_returnsForbiddenAndKeepsTheirSettings(): void
    {
        $target   = null;
        $stranger = null;

        try {
            // Arrange
            $target = User::factory()->create(['kill_zone_path_walked' => true]);
            $target->addRole(Role::ROLE_USER);
            $stranger = User::factory()->create();
            $stranger->addRole(Role::ROLE_USER);
            $this->actingAs($stranger);

            // Act
            $response = $this->putJson(sprintf('/ajax/user/%s', $target->public_key), [
                'kill_zone_path_walked' => 0,
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertTrue($target->refresh()->kill_zone_path_walked);
        } finally {
            $stranger?->delete();
            $target?->delete();
        }
    }

    #[Test]
    public function store_givenNonBooleanKillZonePathWalked_returnsValidationErrorAndKeepsIt(): void
    {
        $user = null;

        try {
            // Arrange
            $user = User::factory()->create(['kill_zone_path_walked' => true]);
            $user->addRole(Role::ROLE_USER);
            $this->actingAs($user);

            // Act
            $response = $this->putJson(sprintf('/ajax/user/%s', $user->public_key), [
                'kill_zone_path_walked' => 'sometimes',
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['kill_zone_path_walked']);
            $this->assertTrue($user->refresh()->kill_zone_path_walked);
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function updateRole_givenNonAdminUserGrantingItselfAdmin_returnsForbiddenAndKeepsItsRoles(): void
    {
        // Arrange
        $user = $this->findNonAdminUser();
        $this->actingAs($user);

        try {
            // Act
            $response = $this->postJson(route('ajax.admin.user.role.update', ['user' => $user]), [
                'role'  => Role::ROLE_ADMIN,
                'grant' => true,
            ]);

            // Assert
            $this->assertRefusedByRoleMiddleware($response);
            $this->assertFalse(User::query()->findOrFail($user->id)->hasRole(Role::ROLE_ADMIN));
        } finally {
            User::query()->findOrFail($user->id)->removeRole(Role::ROLE_ADMIN);
        }
    }

    /**
     * @param TestResponse<\Symfony\Component\HttpFoundation\Response> $response
     */
    private function assertUserRowsAreDecorated(TestResponse $response): void
    {
        $response->assertJsonStructure([
            'draw',
            'recordsTotal',
            'recordsFiltered',
            'data' => [
                '*' => ['id', 'name', 'roles_string', 'role_names', 'routes', 'ip_addresses_string'],
            ],
        ]);

        $this->assertNotEmpty($response->json('data'));

        /** @var array<int, array<string, mixed>> $rows */
        $rows     = $response->json('data');
        $adminRow = collect($rows)->firstWhere('id', 1);
        $this->assertNotNull($adminRow, 'The seeded admin (id=1) must be on the first page.');
        $this->assertContains(Role::ROLE_ADMIN, $adminRow['role_names']);
    }
}
