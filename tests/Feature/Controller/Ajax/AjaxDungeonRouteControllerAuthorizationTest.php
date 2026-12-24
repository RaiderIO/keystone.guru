<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\Enemies\EnemySeasonalType;
use App\Models\Laratrust\Role;
use App\Models\PublishedState;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * Every actor here is a plain `user`-role account: an admin passes every route policy, so it would hide a missing
 * `Gate::authorize` call. These routes sit behind `auth`, so guests never reach the controller.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
#[Group(Tier::FULL)]
final class AjaxDungeonRouteControllerAuthorizationTest extends AjaxPublicTestCase
{
    private const string PULL_GRADIENT = '0 #ff0000,100 #0000ff';

    #[Test]
    public function delete_givenOwner_returnsNoContentAndDeletesTheRoute(): void
    {
        // Arrange
        $owner = $this->createUser();
        $route = $this->createRoute($owner);

        try {
            // Act
            $response = $this->actingAs($owner)->delete(route('api.dungeonroute.delete', ['dungeonRoute' => $route->public_key]));

            // Assert
            $response->assertNoContent();
            $this->assertFalse(DungeonRoute::query()->whereKey($route->id)->exists());
        } finally {
            DungeonRoute::query()->find($route->id)?->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function delete_givenAnotherUser_returnsForbiddenAndKeepsTheRoute(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner);

        try {
            // Act
            $response = $this->actingAs($otherUser)->delete(route('api.dungeonroute.delete', ['dungeonRoute' => $route->public_key]));

            // Assert
            $response->assertForbidden();
            $this->assertTrue(DungeonRoute::query()->whereKey($route->id)->exists());
        } finally {
            DungeonRoute::query()->find($route->id)?->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function migrateToSeasonalType_givenOwner_returnsNoContentAndReplacesTheAffixGroups(): void
    {
        // Arrange
        $owner         = $this->createUser();
        $route         = $this->createRoute($owner);
        $oldAffixGroup = $this->attachOldestAffixGroup($route);

        try {
            // Act
            $response = $this->actingAs($owner)->post($this->migrateUrl($route));

            // Assert
            $response->assertNoContent();
            $this->assertFalse($route->affixGroups()->where('affix_group_id', $oldAffixGroup->id)->exists());
            $this->assertSame(1, $route->affixGroups()->count());
        } finally {
            $route->affixGroups()->delete();
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function migrateToSeasonalType_givenAnotherUser_returnsForbiddenAndKeepsTheAffixGroups(): void
    {
        // Arrange
        $owner         = $this->createUser();
        $otherUser     = $this->createUser();
        $route         = $this->createRoute($owner);
        $oldAffixGroup = $this->attachOldestAffixGroup($route);

        try {
            // Act
            $response = $this->actingAs($otherUser)->post($this->migrateUrl($route));

            // Assert
            $response->assertForbidden();
            $this->assertSame([$oldAffixGroup->id], $route->affixGroups()->pluck('affix_group_id')->all());
        } finally {
            $route->affixGroups()->delete();
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function publishedState_givenOwner_returnsNoContentAndSavesThePublishedState(): void
    {
        // Arrange
        $owner = $this->createUser();
        $route = $this->createRoute($owner);

        try {
            // Act
            $response = $this->actingAs($owner)->post($this->publishedStateUrl($route), [
                'published_state' => $this->unpublishedKey(),
            ]);

            // Assert
            $response->assertNoContent();
            $this->assertSame(PublishedState::ALL[PublishedState::UNPUBLISHED], $route->refresh()->published_state_id);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function publishedState_givenAnotherUser_returnsForbiddenAndKeepsThePublishedState(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner);

        try {
            // Act
            $response = $this->actingAs($otherUser)->post($this->publishedStateUrl($route), [
                'published_state' => $this->unpublishedKey(),
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertSame(PublishedState::ALL[PublishedState::WORLD], $route->refresh()->published_state_id);
        } finally {
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function storePullGradient_givenOwner_returnsOkAndStoresTheGradient(): void
    {
        // Arrange
        $owner = $this->createUser();
        $route = $this->createRoute($owner);

        try {
            // Act
            $response = $this->actingAs($owner)->patch($this->pullGradientUrl($route), [
                'pull_gradient'              => self::PULL_GRADIENT,
                'pull_gradient_apply_always' => '1',
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame(self::PULL_GRADIENT, $route->refresh()->pull_gradient);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function storePullGradient_givenAnotherUser_returnsForbiddenAndKeepsTheGradient(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner);

        try {
            // Act
            $response = $this->actingAs($otherUser)->patch($this->pullGradientUrl($route), [
                'pull_gradient'              => self::PULL_GRADIENT,
                'pull_gradient_apply_always' => '1',
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertSame('', $route->refresh()->pull_gradient);
        } finally {
            $route->delete();
            $otherUser->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function store_givenOwner_returnsOkAndRenamesTheRoute(): void
    {
        // Arrange
        $owner = $this->createUser();
        $route = $this->createRoute($owner);

        try {
            // Act
            $response = $this->actingAs($owner)->patch(route('api.dungeonroute.update', ['dungeonRoute' => $route->public_key]), [
                'dungeon_route_title' => 'Renamed by its owner',
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame('Renamed by its owner', $route->refresh()->title);
        } finally {
            $route->delete();
            $owner->delete();
        }
    }

    #[Test]
    public function store_givenAnotherUser_returnsForbiddenAndKeepsTheTitle(): void
    {
        // Arrange
        $owner     = $this->createUser();
        $otherUser = $this->createUser();
        $route     = $this->createRoute($owner);
        $title     = $route->title;

        try {
            // Act
            $response = $this->actingAs($otherUser)->patch(route('api.dungeonroute.update', ['dungeonRoute' => $route->public_key]), [
                'dungeon_route_title' => 'Renamed by another user',
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertSame($title, $route->refresh()->title);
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

    private function createRoute(User $owner): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD],
            'pull_gradient'      => '',
        ]);
    }

    private function attachOldestAffixGroup(DungeonRoute $route): AffixGroup
    {
        $affixGroup = AffixGroup::query()->orderBy('id')->firstOrFail();

        DungeonRouteAffixGroup::create([
            'dungeon_route_id' => $route->id,
            'affix_group_id'   => $affixGroup->id,
        ]);

        return $affixGroup;
    }

    private function unpublishedKey(): string
    {
        return PublishedState::query()->whereKey(PublishedState::ALL[PublishedState::UNPUBLISHED])->value('key');
    }

    private function migrateUrl(DungeonRoute $route): string
    {
        return sprintf('/ajax/%s/migrate/%s', $route->public_key, EnemySeasonalType::Encrypted->value);
    }

    private function publishedStateUrl(DungeonRoute $route): string
    {
        return route('api.dungeonroute.publishedstate', ['dungeonRoute' => $route->public_key]);
    }

    private function pullGradientUrl(DungeonRoute $route): string
    {
        return sprintf('/ajax/%s/pullgradient', $route->public_key);
    }
}
