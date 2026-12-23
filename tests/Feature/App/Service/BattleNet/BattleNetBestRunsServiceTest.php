<?php

namespace Tests\Feature\App\Service\BattleNet;

use App\Features\BattleNetCharacters;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Service\BattleNet\BattleNetBestRunsService;
use App\Service\BattleNet\BattleNetBestRunsServiceInterface;
use App\Service\BattleNet\Dtos\BestRunsContinuation;
use App\Service\BattleNet\Logging\BattleNetBestRunsServiceLoggingInterface;
use Closure;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Laravel\Pennant\Feature;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('BattleNet')]
final class BattleNetBestRunsServiceTest extends PublicTestCase
{
    private const int BLIZZARD_MIDNIGHT_S1 = 17;
    private const int BLIZZARD_MIDNIGHT_S2 = 18;

    /** In Midnight season 2 */
    private const int KINGS_REST_CHALLENGE_MODE_ID = 249;

    /** In Midnight season 1, where its row is not the one of the Dragonflight seasons */
    private const int ALGETHAR_CHALLENGE_MODE_ID = 402;

    private LoggedEvents $loggedEvents;

    /** @var list<UserCharacter> */
    private array $userCharacters = [];

    /** @var list<string> The tokens and paths of the profile requests */
    private array $requests = [];

    private int $tokenCount = 0;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-01 12:00:00');
        Sleep::fake();
        Http::preventStrayRequests();
        Feature::define(BattleNetCharacters::class, true);
        config(['services.battlenet.client_id' => 'test-client-id', 'services.battlenet.client_secret' => 'test-client-secret']);
    }

    #[Override]
    protected function tearDown(): void
    {
        foreach ($this->userCharacters as $userCharacter) {
            UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->delete();
            UserCharacter::query()->whereKey($userCharacter->id)->delete();
            UserBattleNetAccount::query()->whereKey($userCharacter->user_battle_net_account_id)->delete();
            $userCharacter->user()->delete();
        }

        parent::tearDown();
    }

    #[Test]
    public function refreshBestRuns_givenATimedAndAHigherUntimedRun_storesOnlyTheTimedOne(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeBlizzard(fn() => Http::response(['best_runs' => [
            $this->keystoneRun($userCharacter, 15, isTimed: false),
            $this->keystoneRun($userCharacter, 12),
            $this->keystoneRun($userCharacter, 9, 250, isTimed: false),
        ]]));

        // Act
        $continuation = $this->createService()->refreshBestRuns();

        // Assert
        $this->assertNull($continuation);
        $this->assertSame([12], $userCharacter->bestRuns()->pluck('key_level')->all());
        $userCharacterBestRun = $userCharacter->bestRuns()->sole();
        $this->assertSame(Season::SEASON_MIDNIGHT_S2, $userCharacterBestRun->season_id);
        $this->assertSame($this->getDungeonId(Season::SEASON_MIDNIGHT_S2, self::KINGS_REST_CHALLENGE_MODE_ID), $userCharacterBestRun->dungeon_id);
        $this->assertSame('2026-09-21 14:13:20', $userCharacterBestRun->completed_at->toDateTimeString());
        $this->assertEquals(now(), $userCharacter->refresh()->best_runs_checked_at);
        $this->assertSame(['refreshed' => 1, 'failed' => 0, 'skipped' => 0], $this->loggedEvents->context('refreshBestRunsEnd'));
        $this->assertSame([sprintf('/profile/wow/character/tarren-mill/%s/mythic-keystone-profile/season/18', mb_strtolower($userCharacter->name))], $this->getPaths());
    }

    #[Test]
    #[DataProvider('refreshBestRuns_givenAStoredRun_dataProvider')]
    public function refreshBestRuns_givenAStoredRun_onlyEverRaisesIt(int $status, ?int $answeredLevel, int $expectedLevel): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        UserCharacterBestRun::factory()->create([
            'user_character_id' => $userCharacter->id,
            'dungeon_id'        => $this->getDungeonId(Season::SEASON_MIDNIGHT_S2, self::KINGS_REST_CHALLENGE_MODE_ID),
            'key_level'         => 12,
        ]);
        $this->fakeBlizzard(fn() => Http::response(
            $answeredLevel === null ? [] : ['best_runs' => [$this->keystoneRun($userCharacter, $answeredLevel)]],
            $status,
        ));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertCount(1, $this->requests);
        $this->assertSame([$expectedLevel], $userCharacter->bestRuns()->pluck('key_level')->all());
    }

    /**
     * @return array<string, array{int, int|null, int}>
     */
    public static function refreshBestRuns_givenAStoredRun_dataProvider(): array
    {
        return [
            'higher'     => [200, 14, 14],
            'lower'      => [200, 8, 12],
            'unreadable' => [200, null, 12],
            'not found'  => [404, null, 12],
            'outage'     => [503, null, 12],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenAUser_readsEverySeasonOfTheExpansionForOnlyThatUser(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->createCharacter();
        $this->fakeBlizzard(fn(Request $request) => Http::response(['best_runs' => [str_contains($request->url(), 'season/17')
            ? $this->keystoneRun($userCharacter, 11, self::ALGETHAR_CHALLENGE_MODE_ID)
            : $this->keystoneRun($userCharacter, 12)]]));

        // Act
        $this->createService()->refreshBestRuns($userCharacter->user_id);

        // Assert
        $this->assertSame([self::BLIZZARD_MIDNIGHT_S2, self::BLIZZARD_MIDNIGHT_S1], $this->getSeasonIds());
        $this->assertEquals([
            [Season::SEASON_MIDNIGHT_S1, Dungeon::query()->where('key', 'algeth_ar_academy_midnight')->firstOrFail()->id, 11],
            [Season::SEASON_MIDNIGHT_S2, $this->getDungeonId(Season::SEASON_MIDNIGHT_S2, self::KINGS_REST_CHALLENGE_MODE_ID), 12],
        ], $userCharacter->bestRuns()->orderBy('season_id')->get()->map(static fn(UserCharacterBestRun $run): array => [
            $run->season_id,
            $run->dungeon_id,
            $run->key_level,
        ])->all());
    }

    #[Test]
    public function refreshBestRuns_givenASeasonThatJustStarted_alsoReadsTheOneBefore(): void
    {
        // Arrange
        $this->travelTo('2026-08-14 12:00:00');
        $this->createCharacter();
        $this->fakeBlizzard(static fn() => Http::response([], 404));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertSame([self::BLIZZARD_MIDNIGHT_S2, self::BLIZZARD_MIDNIGHT_S1], $this->getSeasonIds());
    }

    #[Test]
    public function refreshBestRuns_givenAnUnknownDungeon_storesTheOthersAndLogsItOnce(): void
    {
        // Arrange
        $userCharacters = [$this->createCharacter(), $this->createCharacter()];
        $this->fakeBlizzard(fn(Request $request) => Http::response(['best_runs' => [
            $this->keystoneRun($this->findCharacter($request), 20, 999_999),
            $this->keystoneRun($this->findCharacter($request), 12),
        ]]));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertSame([[12], [12]], array_map(static fn(UserCharacter $userCharacter) => $userCharacter->bestRuns()->pluck('key_level')->all(), $userCharacters));
        $this->assertSame(1, $this->loggedEvents->count('refreshBestRunsUnmappedDungeon'));
        $this->assertSame(
            ['seasonId' => Season::SEASON_MIDNIGHT_S2, 'challengeModeId' => 999_999],
            $this->loggedEvents->context('refreshBestRunsUnmappedDungeon'),
        );
    }

    #[Test]
    public function refreshBestRuns_givenASeasonWithoutABlizzardId_asksNothingAndLogsItOnce(): void
    {
        // Arrange
        $this->createCharacter();
        $this->createCharacter();
        $this->travelTo('2051-02-01 12:00:00');
        $this->fakeBlizzard(static fn() => Http::response([], 404));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertSame([], $this->requests);
        $this->assertSame(['refreshed' => 0, 'failed' => 0, 'skipped' => 2], $this->loggedEvents->context('refreshBestRunsEnd'));
        $this->assertSame(1, $this->loggedEvents->count('refreshBestRunsUnmappedSeason'));
        $this->assertSame(['seasonId' => Season::SEASON_LEGION_TW_S1], $this->loggedEvents->context('refreshBestRunsUnmappedSeason'));
    }

    #[Test]
    public function blizzardSeasonIds_givenEverySeason_knowsAllButLegionTimewalking(): void
    {
        // Act
        $unknownSeasonIds = array_diff(Season::ALL_SEASONS, array_keys(Season::BLIZZARD_SEASON_IDS));

        // Assert
        $this->assertSame([Season::SEASON_LEGION_TW_S1], array_values($unknownSeasonIds));
    }

    #[Test]
    public function refreshBestRuns_givenAFailingCharacter_continuesWithTheNext(): void
    {
        // Arrange
        $userCharacters = [$this->createCharacter(), $this->createCharacter(), $this->createCharacter()];
        $this->fakeBlizzard(fn(Request $request) => match ($this->findCharacter($request)->id) {
            $userCharacters[0]->id => Http::response('Unavailable', 503),
            $userCharacters[1]->id => Http::response([], 404),
            default                => Http::response(['best_runs' => [$this->keystoneRun($userCharacters[2], 12)]]),
        });

        // Act
        $continuation = $this->createService()->refreshBestRuns();

        // Assert
        $this->assertNull($continuation);
        $this->assertSame([12], $userCharacters[2]->bestRuns()->pluck('key_level')->all());
        $this->assertSame(['refreshed' => 1, 'failed' => 1, 'skipped' => 1], $this->loggedEvents->context('refreshBestRunsEnd'));
        // The one that failed is the only one that is due again right away
        $this->assertSame(
            [true, false, false],
            array_map(static fn(UserCharacter $userCharacter): bool => $userCharacter->refresh()->best_runs_checked_at === null, $userCharacters),
        );
    }

    #[Test]
    public function refreshBestRuns_givenARegionThatKeepsFailing_stopsAskingThatRegionAndLogsItOnce(): void
    {
        // Arrange
        for ($i = 0; $i < 5; $i++) {
            $this->createCharacter();
        }
        $americanCharacter = $this->createCharacter(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::AMERICAS]]);
        $this->fakeBlizzard(fn(Request $request) => str_starts_with($request->url(), 'https://us.')
            ? Http::response(['best_runs' => [$this->keystoneRun($americanCharacter, 12)]])
            : Http::response('Unavailable', 503));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertCount(4, $this->requests);
        $this->assertSame([12], $americanCharacter->bestRuns()->pluck('key_level')->all());
        $this->assertSame(['refreshed' => 1, 'failed' => 3, 'skipped' => 2], $this->loggedEvents->context('refreshBestRunsEnd'));
        $this->assertSame(1, $this->loggedEvents->count('refreshBestRunsRegionUnavailable'));
        $this->assertSame(1, $this->loggedEvents->count('refreshBestRunsCharactersFailed'));
    }

    #[Test]
    public function refreshBestRuns_givenARegionThatFailsSlowly_countsTheFailuresOfEveryBatch(): void
    {
        // Arrange
        for ($i = 0; $i < 5; $i++) {
            $this->createCharacter();
        }
        $this->fakeBlizzard(function () {
            $this->travel(5)->seconds();

            return Http::response('Unavailable', 503);
        });
        $service = $this->createService();

        // Act
        $continuation = $service->refreshBestRuns();
        $this->assertNotNull($continuation);
        $lastContinuation = $service->refreshBestRuns(afterCharacterId: $continuation->afterCharacterId);

        // Assert
        $this->assertNull($lastContinuation);
        $this->assertCount(3, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenFailuresThatAreNotInARow_keepsAskingTheRegion(): void
    {
        // Arrange
        for ($i = 0; $i < 6; $i++) {
            $this->createCharacter();
        }
        $this->fakeBlizzard(fn() => Http::response([], count($this->requests) % 3 === 0 ? 404 : 503));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertCount(6, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenRateLimited_continuesFromThatCharacterAfterTheRequestedTime(): void
    {
        // Arrange
        $userCharacters = [$this->createCharacter(), $this->createCharacter(), $this->createCharacter()];
        $this->fakeBlizzard(fn(Request $request) => $this->findCharacter($request)->id === $userCharacters[1]->id
            ? Http::response([], 429, ['Retry-After' => '120'])
            : Http::response([], 404));
        $service = $this->createService();

        // Act
        $continuation      = $service->refreshBestRuns();
        $otherContinuation = $service->refreshBestRuns($userCharacters[2]->user_id);

        // Assert
        $this->assertEquals(new BestRunsContinuation($userCharacters[0]->id, 120, 1), $continuation);
        // Another refresh waits as well
        $this->assertEquals(new BestRunsContinuation(0, 120, 1), $otherContinuation);
        $this->assertCount(2, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenALongRetryAfter_waitsNoLongerThanTheQueueCan(): void
    {
        // Arrange
        $this->createCharacter();
        $this->fakeBlizzard(static fn() => Http::response([], 429, ['Retry-After' => '3600']));

        // Act
        $continuation = $this->createService()->refreshBestRuns();

        // Assert
        $this->assertSame(900, $continuation?->delaySeconds);
        $this->assertSame(now()->getTimestamp() + 3600, Cache::get(BattleNetBestRunsService::PAUSED_UNTIL_CACHE_KEY));
    }

    #[Test]
    public function refreshBestRuns_givenTooManyPauses_givesUpWithOneError(): void
    {
        // Arrange
        $this->createCharacter();
        $this->fakeBlizzard(static fn() => Http::response([], 429));

        // Act
        $continuation = $this->createService()->refreshBestRuns(pauses: 5);

        // Assert
        $this->assertNull($continuation);
        $this->assertCount(1, $this->requests);
        $this->assertSame(1, $this->loggedEvents->count('refreshBestRunsGaveUp'));
    }

    #[Test]
    public function refreshBestRuns_givenARejectedToken_triesOnceMoreWithANewOne(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeBlizzard(fn(Request $request) => $request->hasHeader('Authorization', 'Bearer token-1')
            ? Http::response([], 401)
            : Http::response(['best_runs' => [$this->keystoneRun($userCharacter, 12)]]));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertSame([12], $userCharacter->bestRuns()->pluck('key_level')->all());
        $this->assertCount(2, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenEveryTokenIsRejected_pausesInsteadOfAskingForEveryCharacter(): void
    {
        // Arrange
        $this->createCharacter();
        $this->createCharacter();
        $this->fakeBlizzard(static fn() => Http::response([], 401));

        // Act
        $continuation = $this->createService()->refreshBestRuns();

        // Assert
        $this->assertCount(2, $this->requests);
        $this->assertEquals(new BestRunsContinuation(0, 300, 1), $continuation);
    }

    #[Test]
    public function refreshBestRuns_givenABatchThatTakesLong_leavesTheRestToTheNextOne(): void
    {
        // Arrange
        $userCharacters = [$this->createCharacter(), $this->createCharacter(), $this->createCharacter()];
        $this->fakeBlizzard(function () {
            $this->travel(5)->seconds();

            return Http::response([], 404);
        });

        // Act
        $continuation = $this->createService()->refreshBestRuns();

        // Assert
        $this->assertEquals(new BestRunsContinuation($userCharacters[1]->id), $continuation);
        $this->assertCount(2, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenSeveralCharacters_waitsBetweenTheRequests(): void
    {
        // Arrange
        $this->createCharacter();
        $this->createCharacter();
        $this->fakeBlizzard(static fn() => Http::response([], 404));

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        Sleep::assertSequence([Sleep::for(200)->milliseconds(), Sleep::for(200)->milliseconds()]);
    }

    #[Test]
    public function refreshBestRuns_givenItRanAlready_asksNothingAgain(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeBlizzard(fn() => Http::response(['best_runs' => [$this->keystoneRun($userCharacter, 12)]]));
        $service = $this->createService();
        $service->refreshBestRuns();
        $this->assertCount(1, $this->requests);

        // Act
        $isAnythingLeft = $service->hasCharactersToRefresh();
        $service->refreshBestRuns();
        $requestsAfterSecondRun = count($this->requests);
        $this->travel(21)->hours();
        $service->refreshBestRuns();

        // Assert
        $this->assertFalse($isAnythingLeft);
        $this->assertSame(1, $requestsAfterSecondRun);
        $this->assertCount(2, $this->requests);
        $this->assertSame(1, $userCharacter->bestRuns()->count());
    }

    #[Test]
    public function refreshBestRuns_givenTheCharacterIsUnlinkedWhileBlizzardAnswers_storesNothing(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeBlizzard(function () use ($userCharacter) {
            $userCharacter->userBattleNetAccount->delete();

            return Http::response(['best_runs' => [$this->keystoneRun($userCharacter, 12)]]);
        });

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertCount(1, $this->requests);
        $this->assertSame(0, UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->count());
    }

    #[Test]
    public function refreshBestRuns_givenTheCharacterMovesToAnotherUserWhileBlizzardAnswers_storesNothing(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeBlizzard(function () use ($userCharacter) {
            UserCharacter::query()->whereKey($userCharacter->id)->update(['user_id' => 1]);

            return Http::response(['best_runs' => [$this->keystoneRun($userCharacter, 12)]]);
        });

        // Act
        $this->createService()->refreshBestRuns();

        // Assert
        $this->assertCount(1, $this->requests);
        $this->assertSame(0, UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->count());
        $this->assertNull(UserCharacter::query()->findOrFail($userCharacter->id)->best_runs_checked_at);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenACharacterThatDoesNotMatter_dataProvider')]
    public function refreshBestRuns_givenACharacterThatDoesNotMatter_asksNothing(array $attributes, bool $isFeatureActive): void
    {
        // Arrange
        Feature::define(BattleNetCharacters::class, $isFeatureActive);
        $this->createCharacter($attributes);
        $this->fakeBlizzard(static fn() => Http::response([], 404));
        $service = $this->createService();

        // Act
        $hasCharactersToRefresh = $service->hasCharactersToRefresh();
        $service->refreshBestRuns();

        // Assert
        $this->assertFalse($hasCharactersToRefresh);
        Http::assertNothingSent();
    }

    /**
     * @return array<string, array{array<string, mixed>, bool}>
     */
    public static function refreshBestRuns_givenACharacterThatDoesNotMatter_dataProvider(): array
    {
        return [
            'far below the level cap' => [['level' => 79], true],
            'in China'                => [['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::CHINA]], true],
            'the flag is off'         => [[], false],
        ];
    }

    #[Test]
    public function hasCharactersToRefresh_givenACharacterNearTheLevelCap_isTrue(): void
    {
        // Arrange
        $this->createCharacter(['level' => 80]);

        // Act & Assert
        $this->assertTrue($this->createService()->hasCharactersToRefresh());
    }

    private function createService(): BattleNetBestRunsServiceInterface
    {
        $log                = $this->createStub(BattleNetBestRunsServiceLoggingInterface::class);
        $this->loggedEvents = LoggingFixtures::recordEvents($log);
        app()->instance(BattleNetBestRunsServiceLoggingInterface::class, $log);

        return app(BattleNetBestRunsServiceInterface::class);
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createCharacter(array $attributes = []): UserCharacter
    {
        $userCharacter          = UserCharacter::factory()->create(['name' => sprintf('Tester%d', count($this->userCharacters)), ...$attributes]);
        $this->userCharacters[] = $userCharacter;

        return $userCharacter;
    }

    /**
     * @param Closure(Request): mixed $answer The answer to a profile request
     */
    private function fakeBlizzard(Closure $answer): void
    {
        Http::fake(function (Request $request) use ($answer) {
            if ($request->url() === 'https://oauth.battle.net/token') {
                $this->tokenCount++;

                return Http::response(['access_token' => sprintf('token-%d', $this->tokenCount), 'expires_in' => 86399]);
            }

            $this->requests[] = $request->url();

            return $answer($request);
        });
    }

    /**
     * @return list<string>
     */
    private function getPaths(): array
    {
        return array_map(static fn(string $url): string => (string)parse_url($url, PHP_URL_PATH), $this->requests);
    }

    /**
     * @return list<int>
     */
    private function getSeasonIds(): array
    {
        return array_map(static fn(string $path): int => (int)basename($path), $this->getPaths());
    }

    private function findCharacter(Request $request): UserCharacter
    {
        $name = explode('/', (string)parse_url($request->url(), PHP_URL_PATH))[5];

        return collect($this->userCharacters)->firstOrFail(static fn(UserCharacter $userCharacter): bool => mb_strtolower($userCharacter->name) === $name);
    }

    private function getDungeonId(int $seasonId, int $challengeModeId): int
    {
        return Season::query()->findOrFail($seasonId)->dungeons()->where('challenge_mode_id', $challengeModeId)->firstOrFail()->id;
    }

    /**
     * @return array<string, mixed>
     */
    private function keystoneRun(
        UserCharacter $userCharacter,
        int           $keyLevel,
        int           $challengeModeId = self::KINGS_REST_CHALLENGE_MODE_ID,
        bool          $isTimed = true,
    ): array {
        return [
            'completed_timestamp'      => 1_790_000_000_000,
            'keystone_level'           => $keyLevel,
            'dungeon'                  => ['id' => $challengeModeId],
            'is_completed_within_time' => $isTimed,
            'members'                  => [['character' => ['id' => $userCharacter->blizzard_character_id]]],
        ];
    }
}
