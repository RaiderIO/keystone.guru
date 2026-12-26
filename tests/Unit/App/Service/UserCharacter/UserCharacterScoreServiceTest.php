<?php

namespace Tests\Unit\App\Service\UserCharacter;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserCharacter;
use App\Models\UserCharacterSeasonScore;
use App\Repositories\Interfaces\UserCharacterRepositoryInterface;
use App\Repositories\Interfaces\UserCharacterSeasonScoreRepositoryInterface;
use App\Service\Season\SeasonServiceInterface;
use App\Service\UserCharacter\UserCharacterScoreService;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('BattleNet')]
#[Group('RaiderIO')]
#[Group('UserCharacterScoreService')]
final class UserCharacterScoreServiceTest extends PublicTestCase
{
    private const int USER_ID = 7;

    private const int CURRENT_SEASON_ID = 18;

    private const int PREVIOUS_SEASON_ID = 17;

    private const string CURRENT_COLOR = '#1eff00';

    private const string PREVIOUS_COLOR = '#ff8000';

    /**
     * @param array{float, string, bool}|null $expected The score, its color and whether it is of the previous season
     */
    #[Test]
    #[DataProvider('getPublicCharacterScores_givenTwoSeasons_dataProvider')]
    public function getPublicCharacterScores_givenTwoSeasons_returnsTheOneToShow(
        string $sinceStart,
        ?float $currentScore,
        ?float $previousScore,
        ?array $expected,
    ): void {
        // Arrange
        $region = $this->makeRegion(GameServerRegion::EUROPE);
        $season = $this->makeSeason(self::CURRENT_SEASON_ID, '2026-08-12 00:00:00');
        $this->travelTo($season->start($region)->modify($sinceStart));
        $service = $this->makeService(
            [self::USER_ID => $this->makeCharacter(1, $region)],
            [$region->id => [$season, $this->makeSeason(self::PREVIOUS_SEASON_ID, '2026-03-02 00:00:00')]],
            array_filter([
                $currentScore === null ? null : $this->makeScore(1, self::CURRENT_SEASON_ID, $currentScore, self::CURRENT_COLOR),
                $previousScore === null ? null : $this->makeScore(1, self::PREVIOUS_SEASON_ID, $previousScore, self::PREVIOUS_COLOR),
            ]),
        );

        // Act
        $score = $service->getPublicCharacterScores(collect([self::USER_ID]))[self::USER_ID] ?? null;

        // Assert
        $this->assertSame($expected, $score === null ? null : [$score->score, $score->color, $score->isOfPreviousSeason]);
    }

    /**
     * @return array<string, array{string, float|null, float|null, array{float, string, bool}|null}>
     */
    public static function getPublicCharacterScores_givenTwoSeasons_dataProvider(): array
    {
        $current  = static fn(float $score): array => [$score, self::CURRENT_COLOR, false];
        $previous = static fn(float $score): array => [$score, self::PREVIOUS_COLOR, true];

        return [
            'no score yet'                     => ['+1 hour', null, 3000.0, $previous(3000.0)],
            'just below 90%'                   => ['+13 days', 2699.9, 3000.0, $previous(3000.0)],
            'at 90%'                           => ['+13 days', 2700.0, 3000.0, $current(2700.0)],
            'above the previous one'           => ['+13 days', 3100.0, 3000.0, $current(3100.0)],
            'no previous score'                => ['+1 hour', 200.0, null, $current(200.0)],
            'neither'                          => ['+1 hour', null, null, null],
            'below 90% after fourteen days'    => ['+14 days +1 minute', 200.0, 3000.0, $current(200.0)],
            'no score yet after fourteen days' => ['+14 days +1 minute', null, 3000.0, null],
        ];
    }

    #[Test]
    public function getPublicCharacterScores_givenRegionsInDifferentSeasons_comparesTheSeasonsOfEachRegion(): void
    {
        // Arrange
        $americas  = $this->makeRegion(GameServerRegion::AMERICAS);
        $europe    = $this->makeRegion(GameServerRegion::EUROPE);
        $newSeason = $this->makeSeason(self::CURRENT_SEASON_ID, '2026-08-12 00:00:00');
        $oldSeason = $this->makeSeason(self::PREVIOUS_SEASON_ID, '2026-03-02 00:00:00');
        $this->travelTo($newSeason->start($americas)->modify('+1 hour'));
        $service = $this->makeService(
            [7 => $this->makeCharacter(1, $americas), 8 => $this->makeCharacter(2, $europe)],
            [$americas->id => [$newSeason, $oldSeason], $europe->id => [$oldSeason]],
            [
                $this->makeScore(1, self::PREVIOUS_SEASON_ID, 3000.0, self::PREVIOUS_COLOR),
                $this->makeScore(2, self::PREVIOUS_SEASON_ID, 2000.0, self::PREVIOUS_COLOR),
            ],
        );

        // Act
        $scores = $service->getPublicCharacterScores(collect([7, 8]));

        // Assert
        $this->assertSame([7, 8], array_keys($scores));
        $this->assertSame([3000.0, true], [$scores[7]->score, $scores[7]->isOfPreviousSeason]);
        $this->assertSame([2000.0, false], [$scores[8]->score, $scores[8]->isOfPreviousSeason]);
        $this->assertNotSame($scores[7]->getCardVariant(), $scores[8]->getCardVariant());
    }

    /**
     * @param array<int, UserCharacter>                  $userCharacters By user id
     * @param array<int, list<Season>>                   $startedSeasons By region id, the newest first
     * @param array<array-key, UserCharacterSeasonScore> $scores
     */
    private function makeService(array $userCharacters, array $startedSeasons, array $scores): UserCharacterScoreService
    {
        $userCharacterRepository = $this->createStub(UserCharacterRepositoryInterface::class);
        $userCharacterRepository->method('getPublicCharacters')->willReturn(collect($userCharacters));

        $scoreRepository = $this->createStub(UserCharacterSeasonScoreRepositoryInterface::class);
        $scoreRepository->method('getScoresBySeason')->willReturnCallback(
            static fn(Collection $userCharacterIds, Collection $seasonIds): Collection => collect($scores)
                ->filter(static fn(UserCharacterSeasonScore $score): bool => $userCharacterIds->contains($score->user_character_id) && $seasonIds->contains($score->season_id))
                ->groupBy('user_character_id')
                ->map(static fn(Collection $characterScores): Collection => $characterScores->keyBy('season_id')),
        );

        $seasonService = $this->createStub(SeasonServiceInterface::class);
        $seasonService->method('getStartedSeasons')->willReturnCallback(
            static fn(GameServerRegion $region): Collection => collect($startedSeasons[$region->id]),
        );

        return new UserCharacterScoreService($userCharacterRepository, $scoreRepository, $seasonService);
    }

    private function makeRegion(string $key): GameServerRegion
    {
        $region                     = new GameServerRegion();
        $region->id                 = GameServerRegion::ALL[$key];
        $region->key                = $key;
        $region->timezone           = 'UTC';
        $region->reset_day_offset   = $key === GameServerRegion::AMERICAS ? 1 : 2;
        $region->reset_hours_offset = 4;

        return $region;
    }

    private function makeSeason(int $id, string $start): Season
    {
        $season = new Season();
        $season->setRawAttributes(['id' => $id, 'start' => $start]);

        return $season;
    }

    private function makeCharacter(int $id, GameServerRegion $region): UserCharacter
    {
        $userCharacter                        = new UserCharacter();
        $userCharacter->id                    = $id;
        $userCharacter->game_server_region_id = $region->id;
        $userCharacter->realm_slug            = 'tarren-mill';
        $userCharacter->name                  = 'Tester';
        $userCharacter->setRelation('gameServerRegion', $region);

        return $userCharacter;
    }

    private function makeScore(int $userCharacterId, int $seasonId, float $score, string $color): UserCharacterSeasonScore
    {
        return new UserCharacterSeasonScore([
            'user_character_id' => $userCharacterId,
            'season_id'         => $seasonId,
            'score'             => $score,
            'color'             => $color,
        ]);
    }
}
