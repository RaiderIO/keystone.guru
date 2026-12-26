<?php

namespace Tests\Feature\App\Models\Trait;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('HasStart')]
#[Group(Tier::FULL)]
final class HasStartTest extends PublicTestCase
{
    /**
     * The reset_day_offset values are defined relative to a Monday week start. A season whose start is stored
     * on a Monday must therefore resolve to the region's actual reset day - Tuesday for the Americas (offset 1)
     * and Wednesday for Europe (offset 2) - and not a day earlier.
     */
    #[Test]
    public function start_givenMondayStoredStart_resolvesToTheRegionsResetDay(): void
    {
        // Arrange - 2026-03-02 is a Monday
        $season = new Season([
            'start' => Carbon::create(2026, 3, 2, 0, 0, 0, 'UTC'),
        ]);
        $americas = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $europe   = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();

        // Act
        $americasStart = $season->start($americas);
        $europeStart   = $season->start($europe);

        // Assert
        $this->assertTrue($americasStart->isTuesday(), 'Americas reset should fall on a Tuesday');
        $this->assertTrue($europeStart->isWednesday(), 'Europe reset should fall on a Wednesday');
    }

    #[Test]
    public function start_givenMidWeekStoredStart_resolvesToThatWeeksResetDay(): void
    {
        // Arrange - 2026-03-05 is a Thursday, so its week started on Monday 2026-03-02
        $season = new Season([
            'start' => Carbon::create(2026, 3, 5, 0, 0, 0, 'UTC'),
        ]);
        $americas = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $europe   = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();

        // Act
        $americasStart = $season->start($americas);
        $europeStart   = $season->start($europe);

        // Assert
        $this->assertSame('2026-03-03', $americasStart->toDateString());
        $this->assertSame('2026-03-04', $europeStart->toDateString());
    }

    #[Test]
    public function start_givenTheDefaultRegionWhileAEuropeanUserIsLoggedIn_resolvesToTheDefaultRegionsResetDay(): void
    {
        // Arrange - 2026-03-02 is a Monday; the default region (Americas) resets on Tuesday, Europe on Wednesday
        $season = new Season([
            'start' => Carbon::create(2026, 3, 2, 0, 0, 0, 'UTC'),
        ]);
        $europeanUser = User::factory()->create(['game_server_region_id' => GameServerRegion::ALL[GameServerRegion::EUROPE]]);

        try {
            $this->actingAs($europeanUser);

            // Act
            $start = $season->start(GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertSame('2026-03-03', $start->copy()->setTimezone('UTC')->toDateString());
        } finally {
            $europeanUser->delete();
        }
    }

    #[Test]
    #[DataProvider('start_givenSeasonAndRegion_returnsTheResetOfItsTime_dataProvider')]
    public function start_givenSeasonAndRegion_returnsTheResetOfItsTime(int $seasonId, string $regionKey, string $expectedStart): void
    {
        // Arrange
        $season = Season::findOrFail($seasonId);
        $region = GameServerRegion::where('key', $regionKey)->firstOrFail();

        // Act
        $start = $season->start($region);

        // Assert
        $this->assertSame($expectedStart, $start->copy()->setTimezone('UTC')->toDateTimeString());
    }

    /**
     * Europe reset at 07:00 UTC until 2022-11-16 and at 04:00 UTC from then on.
     *
     * @return array<string, array{int, string, string}>
     */
    public static function start_givenSeasonAndRegion_returnsTheResetOfItsTime_dataProvider(): array
    {
        return [
            'europe, last season before the change'  => [Season::SEASON_SL_S4, GameServerRegion::EUROPE, '2022-08-03 07:00:00'],
            'europe, first season after the change'  => [Season::SEASON_DF_S1, GameServerRegion::EUROPE, '2022-12-14 04:00:00'],
            'americas, the week before europe moved' => [Season::SEASON_SL_S4, GameServerRegion::AMERICAS, '2022-08-02 15:00:00'],
        ];
    }
}
