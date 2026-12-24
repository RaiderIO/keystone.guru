<?php

namespace Tests\Feature\Controller;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('GameVersion')]
#[Group(Tier::FULL)]
final class GameVersionControllerTest extends PublicTestCase
{
    #[\Override]
    protected function tearDown(): void
    {
        try {
            unset($_COOKIE['game_version']);
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function update_givenAHeatmapReferer_redirectsToTheHeatmap(): void
    {
        // Arrange
        $referer = route('dungeon.heatmap.gameversion.view', [
            'gameVersion' => $this->getRetailGameVersion(),
            'dungeon'     => $this->getRetailDungeon(),
        ]);

        // Act
        $response = $this->switchToClassicEra($referer);

        // Assert
        $response->assertRedirect(route('dungeon.heatmap'));
    }

    #[Test]
    public function update_givenARouteSearchReferer_redirectsToTheRouteSearch(): void
    {
        // Arrange
        $referer = route('dungeon.dungeonroute.search.gameversion.dungeon', [
            'gameVersion' => $this->getRetailGameVersion(),
            'dungeon'     => $this->getRetailDungeon(),
        ]);

        // Act
        $response = $this->switchToClassicEra($referer);

        // Assert
        $response->assertRedirect(route('dungeon.dungeonroute.search'));
    }

    #[Test]
    public function update_givenARefererOutsideTheGameVersionPages_redirectsBack(): void
    {
        // Arrange
        $referer = route('home');

        // Act
        $response = $this->switchToClassicEra($referer);

        // Assert
        $response->assertRedirect($referer);
    }

    #[Test]
    public function update_givenGuestSwitchingGameVersion_returnsResponseWithThePlainGameVersionCookie(): void
    {
        // Arrange
        $referer = route('home');

        // Act
        $response = $this->switchToClassicEra($referer);

        // Assert
        $response->assertPlainCookie(GuestContext::GAME_VERSION_COOKIE, GameVersion::GAME_VERSION_CLASSIC_ERA);
    }

    #[Test]
    public function update_givenGuestKeepingTheirGameVersion_returnsResponseWithoutGameVersionCookie(): void
    {
        // Arrange
        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);

        // Act
        $response = $this->withHeader('referer', route('home'))->get(route('gameversion.update', [
            'gameVersion' => GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail(),
        ]));

        // Assert
        $response->assertRedirect(route('home'));
        $response->assertCookieMissing(GuestContext::GAME_VERSION_COOKIE);
    }

    #[Test]
    public function update_givenGuestWithTheGameVersionCookieOnTheRequest_returnsResponseWithoutGameVersionCookie(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();

        // Act
        $response = $this->withUnencryptedCookie(GuestContext::GAME_VERSION_COOKIE, GameVersion::GAME_VERSION_CLASSIC_ERA)
            ->withHeader('referer', route('home'))
            ->get(route('gameversion.update', ['gameVersion' => $classicEra]));

        // Assert
        $response->assertRedirect(route('home'));
        $response->assertCookieMissing(GuestContext::GAME_VERSION_COOKIE);
    }

    /**
     * @return TestResponse<\Illuminate\Http\RedirectResponse>
     */
    private function switchToClassicEra(string $referer): TestResponse
    {
        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_RETAIL);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_RETAIL);

        return $this->withHeader('referer', $referer)->get(route('gameversion.update', [
            'gameVersion' => GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail(),
        ]));
    }

    private function getRetailGameVersion(): GameVersion
    {
        return GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
    }

    private function getRetailDungeon(): Dungeon
    {
        return app(DungeonServiceInterface::class)->getDungeonsForGameVersion($this->getRetailGameVersion(), GameServerRegion::getDefaultRegion())->firstOrFail();
    }
}
