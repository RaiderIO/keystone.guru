<?php

namespace Tests\Feature\App\Service\UserCharacter;

use App\Features\BattleNetCharacters;
use App\Models\CharacterClass;
use App\Models\Dungeon;
use App\Models\GameServerRegion;
use App\Models\Patreon\PatreonBenefit;
use App\Models\Patreon\PatreonUserLink;
use App\Models\Season;
use App\Models\SeasonDungeon;
use App\Models\UserBattleNetAccount;
use App\Models\UserCharacter;
use App\Models\UserCharacterBestRun;
use App\Models\UserCharacterSeasonScore;
use App\Service\RaiderIO\Dtos\CharacterScore;
use App\Service\RaiderIO\Dtos\CharacterTimedRun;
use App\Service\RaiderIO\Dtos\CharacterTimedRunsResult;
use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\UserCharacter\Dtos\BestRunsPass;
use App\Service\UserCharacter\Logging\UserCharacterBestRunsServiceLoggingInterface;
use App\Service\UserCharacter\UserCharacterBestRunsServiceInterface;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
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

    private const string EARLIER_IN_MIDNIGHT_S2 = '2026-09-02 18:40:00';

    private LoggedEvents $loggedEvents;

    /** @var list<UserCharacter> */
    private array $userCharacters = [];

    /** @var list<SeasonDungeon> */
    private array $addedSeasonDungeons = [];

    /** @var list<list<int>> The ids of the seasons every request asked the score of */
    private array $requestedScoreSeasonIds = [];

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
        foreach ($this->addedSeasonDungeons as $seasonDungeon) {
            $seasonDungeon->delete();
        }

        foreach ($this->userCharacters as $userCharacter) {
            UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->delete();
            UserCharacterSeasonScore::query()->where('user_character_id', $userCharacter->id)->delete();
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
        $this->assertSame(['userId' => null, 'onlyPatrons' => false, 'counts' => ['withRuns' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
    }

    #[Test]
    #[DataProvider('refreshBestRuns_givenAStoredRun_dataProvider')]
    public function refreshBestRuns_givenAStoredRun_onlyEverRaisesIt(int $answeredLevel, int $expectedLevel, string $expectedCompletedAt): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->createStoredRun($userCharacter, 12, self::EARLIER_IN_MIDNIGHT_S2);
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([$this->timedRun($answeredLevel)]));

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(1, $this->requests);
        $userCharacterBestRun = $userCharacter->bestRuns()->sole();
        $this->assertSame($expectedLevel, $userCharacterBestRun->key_level);
        $this->assertSame($expectedCompletedAt, $userCharacterBestRun->completed_at->toDateTimeString());
    }

    /**
     * @return array<string, array{int, int, string}>
     */
    public static function refreshBestRuns_givenAStoredRun_dataProvider(): array
    {
        return [
            'higher' => [14, 14, self::DURING_MIDNIGHT_S2],
            'lower'  => [8, 12, self::EARLIER_IN_MIDNIGHT_S2],
        ];
    }

    /**
     * @param Closure(): CharacterTimedRunsResult $answer
     * @param array<int, array{float, string}>    $expectedScores
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenStoredScores_dataProvider')]
    public function refreshBestRuns_givenStoredScores_followsWhatRaiderIOSaysNow(Closure $answer, array $expectedScores): void
    {
        // Arrange
        $userCharacter = $this->createCharacter();
        $this->createStoredScore($userCharacter, Season::SEASON_MIDNIGHT_S1, 3000);
        $this->createStoredScore($userCharacter, Season::SEASON_MIDNIGHT_S2, 2500.5);
        $otherCharacter = $this->createCharacter(['best_runs_checked_at' => now()]);
        $this->createStoredScore($otherCharacter, Season::SEASON_MIDNIGHT_S2, 1000);
        $this->fakeRaiderIO($answer);

        // Act
        $this->runPass();

        // Assert
        $this->assertSame($expectedScores, $this->getStoredScores($userCharacter));
        $this->assertSame([Season::SEASON_MIDNIGHT_S2 => [1000.0, '#a335ee']], $this->getStoredScores($otherCharacter));
    }

    /**
     * @return array<string, array{Closure(): CharacterTimedRunsResult, array<int, array{float, string}>}>
     */
    public static function refreshBestRuns_givenStoredScores_dataProvider(): array
    {
        $warrior = CharacterClass::CHARACTER_CLASS_WARRIOR;
        $answer  = static fn(string $classSlug, array $scores): Closure => static fn(): CharacterTimedRunsResult => CharacterTimedRunsResult::answered($classSlug, collect(), collect($scores));
        $failure = static fn(CharacterTimedRunsFailure $failure): Closure => static fn(): CharacterTimedRunsResult => CharacterTimedRunsResult::failed($failure);
        $stored  = [Season::SEASON_MIDNIGHT_S1 => [3000.0, '#a335ee'], Season::SEASON_MIDNIGHT_S2 => [2500.5, '#a335ee']];

        return [
            'higher, lower and new' => [
                $answer($warrior, [
                    Season::SEASON_TWW_S3      => new CharacterScore(900.0, '#ffffff'),
                    Season::SEASON_MIDNIGHT_S1 => new CharacterScore(3012.4, '#ff8000'),
                    Season::SEASON_MIDNIGHT_S2 => new CharacterScore(1200.0, '#1eff00'),
                ]),
                [
                    Season::SEASON_TWW_S3      => [900.0, '#ffffff'],
                    Season::SEASON_MIDNIGHT_S1 => [3012.4, '#ff8000'],
                    Season::SEASON_MIDNIGHT_S2 => [1200.0, '#1eff00'],
                ],
            ],
            'none in one season'           => [$answer($warrior, [Season::SEASON_MIDNIGHT_S1 => new CharacterScore(3000.0, '#a335ee')]), [Season::SEASON_MIDNIGHT_S1 => [3000.0, '#a335ee']]],
            'none at all'                  => [$answer($warrior, []), []],
            'of a character of that name'  => [$answer('mage', [Season::SEASON_MIDNIGHT_S2 => new CharacterScore(3012.4, '#ff8000')]), []],
            'unknown or private character' => [$failure(CharacterTimedRunsFailure::NotFound), []],
            'failed request'               => [$failure(CharacterTimedRunsFailure::RequestFailed), $stored],
            'unusable answer'              => [$failure(CharacterTimedRunsFailure::Unusable), $stored],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenSeveralSeasonsToRead_asksForTheScoresOfEveryStartedSeasonOnce(): void
    {
        // Arrange
        $userCharacter = $this->createCharacter(['best_runs_checked_at' => null]);
        $this->fakeRaiderIO(static fn(UserCharacter $askedCharacter, Season $season, Collection $scoreSeasons): CharacterTimedRunsResult => CharacterTimedRunsResult::answered(
            CharacterClass::CHARACTER_CLASS_WARRIOR,
            collect(),
            $scoreSeasons->toBase()->keyBy('id')->map(static fn(Season $scoreSeason): CharacterScore => new CharacterScore($scoreSeason->id * 100, '#a335ee')),
        ));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame([Season::SEASON_MIDNIGHT_S2, Season::SEASON_MIDNIGHT_S1], $this->getRequestedSeasonIds());
        $startedSeasonIds = Season::query()->where('start', '<', '2026-09-30')->orderBy('id')->pluck('id')->all();
        $this->assertSame([$startedSeasonIds, []], array_map(static fn(array $seasonIds): array => collect($seasonIds)->sort()->values()->all(), $this->requestedScoreSeasonIds));
        $this->assertSame($startedSeasonIds, array_keys($this->getStoredScores($userCharacter)));
    }

    #[Test]
    public function refreshBestRuns_givenOnlyPatrons_readsTheCharactersOfThoseWithAnyBenefit(): void
    {
        // Arrange
        $adFreePatron    = $this->createCharacter();
        $customUrlPatron = $this->createCharacter();
        $formerPatron    = $this->createCharacter();
        $this->createCharacter();
        $links = [
            $this->createPatreonLink($adFreePatron, PatreonBenefit::AD_FREE),
            $this->createPatreonLink($customUrlPatron, PatreonBenefit::CUSTOM_URLS),
            $this->createPatreonLink($formerPatron, null),
        ];
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([]));

        try {
            // Act
            $this->runPass(onlyPatrons: true);

            // Assert
            $this->assertSame([$adFreePatron->name, $customUrlPatron->name], array_column($this->requests, 0));
            $this->assertTrue($this->loggedEvents->context('refreshBestRunsFinished')['onlyPatrons']);
        } finally {
            foreach ($links as $link) {
                $link->delete();
            }
        }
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

    /**
     * @param list<int> $expectedSeasonIds
     */
    #[Test]
    #[DataProvider('refreshBestRuns_givenASeasonThatJustStarted_dataProvider')]
    public function refreshBestRuns_givenASeasonThatJustStarted_alsoReadsTheOneBefore(string $sinceStart, array $expectedSeasonIds): void
    {
        // Arrange
        $this->travelTo($this->sinceSeasonTwoStart($sinceStart));
        $this->createCharacter();
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([]));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame($expectedSeasonIds, $this->getRequestedSeasonIds());
    }

    /**
     * @return array<string, array{string, list<int>}>
     */
    public static function refreshBestRuns_givenASeasonThatJustStarted_dataProvider(): array
    {
        return [
            'days ago'                                           => ['+2 days', [Season::SEASON_MIDNIGHT_S2, Season::SEASON_MIDNIGHT_S1]],
            'the second day after the latest start on Raider.IO' => ['+11 days -1 hour', [Season::SEASON_MIDNIGHT_S2, Season::SEASON_MIDNIGHT_S1]],
            'the day after that'                                 => ['+11 days +1 hour', [Season::SEASON_MIDNIGHT_S2]],
        ];
    }

    #[Test]
    #[DataProvider('refreshBestRuns_givenARunAfterOurSeasonEnd_dataProvider')]
    public function refreshBestRuns_givenARunAfterOurSeasonEndThatRaiderIOStillCounts_storesItUnderThatSeason(string $region, string $sinceStart): void
    {
        // Arrange
        $completedAt   = $this->sinceSeasonTwoStart($sinceStart, $region);
        $userCharacter = $this->createCharacter(['best_runs_checked_at' => null, 'game_server_region_id' => GameServerRegion::ALL[$region]]);
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter, Season $season): CharacterTimedRunsResult => $this->answer(
            $season->id === Season::SEASON_MIDNIGHT_S1 ? [$this->timedRun(15, self::ALGETHAR_CHALLENGE_MODE_ID, $completedAt)] : [],
        ));

        // Act
        $this->runPass();

        // Assert
        $seasonTwoStart = Season::query()->findOrFail(Season::SEASON_MIDNIGHT_S2)->start($userCharacter->gameServerRegion);
        $this->assertTrue($seasonTwoStart->lessThanOrEqualTo(Carbon::parse($completedAt)), 'The run is not after the end of our season');
        $this->assertSame([[Season::SEASON_MIDNIGHT_S1, 15]], $this->getStoredRuns($userCharacter));
        $this->assertNotNull($userCharacter->refresh()->best_runs_checked_at);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function refreshBestRuns_givenARunAfterOurSeasonEnd_dataProvider(): array
    {
        return [
            'US, right after' => [GameServerRegion::AMERICAS, '+0 minutes'],
            'US, last minute' => [GameServerRegion::AMERICAS, '+7 days -1 minute'],
            'EU, right after' => [GameServerRegion::EUROPE, '+0 minutes'],
            'EU, last minute' => [GameServerRegion::EUROPE, '+7 days -1 minute'],
            'TW, right after' => [GameServerRegion::TAIWAN, '+0 minutes'],
            'TW, last minute' => [GameServerRegion::TAIWAN, '+9 days -1 minute'],
        ];
    }

    #[Test]
    public function refreshBestRuns_givenARunInADungeonOfBothSeasonsBeforeRaiderIOStartsTheNext_storesItOnlyUnderTheFirst(): void
    {
        // Arrange
        $this->travelTo($this->sinceSeasonTwoStart('+4 days'));
        $userCharacter = $this->createCharacter(['best_runs_checked_at' => null]);
        $this->addDungeonToSeasonTwo(self::ALGETHAR_CHALLENGE_MODE_ID);
        // The same answer for both, as when Raider.IO does not know the new season yet
        $this->fakeRaiderIO(fn(): CharacterTimedRunsResult => $this->answer([
            $this->timedRun(15, self::ALGETHAR_CHALLENGE_MODE_ID, $this->sinceSeasonTwoStart('+3 days')),
        ]));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame([Season::SEASON_MIDNIGHT_S2, Season::SEASON_MIDNIGHT_S1], $this->getRequestedSeasonIds());
        $this->assertSame([[Season::SEASON_MIDNIGHT_S1, 15]], $this->getStoredRuns($userCharacter));
        $this->assertSame(['refreshBestRunsFinished'], $this->loggedEvents->names());
    }

    #[Test]
    public function refreshBestRuns_givenARunInADungeonOfBothSeasonsAfterRaiderIOStartsTheNext_storesItOnlyUnderTheNextOnceThatIsCertain(): void
    {
        // Arrange
        $this->travelTo($this->sinceSeasonTwoStart('+8 days'));
        $userCharacter = $this->createCharacter(['best_runs_checked_at' => null]);
        $this->addDungeonToSeasonTwo(self::ALGETHAR_CHALLENGE_MODE_ID);
        // The ten highest are of the new season in both answers
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter, Season $season): CharacterTimedRunsResult => $this->answer([
            $this->timedRun(15, self::ALGETHAR_CHALLENGE_MODE_ID, $this->sinceSeasonTwoStart('+7 days'), isOfRequestedSeason: $season->id === Season::SEASON_MIDNIGHT_S2),
        ]));
        $this->runPass();
        $storedRunsBefore = $this->getStoredRuns($userCharacter);

        // Act
        $this->travelTo($this->sinceSeasonTwoStart('+10 days'));
        $this->runPass();

        // Assert
        $this->assertSame([], $storedRunsBefore);
        $this->assertSame([[Season::SEASON_MIDNIGHT_S2, 15]], $this->getStoredRuns($userCharacter));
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
        $this->assertSame(['userId' => null, 'onlyPatrons' => false, 'counts' => ['unusable' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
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
            ['userId' => null, 'onlyPatrons' => false, 'counts' => ['withRuns' => 2], 'stopped' => false, 'unknownChallengeModeIds' => [999_999]],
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
        $this->assertSame(['userId' => null, 'onlyPatrons' => false, 'counts' => ['otherClass' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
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
        $this->assertSame(['userId' => null, 'onlyPatrons' => false, 'counts' => [$expectedOutcome => 1, 'withRuns' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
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
    public function refreshBestRuns_givenAShortFailure_continuesWithTheFirstThatFailedAfterAPause(): void
    {
        // Arrange
        for ($i = 0; $i < 7; $i++) {
            $this->createCharacter();
        }
        $isDownUntil = now()->addMinutes(10);
        $this->fakeRaiderIO(fn(UserCharacter $userCharacter): CharacterTimedRunsResult => now()->lessThan($isDownUntil) && $userCharacter->name !== 'Tester0'
            ? CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::RequestFailed)
            : $this->answer([]));
        $service = $this->createService();

        // Act
        $pausedPass     = $service->refreshBestRuns(new BestRunsPass());
        $namesBefore    = array_column($this->requests, 0);
        $this->requests = [];
        $this->travelTo($isDownUntil);
        $service->refreshBestRuns($pausedPass ?? new BestRunsPass());

        // Assert
        $this->assertSame(['Tester0', 'Tester1', 'Tester2', 'Tester3', 'Tester4', 'Tester5'], $namesBefore);
        $this->assertSame(1, $pausedPass?->pauses);
        $this->assertSame(['Tester1', 'Tester2', 'Tester3', 'Tester4', 'Tester5', 'Tester6'], array_column($this->requests, 0));
        $this->assertSame([], $this->loggedEvents->names());
    }

    #[Test]
    public function refreshBestRuns_givenManyUnusableAnswersInARow_readsEveryCharacter(): void
    {
        // Arrange
        for ($i = 0; $i < 7; $i++) {
            $this->createCharacter();
        }
        $this->fakeRaiderIO(static fn(): CharacterTimedRunsResult => CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::Unusable));

        // Act
        $this->runPass();

        // Assert
        $this->assertSame(['Tester0', 'Tester1', 'Tester2', 'Tester3', 'Tester4', 'Tester5', 'Tester6'], array_column($this->requests, 0));
        $this->assertSame(
            ['userId' => null, 'onlyPatrons' => false, 'counts' => ['unusable' => 7], 'stopped' => false, 'unknownChallengeModeIds' => []],
            $this->loggedEvents->context('refreshBestRunsUnusable'),
        );
    }

    #[Test]
    public function refreshBestRuns_givenRaiderIOStaysDown_stopsThePassAfterThreePauses(): void
    {
        // Arrange
        for ($i = 0; $i < 7; $i++) {
            $this->createCharacter();
        }
        $this->fakeRaiderIO(static fn(): CharacterTimedRunsResult => CharacterTimedRunsResult::failed(CharacterTimedRunsFailure::RequestFailed));

        // Act
        $this->runPass();

        // Assert
        $firstFive = ['Tester0', 'Tester1', 'Tester2', 'Tester3', 'Tester4'];
        $this->assertSame([...$firstFive, ...$firstFive, ...$firstFive, ...$firstFive], array_column($this->requests, 0));
        $this->assertSame(['refreshBestRunsIncomplete'], $this->loggedEvents->names());
        $this->assertSame(
            ['userId' => null, 'onlyPatrons' => false, 'counts' => ['failed' => 20], 'stopped' => true, 'unknownChallengeModeIds' => []],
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
        $this->assertSame(['userId' => null, 'onlyPatrons' => false, 'counts' => ['failed' => 6, 'withoutRuns' => 1]], $this->loggedEvents->context('refreshBestRunsFinished'));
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

            return $this->answer([$this->timedRun(12)], scores: [Season::SEASON_MIDNIGHT_S2 => new CharacterScore(2500.5, '#a335ee')]);
        });

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(1, $this->requests);
        $this->assertSame(0, UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->count());
        $this->assertSame(0, UserCharacterSeasonScore::query()->where('user_character_id', $userCharacter->id)->count());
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

            return $this->answer(
                $season->id === Season::SEASON_MIDNIGHT_S2 ? [$this->timedRun(12)] : [],
                scores: [Season::SEASON_MIDNIGHT_S2 => new CharacterScore(2500.5, '#a335ee')],
            );
        });

        // Act
        $this->runPass();

        // Assert
        $this->assertCount(2, $this->requests);
        $this->assertSame(0, UserCharacterBestRun::query()->where('user_character_id', $userCharacter->id)->count());
        $this->assertSame(0, UserCharacterSeasonScore::query()->where('user_character_id', $userCharacter->id)->count());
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

    private function runPass(?int $userId = null, bool $onlyPatrons = false): void
    {
        $service = $this->createService();
        $pass    = new BestRunsPass($userId, $onlyPatrons);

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

    private function createPatreonLink(UserCharacter $userCharacter, ?string $benefit): PatreonUserLink
    {
        $link = PatreonUserLink::factory()->create(['user_id' => $userCharacter->user_id]);
        if ($benefit !== null) {
            $link->patreonUserBenefits()->create(['patreon_benefit_id' => PatreonBenefit::ALL[$benefit]]);
        }

        return $link;
    }

    private function createStoredRun(UserCharacter $userCharacter, int $keyLevel, string $completedAt = self::DURING_MIDNIGHT_S2): void
    {
        UserCharacterBestRun::factory()->create([
            'user_character_id' => $userCharacter->id,
            'dungeon_id'        => $this->getDungeonId(Season::SEASON_MIDNIGHT_S2, self::KINGS_REST_CHALLENGE_MODE_ID),
            'key_level'         => $keyLevel,
            'completed_at'      => $completedAt,
        ]);
    }

    private function createStoredScore(UserCharacter $userCharacter, int $seasonId, float $score): void
    {
        UserCharacterSeasonScore::factory()->create(['user_character_id' => $userCharacter->id, 'season_id' => $seasonId, 'score' => $score]);
    }

    /**
     * @return array<int, array{float, string}> The score and color by season id
     */
    private function getStoredScores(UserCharacter $userCharacter): array
    {
        return $userCharacter->seasonScores()->orderBy('season_id')->get()->toBase()->keyBy('season_id')
            ->map(static fn(UserCharacterSeasonScore $score): array => [$score->score, $score->color])
            ->all();
    }

    private function sinceSeasonTwoStart(string $modifier, string $region = GameServerRegion::EUROPE): string
    {
        $start = Season::query()->findOrFail(Season::SEASON_MIDNIGHT_S2)->start(GameServerRegion::query()->findOrFail(GameServerRegion::ALL[$region]));

        return $start->copy()->setTimezone('UTC')->modify($modifier)->toDateTimeString();
    }

    private function addDungeonToSeasonTwo(int $challengeModeId): void
    {
        $this->addedSeasonDungeons[] = SeasonDungeon::query()->create([
            'season_id'  => Season::SEASON_MIDNIGHT_S2,
            'dungeon_id' => $this->getDungeonId(Season::SEASON_MIDNIGHT_S1, $challengeModeId),
        ]);
    }

    /**
     * @return list<array{int, int}> The season id and key level of each
     */
    private function getStoredRuns(UserCharacter $userCharacter): array
    {
        return array_values($userCharacter->bestRuns()->orderBy('season_id')->get()
            ->map(static fn(UserCharacterBestRun $run): array => [$run->season_id, $run->key_level])
            ->all());
    }

    /**
     * @param Closure(UserCharacter, Season, Collection<int, Season>): CharacterTimedRunsResult $answer
     */
    private function fakeRaiderIO(Closure $answer): void
    {
        $raiderIOApiService = $this->createStub(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->method('getCharacterTimedRuns')->willReturnCallback(
            function (UserCharacter $userCharacter, Season $season, Collection $scoreSeasons) use ($answer): CharacterTimedRunsResult {
                $this->requests[]                = [$userCharacter->name, $season->id];
                $this->requestedScoreSeasonIds[] = array_values($scoreSeasons->map(static fn(Season $scoreSeason): int => $scoreSeason->id)->all());

                return $answer($userCharacter, $season, $scoreSeasons);
            },
        );
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);
    }

    /**
     * @param list<CharacterTimedRun>    $runs
     * @param array<int, CharacterScore> $scores By season id
     */
    private function answer(array $runs, string $classSlug = CharacterClass::CHARACTER_CLASS_WARRIOR, array $scores = []): CharacterTimedRunsResult
    {
        return CharacterTimedRunsResult::answered($classSlug, collect($runs), collect($scores));
    }

    private function timedRun(
        int    $keyLevel,
        int    $challengeModeId = self::KINGS_REST_CHALLENGE_MODE_ID,
        string $completedAt = self::DURING_MIDNIGHT_S2,
        bool   $isOfRequestedSeason = true,
    ): CharacterTimedRun {
        return new CharacterTimedRun($challengeModeId, $keyLevel, Carbon::parse($completedAt), $isOfRequestedSeason);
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
