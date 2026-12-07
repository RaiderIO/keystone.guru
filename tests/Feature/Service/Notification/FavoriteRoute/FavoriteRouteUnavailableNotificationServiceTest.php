<?php

namespace Tests\Feature\Service\Notification\FavoriteRoute;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\FavoriteRouteUnavailableReason;
use App\Models\PublishedState;
use App\Service\Notification\FavoriteRoute\FavoriteRouteUnavailableNotificationServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesFavoritedRoutes;
use Tests\TestCases\PublicTestCase;

#[Group('Notification')]
final class FavoriteRouteUnavailableNotificationServiceTest extends PublicTestCase
{
    use CreatesFavoritedRoutes;

    #[\Override]
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function notifyDeleted_givenPublicRoute_notifiesEveryFavoriterButTheAuthorAndTheDeleter(): void
    {
        // Arrange
        $author          = $this->createFavoritedRouteUser();
        $deleter         = $this->createFavoritedRouteUser();
        $firstFavoriter  = $this->createFavoritedRouteUser();
        $secondFavoriter = $this->createFavoritedRouteUser();
        $dungeonRoute    = $this->createFavoritedRoute($author, [$author, $deleter, $firstFavoriter, $secondFavoriter], ['title' => 'Tyrannical push route']);

        // Act
        $this->getService()->notifyDeleted($dungeonRoute, $deleter);

        // Assert
        $notificationMessages = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);
        self::assertCount(1, $notificationMessages);
        $notificationMessage = $notificationMessages->firstOrFail();
        self::assertSame([$firstFavoriter->id, $secondFavoriter->id], $this->getFavoriteRouteUnavailableRecipientIds($notificationMessage));
        self::assertEquals([
            'dungeon_route_id' => $dungeonRoute->id,
            'title'            => 'Tyrannical push route',
            'reason'           => FavoriteRouteUnavailableReason::Deleted->value,
        ], $notificationMessage->params);
        self::assertNull($notificationMessage->url);
    }

    #[Test]
    public function notifyDeleted_givenRouteSharedWithItsTeam_notifiesOnlyTheFavoritersInThatTeam(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $teamMember   = $this->createFavoritedRouteUser();
        $outsider     = $this->createFavoritedRouteUser();
        $team         = $this->createFavoritedRouteTeam([$author, $teamMember]);
        $dungeonRoute = $this->createFavoritedRoute($author, [$teamMember, $outsider], [
            'published_state_id' => PublishedState::ALL[PublishedState::TEAM],
            'team_id'            => $team->id,
        ]);

        // Act
        $this->getService()->notifyDeleted($dungeonRoute, $author);

        // Assert
        $notificationMessages = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);
        self::assertCount(1, $notificationMessages);
        self::assertSame([$teamMember->id], $this->getFavoriteRouteUnavailableRecipientIds($notificationMessages->firstOrFail()));
    }

    #[Test]
    public function notifyDeleted_givenRouteUnpublishedInsideTheSettleWindow_stillNotifiesItsFavoriters(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($author, [$favoriter]);
        Carbon::setTestNow(Carbon::now()->subMinutes(10));
        $this->unpublish($dungeonRoute);
        Carbon::setTestNow();

        // Act
        $this->getService()->notifyDeleted($dungeonRoute, $author);

        // Assert
        $notificationMessages = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);
        self::assertCount(1, $notificationMessages);
        self::assertSame([$favoriter->id], $this->getFavoriteRouteUnavailableRecipientIds($notificationMessages->firstOrFail()));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('notifyDeleted_givenRouteNoFavoriterCanOpen_notifiesNobody_dataProvider')]
    public function notifyDeleted_givenRouteNoFavoriterCanOpen_notifiesNobody(array $attributes, bool $unpublishAnHourAgo): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($author, [$favoriter], $attributes);
        $controlRoute = $this->createFavoritedRoute($author, [$favoriter]);
        if ($unpublishAnHourAgo) {
            Carbon::setTestNow(Carbon::now()->subHour());
            $this->unpublish($dungeonRoute);
            Carbon::setTestNow();
        }

        // Act
        $this->getService()->notifyDeleted($dungeonRoute, $author);
        $this->getService()->notifyDeleted($controlRoute, $author);

        // Assert
        self::assertCount(0, $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id));
        self::assertCount(1, $this->getFavoriteRouteUnavailableMessages($controlRoute->id), 'The same favoriter of a public route is notified');
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: bool}>
     */
    public static function notifyDeleted_givenRouteNoFavoriterCanOpen_notifiesNobody_dataProvider(): array
    {
        return [
            'unpublished an hour ago' => [[], true],
            'sandbox'                 => [['expires_at' => Carbon::now()->addHour()], false],
            'demo'                    => [['demo' => 1], false],
        ];
    }

    private function unpublish(DungeonRoute $dungeonRoute): void
    {
        $dungeonRoute->published_state_id = PublishedState::ALL[PublishedState::UNPUBLISHED];
        $dungeonRoute->save();
    }

    private function getService(): FavoriteRouteUnavailableNotificationServiceInterface
    {
        return app(FavoriteRouteUnavailableNotificationServiceInterface::class);
    }
}
