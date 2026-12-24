<?php

namespace Tests\Feature\App\Service\GameVersion\GameVersionService;

use App\Models\GameVersion\GameVersion;
use App\Models\User;
use App\Service\Cookies\GuestContext;
use App\Service\GameVersion\GameVersionService;
use App\Service\View\ViewServiceInterface;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('GameVersionService')]
#[Group('GetGameVersion')]
#[Group(Tier::FULL)]
final class GetGameVersionTest extends PublicTestCase
{
    #[Test]
    public function getGameVersion_givenGuestCookieForAnActiveGameVersion_readsNoGameVersions(): void
    {
        // Arrange
        $retail  = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $service = $this->buildService(collect([$retail]));

        $guestContext = new GuestContext(GameVersion::GAME_VERSION_RETAIL);

        // Act
        $result             = null;
        $gameVersionQueries = $this->countGameVersionQueries(function () use (&$result, $service, $guestContext): void {
            $result = $service->getGameVersion(null, $guestContext);
        });

        // Assert
        $this->assertSame(0, $gameVersionQueries);
        $this->assertNotNull($result);
        $this->assertSame($retail->id, $result->id);
    }

    #[Test]
    public function getGameVersion_givenGuestCookieForAGameVersionOutsideTheActiveList_readsItFromTheDatabase(): void
    {
        // Arrange
        // Not the default game version, so a cookie that is ignored cannot pass
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $this->assertNotSame(GameVersion::getDefaultGameVersion()->id, $classicEra->id);
        $service = $this->buildService(collect());

        $guestContext = new GuestContext(GameVersion::GAME_VERSION_CLASSIC_ERA);

        // Act
        $result = $service->getGameVersion(null, $guestContext);

        // Assert
        $this->assertSame($classicEra->id, $result->id);
    }

    #[Test]
    public function getGameVersion_givenGuestCookieForAnUnknownKey_returnsTheDefaultGameVersion(): void
    {
        // Arrange
        $service = $this->buildService(collect());

        $guestContext = new GuestContext('not-a-game-version');

        // Act
        $result = $service->getGameVersion(null, $guestContext);

        // Assert
        $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
    }

    #[Test]
    #[DataProvider('retiredGameVersionKeyProvider')]
    public function getGameVersion_givenGuestCookieForARetiredGameVersion_returnsTheDefaultGameVersion(
        string $retiredGameVersionKey,
    ): void {
        // Arrange
        $service = $this->buildService(collect());

        $guestContext = new GuestContext($retiredGameVersionKey);

        // Act
        $result = $service->getGameVersion(null, $guestContext);

        // Assert
        $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
    }

    #[Test]
    #[DataProvider('retiredGameVersionKeyProvider')]
    public function getGameVersion_givenGuestCookieForARetiredGameVersionInTheCachedList_returnsTheDefaultGameVersion(
        string $retiredGameVersionKey,
    ): void {
        // Arrange
        $retiredGameVersion = GameVersion::query()->where('key', $retiredGameVersionKey)->firstOrFail();
        $service            = $this->buildService(collect([$retiredGameVersion]));

        $guestContext = new GuestContext($retiredGameVersionKey);

        // Act
        $result = $service->getGameVersion(null, $guestContext);

        // Assert
        $this->assertSame(GameVersion::getDefaultGameVersion()->id, $result->id);
    }

    #[Test]
    #[DataProvider('retiredGameVersionKeyProvider')]
    public function getGameVersion_givenUserWithARetiredGameVersion_returnsAndSavesTheDefaultGameVersion(
        string $retiredGameVersionKey,
    ): void {
        // Arrange
        $service = $this->buildService(collect());
        $user    = User::factory()->create([
            'game_version_id' => GameVersion::ALL[$retiredGameVersionKey],
        ]);

        try {
            // Act
            $result = $service->getGameVersion($user, GuestContext::none());

            // Assert
            $defaultGameVersionId = GameVersion::getDefaultGameVersion()->id;
            $this->assertSame($defaultGameVersionId, $result->id);
            $this->assertSame($defaultGameVersionId, $user->refresh()->game_version_id);
        } finally {
            $user->delete();
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function retiredGameVersionKeyProvider(): array
    {
        return [
            'wrath'        => [GameVersion::GAME_VERSION_WRATH],
            'cata'         => [GameVersion::GAME_VERSION_CATA],
            'legion remix' => [GameVersion::GAME_VERSION_LEGION_REMIX],
        ];
    }

    #[Test]
    public function getGameVersion_givenUserWithAnActiveGameVersionAndAGameVersionCookie_returnsTheUsersGameVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $retail     = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $this->assertNotSame(GameVersion::getDefaultGameVersion()->id, $classicEra->id);
        $service = $this->buildService(collect([$classicEra, $retail]));
        $user    = User::factory()->create(['game_version_id' => $classicEra->id]);

        $guestContext = new GuestContext(GameVersion::GAME_VERSION_RETAIL);

        try {
            // Act
            $result = $service->getGameVersion($user, $guestContext);

            // Assert
            $this->assertSame($classicEra->id, $result->id);
            $this->assertSame($classicEra->id, $user->refresh()->game_version_id);
        } finally {
            $user->delete();
        }
    }

    /**
     * @param Collection<int, GameVersion> $activeGameVersions
     */
    private function buildService(Collection $activeGameVersions): GameVersionService
    {
        $viewService = $this->createStubPublic(ViewServiceInterface::class);
        $viewService->method('getAllGameVersions')->willReturn($activeGameVersions);

        return new GameVersionService($viewService);
    }

    private function countGameVersionQueries(Closure $callback): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        try {
            $callback();
        } finally {
            DB::disableQueryLog();
        }

        return collect(DB::getQueryLog())
            ->filter(static fn(array $query): bool => str_contains($query['query'], 'from `game_versions`'))
            ->count();
    }
}
