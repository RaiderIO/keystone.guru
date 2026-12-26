<?php

namespace Tests\Feature\App\Service\Season\SeasonAffixGroupService;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use Exception;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Midnight season 2 starts on 2026-08-18 15:00 UTC in the Americas and on 2026-08-19 04:00 UTC in Europe, at affix
 * group index 1 of 8.
 */
#[Group('SeasonAffixGroupService')]
#[Group('GetAffixGroupInRegion')]
#[Group(Tier::FULL)]
final class GetAffixGroupInRegionTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('affixGroupInRegion_provider')]
    public function getCurrentAffixGroupInRegion_givenPinnedTime_returnsTheRegionsAffixGroupOfThisWeek(
        Carbon $now,
        string $regionKey,
        int    $expectedCurrentIndex,
    ): void {
        // Arrange
        $this->travelTo($now);
        $season = Season::with('affixGroups')->findOrFail(Season::SEASON_MIDNIGHT_S2);
        $region = GameServerRegion::where('key', $regionKey)->firstOrFail();

        // Act
        $affixGroup = app(SeasonAffixGroupServiceInterface::class)->getCurrentAffixGroupInRegion($season, $region);

        // Assert
        $this->assertSame($season->affixGroups->skip($expectedCurrentIndex)->firstOrFail()->id, $affixGroup?->id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('affixGroupInRegion_provider')]
    public function getNextAffixGroupInRegion_givenPinnedTime_returnsTheRegionsAffixGroupOfNextWeek(
        Carbon $now,
        string $regionKey,
        int    $expectedCurrentIndex,
    ): void {
        // Arrange
        $this->travelTo($now);
        $season = Season::with('affixGroups')->findOrFail(Season::SEASON_MIDNIGHT_S2);
        $region = GameServerRegion::where('key', $regionKey)->firstOrFail();

        // Act
        $affixGroup = app(SeasonAffixGroupServiceInterface::class)->getNextAffixGroupInRegion($season, $region);

        // Assert
        $this->assertSame($season->affixGroups->skip($expectedCurrentIndex + 1)->firstOrFail()->id, $affixGroup?->id);
    }

    /**
     * @return array<string, array{Carbon, string, int}>
     */
    public static function affixGroupInRegion_provider(): array
    {
        return [
            'americas, two weeks in'              => [Carbon::parse('2026-09-01 20:00:00', 'UTC'), GameServerRegion::AMERICAS, 3],
            'americas, a minute before its reset' => [Carbon::parse('2026-09-01 14:59:00', 'UTC'), GameServerRegion::AMERICAS, 2],
            'europe, before its reset'            => [Carbon::parse('2026-09-01 20:00:00', 'UTC'), GameServerRegion::EUROPE, 2],
            'europe, two weeks in'                => [Carbon::parse('2026-09-02 08:00:00', 'UTC'), GameServerRegion::EUROPE, 3],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('getCurrentAffixGroupInRegion_givenAMinuteAroundTheWeeklyReset_dataProvider')]
    public function getCurrentAffixGroupInRegion_givenAMinuteAroundTheWeeklyReset_returnsTheNextAffixGroupFromTheResetOn(
        string $regionKey,
        string $reset,
        int    $expectedIndexBefore,
    ): void {
        // Arrange
        $service = app(SeasonAffixGroupServiceInterface::class);
        $season  = Season::with('affixGroups')->findOrFail(Season::SEASON_MIDNIGHT_S2);
        $region  = GameServerRegion::where('key', $regionKey)->firstOrFail();

        // Act
        $this->travelTo(Carbon::parse($reset, 'UTC')->subMinute());
        $before = $service->getCurrentAffixGroupInRegion($season, $region);
        $this->travelTo(Carbon::parse($reset, 'UTC')->addMinute());
        $after = $service->getCurrentAffixGroupInRegion($season, $region);

        // Assert
        $this->assertSame($season->affixGroups->skip($expectedIndexBefore)->firstOrFail()->id, $before?->id);
        $this->assertSame($season->affixGroups->skip($expectedIndexBefore + 1)->firstOrFail()->id, $after?->id);
    }

    /**
     * @return array<string, array{string, string, int}>
     */
    public static function getCurrentAffixGroupInRegion_givenAMinuteAroundTheWeeklyReset_dataProvider(): array
    {
        return [
            'americas, summer' => [GameServerRegion::AMERICAS, '2026-09-08 15:00:00', 3],
            'americas, winter' => [GameServerRegion::AMERICAS, '2026-12-22 15:00:00', 2],
            'europe, summer'   => [GameServerRegion::EUROPE, '2026-09-09 04:00:00', 3],
            'europe, winter'   => [GameServerRegion::EUROPE, '2026-12-23 04:00:00', 2],
            'korea, summer'    => [GameServerRegion::KOREA, '2026-09-09 23:00:00', 3],
            'korea, winter'    => [GameServerRegion::KOREA, '2026-12-23 23:00:00', 2],
            'taiwan, summer'   => [GameServerRegion::TAIWAN, '2026-09-09 23:00:00', 3],
            'taiwan, winter'   => [GameServerRegion::TAIWAN, '2026-12-23 23:00:00', 2],
            'china, summer'    => [GameServerRegion::CHINA, '2026-09-09 23:00:00', 3],
            'china, winter'    => [GameServerRegion::CHINA, '2026-12-23 23:00:00', 2],
        ];
    }
}
