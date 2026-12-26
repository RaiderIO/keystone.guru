<?php

namespace Tests\Feature\App\Service\Season\SeasonService;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SeasonService')]
#[Group('GetSeasonAt')]
#[Group(Tier::FULL)]
final class GetSeasonAtTest extends PublicTestCase
{
    use CreatesSeason;

    #[Test]
    public function getSeasonAt_GivenDateDuringBfaS1_ShouldReturnBfaS1(): void
    {
        // Arrange
        $service      = app(SeasonServiceInterface::class);
        $bfaExpansion = Expansion::where('key', Expansion::EXPANSION_BFA)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        // BFA S1 started 2018-09-04, BFA S2 started 2019-01-23
        $date = Carbon::createStrict(2018, 11, 1, 0, 0, 0, 'UTC');

        // Act
        $result = $service->getSeasonAt($date, $usRegion, $bfaExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_BFA_S1, $result->id);
    }

    #[Test]
    public function getSeasonAt_GivenDateBeforeAllSeasons_ShouldReturnNull(): void
    {
        // Arrange
        $service      = app(SeasonServiceInterface::class);
        $bfaExpansion = Expansion::where('key', Expansion::EXPANSION_BFA)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $date         = Carbon::createStrict(2017, 1, 1, 0, 0, 0, 'UTC');

        // Act
        $result = $service->getSeasonAt($date, $usRegion, $bfaExpansion);

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    public function getSeasonAt_GivenDateDuringBfaS2_ShouldReturnBfaS2(): void
    {
        // Arrange
        $service      = app(SeasonServiceInterface::class);
        $bfaExpansion = Expansion::where('key', Expansion::EXPANSION_BFA)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        // BFA S2 started 2019-01-23, BFA S3 started after
        $date = Carbon::createStrict(2019, 3, 15, 0, 0, 0, 'UTC');

        // Act
        $result = $service->getSeasonAt($date, $usRegion, $bfaExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_BFA_S2, $result->id);
    }

    #[Test]
    public function getSeasonAt_GivenSeasonStartDate_ShouldReturnThatSeason(): void
    {
        // Arrange
        $service      = app(SeasonServiceInterface::class);
        $bfaExpansion = Expansion::where('key', Expansion::EXPANSION_BFA)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        // US region: reset_day_offset=1, reset_hours_offset=15
        // BFA S1 start='2018-09-04', a Tuesday: Monday 2018-09-03 after offsets => 2018-09-04 15:00:00 UTC
        $date = Carbon::createStrict(2018, 9, 4)
            ->addDays($usRegion->reset_day_offset)->addHours($usRegion->reset_hours_offset + 1);

        // Act
        $result = $service->getSeasonAt($date, $usRegion, $bfaExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_BFA_S1, $result->id);
    }

    #[Test]
    public function getSeasonAt_givenFirstResetOfMidWeekStartingSeason_returnsThatSeason(): void
    {
        // Arrange
        $service      = app(SeasonServiceInterface::class);
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $twwExpansion = Expansion::where('key', Expansion::EXPANSION_TWW)->firstOrFail();
        // Wednesday 2030-01-09: its first reset is counted from Monday 2030-01-07
        $season = $this->createSeason(['expansion_id' => $twwExpansion->id, 'start' => '2030-01-09 00:00:00']);
        $date   = Carbon::createStrict(2030, 1, 7, 0, 0, 0, 'UTC')
            ->addDays($usRegion->reset_day_offset)
            ->addHours($usRegion->reset_hours_offset);

        // Act
        $result = $service->getSeasonAt($date, $usRegion, $season->expansion);

        // Assert
        $this->assertSame($season->id, $result?->id);
    }

    #[Test]
    public function getSeasonAt_givenMomentBeforeFirstResetOfMidWeekStartingSeason_returnsPreviousSeason(): void
    {
        // Arrange
        $service      = app(SeasonServiceInterface::class);
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $twwExpansion = Expansion::where('key', Expansion::EXPANSION_TWW)->firstOrFail();
        $season       = $this->createSeason(['expansion_id' => $twwExpansion->id, 'start' => '2030-01-09 00:00:00']);
        $date         = Carbon::createStrict(2030, 1, 7, 0, 0, 0, 'UTC')
            ->addDays($usRegion->reset_day_offset)
            ->addHours($usRegion->reset_hours_offset)
            ->subSecond();

        // Act
        $result = $service->getSeasonAt($date, $usRegion, $season->expansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertNotSame($season->id, $result->id);
    }

    #[Test]
    #[DataProvider('getSeasonAt_givenMomentAroundMidnightS2Start_returnsTheRegionsSeason_dataProvider')]
    public function getSeasonAt_givenMomentAroundMidnightS2Start_returnsTheRegionsSeason(
        string $regionKey,
        string $lastMomentOfS1,
        string $firstMomentOfS2,
    ): void {
        // Arrange
        $service   = app(SeasonServiceInterface::class);
        $region    = GameServerRegion::where('key', $regionKey)->firstOrFail();
        $expansion = Expansion::where('key', Expansion::EXPANSION_MIDNIGHT)->firstOrFail();

        // Act
        $before = $service->getSeasonAt(Carbon::parse($lastMomentOfS1, 'UTC'), $region, $expansion);
        $after  = $service->getSeasonAt(Carbon::parse($firstMomentOfS2, 'UTC'), $region, $expansion);

        // Assert
        $this->assertSame(Season::SEASON_MIDNIGHT_S1, $before?->id);
        $this->assertSame(Season::SEASON_MIDNIGHT_S2, $after?->id);
    }

    /**
     * Raider.IO starts the season on 2026-08-18 15:00 UTC in the Americas, 2026-08-19 04:00 UTC in Europe and
     * 2026-08-19 23:00 UTC in Asia. The seeded resets of Europe, China and Taiwan differ from that by hours, so
     * their moments leave out the time in between.
     *
     * @return array<string, array{string, string, string}>
     */
    public static function getSeasonAt_givenMomentAroundMidnightS2Start_returnsTheRegionsSeason_dataProvider(): array
    {
        return [
            'americas' => [GameServerRegion::AMERICAS, '2026-08-18 14:59:59', '2026-08-18 15:00:00'],
            'europe'   => [GameServerRegion::EUROPE, '2026-08-19 03:59:59', '2026-08-19 07:00:00'],
            'china'    => [GameServerRegion::CHINA, '2026-08-18 14:59:59', '2026-08-19 23:00:00'],
            'taiwan'   => [GameServerRegion::TAIWAN, '2026-08-18 14:59:59', '2026-08-19 23:00:00'],
            'korea'    => [GameServerRegion::KOREA, '2026-08-19 22:59:59', '2026-08-19 23:00:00'],
            'world'    => [GameServerRegion::WORLD, '2026-08-19 03:59:59', '2026-08-19 07:00:00'],
        ];
    }
}
