<?php

namespace Tests\Feature\App\Service\Dungeon\DungeonService;

use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Season;
use App\Models\User;
use App\Repositories\Interfaces\DungeonRepositoryInterface;
use App\Repositories\Interfaces\PageViewCountRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Cookies\GuestContext;
use App\Service\Dungeon\DungeonService;
use App\Service\Dungeon\DungeonServiceInterface;
use App\Service\GameVersion\GameVersionServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('DungeonService')]
#[Group('GetDungeonContext')]
#[AllowMockObjectsWithoutExpectations]
final class GetDungeonContextTest extends PublicTestCase
{
    use CreatesDungeon;

    /**
     * Builds a DungeonService with setDungeonContext no-oped so tests can focus
     * purely on what getDungeonContext returns without dealing with its save side-effects.
     */
    private function buildService(
        ?GameVersionServiceInterface $gameVersionService = null,
        ?SeasonServiceInterface      $seasonService = null,
    ): MockObject&DungeonService {
        if ($seasonService === null) {
            $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
            $seasonService->method('getCurrentSeason')->willReturn(null);
        }

        /** @var MockObject&DungeonService $service */
        $service = $this->getMockBuilderPublic(DungeonService::class)
            ->setConstructorArgs([
                $seasonService,
                $gameVersionService ?? $this->createMockPublic(GameVersionServiceInterface::class),
                app(DungeonRepositoryInterface::class),
                $this->createStubPublic(PageViewCountRepositoryInterface::class),
                $this->createStubPublic(CacheServiceInterface::class),
            ])
            ->onlyMethods(['setDungeonContext'])
            ->getMock();

        return $service;
    }

    #[Test]
    public function getDungeonContext_givenGuestWithNoCookies_returnsDungeonUsableInDefaultGameVersion(): void
    {
        // Arrange

        $retailGameVersion  = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $gameVersionService = $this->createMockPublic(GameVersionServiceInterface::class);
        $gameVersionService->expects($this->atLeastOnce())->method('getGameVersion')->with(null)->willReturn($retailGameVersion);

        $service = $this->buildService(gameVersionService: $gameVersionService);

        // Act
        $dungeon = $service->getDungeonContext(null, GuestContext::none());

        // Assert
        $this->assertTrue(app(DungeonServiceInterface::class)->isUsableInGameVersion($dungeon, $retailGameVersion));
    }

    #[Test]
    public function getDungeonContext_givenGuestWithClassicGameVersionAndNoDungeonContextCookie_returnsClassicDungeon(): void
    {
        // Arrange — regression: game_version=classic must be respected for guests when no dungeon context cookie is set

        $classicGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $gameVersionService = $this->createMockPublic(GameVersionServiceInterface::class);
        $gameVersionService->expects($this->atLeastOnce())->method('getGameVersion')->with(null)->willReturn($classicGameVersion);

        $service = $this->buildService(gameVersionService: $gameVersionService);

        // Act
        $dungeon = $service->getDungeonContext(null, GuestContext::none());

        // Assert
        $this->assertEquals(
            $classicGameVersion->expansion_id,
            $dungeon->expansion_id,
            'getDungeonContext must respect the game version for guests, not always default to retail',
        );
    }

    #[Test]
    public function getDungeonContext_givenGuestWithValidDungeonContextCookie_returnsCookieDungeon(): void
    {
        // Arrange
        $expectedDungeon = app(DungeonServiceInterface::class)->getDungeonsForGameVersion(GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail(), GameServerRegion::getDefaultRegion())->first();
        $this->assertNotNull($expectedDungeon, 'Need at least one Classic Era dungeon in the DB');

        $guestContext = new GuestContext(null, $expectedDungeon->key);

        $gameVersionService = $this->createMockPublic(GameVersionServiceInterface::class);
        $gameVersionService->expects($this->atLeastOnce())->method('getGameVersion')->with(null)->willReturn(GameVersion::firstWhere('key', GameVersion::GAME_VERSION_CLASSIC_ERA));

        $service = $this->buildService(gameVersionService: $gameVersionService);
        $service->expects($this->never())->method('setDungeonContext');

        // Act
        $dungeon = $service->getDungeonContext(null, $guestContext);

        // Assert
        $this->assertEquals($expectedDungeon->id, $dungeon->id);
    }

    #[Test]
    public function getDungeonContext_givenLoggedInUserWithDungeon_returnsUserDungeon(): void
    {
        // Arrange
        $retailGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $expectedDungeon   = app(DungeonServiceInterface::class)->getDungeonsForGameVersion($retailGameVersion, GameServerRegion::getDefaultRegion())->firstOrFail();

        /** @var MockObject&User $user */
        $user = $this->createPartialMockPublic(User::class, ['getAttribute']);
        $user->expects($this->atLeastOnce())->method('getAttribute')->willReturnCallback(
            static fn(string $key) => $key === 'dungeon' ? $expectedDungeon : null,
        );

        $gameVersionService = $this->createMockPublic(GameVersionServiceInterface::class);
        $gameVersionService->expects($this->atLeastOnce())->method('getGameVersion')->with($user)->willReturn($retailGameVersion);

        $service = $this->buildService(gameVersionService: $gameVersionService);
        $service->expects($this->never())->method('setDungeonContext');

        // Act
        $dungeon = $service->getDungeonContext($user, GuestContext::none());

        // Assert
        $this->assertEquals($expectedDungeon->id, $dungeon->id);
    }

    #[Test]
    public function getDungeonContext_givenLoggedInUserWithNoDungeon_returnsDungeonFromUserGameVersion(): void
    {
        // Arrange
        $classicGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();

        /** @var MockObject&User $user */
        $user = $this->createPartialStubPublic(User::class, ['getAttribute']);
        $user->method('getAttribute')->willReturnCallback(
            static fn(string $key) => $key === 'dungeon' ? null : null,
        );

        $gameVersionService = $this->createMockPublic(GameVersionServiceInterface::class);
        $gameVersionService->expects($this->atLeastOnce())->method('getGameVersion')->with($user)->willReturn($classicGameVersion);

        $service = $this->buildService(gameVersionService: $gameVersionService);

        // Act
        $dungeon = $service->getDungeonContext($user, GuestContext::none());

        // Assert
        $this->assertEquals(
            $classicGameVersion->expansion_id,
            $dungeon->expansion_id,
            'getDungeonContext must use the logged-in user\'s game version as fallback',
        );
    }

    #[Test]
    public function getDungeonContext_givenGuestWithNoCookiesAndACurrentSeason_returnsAndStoresTheSeasonsFirstDungeon(): void
    {
        // Arrange
        $retailGameVersion  = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $gameVersionService = $this->createMockPublic(GameVersionServiceInterface::class);
        $gameVersionService->expects($this->atLeastOnce())->method('getGameVersion')->with(null)->willReturn($retailGameVersion);

        // Shadowlands S4 holds none of the retail expansion's own dungeons, so the expansion fallback cannot pass
        $currentSeason   = Season::with('dungeons')->findOrFail(Season::SEASON_SL_S4);
        $expectedDungeon = $currentSeason->dungeons->first();
        $this->assertNotNull($expectedDungeon);
        $this->assertNotSame($retailGameVersion->expansion_id, $expectedDungeon->expansion_id);
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getCurrentSeason')->willReturn($currentSeason);

        $service = $this->buildService(gameVersionService: $gameVersionService, seasonService: $seasonService);
        $service->expects($this->once())
            ->method('setDungeonContext')
            ->with($this->callback(static fn(Dungeon $dungeon): bool => $dungeon->id === $expectedDungeon->id), null);

        // Act
        $dungeon = $service->getDungeonContext(null, GuestContext::none());

        // Assert
        $this->assertSame($expectedDungeon->id, $dungeon->id);
    }

    #[Test]
    public function getDungeonContext_givenGuestCookieDungeonNotMappedForTheGameVersion_returnsTheGameVersionsFirstDungeon(): void
    {
        // Arrange - mapped for retail only, while the guest is on Classic Era
        $retailOnlyDungeon     = $this->createDungeon(['active' => true]);
        $classicEraGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $expectedDungeon       = app(DungeonServiceInterface::class)->getDungeonsForGameVersion($classicEraGameVersion, GameServerRegion::getDefaultRegion())->firstOrFail();
        $guestContext          = new GuestContext(GameVersion::GAME_VERSION_CLASSIC_ERA, $retailOnlyDungeon->key);

        // Act
        $dungeon = app(DungeonServiceInterface::class)->getDungeonContext(null, $guestContext);

        // Assert
        $this->assertSame($expectedDungeon->id, $dungeon->id);
    }

    #[Test]
    public function getDungeonContext_givenUserDungeonNotMappedForTheGameVersion_storesTheGameVersionsFirstDungeon(): void
    {
        // Arrange
        $retailOnlyDungeon     = $this->createDungeon(['active' => true]);
        $classicEraGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $expectedDungeon       = app(DungeonServiceInterface::class)->getDungeonsForGameVersion($classicEraGameVersion, GameServerRegion::getDefaultRegion())->firstOrFail();
        $user                  = null;

        try {
            $user = User::factory()->create([
                'game_version_id' => $classicEraGameVersion->id,
                'dungeon_id'      => $retailOnlyDungeon->id,
            ]);

            // Act
            $dungeon = app(DungeonServiceInterface::class)->getDungeonContext($user, GuestContext::none());

            // Assert
            $this->assertSame($expectedDungeon->id, $dungeon->id);
            $this->assertSame($expectedDungeon->id, self::freshModel($user)->dungeon_id);
        } finally {
            $user?->delete();
        }
    }

    #[Test]
    public function getDungeonContext_givenInactiveCookieDungeon_returnsTheGameVersionsFirstDungeon(): void
    {
        // Arrange - mapped for retail, but inactive
        $inactiveDungeon = $this->createDungeon(['active' => false]);
        $expectedDungeon = app(DungeonServiceInterface::class)->getDungeonsForGameVersion(GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail(), GameServerRegion::getDefaultRegion())->firstOrFail();
        $guestContext    = new GuestContext(GameVersion::GAME_VERSION_RETAIL, $inactiveDungeon->key);

        // Act
        $dungeon = app(DungeonServiceInterface::class)->getDungeonContext(null, $guestContext);

        // Assert
        $this->assertSame($expectedDungeon->id, $dungeon->id);
    }

    #[Test]
    public function getDungeonContextForGameVersion_givenAFilterRejectingTheContextDungeon_returnsTheFirstDungeonPassingIt(): void
    {
        // Arrange
        $retailGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $retailDungeons    = app(DungeonServiceInterface::class)->getDungeonsForGameVersion($retailGameVersion, GameServerRegion::getDefaultRegion());
        $contextDungeon    = $retailDungeons->get(0);
        $this->assertNotNull($contextDungeon);
        $expectedDungeon = $retailDungeons->get(1);
        $this->assertNotNull($expectedDungeon);
        $guestContext = new GuestContext(GameVersion::GAME_VERSION_RETAIL, $contextDungeon->key);

        // Act
        $dungeon = app(DungeonServiceInterface::class)->getDungeonContextForGameVersion(
            $retailGameVersion,
            null,
            $guestContext,
            static fn(Dungeon $dungeon): bool => $dungeon->id !== $contextDungeon->id,
        );
        $this->assertNotNull($dungeon);

        // Assert
        $this->assertSame($expectedDungeon->id, $dungeon->id);
    }

    #[Test]
    public function getDungeonContextForGameVersion_givenAnotherGameVersionThanTheUsers_returnsThatGameVersionsFirstDungeon(): void
    {
        // Arrange - the guest is on retail with a retail dungeon, but asks for Classic Era
        $retailDungeon         = app(DungeonServiceInterface::class)->getDungeonsForGameVersion(GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail(), GameServerRegion::getDefaultRegion())->firstOrFail();
        $classicEraGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $expectedDungeon       = app(DungeonServiceInterface::class)->getDungeonsForGameVersion($classicEraGameVersion, GameServerRegion::getDefaultRegion())->firstOrFail();
        $guestContext          = new GuestContext(GameVersion::GAME_VERSION_RETAIL, $retailDungeon->key);
        $this->assertFalse(app(DungeonServiceInterface::class)->isUsableInGameVersion($retailDungeon, $classicEraGameVersion));

        // Act
        $dungeon = app(DungeonServiceInterface::class)->getDungeonContextForGameVersion($classicEraGameVersion, null, $guestContext);

        // Assert
        $this->assertSame($expectedDungeon->id, $dungeon?->id);
    }

    #[Test]
    public function getDungeonContextForGameVersion_givenAFilterRejectingEveryDungeon_returnsNull(): void
    {
        // Arrange
        $retailGameVersion = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();

        // Act
        $dungeon = app(DungeonServiceInterface::class)->getDungeonContextForGameVersion(
            $retailGameVersion,
            null,
            GuestContext::none(),
            static fn(Dungeon $dungeon): bool => false,
        );

        // Assert
        $this->assertNull($dungeon);
    }

    #[Test]
    public function getDungeonContext_givenGuestCookieDungeonInTheCurrentSeason_queriesNoMappingVersions(): void
    {
        // Arrange
        $retailGameVersion     = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $service               = app(DungeonServiceInterface::class);
        $expectedDungeon       = $service->getDungeonsForGameVersion($retailGameVersion, GameServerRegion::getDefaultRegion())->firstOrFail();
        $guestContext          = new GuestContext(GameVersion::GAME_VERSION_RETAIL, $expectedDungeon->key);
        $mappingVersionQueries = 0;
        DB::listen(static function (QueryExecuted $query) use (&$mappingVersionQueries): void {
            if (str_contains($query->sql, 'mapping_versions')) {
                $mappingVersionQueries++;
            }
        });

        // Act
        $dungeon = $service->getDungeonContext(null, $guestContext);

        // Assert
        $this->assertSame($expectedDungeon->id, $dungeon->id);
        $this->assertSame(0, $mappingVersionQueries);
    }

    #[Test]
    public function getDungeonContext_givenGuestCookieDungeonInTheSeasonsLoadedDungeons_returnsAStandaloneCopyWithoutAQuery(): void
    {
        // Arrange
        $retailGameVersion  = GameVersion::query()->where('key', GameVersion::GAME_VERSION_RETAIL)->firstOrFail();
        $gameVersionService = $this->createStubPublic(GameVersionServiceInterface::class);
        $gameVersionService->method('getGameVersion')->willReturn($retailGameVersion);
        $currentSeason = Season::with('dungeons')->findOrFail(Season::SEASON_SL_S4);
        $seasonService = $this->createStubPublic(SeasonServiceInterface::class);
        $seasonService->method('getCurrentSeason')->willReturn($currentSeason);
        $listedDungeon = $currentSeason->dungeons->get(1);
        $this->assertNotNull($listedDungeon);
        $this->assertTrue($listedDungeon->preventsLazyLoading);
        $service = $this->buildService(gameVersionService: $gameVersionService, seasonService: $seasonService);
        GameServerRegion::getDefaultRegion();
        DB::enableQueryLog();

        // Act
        $dungeon = $service->getDungeonContext(null, new GuestContext(null, $listedDungeon->key));

        // Assert
        $this->assertSame([], DB::getQueryLog());
        $this->assertSame($listedDungeon->id, $dungeon->id);
        $this->assertNotSame($listedDungeon, $dungeon);
        $this->assertFalse($dungeon->preventsLazyLoading);
    }
}
