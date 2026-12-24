<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\Laratrust\Role;
use App\Models\Mapping\MappingVersion;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * The requirement, tag and favourite filters of /ajax/routes for a logged-in, non-admin user's own routes.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteControllerListFilterTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function get_givenTagsAsTheLiteralStringUndefined_returnsTheRoutesUnfiltered(): void
    {
        // Arrange
        $user  = null;
        $route = null;

        try {
            $user  = $this->createUserWithUserRole();
            $route = $this->createOwnRoute($user);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['tags' => 'undefined']));

            // Assert
            $response->assertOk();
            $this->assertSame([$route->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $route?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenFavoritesFlag_returnsOnlyTheFavoritedRoute(): void
    {
        // Arrange
        $user          = null;
        $otherUser     = null;
        $favoriteRoute = null;
        $otherRoute    = null;

        try {
            $user          = $this->createUserWithUserRole();
            $favoriteRoute = $this->createOwnRoute($user);
            $otherRoute    = $this->createOwnRoute($user);
            DungeonRouteFavorite::query()->create([
                'dungeon_route_id' => $favoriteRoute->id,
                'user_id'          => $user->id,
            ]);
            // Favourited, but by someone else
            $otherUser = $this->createUserWithUserRole();
            DungeonRouteFavorite::query()->create([
                'dungeon_route_id' => $otherRoute->id,
                'user_id'          => $otherUser->id,
            ]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['favorites' => 1]));

            // Assert
            $response->assertOk();
            $this->assertSame([$favoriteRoute->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            if ($user !== null) {
                DungeonRouteFavorite::query()->where('user_id', $user->id)->delete();
            }
            if ($otherUser !== null) {
                DungeonRouteFavorite::query()->where('user_id', $otherUser->id)->delete();
            }
            $favoriteRoute?->delete();
            $otherRoute?->delete();
            $user?->delete();
            $otherUser?->delete();
        }
    }

    #[Test]
    public function get_givenNoFavoritesFlag_returnsEveryOwnRoute(): void
    {
        // Arrange
        $user          = null;
        $favoriteRoute = null;
        $otherRoute    = null;

        try {
            $user          = $this->createUserWithUserRole();
            $favoriteRoute = $this->createOwnRoute($user);
            $otherRoute    = $this->createOwnRoute($user);
            DungeonRouteFavorite::query()->create([
                'dungeon_route_id' => $favoriteRoute->id,
                'user_id'          => $user->id,
            ]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery([]));

            // Assert
            $response->assertOk();
            $publicKeys = array_column($response->json('data'), 'public_key');
            sort($publicKeys);
            $expected = [$favoriteRoute->public_key, $otherRoute->public_key];
            sort($expected);
            $this->assertSame($expected, $publicKeys);
        } finally {
            if ($user !== null) {
                DungeonRouteFavorite::query()->where('user_id', $user->id)->delete();
            }
            $favoriteRoute?->delete();
            $otherRoute?->delete();
            $user?->delete();
        }
    }

    #[Test]
    public function get_givenEnoughEnemyForcesRequirement_returnsOnlyTheRouteThatMeetsTheRequiredForces(): void
    {
        // Arrange
        $user          = null;
        $completeRoute = null;
        $shortRoute    = null;

        try {
            $user = $this->createUserWithUserRole();
            /** @var MappingVersion $mappingVersion */
            $mappingVersion = MappingVersion::query()->where('enemy_forces_required', '>', 1)->orderByDesc('id')->firstOrFail();
            $required       = $mappingVersion->enemy_forces_required;
            $attributes     = [
                'dungeon_id'         => $mappingVersion->dungeon_id,
                'mapping_version_id' => $mappingVersion->id,
                'teeming'            => false,
            ];
            $completeRoute = $this->createOwnRoute($user, [...$attributes, 'enemy_forces' => $required]);
            $shortRoute    = $this->createOwnRoute($user, [...$attributes, 'enemy_forces' => $required - 1]);
            $this->actingAs($user);

            // Act
            $response = $this->get($this->mineQuery(['requirements' => ['enough_enemy_forces']]));

            // Assert
            $response->assertOk();
            $this->assertSame([$completeRoute->public_key], array_column($response->json('data'), 'public_key'));
        } finally {
            $completeRoute?->delete();
            $shortRoute?->delete();
            $user?->delete();
        }
    }

    private function createUserWithUserRole(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        return $user;
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createOwnRoute(User $user, array $attributes = []): DungeonRoute
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(challengeMode: true, dungeonActive: true);

        return DungeonRoute::factory()->create(array_merge([
            'author_id'          => $user->id,
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            // A sandbox route never shows up in a route table
            'expires_at' => null,
        ], $attributes));
    }

    /**
     * @param array<string, mixed> $scopeParameters
     */
    private function mineQuery(array $scopeParameters): string
    {
        return sprintf(
            '/ajax/routes?%s',
            http_build_query(array_merge([
                'draw'    => 1,
                'start'   => 0,
                'length'  => 25,
                'columns' => [
                    [
                        'data'       => 'title',
                        'name'       => 'title',
                        'searchable' => 'true',
                        'orderable'  => 'true',
                        'search'     => ['value' => '', 'regex' => 'false'],
                    ],
                ],
                'mine' => 1,
            ], $scopeParameters)),
        );
    }
}
