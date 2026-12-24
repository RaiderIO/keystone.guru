<?php

namespace Tests\Feature\Mcp\Tools\Route;

use App\Mcp\Servers\KeystoneGuruServer;
use App\Mcp\Tools\Route\AddPullTool;
use App\Mcp\Tools\Route\DeleteRouteTool;
use App\Mcp\Tools\Route\UpdateRouteSettingsTool;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAiProvider;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\DungeonRoute\DungeonRouteFavorite;
use App\Models\KillZone\KillZone;
use App\Models\Mapping\MappingVersion;
use App\Models\Notification\Enums\FavoriteRouteUnavailableReason;
use App\Models\Notification\Enums\NotificationType;
use App\Models\Notification\NotificationMessage;
use App\Models\Notification\UserNotification;
use App\Models\PublishedState;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteSaveServiceInterface;
use App\Service\User\ApiTokenScope;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\Feature\Mcp\McpTestCase;
use Tests\Tier\Tier;

/**
 * delete_route only ever deletes the caller's own routes that an AI client created through the MCP server and still manages.
 */
#[Group('Mcp')]
#[Group('McpDeleteRoute')]
#[Group(Tier::FULL)]
final class DeleteRouteToolTest extends McpTestCase
{
    private bool $failRouteDelete = false;

    #[Test]
    public function deleteRoute_givenOwnAiCreatedRoute_deletesTheRouteAndItsPulls(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createAiDungeonRoute($user, $dungeon, $mappingVersion);
        $killZone                   = $this->createPull($dungeonRoute, 1, []);

        try {
            // Act
            $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

            // Assert
            $response->assertHasNoErrors();
            $this->assertSame(['deleted_route' => $dungeonRoute->public_key], $this->structuredContent($response));
            $this->assertFalse(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
            $this->assertFalse(KillZone::query()->whereKey($killZone->id)->exists());
        } finally {
            DungeonRouteChange::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function deleteRoute_givenOwnAiCreatedRouteSomeoneFavorited_notifiesTheFavoriter(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $favoriter                  = $this->createUser();
        $dungeonRoute               = $this->createAiDungeonRoute($user, $dungeon, $mappingVersion);
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update(['published_state_id' => PublishedState::ALL[PublishedState::WORLD]]);
        DungeonRouteFavorite::create(['dungeon_route_id' => $dungeonRoute->id, 'user_id' => $favoriter->id]);
        $lastNotificationMessageId = (int)NotificationMessage::query()->max('id');

        try {
            // Act
            $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

            // Assert
            $response->assertHasNoErrors();
            $notificationMessages = NotificationMessage::query()
                ->where('type', NotificationType::FavoriteRouteUnavailable)
                ->where('params->dungeon_route_id', $dungeonRoute->id)
                ->get();
            $this->assertCount(1, $notificationMessages);
            $notificationMessage = $notificationMessages->firstOrFail();
            $this->assertSame(FavoriteRouteUnavailableReason::Deleted->value, $notificationMessage->params['reason'] ?? null);
            $this->assertSame(
                [$favoriter->id],
                UserNotification::query()->where('notification_message_id', $notificationMessage->id)->pluck('user_id')->map(static fn($userId): int => (int)$userId)->all(),
            );
        } finally {
            DungeonRouteChange::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            DungeonRouteFavorite::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            NotificationMessage::query()
                ->where('id', '>', $lastNotificationMessageId)
                ->where('type', NotificationType::FavoriteRouteUnavailable)
                ->get()
                ->each(static function (NotificationMessage $notificationMessage): void {
                    UserNotification::query()->where('notification_message_id', $notificationMessage->id)->delete();
                    $notificationMessage->delete();
                });
        }
    }

    #[Test]
    public function deleteRoute_givenFailureAfterTheRouteRowIsDeleted_returnsUnableToDeleteAndKeepsTheRouteAndItsPulls(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createAiDungeonRoute($user, $dungeon, $mappingVersion);
        $killZone                   = $this->createPull($dungeonRoute, 1, []);
        $this->failRouteDelete      = true;
        DungeonRoute::deleted(function (): void {
            if ($this->failRouteDelete) {
                throw new RuntimeException('Injected failure after the route row was deleted');
            }
        });

        try {
            // Act
            $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

            // Assert
            $response->assertHasErrors([__('mcp.error.unable_to_delete_route')]);
            $this->assertTrue(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
            $this->assertTrue(KillZone::query()->whereKey($killZone->id)->exists());
        } finally {
            $this->failRouteDelete = false;
        }
    }

    #[Test]
    public function deleteRoute_givenOwnRouteCreatedByHand_returnsNotManagedByAiAndKeepsTheRoute(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createDungeonRoute($user, $dungeon, $mappingVersion);

        // Act
        $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

        // Assert
        $response->assertHasErrors([__('mcp.error.route_not_managed_by_ai', ['route' => $dungeonRoute->public_key])]);
        $this->assertTrue(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
    }

    #[Test]
    public function deleteRoute_givenOwnWebsiteCloneOfAnAiCreatedRoute_returnsNotManagedByAiAndKeepsTheClone(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $source                     = $this->createAiDungeonRoute($this->createUser(), $dungeon, $mappingVersion);
        $user                       = $this->actingAsMcpUser($this->createUser());
        $clone                      = app(DungeonRouteSaveServiceInterface::class)->cloneRoute($source, $user);

        // Act
        $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $clone->public_key]);

        // Assert
        $response->assertHasErrors([__('mcp.error.route_not_managed_by_ai', ['route' => $clone->public_key])]);
        $this->assertTrue(DungeonRoute::query()->whereKey($clone->id)->exists());
    }

    #[Test]
    public function deleteRoute_givenOwnAiCreatedRouteTheUserEditedOnTheWebsite_returnsNotManagedByAiAndKeepsTheRoute(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->createUser();
        $dungeonRoute               = $this->createAiDungeonRoute($user, $dungeon, $mappingVersion);
        config(['broadcasting.default' => 'null']);
        $this->actingAs($user)
            ->withHeader('X-Requested-With', 'XMLHttpRequest')
            ->post(sprintf('/ajax/%s/killzone', $dungeonRoute->public_key), ['color' => '#ff0000', 'index' => 1, 'enemies' => [], 'spells' => []])
            ->assertSuccessful();
        $this->actingAsMcpUser($user);

        // Act
        $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

        // Assert
        $response->assertHasErrors([__('mcp.error.route_not_managed_by_ai', ['route' => $dungeonRoute->public_key])]);
        $this->assertTrue(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
        $this->assertSame(DungeonRouteAiProvider::Anthropic, self::freshModel($dungeonRoute)->ai_provider);
    }

    #[Test]
    public function deleteRoute_givenOwnAiCreatedRouteTheAiEditedThroughMcp_deletesTheRoute(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createAiDungeonRoute($user, $dungeon, $mappingVersion);
        [$enemyPack]                = $this->getPacksWithEnemies($mappingVersion, 1);
        KeystoneGuruServer::tool(AddPullTool::class, ['route' => $dungeonRoute->public_key, 'pack_ids' => [$enemyPack->id]])
            ->assertHasNoErrors();
        KeystoneGuruServer::tool(UpdateRouteSettingsTool::class, ['route' => $dungeonRoute->public_key, 'party' => []])
            ->assertHasNoErrors();
        $this->assertSame(1, $dungeonRoute->killZones()->count());

        try {
            // Act
            $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

            // Assert
            $response->assertHasNoErrors();
            $this->assertFalse(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
        } finally {
            DungeonRouteChange::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function deleteRoute_givenSomeoneElsesAiCreatedRoute_returnsRouteNotFoundAndKeepsTheRoute(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $dungeonRoute               = $this->createAiDungeonRoute($this->createUser(), $dungeon, $mappingVersion);
        $this->actingAsMcpUser($this->createUser());

        // Act
        $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

        // Assert
        $response->assertHasErrors([__('mcp.error.route_not_found', ['route' => $dungeonRoute->public_key])]);
        $this->assertTrue(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
    }

    #[Test]
    public function deleteRoute_givenOwnAiCreatedRouteOnATeam_returnsRouteNotFoundAndKeepsTheRoute(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser());
        $dungeonRoute               = $this->createAiDungeonRoute($user, $dungeon, $mappingVersion);
        $dungeonRoute->update(['team_id' => 999999]);

        // Act
        $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

        // Assert
        $response->assertHasErrors([__('mcp.error.route_not_found', ['route' => $dungeonRoute->public_key])]);
        $this->assertTrue(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
    }

    #[Test]
    public function deleteRoute_givenReadOnlyToken_returnsMissingScopeAndKeepsTheRoute(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findPackDungeon();
        $user                       = $this->actingAsMcpUser($this->createUser(), [ApiTokenScope::RoutesRead]);
        $dungeonRoute               = $this->createAiDungeonRoute($user, $dungeon, $mappingVersion);

        // Act
        $response = KeystoneGuruServer::tool(DeleteRouteTool::class, ['route' => $dungeonRoute->public_key]);

        // Assert
        $response->assertHasErrors([__('mcp.error.missing_scope', ['scope' => ApiTokenScope::RoutesWrite->value])]);
        $this->assertTrue(DungeonRoute::query()->whereKey($dungeonRoute->id)->exists());
    }

    private function createAiDungeonRoute(User $author, Dungeon $dungeon, MappingVersion $mappingVersion): DungeonRoute
    {
        $dungeonRoute = $this->createDungeonRoute($author, $dungeon, $mappingVersion);
        DungeonRoute::query()->whereKey($dungeonRoute->id)->update([
            'ai_provider' => DungeonRouteAiProvider::Anthropic->value,
            'ai_managed'  => true,
        ]);

        return $dungeonRoute->refresh();
    }
}
