<?php

namespace Tests\Feature\App\Service\UserCharacter;

use App\Features\BattleNetCharacters;
use App\Models\CharacterClass;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Service\RaiderIO\Dtos\CharacterTimedRun;
use App\Service\RaiderIO\Dtos\CharacterTimedRunsResult;
use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use App\Service\UserCharacter\Logging\UserCharacterBestRunsServiceLoggingInterface;
use App\Service\UserCharacter\UserCharacterBestRunsServiceInterface;
use Closure;
use Illuminate\Support\Carbon;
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
#[Group('RaiderIO')]
final class UserCharacterBestRunsServiceTest extends PublicTestCase
{
    /** In Midnight season 2 */
    private const int KINGS_REST_CHALLENGE_MODE_ID = 249;

    /** In Midnight season 1, where its row is not the one of the Dragonflight seasons */
    private const int ALGETHAR_CHALLENGE_MODE_ID = 402;

    private const string DURING_MIDNIGHT_S1 = '2026-06-01 20:15:00';

    private const string DURING_MIDNIGHT_S2 = '2026-09-21 14:13:20';

    private LoggedEvents $loggedEvents;

    /** @var list<UserCharacter> */
    private array $userCharacters = [];

    /** @var list<array{string, int}> The name and season id of every request */
    private array $requests = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-01 12:00:00');
        Sleep::fake();
        Feature::define(BattleNetCharacters::class, true);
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
    public function refreshBestRuns_givenSeveralRunsOfADungeon_storesTheHighest(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([
            $this->timedRun(11),
            $this->timedRun(14),
            $this->timedRun(12),
        ]));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame([['Tester0', Season::SEASON_MIDNIGHT_S2]], $this->requests);
        $userCharacterBestRun = $userCharacter->bestRuns()->sole();
        $this->assertSame(14, $userCharacterBestRun->key_level);
        $this->assertSame(Season::SEASON_MIDNIGHT_S2, $userCharacterBestRun->season_id);
        $this->assertSame($this->getDungeonId(Season::SEASON_MIDNIGHT_S2, self::KINGS_REST_CHALLENGE_MODE_ID), $userCharacterBestRun->dungeon_id);
        $this->assertSame(self::DURING_MIDNIGHT_S2, $userCharacterBestRun->completed_at->toDateTimeString());
        $this->assertEquals(now(), $userCharacter->refresh()->best_runs_checked_at);
        $this->assertSame(['refreshBestRunsFinished'], $this->loggedEvents->names());
        $this->assertSame(['userId' => null, 'counts' => ['withRuns' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
    }

    #[Test]
    #[DataProvider('refreshBestRuns_givenAStoredRun_dataProvider')]
    public function refreshBestRuns_givenAStoredRun_onlyEverRaisesIt(int $answeredLevel, int $expectedLevel): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->createStoredRun($userCharacter, 12);
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([$this->timedRun($answeredLevel)]));

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(1, $this->requests);
        $this->assertSame([$expectedLevel], $userCharacter->bestRuns()->pluck('key_level')->all());
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function refreshBestRuns_givenAStoredRun_dataProvider(): array
    {
        return [
            'higher' => [14, 14],
            'lower'  => [8, 12],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenAUser_readsEverySeasonOfTheExpansionForOnlyThatUser(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->createCharacter();
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter, Season $season): CharacterTimedRunsResult => $this->answer([
            $season->id === Season::SEASON_MIDNIGHT_S1
                ? $this->timedRun(11, self::ALGETHAR_CHALLENGE_MODE_ID, self::DURING_MIDNIGHT_S1)
                : $this->timedRun(12),
        ]));

        // Act
        $this->runPass($userCharacter->user_id);

        // Assert
        $this->assertSame([['Tester0', Season::SEASON_MIDNIGHT_S2], ['Tester0', Season::SEASON_MIDNIGHT_S1]], $this->requests);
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
        $this->createCharacter(['best_runs_checked_at' => '2026-08-13 12:00:00']);
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([]));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame([Season::SEASON_MIDNIGHT_S2, Season::SEASON_MIDNIGHT_S1], $this->getRequestedSeasonIds());
    }

    /**
     * Raider.IO answers like this when it calls another season the current one than we do.
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenARunOfAnotherSeason_dataProvider')]
    public function refreshBestRuns_givenARunOfAnotherSeason_doesNotStoreItUnderTheSeasonAskedFor(int $seasonId, string $completedAt): void
    {
        // Arrange
        $userCharacter   = $this->createCharacter(['best_runs_checked_at' => null]);
        $challengeModeId = $seasonId === Season::SEASON_MIDNIGHT_S1 ? self::ALGETHAR_CHALLENGE_MODE_ID : self::KINGS_REST_CHALLENGE_MODE_ID;
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter, Season $season): CharacterTimedRunsResult => $this->answer(
            $season->id === $seasonId ? [$this->timedRun(15, $challengeModeId, $completedAt)] : [],
        ));

        // Act
        $this->runPass();

        // Assert
        $this->assertContains($seasonId, $this->getRequestedSeasonIds());
        $this->assertSame([], $userCharacter->bestRuns()->pluck('key_level')->all());
        $this->assertNull($userCharacter->refresh()->best_runs_checked_at);
        $this->assertSame(['userId' => null, 'counts' => ['unusable' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
    }

    /**
     * @return array<string, array{int, string}>
     */
    public static function refreshBestRuns_givenARunOfAnotherSeason_dataProvider(): array
    {
        return [
            'of the season before' => [Season::SEASON_MIDNIGHT_S2, self::DURING_MIDNIGHT_S1],
            'of the season after'  => [Season::SEASON_MIDNIGHT_S1, self::DURING_MIDNIGHT_S2],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenAnUnknownDungeon_storesTheOthersAndWarnsOnce(): void
    {
        // Arrange
        $userCharacters = [$this->createCharacter(), $this->createCharacter()];
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([$this->timedRun(20, 999_999), $this->timedRun(12)]));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame([[12], [12]], array_map(static fn(UserCharacter $userCharacter) => $userCharacter->bestRuns()->pluck('key_level')->all(), $userCharacters));
        $this->assertSame(['refreshBestRunsIncomplete'], $this->loggedEvents->names());
        $this->assertSame(
            ['userId' => null, 'counts' => ['withRuns' => 2], 'stopped' => false, 'unknownChallengeModeIds' => [999_999]],
            $this->loggedEvents->context('refreshBestRunsIncomplete'),
        );
    }

    #[Test]
    public function refreshBestRuns_givenACharacterOfAnotherClass_storesNothing(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter(['best_runs_checked_at' => null]);
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([$this->timedRun(12)], 'death-knight'));

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(1, $this->requests);
        $this->assertSame(0, $userCharacter->bestRuns()->count());
        $this->assertNull($userCharacter->refresh()->best_runs_checked_at);
        $this->assertSame(['userId' => null, 'counts' => ['otherClass' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
    }

    #[Test]
    #[DataProvider('refreshBestRuns_givenACharacterWithoutAnAnswer_dataProvider')]
    public function refreshBestRuns_givenACharacterWithoutAnAnswer_keepsItsRunsAndContinuesWithTheNext(
        CharacterTimedRunsFailure $failure,
        string                    $expectedOutcome,
    ): void {
        // Arrange
        $failingCharacter = $this->createCharacter(['best_runs_checked_at' => null]);
        $nextCharacter    = $this->createCharacter();
        $this->createStoredRun($failingCharacter, 12);
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter): CharacterTimedRunsResult => $userCharacter->is($failingCharacter)
            ? CharacterTimedRunsResult::failed($failure)
            : $this->answer([$this->timedRun(13)]));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame(['Tester0', 'Tester1'], array_column($this->requests, 0));
        $this->assertSame([12], $failingCharacter->bestRuns()->pluck('key_level')->all());
        $this->assertNull($failingCharacter->refresh()->best_runs_checked_at);
        $this->assertSame([13], $nextCharacter->bestRuns()->pluck('key_level')->all());
        $this->assertSame(['refreshBestRunsFinished'], $this->loggedEvents->names());
        $this->assertSame(['userId' => null, 'counts' => [$expectedOutcome => 1, 'withRuns' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
    }

    /**
     * @return array<string, array{CharacterTimedRunsFailure, string}>
     */
    public static function refreshBestRuns_givenACharacterWithoutAnAnswer_dataProvider(): array
    {
        return [
            'not found'      => [CharacterTimedRunsFailure::NotFound, 'notFound'],
            'request failed' => [CharacterTimedRunsFailure::RequestFailed, 'failed'],
            'unusable'       => [CharacterTimedRunsFailure::Unusable, 'unusable'],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenASeasonThatFailsAfterLinking_readsEverySeasonAgainTheNextDay(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter(['best_runs_checked_at' => null]);
        $failsUntil    = now()->addHour();
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter, Season $season): CharacterTimedRunsResult => match (true) {
            $season->id === Season::SEASON_MIDNIGHT_S2 => $this->answer([$this->timedRun(12)]),
            now()->lessThan($failsUntil)               => CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::RequestFailed),
            default                                    => $this->answer([$this->timedRun(11, self::ALGETHAR_CHALLENGE_MODE_ID, self::DURING_MIDNIGHT_S1)]),
        });
        $this->runPass($userCharacter->user_id);
        $levelsAfterLinking = $userCharacter->bestRuns()->pluck('key_level')->all();

        // Act
        $seasonIdsByDay = [];
        foreach (['next day', 'day after'] as $day) {
            $this->travel(1)->days();
            $this->requests = [];
            $this->runPass();
            $seasonIdsByDay[$day] = $this->getRequestedSeasonIds();
        }

        // Assert
        $this->assertSame([12], $levelsAfterLinking);
        $this->assertSame([
            'next day'  => [Season::SEASON_MIDNIGHT_S2, Season::SEASON_MIDNIGHT_S1],
            'day after' => [Season::SEASON_MIDNIGHT_S2],
        ], $seasonIdsByDay);
        $this->assertEqualsCanonicalizing([11, 12], $userCharacter->bestRuns()->pluck('key_level')->all());
    }

    #[Test]
    public function refreshBestRuns_givenRaiderIOIsDown_stopsThePassAfterFiveInARow(): void
    {
        // Arrange
        for ($i = 0; $i < 7; $i++) {
            $this->createCharacter();
        }
        $this->fakeRaiderIO(static fn(): CharacterTimedRunsResult => CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::RequestFailed));

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(5, $this->requests);
        $this->assertSame(['refreshBestRunsIncomplete'], $this->loggedEvents->names());
        $this->assertSame(
            ['userId' => null, 'counts' => ['failed' => 5], 'stopped' => true, 'unknownChallengeModeIds' => []],
            $this->loggedEvents->context('refreshBestRunsIncomplete'),
        );
    }

    #[Test]
    public function refreshBestRuns_givenFailuresThatAreNotInARow_readsEveryCharacter(): void
    {
        // Arrange
        for ($i = 0; $i < 7; $i++) {
            $this->createCharacter();
        }
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter): CharacterTimedRunsResult => $userCharacter->name === 'Tester3'
            ? $this->answer([])
            : CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::RequestFailed));

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(7, $this->requests);
        $this->assertSame(['userId' => null, 'counts' => ['failed' => 6, 'withoutRuns' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
    }

    /**
     * @param list<string> $answers
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenUnusableAnswers_dataProvider')]
    public function refreshBestRuns_givenUnusableAnswers_logsAnErrorOnlyWhenItIsNotJustAnOddCharacter(array $answers, string $expectedEvent): void
    {
        // Arrange
        foreach ($answers as $answer) {
            $this->createCharacter();
        }
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter): CharacterTimedRunsResult => match ($answers[(int)substr($userCharacter->name, strlen('Tester'))]) {
            'unusable'     => CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::Unusable),
            'other season' => $this->answer([$this->timedRun(12, completedAt: self::DURING_MIDNIGHT_S1)]),
            'no runs'      => $this->answer([]),
            default        => $this->answer([$this->timedRun(12)]),
        });

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(count($answers), $this->requests);
        $this->assertSame([$expectedEvent], $this->loggedEvents->names());
    }

    /**
     * @return array<string, array{list<string>, string}>
     */
    public static function refreshBestRuns_givenUnusableAnswers_dataProvider(): array
    {
        return [
            'all of them'                    => [['unusable', 'unusable', 'other season', 'no runs'], 'refreshBestRunsUnusable'],
            'only two'                       => [['unusable', 'other season', 'no runs'], 'refreshBestRunsFinished'],
            'one of the others is all right' => [['unusable', 'unusable', 'unusable', 'runs'], 'refreshBestRunsFinished'],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenABatchThatTakesLong_leavesTheRestToTheNextOne(): void
    {
        // Arrange
        $this->createCharacter();
        $this->createCharacter();
        $this->createCharacter();
        $this->fakeRaiderIO(function (): CharacterTimedRunsResult {
            $this->travel(6)->seconds();

            return $this->answer([]);
        });
        $service = $this->createService();

        // Act
        $nextPass       = $service->refreshBestRuns(new BestRunsPass());
        $namesInBatch   = array_column($this->requests, 0);
        $this->requests = [];
        $service->refreshBestRuns($nextPass ?? new BestRunsPass());

        // Assert
        $this->assertSame(['Tester0', 'Tester1'], $namesInBatch);
        $this->assertSame(['withoutRuns' => 2], $nextPass?->counts);
        $this->assertSame(['Tester2'], array_column($this->requests, 0));
    }

    #[Test]
    public function refreshBestRuns_givenSeveralRequests_waitsBeforeEach(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([]));

        // Act
        $this->runPass($userCharacter->user_id);

        // Assert
        Sleep::assertSequence([Sleep::for(500)->milliseconds(), Sleep::for(500)->milliseconds()]);
    }

    #[Test]
    public function refreshBestRuns_givenItRanJustNow_asksNothingAgain(): void
    {
        // Arrange
        $this->createCharacter();
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([]));
        $this->runPass();

        // Act
        $this->travel(4)->minutes();
        $this->runPass();
        $requestsAfterSecondPass = count($this->requests);
        $this->travel(2)->minutes();
        $this->runPass();

        // Assert
        $this->assertSame(1, $requestsAfterSecondPass);
        $this->assertCount(2, $this->requests);
    }

    #[Test]
    public function refreshBestRuns_givenTheCharacterIsUnlinkedWhileRaiderIOAnswers_storesNothing(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->fakeRaiderIO(function () use ($userCharacter): CharacterTimedRunsResult {
            $userCharacter->userBattleNetAccount->delete();

            return $this->answer([$this->timedRun(12)]);
        });

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(1, $this->requests);
        $this->assertSame(0, UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->count());
    }

    /**
     * @param array<string, int|string> $change
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenTheCharacterChangesWhileRaiderIOAnswers_dataProvider')]
    public function refreshBestRuns_givenTheCharacterChangesWhileRaiderIOAnswers_storesNothing(array $change): void
    {
        // Arrange
        $userCharacter = $this->createCharacter(['best_runs_checked_at' => null]);
        $this->fakeRaiderIO(function (UserCharacter $askedCharacter, Season $season) use ($change): CharacterTimedRunsResult {
            UserCharacter::query()->whereKey($askedCharacter->id)->update($change);

            return $this->answer($season->id === Season::SEASON_MIDNIGHT_S2 ? [$this->timedRun(12)] : []);
        });

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(2, $this->requests);
        $this->assertSame(0, UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->count());
        $this->assertNull(UserCharacter::query()->findOrFail($userCharacter->id)->best_runs_checked_at);
    }

    /**
     * @return array<string, array{array<string, int|string>}>
     */
    public static function refreshBestRuns_givenTheCharacterChangesWhileRaiderIOAnswers_dataProvider(): array
    {
        return [
            'moved to another user' => [['user_id' => 1]],
            'renamed'               => [['name' => 'Renamed']],
        ];
    }

    /**
     * @param array<string, mixed> $attributes
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenACharacterThatMayNotMatter_dataProvider')]
    public function refreshBestRuns_givenACharacterThatMayNotMatter_asksOnlyWhenItDoes(array $attributes, bool $isFeatureActive, int $expectedRequests): void
    {
        // Arrange
        Feature::define(BattleNetCharacters::class, $isFeatureActive);
        $this->createCharacter($attributes);
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([]));

        // Act
        $this->runPass();

        // Assert
        $this->assertCount($expectedRequests, $this->requests);
    }

    /**
     * @return array<string, array{array<string, mixed>, bool, int}>
     */
    public static function refreshBestRuns_givenACharacterThatMayNotMatter_dataProvider(): array
    {
        return [
            'near the level cap'      => [['level' => 80], true, 1],
            'far below the level cap' => [['level' => 79], true, 0],
            'in China'                => [['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::CHINA]], true, 0],
            'the flag is off'         => [[], false, 0],
        ];
    }

    private function createService(): UserCharacterBestRunsServiceInterface
    {
        $log                = $this->createStub(UserCharacterBestRunsServiceLoggingInterface::class);
        $this->loggedEvents = LoggingFixtures::recordEvents($log);
        app()->instance(UserCharacterBestRunsServiceLoggingInterface::class, $log);

        return app(UserCharacterBestRunsServiceInterface::class);
    }

    private function runPass(?int $userId = null): void
    {
        $service = $this->createService();
        $pass    = new BestRunsPass($userId);

        for ($batches = 0; $pass !== null; $batches++) {
            $this->assertLessThan(20, $batches, 'The pass does not end');
            $pass = $service->refreshBestRuns($pass);
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createCharacter(array $attributes = []): UserCharacter
    {
        $userCharacter = UserCharacter::factory()->create([
            'name'                 => sprintf('Tester%d', count($this->userCharacters)),
            'best_runs_checked_at' => now()->subDay(),
            ...$attributes,
        ]);
        $this->userCharacters[] = $userCharacter;

        return $userCharacter;
    }

    private function createStoredRun(UserCharacter $userCharacter, int $keyLevel): void
    {
        UserCharacterBestRun::factory()->create([
            'user_character_id' => $userCharacter->id,
            'dungeon_id'        => $this->getDungeonId(Season::SEASON_MIDNIGHT_S2, self::KINGS_REST_CHALLENGE_MODE_ID),
            'key_level'         => $keyLevel,
        ]);
    }

    /**
     * @param Closure(UserCharacter, Season): CharacterTimedRunsResult $answer
     */
    private function fakeRaiderIO(Closure $answer): void
    {
        $raiderIOApiService = $this->createStub(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCharacterTimedRuns')->willReturnCallback(
            function (UserCharacter $userCharacter, Season $season) use ($answer): CharacterTimedRunsResult {
                $this->requests[] = [$userCharacter->name, $season->id];

                return $answer($userCharacter, $season);
            },
        );
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);
    }

    /**
     * @param list<CharacterTimedRun> $runs
     */
    private function answer(array $runs, string $classSlug = CharacterClass::CHARACTER_CLASS_WARRIOR): CharacterTimedRunsResult
    {
        return CharacterTimedRunsResult::answered($classSlug, collect($runs));
    }

    private function timedRun(
        int    $keyLevel,
        int    $challengeModeId = self::KINGS_REST_CHALLENGE_MODE_ID,
        string $completedAt = self::DURING_MIDNIGHT_S2,
    ): CharacterTimedRun {
        return new CharacterTimedRun($challengeModeId, $keyLevel, Carbon::parse($completedAt));
    }

    /**
     * @return list<int>
     */
    private function getRequestedSeasonIds(): array
    {
        return array_column($this->requests, 1);
    }

    private function getDungeonId(int $seasonId, int $challengeModeId): int
    {
        return Season::query()->findOrFail($seasonId)->dungeons()->where('challenge_mode_id', $challengeModeId)->firstOrFail()->id;
    }
}
