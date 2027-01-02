<?php

namespace Tests\Feature\View;

use App\Features\BattleNetCharacters;
use App\Features\CreatorProfiles;
use App\Features\WalkGraphKillZonePaths;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Patreon\PatreonAdFreeGiveaway;
use App\Models\Patreon\PatreonBenefit;
use App\Models\User;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\View\RequestViewContext;
use App\Service\View\RequestViewContextInterface;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Tests\Fixtures\Traits\GrantsPatreonBenefits;
use Tests\TestCases\PublicTestCase;

#[Group('ViewComposers')]
final class RequestViewContextTest extends PublicTestCase
{
    use GrantsPatreonBenefits;

    /**
     * @throws Exception
     */
    #[Test]
    public function getCurrentExpansion_givenMultipleCalls_resolvesUnderlyingServiceOnce(): void
    {
        // Arrange
        $expansion        = new Expansion();
        $expansionService = $this->createMock(ExpansionServiceInterface::class);
        $expansionService->expects($this->once())
            ->method('getCurrentExpansion')
            ->willReturn($expansion);
        $gameVersionService = $this->createStub(GameVersionServiceInterface::class);
        $requestViewContext = new RequestViewContext(
            $expansionService,
            $gameVersionService,
            $this->createStub(DungeonServiceInterface::class),
            $this->createStub(NotificationServiceInterface::class),
            GuestContext::none(),
        );

        // Act
        $first  = $requestViewContext->getCurrentExpansion();
        $second = $requestViewContext->getCurrentExpansion();

        // Assert
        $this->assertSame($expansion, $first);
        $this->assertSame($first, $second);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCurrentUserGameVersion_givenMultipleCalls_resolvesUnderlyingServiceOnce(): void
    {
        // Arrange
        $gameVersion        = new GameVersion();
        $gameVersionService = $this->createMock(GameVersionServiceInterface::class);
        $gameVersionService->expects($this->once())
            ->method('getGameVersion')
            ->willReturn($gameVersion);
        $expansionService   = $this->createStub(ExpansionServiceInterface::class);
        $requestViewContext = new RequestViewContext(
            $expansionService,
            $gameVersionService,
            $this->createStub(DungeonServiceInterface::class),
            $this->createStub(NotificationServiceInterface::class),
            GuestContext::none(),
        );

        // Act
        $first  = $requestViewContext->getCurrentUserGameVersion();
        $second = $requestViewContext->getCurrentUserGameVersion();

        // Assert
        $this->assertSame($gameVersion, $first);
        $this->assertSame($first, $second);
    }

    #[Test]
    #[DataProvider('isMobile_dataProvider')]
    public function isMobile_givenAUserAgent_returnsWhetherItIsAMobileDevice(string $userAgent, bool $expected): void
    {
        // Arrange
        $previousUserAgent          = $_SERVER['HTTP_USER_AGENT'] ?? null;
        $_SERVER['HTTP_USER_AGENT'] = $userAgent;

        try {
            // Act
            $isMobile = $this->createRequestViewContext()->isMobile();

            // Assert
            $this->assertSame($expected, $isMobile);
        } finally {
            if ($previousUserAgent === null) {
                unset($_SERVER['HTTP_USER_AGENT']);
            } else {
                $_SERVER['HTTP_USER_AGENT'] = $previousUserAgent;
            }
        }
    }

    /**
     * @return array<string, array{string, bool}>
     */
    public static function isMobile_dataProvider(): array
    {
        return [
            'phone'   => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.0 Mobile/15E148 Safari/604.1', true],
            'desktop' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/142.0.0.0 Safari/537.36', false],
        ];
    }

    #[Test]
    public function scoped_givenSeparateContainerScopes_returnsDistinctInstances(): void
    {
        // Arrange
        $first = app(\App\Service\View\RequestViewContextInterface::class);

        // Act - forget the scoped instances as Octane does between requests
        $this->app->forgetScopedInstances();
        $second = app(\App\Service\View\RequestViewContextInterface::class);

        // Assert
        $this->assertNotSame($first, $second);
    }

    #[Test]
    public function isKillZonePathWalked_givenGuestWithoutCookie_returnsTrue(): void
    {
        // Arrange
        unset($_COOKIE['kill_zone_path_walked']);

        // Act
        $result = $this->createRequestViewContext()->isKillZonePathWalked();

        // Assert
        $this->assertTrue($result);
    }

    #[Test]
    public function isKillZonePathWalked_givenGuestWithStraightCookie_returnsFalse(): void
    {
        // Arrange
        $_COOKIE['kill_zone_path_walked'] = '0';

        try {
            // Act
            $result = $this->createRequestViewContext()->isKillZonePathWalked();

            // Assert
            $this->assertFalse($result);
        } finally {
            unset($_COOKIE['kill_zone_path_walked']);
        }
    }

    #[Test]
    #[DataProvider('isKillZonePathWalked_givenUser_dataProvider')]
    public function isKillZonePathWalked_givenUser_returnsTheirPreferenceOverTheCookie(bool $killZonePathWalked, string $cookie): void
    {
        // Arrange
        $user = User::factory()->create(['kill_zone_path_walked' => $killZonePathWalked]);
        $this->actingAs($user->refresh());
        $_COOKIE['kill_zone_path_walked'] = $cookie;

        try {
            // Act
            $result = $this->createRequestViewContext()->isKillZonePathWalked();

            // Assert
            $this->assertSame($killZonePathWalked, $result);
        } finally {
            unset($_COOKIE['kill_zone_path_walked']);
            $user->delete();
        }
    }

    /**
     * @return array<string, array{bool, string}>
     */
    public static function isKillZonePathWalked_givenUser_dataProvider(): array
    {
        return [
            'walked, straight cookie' => [true, '0'],
            'straight, walked cookie' => [false, '1'],
        ];
    }

    #[Test]
    #[DataProvider('shouldFollowKillZonePathWalkGraph_dataProvider')]
    public function shouldFollowKillZonePathWalkGraph_givenFeatureAndPreference_returnsWhetherBothAllowIt(
        bool $featureActive,
        bool $killZonePathWalked,
        bool $expected,
    ): void {
        // Arrange
        $user = User::factory()->create(['kill_zone_path_walked' => $killZonePathWalked]);
        $this->actingAs($user->refresh());
        if ($featureActive) {
            Feature::for($user)->activate(WalkGraphKillZonePaths::class);
        } else {
            Feature::for($user)->deactivate(WalkGraphKillZonePaths::class);
        }

        try {
            // Act
            $requestViewContext = $this->createRequestViewContext();
            $available          = $requestViewContext->isKillZonePathWalkGraphAvailable();
            $result             = $requestViewContext->shouldFollowKillZonePathWalkGraph();

            // Assert
            $this->assertSame($featureActive, $available);
            $this->assertSame($expected, $result);
        } finally {
            Feature::for($user)->forget(WalkGraphKillZonePaths::class);
            $user->delete();
        }
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function shouldFollowKillZonePathWalkGraph_dataProvider(): array
    {
        return [
            'feature active, walked'     => [true, true, true],
            'feature active, straight'   => [true, false, false],
            'feature inactive, walked'   => [false, true, false],
            'feature inactive, straight' => [false, false, false],
        ];
    }

    #[Test]
    #[DataProvider('shouldKillZonePathAvoidAggro_dataProvider')]
    public function shouldKillZonePathAvoidAggro_givenPlainUserWithKillZonePathsFeatureAndPreference_returnsWhetherItFollowsTheWalkGraph(
        bool $walkGraphActive,
        bool $killZonePathWalked,
        bool $expected,
    ): void {
        // Arrange
        $user = User::factory()->create(['kill_zone_path_walked' => $killZonePathWalked]);
        $this->actingAs($user->refresh());
        if ($walkGraphActive) {
            Feature::for($user)->activate(WalkGraphKillZonePaths::class);
        } else {
            Feature::for($user)->deactivate(WalkGraphKillZonePaths::class);
        }

        try {
            // Act
            $result = $this->createRequestViewContext()->shouldKillZonePathAvoidAggro();

            // Assert
            $this->assertSame($expected, $result);
        } finally {
            Feature::for($user)->forget(WalkGraphKillZonePaths::class);
            $user->delete();
        }
    }

    /**
     * @return array<string, array{bool, bool, bool}>
     */
    public static function shouldKillZonePathAvoidAggro_dataProvider(): array
    {
        return [
            'walked'              => [true, true, true],
            'straight'            => [true, false, false],
            'walk graph inactive' => [false, true, false],
        ];
    }

    #[Test]
    public function getCurrentUserGameVersion_givenGuestWithGameVersionCookie_returnsTheCookieGameVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);

        try {
            // Act
            $result = app(RequestViewContextInterface::class)->getCurrentUserGameVersion();

            // Assert
            $this->assertSame($classicEra->id, $result->id);
        } finally {
            unset($_COOKIE['game_version']);
        }
    }

    #[Test]
    public function getCurrentDungeonContext_givenGuestWhoseContextWasChangedThisRequest_returnsTheNewDungeon(): void
    {
        // Arrange
        $retail        = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $dungeons      = app(DungeonServiceInterface::class)->getDungeonsForGameVersion($retail, GameServerRegion::getDefaultRegion());
        $cookieDungeon = $dungeons->firstOrFail();
        $newDungeon    = $dungeons->skip(1)->firstOrFail();
        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_RETAIL);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_RETAIL);
        $this->withUnencryptedCookie('dungeon_context', $cookieDungeon->key);
        $this->app['request']->cookies->set('dungeon_context', $cookieDungeon->key);
        $requestViewContext = app(RequestViewContextInterface::class);

        try {
            $before = $requestViewContext->getCurrentDungeonContext();

            // Act
            app(DungeonServiceInterface::class)->setDungeonContext($newDungeon, null, $requestViewContext->getGuestContext());
            $after = $requestViewContext->getCurrentDungeonContext();

            // Assert
            $this->assertSame($cookieDungeon->id, $before->id);
            $this->assertSame($newDungeon->id, $after->id);
        } finally {
            unset($_COOKIE['game_version'], $_COOKIE['dungeon_context']);
        }
    }

    #[Test]
    public function getMapFacadeStyle_givenGuestWithMapFacadeStyleCookie_returnsTheCookieStyle(): void
    {
        // Arrange
        $this->withUnencryptedCookie('map_facade_style', MapFacadeStyle::SplitFloors->value);
        $this->app['request']->cookies->set('map_facade_style', MapFacadeStyle::SplitFloors->value);

        try {
            // Act
            $result = app(RequestViewContextInterface::class)->getMapFacadeStyle();

            // Assert
            $this->assertNotSame(MapFacadeStyle::SplitFloors, User::DEFAULT_MAP_FACADE_STYLE);
            $this->assertSame(MapFacadeStyle::SplitFloors, $result);
        } finally {
            unset($_COOKIE['map_facade_style']);
        }
    }

    #[Test]
    public function getMapFacadeStyle_givenForcedStyleAndUserWithAnotherStyle_returnsTheForcedStyle(): void
    {
        // Arrange
        $user = User::factory()->create(['map_facade_style' => MapFacadeStyle::Facade]);
        $this->actingAs($user);
        $requestViewContext = app(RequestViewContextInterface::class);

        try {
            $before = $requestViewContext->getMapFacadeStyle();

            // Act
            $requestViewContext->forceMapFacadeStyle(MapFacadeStyle::SplitFloors);
            $after = $requestViewContext->getMapFacadeStyle();

            // Assert
            $this->assertSame(MapFacadeStyle::Facade, $before);
            $this->assertSame(MapFacadeStyle::SplitFloors, $after);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function isMapFacadeStyleForced_givenNoForcedStyle_returnsFalse(): void
    {
        // Act
        $result = app(RequestViewContextInterface::class)->isMapFacadeStyleForced();

        // Assert
        $this->assertFalse($result);
    }

    #[Test]
    public function isMapFacadeStyleForced_givenAForcedStyle_returnsTrue(): void
    {
        // Arrange
        $requestViewContext = app(RequestViewContextInterface::class);

        // Act
        $requestViewContext->forceMapFacadeStyle(MapFacadeStyle::SplitFloors);
        $result = $requestViewContext->isMapFacadeStyleForced();

        // Assert
        $this->assertTrue($result);
    }

    #[Test]
    public function getMapFacadeStyle_givenAStyleForcedInAPreviousRequestScope_returnsTheUnforcedStyle(): void
    {
        // Arrange
        app(RequestViewContextInterface::class)->forceMapFacadeStyle(MapFacadeStyle::SplitFloors);
        $this->assertNotSame(MapFacadeStyle::SplitFloors, User::DEFAULT_MAP_FACADE_STYLE);

        // Act
        $this->app->forgetScopedInstances();
        $result = app(RequestViewContextInterface::class)->getMapFacadeStyle();

        // Assert
        $this->assertSame(User::DEFAULT_MAP_FACADE_STYLE, $result);
    }

    #[Test]
    public function isAdFree_givenReceiverOfAnActiveGiveaway_readsTheGiveawayInOneQuery(): void
    {
        $giver    = null;
        $receiver = null;

        try {
            // Arrange
            $giver    = User::factory()->create();
            $receiver = User::factory()->create();
            $this->grantPatreonBenefit($giver, PatreonBenefit::AD_FREE_TEAM_MEMBERS);
            PatreonAdFreeGiveaway::create(['giver_user_id' => $giver->id, 'receiver_user_id' => $receiver->id]);
            $this->actingAs($receiver);
            // Loads the receiver's own relations, so only the giveaway is left to query
            $this->assertFalse($receiver->hasPatreonBenefit(PatreonBenefit::AD_FREE));
            $requestViewContext = $this->createRequestViewContext();
            DB::enableQueryLog();
            DB::flushQueryLog();

            // Act
            $isAdFree = $requestViewContext->isAdFree();

            // Assert
            $this->assertTrue($isAdFree);
            $this->assertCount(1, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            PatreonAdFreeGiveaway::query()->where('receiver_user_id', $receiver?->id)->delete();
            $receiver?->delete();
            $giver?->delete();
        }
    }

    private function createRequestViewContext(): RequestViewContext
    {
        return new RequestViewContext(
            $this->createStub(ExpansionServiceInterface::class),
            $this->createStub(GameVersionServiceInterface::class),
            $this->createStub(DungeonServiceInterface::class),
            $this->createStub(NotificationServiceInterface::class),
            GuestContext::none(),
        );
    }

    #[Test]
    public function isBattleNetCharactersActive_givenAStoredValue_readsTheHeadersFeatureInTheSameQuery(): void
    {
        // Arrange
        config(['pennant.default' => 'database']);
        $user = User::factory()->create();
        Feature::for($user)->activate([BattleNetCharacters::class, CreatorProfiles::class]);
        Feature::flushCache();
        $this->actingAs($user);
        $requestViewContext = app(RequestViewContextInterface::class);
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            // Act
            $isActive         = $requestViewContext->isBattleNetCharactersActive();
            $isCreatorsActive = Feature::active(CreatorProfiles::class);

            // Assert
            $this->assertTrue($isActive);
            $this->assertTrue($isCreatorsActive);
            $this->assertCount(1, DB::getQueryLog());
        } finally {
            DB::disableQueryLog();
            Feature::for($user)->forget([BattleNetCharacters::class, CreatorProfiles::class]);
            $user->delete();
        }
    }
}
