<?php

namespace Tests\Feature\Console\Commands\Scheduler\Notification;

use App\Console\Commands\Scheduler\Notification\ScanRouteChanges;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Notification\Enums\FavoriteRouteUnavailableReason;
use App\Models\PublishedState;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesFavoritedRoutes;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Notification')]
#[Group(Tier::FULL)]
final class ScanFavoriteRouteUnpublishedTest extends PublicTestCase
{
    use CreatesFavoritedRoutes;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow(Carbon::now()->setTime(12, 0));
    }

    #[\Override]
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function handle_givenRouteUnpublished20MinutesAgo_notifiesItsFavoritersOnceItSettles(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($author, [$author, $favoriter], ['title' => 'Fortified route']);
        $this->setPublishedState($dungeonRoute, PublishedState::UNPUBLISHED);

        // Act
        Carbon::setTestNow(Carbon::now()->addMinutes(20));
        $this->runScan();
        $messagesWhileSettling = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);

        Carbon::setTestNow(Carbon::now()->addMinutes(15));
        $this->runScan();
        $messagesAfterSettling = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);

        Carbon::setTestNow(Carbon::now()->addMinutes(30));
        $this->runScan();

        // Assert
        self::assertCount(0, $messagesWhileSettling, 'An unpublish inside the settle window must not notify yet');
        self::assertCount(1, $messagesAfterSettling, 'A settled unpublish must notify on the next run');
        $notificationMessage = $messagesAfterSettling->firstOrFail();
        self::assertSame([$favoriter->id], $this->getFavoriteRouteUnavailableRecipientIds($notificationMessage));
        self::assertSame(FavoriteRouteUnavailableReason::Unpublished->value, $notificationMessage->params['reason'] ?? null);
        self::assertSame('Fortified route', $notificationMessage->params['title'] ?? null);
        self::assertNull($notificationMessage->url);
        self::assertCount(1, $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id), 'A later run must not announce the same unpublish again');
    }

    #[Test]
    public function handle_givenRoutePublicAgainBeforeItSettled_notifiesNobody(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $toggledRoute = $this->createFavoritedRoute($author, [$favoriter]);
        $controlRoute = $this->createFavoritedRoute($author, [$favoriter]);
        $this->setPublishedState($toggledRoute, PublishedState::UNPUBLISHED);
        $this->setPublishedState($controlRoute, PublishedState::UNPUBLISHED);
        Carbon::setTestNow(Carbon::now()->addMinutes(10));
        $this->setPublishedState($toggledRoute, PublishedState::WORLD);

        // Act
        Carbon::setTestNow(Carbon::now()->addMinutes(30));
        $this->runScan();

        // Assert
        self::assertCount(0, $this->getFavoriteRouteUnavailableMessages($toggledRoute->id));
        self::assertCount(1, $this->getFavoriteRouteUnavailableMessages($controlRoute->id), 'A route that stayed unpublished notifies');
    }

    #[Test]
    public function handle_givenRouteMadeLinkOnly_notifiesNobody(): void
    {
        // Arrange
        $author        = $this->createFavoritedRouteUser();
        $favoriter     = $this->createFavoritedRouteUser();
        $linkOnlyRoute = $this->createFavoritedRoute($author, [$favoriter]);
        $controlRoute  = $this->createFavoritedRoute($author, [$favoriter]);
        $this->setPublishedState($linkOnlyRoute, PublishedState::WORLD_WITH_LINK);
        $this->setPublishedState($controlRoute, PublishedState::UNPUBLISHED);

        // Act
        Carbon::setTestNow(Carbon::now()->addMinutes(35));
        $this->runScan();

        // Assert
        self::assertCount(0, $this->getFavoriteRouteUnavailableMessages($linkOnlyRoute->id));
        self::assertCount(1, $this->getFavoriteRouteUnavailableMessages($controlRoute->id), 'A route that was unpublished notifies');
    }

    #[Test]
    public function handle_givenLinkOnlyRouteUnpublished_notifiesItsFavoriters(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $dungeonRoute = $this->createFavoritedRoute($author, [$favoriter], [
            'published_state_id' => PublishedState::ALL[PublishedState::WORLD_WITH_LINK],
        ]);
        $this->setPublishedState($dungeonRoute, PublishedState::UNPUBLISHED);

        // Act
        Carbon::setTestNow(Carbon::now()->addMinutes(35));
        $this->runScan();

        // Assert
        $notificationMessages = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);
        self::assertCount(1, $notificationMessages);
        self::assertSame([$favoriter->id], $this->getFavoriteRouteUnavailableRecipientIds($notificationMessages->firstOrFail()));
    }

    #[Test]
    public function handle_givenRouteSharedWithItsTeamOnly_notifiesOnlyTheFavoritersOutsideThatTeam(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $teamMember   = $this->createFavoritedRouteUser();
        $outsider     = $this->createFavoritedRouteUser();
        $team         = $this->createFavoritedRouteTeam([$author, $teamMember]);
        $dungeonRoute = $this->createFavoritedRoute($author, [$teamMember, $outsider], ['team_id' => $team->id]);
        $this->setPublishedState($dungeonRoute, PublishedState::TEAM);

        // Act
        Carbon::setTestNow(Carbon::now()->addMinutes(35));
        $this->runScan();

        // Assert
        $notificationMessages = $this->getFavoriteRouteUnavailableMessages($dungeonRoute->id);
        self::assertCount(1, $notificationMessages);
        self::assertSame([$outsider->id], $this->getFavoriteRouteUnavailableRecipientIds($notificationMessages->firstOrFail()));
    }

    #[Test]
    public function handle_givenSandboxRouteUnpublished_notifiesNobody(): void
    {
        // Arrange
        $author       = $this->createFavoritedRouteUser();
        $favoriter    = $this->createFavoritedRouteUser();
        $sandboxRoute = $this->createFavoritedRoute($author, [$favoriter], ['expires_at' => Carbon::now()->addHours(2)]);
        $controlRoute = $this->createFavoritedRoute($author, [$favoriter]);
        $this->setPublishedState($sandboxRoute, PublishedState::UNPUBLISHED);
        $this->setPublishedState($controlRoute, PublishedState::UNPUBLISHED);

        // Act
        Carbon::setTestNow(Carbon::now()->addMinutes(35));
        $this->runScan();

        // Assert
        self::assertCount(0, $this->getFavoriteRouteUnavailableMessages($sandboxRoute->id));
        self::assertCount(1, $this->getFavoriteRouteUnavailableMessages($controlRoute->id), 'A non-sandbox route notifies');
    }

    private function setPublishedState(DungeonRoute $dungeonRoute, string $publishedState): void
    {
        $dungeonRoute->published_state_id = PublishedState::ALL[$publishedState];
        $dungeonRoute->save();
    }

    private function runScan(): void
    {
        $this->artisan(ScanRouteChanges::class)->assertSuccessful();
    }
}
