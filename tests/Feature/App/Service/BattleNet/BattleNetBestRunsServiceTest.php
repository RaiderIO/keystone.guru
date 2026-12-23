<?php

namespace Tests\Feature\App\Service\BattleNet;

use App\Features\BattleNetCharacters;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Service\BattleNet\BattleNetBestRunsServiceInterface;
use App\Service\BattleNet\BattleNetProfileServiceInterface;
use App\Service\BattleNet\Dtos\BestRunsPass;
use App\Service\BattleNet\Dtos\CharacterRunsFailure;
use App\Service\BattleNet\Dtos\CharacterTimedRunsResult;
use App\Service\BattleNet\Logging\BattleNetBestRunsServiceLoggingInterface;
use Closure;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Laravel\Pennant\Feature;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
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
            UserCharacter::query()->where('user_battle_net_account_id', $userCharacter->user_battle_net_account_id)->delete();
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
        $this->runPass();

        // Assert
        $this->assertSame([12], $userCharacter->bestRuns()->pluck('key_level')->all());
        $userCharacterBestRun = $userCharacter->bestRuns()->sole();
        $this->assertSame(Season::SEASON_MIDNIGHT_S2, $userCharacterBestRun->season_id);
        $this->assertSame($this->getDungeonId(Season::SEASON_MIDNIGHT_S2, self::KINGS_REST_CHALLENGE_MODE_ID), $userCharacterBestRun->dungeon_id);
        $this->assertSame('2026-09-21 14:13:20', $userCharacterBestRun->completed_at->toDateTimeString());
        $this->assertEquals(now(), $userCharacter->refresh()->best_runs_checked_at);
        $this->assertSame([sprintf('/profile/wow/character/tarren-mill/%s/mythic-keystone-profile/season/18', mb_strtolower($userCharacter->name))], $this->getPaths());
        $this->assertPassEnded('refreshBestRunsPassFinished', ['answered' => 1, 'failed' => 0, 'skipped' => 0, 'usable' => 1, 'unusable' => 0]);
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
        $this->runPass();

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
        $this->runPass($userCharacter->user_id);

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
        $this->runPass();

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
        $this->runPass();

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
        $this->runPass();

        // Assert
        $this->assertSame([], $this->requests);
        $this->assertPassEnded('refreshBestRunsPassFinished', ['answered' => 0, 'failed' => 0, 'skipped' => 2, 'usable' => 0, 'unusable' => 0]);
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
        $this->runPass();

        // Assert
        $this->assertCount(3, $this->requests);
        $this->assertSame([12], $userCharacters[2]->bestRuns()->pluck('key_level')->all());
        // The one that failed is the only one that is due again right away
        $this->assertSame(
            [true, false, false],
            array_map(static fn(UserCharacter $userCharacter): bool => $userCharacter->refresh()->best_runs_checked_at === null, $userCharacters),
        );
        $this->assertPassEnded('refreshBestRunsPassIncomplete', ['answered' => 2, 'failed' => 1, 'skipped' => 0, 'usable' => 1, 'unusable' => 0]);
    }

    #[Test]
    public function refreshBestRuns_givenACharacterOnWhichItCrashes_leavesThatOneOutAfterTheRetry(): void
    {
        // Arrange
        $userCharacters = [$this->createCharacter(), $this->createCharacter()];
        $profileService = $this->createStub(BattleNetProfileServiceInterface::class);
        $profileService->method('getCharacterTimedRuns')->willReturnCallback(
            static fn(UserCharacter $userCharacter): CharacterTimedRunsResult => $userCharacter->id === $userCharacters[0]->id
                ? throw new RuntimeException('Crashed')
                : CharacterTimedRunsResult::failed(CharacterRunsFailure::NotFound),
        );
        app()->instance(BattleNetProfileServiceInterface::class, $profileService);
        $this->fakeBlizzard(static fn() => Http::response([], 404));
        $service = $this->createService();
        $pass    = BestRunsPass::forEveryone();

        // Act
        $messages = [];
        foreach (['first try', 'retry'] as $try) {
            try {
                $service->refreshBestRuns($pass);
            } catch (RuntimeException $runtimeException) {
                $messages[$try] = $runtimeException->getMessage();
            }
        }

        // Assert
        $this->assertSame(['first try' => 'Crashed'], $messages);
        $this->assertNull($userCharacters[0]->refresh()->best_runs_checked_at);
        $this->assertNotNull($userCharacters[1]->refresh()->best_runs_checked_at);
    }

    #[Test]
    public function refreshBestRuns_givenARegionWithAShortOutage_readsTheRestOfItLaterInTheSamePass(): void
    {
        // Arrange
        for ($i = 0; $i < 5; $i++) {
            $this->createCharacter();
        }
        $americanCharacter = $this->createCharacter(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::AMERICAS]]);
        $outageEnd         = now()->addMinute();
        $this->fakeBlizzard(fn(Request $request) => str_starts_with($request->url(), 'https://eu.') && now()->lessThan($outageEnd)
            ? Http::response('Unavailable', 503)
            : Http::response(['best_runs' => [$this->keystoneRun($this->findCharacter($request), 12)]]));

        // Act
        $delays = $this->runPass();

        // Assert
        $this->assertSame([0, 900, 0], $delays);
        $this->assertSame(['tester0', 'tester1', 'tester2', 'tester5', 'tester3', 'tester4'], $this->getNames());
        $this->assertSame([12], $americanCharacter->bestRuns()->pluck('key_level')->all());
        $this->assertSame([12], $this->userCharacters[4]->bestRuns()->pluck('key_level')->all());
        $this->assertPassEnded('refreshBestRunsPassIncomplete', ['answered' => 3, 'failed' => 3, 'skipped' => 0, 'usable' => 3, 'unusable' => 0]);
    }

    #[Test]
    public function refreshBestRuns_givenNeighboursThatFailEveryDay_stillReadsTheOthersEveryDay(): void
    {
        // Arrange
        for ($i = 0; $i < 5; $i++) {
            $this->createCharacter();
        }
        $this->fakeBlizzard(fn(Request $request) => in_array($this->findCharacter($request)->name, ['Tester0', 'Tester1', 'Tester2'], true)
            ? Http::response('Unavailable', 503)
            : Http::response([], 404));
        $this->runPass();
        $this->travel(1)->days();
        $this->requests = [];

        // Act
        $this->runPass();

        // Assert
        $this->assertEqualsCanonicalizing(['tester0', 'tester1', 'tester2', 'tester3', 'tester4'], $this->getNames());
    }

    #[Test]
    public function refreshBestRuns_givenAPassThatGaveUp_startsTheNextOneWithTheCharactersThatWereLeft(): void
    {
        // Arrange
        $leftCharacter = $this->createCharacter();
        $this->createCharacter(['best_runs_attempted_at' => now()->subDay()]);
        $leftCharacter->update(['best_runs_attempted_at' => now()->subDays(2)]);
        $firstCharacter = $this->createCharacter(['best_runs_attempted_at' => now()->subDays(3)]);
        $this->fakeBlizzard(static fn() => Http::response([], 404));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame('Tester2', $firstCharacter->name);
        $this->assertSame(['tester2', 'tester0', 'tester1'], $this->getNames());
    }

    #[Test]
    public function refreshBestRuns_givenALongOutage_givesUpWithOneWarning(): void
    {
        // Arrange
        for ($i = 0; $i < 25; $i++) {
            $this->createCharacter();
        }
        $this->fakeBlizzard(static fn() => Http::response('Unavailable', 503));

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(18, $this->requests);
        $this->assertPassEnded('refreshBestRunsPassIncomplete', ['answered' => 0, 'failed' => 18, 'skipped' => 0, 'usable' => 0, 'unusable' => 0], gaveUp: true);
    }

    #[Test]
    public function refreshBestRuns_givenARegionThatFailsSlowly_countsTheFailuresOfEveryBatch(): void
    {
        // Arrange
        for ($i = 0; $i < 4; $i++) {
            $this->createCharacter();
        }
        $this->fakeBlizzard(function () {
            $this->travel(5)->seconds();

            return Http::response('Unavailable', 503);
        });
        $service = $this->createService();

        // Act
        $firstContinuation = $service->refreshBestRuns(BestRunsPass::forEveryone());
        $this->assertNotNull($firstContinuation);
        $requestsOfFirstBatch = count($this->requests);
        $service->refreshBestRuns($firstContinuation->pass);

        // Assert
        $this->assertSame(2, $requestsOfFirstBatch);
        $this->assertCount(3, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenMoreThanOneBatch_readsEveryCharacterOnce(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        UserCharacter::factory()
            ->count(100)
            ->sequence(static fn(Sequence $sequence): array => ['name' => sprintf('Tester%d', $sequence->index + 1)])
            ->create([
                'user_id'                      => $userCharacter->user_id,
                'user_battle_net_account_id'   => $userCharacter->user_battle_net_account_id,
                'best_runs_history_checked_at' => now(),
            ]);
        $this->fakeBlizzard(static fn() => Http::response([], 404));

        // Act
        $delays = $this->runPass();

        // Assert
        $this->assertSame([0, 0], $delays);
        $this->assertCount(101, $this->requests);
        $this->assertCount(101, array_unique($this->requests));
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
        $delays = $this->runPass();

        // Assert
        $this->assertSame([0], $delays);
        $this->assertCount(6, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenRateLimited_continuesFromThatCharacterAfterTheRequestedTime(): void
    {
        // Arrange
        $userCharacters = [$this->createCharacter(), $this->createCharacter(), $this->createCharacter()];
        $pauseEnd       = now()->addMinutes(2);
        $this->fakeBlizzard(fn(Request $request) => $this->findCharacter($request)->id === $userCharacters[1]->id && now()->lessThan($pauseEnd)
            ? Http::response([], 429, ['Retry-After' => '120'])
            : Http::response([], 404));
        $service = $this->createService();

        // Act
        $continuation = $service->refreshBestRuns(BestRunsPass::forEveryone());
        $this->assertNotNull($continuation);
        $otherContinuation      = $service->refreshBestRuns(BestRunsPass::forUser($userCharacters[2]->user_id));
        $requestsBeforeThePause = $this->getNames();
        $this->travel(120)->seconds();
        $service->refreshBestRuns($continuation->pass);

        // Assert
        $this->assertSame(['tester0', 'tester1'], $requestsBeforeThePause);
        $this->assertSame([120, 1], [$continuation->delaySeconds, $continuation->pass->pauses]);
        // Another pass waits as well, without that counting as a pause of its own
        $this->assertSame([120, 0], [$otherContinuation?->delaySeconds, $otherContinuation?->pass->pauses]);
        $this->assertSame(['tester0', 'tester1', 'tester1', 'tester2'], $this->getNames());
    }

    #[Test]
    public function refreshBestRuns_givenProgressBetweenPauses_startsCountingAgain(): void
    {
        // Arrange
        $this->createCharacter();
        $limitedCharacter = $this->createCharacter();
        $this->fakeBlizzard(fn(Request $request) => $this->findCharacter($request)->id === $limitedCharacter->id
            ? Http::response([], 429)
            : Http::response([], 404));

        // Act
        $continuation = $this->createService()->refreshBestRuns(new BestRunsPass(null, now()->getTimestamp(), pauses: 5));

        // Assert
        $this->assertCount(2, $this->requests);
        $this->assertSame(1, $continuation?->pass->pauses);
    }

    #[Test]
    #[DataProvider('refreshBestRuns_givenALongRetryAfter_dataProvider')]
    public function refreshBestRuns_givenALongRetryAfter_waitsInStepsAndForAFewHoursAtMost(string $retryAfter, int $expectedSeconds): void
    {
        // Arrange
        $this->createCharacter();
        $limitedAt = now();
        $this->fakeBlizzard(static fn() => now()->equalTo($limitedAt)
            ? Http::response([], 429, ['Retry-After' => $retryAfter])
            : Http::response([], 404));

        // Act
        $delays = $this->runPass();

        // Assert
        $this->assertSame([...array_fill(0, intdiv($expectedSeconds, 900), 900), 0], $delays);
        $this->assertCount(2, $this->requests);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function refreshBestRuns_givenALongRetryAfter_dataProvider(): array
    {
        return [
            'two hours'          => ['7200', 7200],
            'a week'             => ['604800', 10800],
            'more than fits int' => ['99999999999999999999', 10800],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenTooManyPauses_givesUpWithOneWarning(): void
    {
        // Arrange
        $this->createCharacter();
        $this->fakeBlizzard(static fn() => Http::response([], 429));

        // Act
        $delays = $this->runPass();

        // Assert
        $this->assertSame([60, 60, 60, 60, 60], $delays);
        $this->assertCount(6, $this->requests);
        $this->assertPassEnded('refreshBestRunsPassIncomplete', ['answered' => 0, 'failed' => 0, 'skipped' => 0, 'usable' => 0, 'unusable' => 0], gaveUp: true);
    }

    /**
     * @param Closure(self, UserCharacter): array<mixed> $answer
     * @param array<string, int>                         $counts
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenNoRunToStore_dataProvider')]
    public function refreshBestRuns_givenNoRunToStore_logsAnErrorOnlyWhenThereWereRunsWeCannotUse(
        int     $status,
        Closure $answer,
        int     $characterCount,
        string  $expectedEvent,
        array   $counts,
    ): void {
        // Arrange
        for ($i = 0; $i < $characterCount; $i++) {
            $this->createCharacter();
        }
        $this->fakeBlizzard(fn(Request $request) => Http::response($answer($this, $this->findCharacter($request)), $status));

        // Act
        $this->runPass();

        // Assert
        $this->assertPassEnded($expectedEvent, $counts);
    }

    /**
     * @return array<string, array{int, Closure(self, UserCharacter): array<mixed>, int, string, array<string, int>}>
     */
    public static function refreshBestRuns_givenNoRunToStore_dataProvider(): array
    {
        $otherCharacter = static fn(self $test, UserCharacter $userCharacter): array => ['best_runs' => [
            ['members' => [['character' => ['id' => 1]]]] + $test->keystoneRun($userCharacter, 12),
        ]];

        return [
            'no key yet this season' => [404, static fn(): array => [], 4, 'refreshBestRunsPassIncomplete',
                ['answered' => 4, 'failed' => 0, 'skipped' => 0, 'usable' => 0, 'unusable' => 0]],
            'an empty list' => [200, static fn(): array => ['best_runs' => []], 4, 'refreshBestRunsPassIncomplete',
                ['answered' => 4, 'failed' => 0, 'skipped' => 0, 'usable' => 0, 'unusable' => 0]],
            'only untimed runs' => [200, static fn(self $test, UserCharacter $userCharacter): array => ['best_runs' => [
                $test->keystoneRun($userCharacter, 12, isTimed: false),
            ]], 4, 'refreshBestRunsPassIncomplete',
                ['answered' => 4, 'failed' => 0, 'skipped' => 0, 'usable' => 0, 'unusable' => 0]],
            'two renamed characters' => [200, $otherCharacter, 2, 'refreshBestRunsPassIncomplete',
                ['answered' => 2, 'failed' => 0, 'skipped' => 0, 'usable' => 0, 'unusable' => 2]],
            'ids that never match' => [200, $otherCharacter, 3, 'refreshBestRunsPassUnusable',
                ['answered' => 3, 'failed' => 0, 'skipped' => 0, 'usable' => 0, 'unusable' => 3]],
            'only unknown dungeons' => [200, static fn(self $test, UserCharacter $userCharacter): array => ['best_runs' => [
                $test->keystoneRun($userCharacter, 12, 999_999),
            ]], 3, 'refreshBestRunsPassUnusable',
                ['answered' => 3, 'failed' => 0, 'skipped' => 0, 'usable' => 0, 'unusable' => 3]],
            'another format' => [200, static fn(): array => ['runs' => []], 3, 'refreshBestRunsPassUnusable',
                ['answered' => 0, 'failed' => 3, 'skipped' => 0, 'usable' => 0, 'unusable' => 3]],
        ];
    }

    #[Test]
    #[DataProvider('refreshBestRuns_givenASeasonThatFailsAfterLinking_dataProvider')]
    public function refreshBestRuns_givenASeasonThatFailsAfterLinking_readsTheWholeExpansionAgainTheNextDay(int $failingSeasonId): void
    {
        // Arrange
        $userCharacter = $this->createCharacter(['best_runs_history_checked_at' => now()->subMonth()]);
        $outageEnd     = now()->addHour();
        $this->fakeBlizzard(fn(Request $request) => now()->lessThan($outageEnd) && str_contains($request->url(), sprintf('season/%d?', $failingSeasonId))
            ? Http::response('Unavailable', 503)
            : Http::response(['best_runs' => [str_contains($request->url(), 'season/17?')
                ? $this->keystoneRun($userCharacter, 11, self::ALGETHAR_CHALLENGE_MODE_ID)
                : $this->keystoneRun($userCharacter, 12)]]));
        $this->runPass($userCharacter->user_id);
        $levelsAfterLinking = $userCharacter->bestRuns()->pluck('key_level')->all();

        // Act
        $this->travel(1)->days();
        $this->requests = [];
        $this->runPass();
        $seasonIdsOfNextDay = $this->getSeasonIds();
        $this->travel(1)->days();
        $this->requests = [];
        $this->runPass();

        // Assert
        $this->assertSame([$failingSeasonId === self::BLIZZARD_MIDNIGHT_S1 ? 12 : 11], $levelsAfterLinking);
        $this->assertSame([self::BLIZZARD_MIDNIGHT_S2, self::BLIZZARD_MIDNIGHT_S1], $seasonIdsOfNextDay);
        $this->assertEqualsCanonicalizing([11, 12], $userCharacter->bestRuns()->pluck('key_level')->all());
        // Once it is complete, the daily pass reads the current season only
        $this->assertSame([self::BLIZZARD_MIDNIGHT_S2], $this->getSeasonIds());
    }

    /**
     * @return array<string, array{int}>
     */
    public static function refreshBestRuns_givenASeasonThatFailsAfterLinking_dataProvider(): array
    {
        return [
            'the current season' => [self::BLIZZARD_MIDNIGHT_S2],
            'an earlier season'  => [self::BLIZZARD_MIDNIGHT_S1],
        ];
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
        $delays = $this->runPass();

        // Assert
        $this->assertSame([0], $delays);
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
        $continuation = $this->createService()->refreshBestRuns(BestRunsPass::forEveryone());

        // Assert
        $this->assertCount(2, $this->requests);
        $this->assertSame([300, 1], [$continuation?->delaySeconds, $continuation?->pass->pauses]);
    }

    #[Test]
    public function refreshBestRuns_givenABatchThatTakesLong_leavesTheRestToTheNextOne(): void
    {
        // Arrange
        $this->createCharacter();
        $this->createCharacter();
        $this->createCharacter();
        $this->fakeBlizzard(function () {
            $this->travel(5)->seconds();

            return Http::response([], 404);
        });

        // Act
        $continuation = $this->createService()->refreshBestRuns(BestRunsPass::forEveryone());

        // Assert
        $this->assertSame(['tester0', 'tester1'], $this->getNames());
        $this->assertSame([0, 2], [$continuation?->delaySeconds, $continuation?->pass->answered]);
    }

    #[Test]
    public function refreshBestRuns_givenSeveralCharacters_waitsBetweenTheRequests(): void
    {
        // Arrange
        $this->createCharacter();
        $this->createCharacter();
        $this->fakeBlizzard(static fn() => Http::response([], 404));

        // Act
        $this->runPass();

        // Assert
        Sleep::assertSequence([Sleep::for(200)->milliseconds(), Sleep::for(200)->milliseconds()]);
    }

    #[Test]
    public function refreshBestRuns_givenItRanAlready_asksNothingAgain(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeBlizzard(fn() => Http::response(['best_runs' => [$this->keystoneRun($userCharacter, 12)]]));
        $this->runPass();
        $this->assertCount(1, $this->requests);

        // Act
        $this->travel(1)->minutes();
        $isAnythingLeft = $this->createService()->hasCharactersToRefresh();
        $this->runPass();
        $requestsAfterSecondRun = count($this->requests);
        $this->travel(21)->hours();
        $this->runPass();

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
        $this->runPass();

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
        $this->runPass();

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

        // Act
        $hasCharactersToRefresh = $this->createService()->hasCharactersToRefresh();
        $this->runPass();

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
     * Runs every batch of a pass, each after the delay it was given.
     *
     * @return list<int> The delays
     */
    private function runPass(?int $userId = null): array
    {
        $service = $this->createService();
        $pass    = $userId === null ? BestRunsPass::forEveryone() : BestRunsPass::forUser($userId);
        $delays  = [];

        while (($continuation = $service->refreshBestRuns($pass)) !== null) {
            $this->assertLessThan(50, count($delays), 'The pass does not end');
            $delays[] = $continuation->delaySeconds;
            $pass     = $continuation->pass;
            $this->travel($continuation->delaySeconds)->seconds();
        }

        // The last batch only finds that nothing is left
        return $delays;
    }

    /**
     * @param array<string, int> $counts
     */
    private function assertPassEnded(string $event, array $counts, bool $gaveUp = false): void
    {
        $endEvents = array_values(array_filter($this->loggedEvents->names(), static fn(string $name): bool => str_starts_with($name, 'refreshBestRunsPass')));

        $this->assertSame([$event], $endEvents);
        $this->assertSame(['counts' => $counts, 'gaveUp' => $gaveUp], $this->loggedEvents->context($event));
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createCharacter(array $attributes = []): UserCharacter
    {
        $userCharacter = UserCharacter::factory()->create([
            'name'                         => sprintf('Tester%d', count($this->userCharacters)),
            'best_runs_history_checked_at' => now(),
            ...$attributes,
        ]);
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

    /**
     * @return list<string>
     */
    private function getNames(): array
    {
        return array_map(static fn(string $path): string => explode('/', $path)[5], $this->getPaths());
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
