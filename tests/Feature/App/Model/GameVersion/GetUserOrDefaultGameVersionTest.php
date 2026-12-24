<?php

namespace Tests\Feature\App\Model\GameVersion;

use App\Models\GameVersion\GameVersion;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('GameVersion')]
#[Group('GetUserOrDefaultGameVersion')]
#[Group(Tier::FULL)]
final class GetUserOrDefaultGameVersionTest extends PublicTestCase
{
    #[Test]
    public function getUserOrDefaultGameVersion_givenGuestWithGameVersionCookie_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);

        try {
            // Act
            $result = GameVersion::getUserOrDefaultGameVersion(null);

            // Assert
            $this->assertNotSame($classicEra->id, GameVersion::getDefaultGameVersion()->id);
            $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
        } finally {
            unset($_COOKIE['game_version']);
        }
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenGuestWithoutGameVersionCookie_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        unset($_COOKIE['game_version']);

        // Act
        $result = GameVersion::getUserOrDefaultGameVersion(null);

        // Assert
        $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenGuestWithUnknownGameVersionCookie_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        $this->withUnencryptedCookie('game_version', 'not-a-game-version');
        $this->app['request']->cookies->set('game_version', 'not-a-game-version');

        try {
            // Act
            $result = GameVersion::getUserOrDefaultGameVersion(null);

            // Assert
            $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
        } finally {
            unset($_COOKIE['game_version']);
        }
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenUserWithGameVersionAndDifferentCookie_returnsTheUserGameVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $user       = User::factory()->create(['game_version_id' => $classicEra->id]);

        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_RETAIL);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_RETAIL);

        try {
            // Act
            $result = GameVersion::getUserOrDefaultGameVersion($user);

            // Assert
            $this->assertSame($classicEra->id, $result->id);
        } finally {
            unset($_COOKIE['game_version']);
            $user->delete();
        }
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenUserWithoutGameVersion_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        $user = User::factory()->create(['game_version_id' => null]);

        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);

        try {
            // Act
            $result = GameVersion::getUserOrDefaultGameVersion($user);

            // Assert
            $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
        } finally {
            unset($_COOKIE['game_version']);
            $user->delete();
        }
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenGuestWithRetiredGameVersionCookie_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_WRATH);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_WRATH);

        try {
            // Act
            $result = GameVersion::getUserOrDefaultGameVersion(null);

            // Assert
            $this->assertNotSame(GameVersion::ALL[GameVersion::GAME_VERSION_WRATH], GameVersion::getDefaultGameVersion()->id);
            $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
        } finally {
            unset($_COOKIE['game_version']);
        }
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenUserWithRetiredGameVersion_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        $wrath = GameVersion::query()->where('key', GameVersion::GAME_VERSION_WRATH)->firstOrFail();
        $this->assertTrue($wrath->isRetired(), 'Fixture assumption changed - Wrath must still be a retired game version.');
        $user = User::factory()->create(['game_version_id' => $wrath->id]);

        try {
            // Act
            $result = GameVersion::getUserOrDefaultGameVersion($user);

            // Assert
            $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenUserWhileAnotherUserIsLoggedIn_returnsThePassedUserGameVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $retail       = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $user         = null;
        $loggedInUser = null;

        try {
            $user         = User::factory()->create(['game_version_id' => $classicEra->id]);
            $loggedInUser = User::factory()->create(['game_version_id' => $retail->id]);
            $this->actingAs($loggedInUser);

            // Act
            $result = GameVersion::getUserOrDefaultGameVersion($user);

            // Assert
            $this->assertSame($classicEra->id, $result->id);
        } finally {
            $user?->delete();
            $loggedInUser?->delete();
        }
    }

    #[Test]
    public function getUserOrDefaultGameVersion_givenNullWhileUserIsLoggedIn_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $loggedInUser = null;

        $this->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);

        try {
            $loggedInUser = User::factory()->create(['game_version_id' => $classicEra->id]);
            $this->actingAs($loggedInUser);

            // Act
            $result = GameVersion::getUserOrDefaultGameVersion(null);

            // Assert
            $this->assertNotSame($classicEra->id, GameVersion::getDefaultGameVersion()->id);
            $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
        } finally {
            unset($_COOKIE['game_version']);
            $loggedInUser?->delete();
        }
    }
}
