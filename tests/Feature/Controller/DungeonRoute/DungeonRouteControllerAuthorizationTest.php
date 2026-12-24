<?php

namespace Tests\Feature\Controller\DungeonRoute;

use App\Models\Affix;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Every actor here is a plain `user`-role account: an admin passes every route policy, so it would hide a missing
 * authorization check.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class DungeonRouteControllerAuthorizationTest extends PublicTestCase
{
    #[Test]
    public function present_givenAnotherUsersUnpublishedRoute_returnsForbidden(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner, PublishedState::UNPUBLISHED);

        try {
            // Act
            $response = $this->actingAs($otherUser)->get(route('dungeonroute.present', $this->routeParameters($route)));

            // Assert
            $response->assertForbidden();
        } finally {
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function present_givenOwnUnpublishedRoute_redirectsToTheFloor(): void
    {
        // Arrange
        $owner = $this->createUser();
        $route = $this->createRoute($owner, PublishedState::UNPUBLISHED);

        try {
            // Act
            $response = $this->actingAs($owner)->get(route('dungeonroute.present', $this->routeParameters($route)));

            // Assert
            $response->assertRedirect();
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function edit_givenAnotherUsersRoute_returnsForbidden(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner, PublishedState::WORLD);

        try {
            // Act
            $response = $this->actingAs($otherUser)->get(route('dungeonroute.edit', $this->routeParameters($route)));

            // Assert
            $response->assertForbidden();
        } finally {
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function editFloor_givenAnotherUsersRoute_returnsForbidden(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner, PublishedState::WORLD);

        try {
            // Act
            $response = $this->actingAs($otherUser)->get(route('dungeonroute.edit.floor', $this->routeParameters($route) + ['floorIndex' => '1']));

            // Assert
            $response->assertForbidden();
        } finally {
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function edit_givenOwnRoute_redirectsToTheFloor(): void
    {
        // Arrange
        $owner = $this->createUser();
        $route = $this->createRoute($owner, PublishedState::WORLD);

        try {
            // Act
            $response = $this->actingAs($owner)->get(route('dungeonroute.edit', $this->routeParameters($route)));

            // Assert
            $response->assertRedirect();
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function migrateToSeasonalType_givenAnotherUsersRoute_returnsForbidden(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner, PublishedState::WORLD);

        try {
            // Act
            $response = $this->actingAs($otherUser)->post(route('dungeonroute.migrate', $this->routeParameters($route) + [
                'seasonalType' => Affix::AFFIX_ENCRYPTED,
            ]));

            // Assert
            $response->assertForbidden();
        } finally {
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function copy_givenAnotherUsersUnpublishedRoute_returnsForbiddenAndClonesNothing(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner, PublishedState::UNPUBLISHED);

        try {
            // Act
            $response = $this->actingAs($otherUser)->post(route('dungeonroute.clone', $this->routeParameters($route)));

            // Assert
            $response->assertForbidden();
            $this->assertFalse(DungeonRoute::query()->where('author_id', $otherUser->id)->exists());
        } finally {
            DungeonRoute::query()->where('author_id', $otherUser->id)->get()->each->delete();
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function claim_givenARouteThatIsNoSandboxRoute_returnsForbiddenAndKeepsTheAuthor(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner, PublishedState::WORLD);

        try {
            // Act
            $response = $this->actingAs($otherUser)->post(route('dungeonroute.claim', $this->routeParameters($route)));

            // Assert
            $response->assertForbidden();
            $this->assertSame($owner->id, $route->refresh()->author_id);
        } finally {
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    private function createUser(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::query()->where('name', Role::ROLE_USER)->firstOrFail());

        return $user;
    }

    private function createRoute(User $owner, string $publishedState): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[$publishedState],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function routeParameters(DungeonRoute $route): array
    {
        return [
            'dungeon'      => $route->dungeon,
            'dungeonroute' => $route,
            'title'        => $route->getTitleSlug(),
        ];
    }
}
