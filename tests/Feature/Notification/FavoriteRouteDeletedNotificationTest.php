<?php

namespace Tests\Feature\Notification;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\Notification\Enums\FavoriteRouteUnavailableReason;
use App\Models\User;
use App\Service\DungeonRoute\DungeonRouteServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesFavoritedRoutes;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Every path that deletes a route on someone's behalf tells its favoriters; a system clean-up does not.
 */
#[Group('Notification')]
#[Group(Tier::FULL)]
final class FavoriteRouteDeletedNotificationTest extends PublicTestCase
{
    use CreatesFavoritedRoutes;

    #[Test]
    public function delete_givenAuthorDeletesAFavoritedRoute_notifiesTheFavoriters(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($author, [$favoriter]);

        try {
            // Act
            $response = $this->actingAs($author)
                ->withHeader('X-Requested-With', 'XMLHttpRequest')
                ->deleteJson(route('api.dungeonroute.delete', ['dungeonRoute' => $dungeonRoute]));

            // Assert
            $response->assertNoContent();
            self::assertNull($dungeonRoute->fresh());
            $this->assertDeletedNotificationSentTo($dungeonRoute, [$favoriter]);
        } finally {
            DungeonRouteChange::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
        }
    }

    #[Test]
    public function deleteBulk_givenAuthorDeletesFavoritedRoutes_notifiesTheFavoritersOfEach(): void
    {
        // Arrange
        $author      = $this->createFavoritedRouteUser();
        $favoriter   = $this->createFavoritedRouteUser();
        $firstRoute  = $this->createFavoritedRoute($author, [$favoriter]);
        $secondRoute = $this->createFavoritedRoute($author, [$favoriter]);

        try {
            // Act
            $response = $this->actingAs($author)
                ->withHeader('X-Requested-With', 'XMLHttpRequest')
                ->deleteJson(route('api.dungeonroute.delete.bulk'), ['dungeon_routes' => [$firstRoute->public_key, $secondRoute->public_key]]);

            // Assert
            $response->assertOk();
            self::assertNull($firstRoute->fresh());
            self::assertNull($secondRoute->fresh());
            $this->assertDeletedNotificationSentTo($firstRoute, [$favoriter]);
            $this->assertDeletedNotificationSentTo($secondRoute, [$favoriter]);
        } finally {
            DungeonRouteChange::query()->whereIn('dungeon_route_id', [$firstRoute->id, $secondRoute->id])->delete();
        }
    }

    #[Test]
    public function destroy_givenAdminDeletesAFavoritedRoute_notifiesTheFavoriters(): void
    {
        // Arrange
        $admin        = User::findOrFail(1);
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($this->createFavoritedRouteUser(), [$favoriter]);

        // Act
        $response = $this->actingAs($admin)->delete(route('admin.dungeonroute.delete', ['dungeonRoute' => $dungeonRoute->id]));

        // Assert
        $response->assertRedirect(route('admin.dungeonroutes'));
        self::assertNull($dungeonRoute->fresh());
        $this->assertDeletedNotificationSentTo($dungeonRoute, [$favoriter]);
    }

    #[Test]
    public function deleting_givenAuthorDeletesTheirAccount_notifiesTheFavoritersOfTheirRoutes(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($author, [$favoriter]);

        // Act
        $author->delete();

        // Assert
        self::assertNull($dungeonRoute->fresh());
        $this->assertDeletedNotificationSentTo($dungeonRoute, [$favoriter]);
    }

    #[Test]
    public function deleteExpiredDungeonRoutes_givenExpiredFavoritedRoute_deletesItWithoutNotifying(): void
    {
        // Arrange
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($this->createFavoritedRouteUser(), [$favoriter], [
            'expires_at' => Carbon::now()->subHour(),
        ]);

        // Act
        app(DungeonRouteServiceInterface::class)->deleteExpiredDungeonRoutes();

        // Assert
        self::assertNull($dungeonRoute->fresh(), 'The clean-up deleted the route');
        self::assertCount(0, $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id));
    }

    /**
     * @param array<int, User> $expectedRecipients
     */
    private function assertDeletedNotificationSentTo(DungeonRoute $dungeonRoute, array $expectedRecipients): void
    {
        $notificationMessages = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);
        self::assertCount(1, $notificationMessages);
        $notificationMessage = $notificationMessages->firstOrFail();
        self::assertSame(FavoriteRouteUnavailableReason::Deleted->value, $notificationMessage->params['reason'] ?? null);
        self::assertSame(
            array_map(static fn(User $user): int => $user->id, $expectedRecipients),
            $this->getFavoriteRouteUnavailableRecipientIds($notificationMessage),
        );
    }
}
