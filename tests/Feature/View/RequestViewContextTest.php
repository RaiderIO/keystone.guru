<?php

namespace Tests\Feature\View;

use App\Features\WalkGraphKillZonePaths;
use App\Models\Expansion;
use App\Models\GameVersion\GameVersion;
use App\Models\User;
use App\Repositories\Interfaces\Translation\TranslationSuggestionRepositoryInterface;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\Notification\NotificationServiceInterface;
use App\Service\Translation\TranslationCatalogServiceInterface;
use App\Service\View\RequestViewContext;
use Laravel\Pennant\Feature;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Tests\TestCases\PublicTestCase;

#[Group('ViewComposers')]
final class RequestViewContextTest extends PublicTestCase
{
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
        $gameVersionService = $this->createMock(GameVersionServiceInterface::class);
        $requestViewContext = new RequestViewContext(
            $expansionService,
            $gameVersionService,
            $this->createMock(NotificationServiceInterface::class),
            $this->createMock(TranslationCatalogServiceInterface::class),
            $this->createMock(TranslationSuggestionRepositoryInterface::class),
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
        $expansionService   = $this->createMock(ExpansionServiceInterface::class);
        $requestViewContext = new RequestViewContext(
            $expansionService,
            $gameVersionService,
            $this->createMock(NotificationServiceInterface::class),
            $this->createMock(TranslationCatalogServiceInterface::class),
            $this->createMock(TranslationSuggestionRepositoryInterface::class),
        );

        // Act
        $first  = $requestViewContext->getCurrentUserGameVersion();
        $second = $requestViewContext->getCurrentUserGameVersion();

        // Assert
        $this->assertSame($gameVersion, $first);
        $this->assertSame($first, $second);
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

    private function createRequestViewContext(): RequestViewContext
    {
        return new RequestViewContext(
            $this->createMock(ExpansionServiceInterface::class),
            $this->createMock(GameVersionServiceInterface::class),
            $this->createMock(NotificationServiceInterface::class),
            $this->createMock(TranslationCatalogServiceInterface::class),
            $this->createMock(TranslationSuggestionRepositoryInterface::class),
        );
    }
}
