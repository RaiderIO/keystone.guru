<?php

namespace Tests\Feature\App\Service\Season\SeasonAffixGroupService;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Midnight season 2 starts on 2026-08-11 15:00 UTC in the Americas and on 2026-08-12 07:00 UTC in Europe, with 8
 * affix groups.
 */
#[Group('SeasonAffixGroupService')]
#[Group('GetAffixGroupIterationsAt')]
#[Group(Tier::FULL)]
final class GetAffixGroupIterationsAtTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('getWeeksSinceStartAt_provider')]
    public function getWeeksSinceStartAt_givenDate_returnsTheRegionsFullWeeksSinceTheSeasonStart(Carbon $date, string $regionKey, int $expectedWeeks): void
    {
        // Arrange
        $season = Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
        $region = GameServerRegion::where('key', $regionKey)->firstOrFail();

        // Act
        $weeks = app(SeasonAffixGroupServiceInterface::class)->getWeeksSinceStartAt($season, $date, $region);

        // Assert
        $this->assertSame($expectedWeeks, $weeks);
    }

    /**
     * @return array<string, array{Carbon, string, int}>
     */
    public static function getWeeksSinceStartAt_provider(): array
    {
        return [
            'americas, at the start'               => [Carbon::parse('2026-08-11 15:00:00', 'UTC'), GameServerRegion::AMERICAS, 0],
            'americas, seventeen weeks in'         => [Carbon::parse('2026-12-08 17:00:00', 'UTC'), GameServerRegion::AMERICAS, 17],
            'europe, before its seventeenth reset' => [Carbon::parse('2026-12-08 17:00:00', 'UTC'), GameServerRegion::EUROPE, 16],
        ];
    }

    #[Test]
    #[DataProvider('getAffixGroupIterationsAt_provider')]
    public function getAffixGroupIterationsAt_givenDate_returnsTheFullAffixGroupRotationsSinceTheSeasonStart(Carbon $date, int $expectedIterations): void
    {
        // Arrange
        $season = Season::with('affixGroups')->findOrFail(Season::SEASON_MIDNIGHT_S2);
        $region = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $iterations = app(SeasonAffixGroupServiceInterface::class)->getAffixGroupIterationsAt($season, $date, $region);

        // Assert
        $this->assertSame($expectedIterations, $iterations);
    }

    /**
     * @return array<string, array{Carbon, int}>
     */
    public static function getAffixGroupIterationsAt_provider(): array
    {
        return [
            'first rotation'               => [Carbon::parse('2026-09-01 17:00:00', 'UTC'), 0],
            'last week of second rotation' => [Carbon::parse('2026-11-24 17:00:00', 'UTC'), 1],
            'first week of third rotation' => [Carbon::parse('2026-12-01 17:00:00', 'UTC'), 2],
        ];
    }
}
