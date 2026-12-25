<?php

namespace Tests\Feature\App\Service\Season\SeasonAffixGroupService;

use App\Models\AffixGroup\AffixGroup;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\Dtos\WeeklyAffixGroup;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Exception;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SeasonAffixGroupService')]
#[Group('GetWeeklyAffixGroupsSinceStart')]
#[Group(Tier::FULL)]
final class GetWeeklyAffixGroupsSinceStartTest extends PublicTestCase
{
    use CreatesSeason;

    /**
     * TWW S2 (2025-03-03) has a preceding season (TWW S1) active at its HasStart date, so
     * getAffixGroupAt returns non-null and the weekly loop runs as expected.
     *
     * @throws Exception
     */
    #[Test]
    public function getWeeklyAffixGroupsSinceStart_GivenTwwS2WithUsRegion_ShouldReturnNonEmptyCollection(): void
    {
        // Arrange
        $service  = app(SeasonAffixGroupServiceInterface::class);
        $twwS2    = Season::findOrFail(Season::SEASON_TWW_S2);
        $usRegion = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($twwS2, $usRegion);

        // Assert
        $this->assertNotEmpty($result);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getWeeklyAffixGroupsSinceStart_GivenTwwS2_ShouldReturnWeeklyAffixGroupDtos(): void
    {
        // Arrange
        $service  = app(SeasonAffixGroupServiceInterface::class);
        $twwS2    = Season::findOrFail(Season::SEASON_TWW_S2);
        $usRegion = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($twwS2, $usRegion);

        // Assert
        $this->assertNotEmpty($result);
        foreach ($result as $entry) {
            $this->assertInstanceOf(WeeklyAffixGroup::class, $entry);
            $this->assertInstanceOf(AffixGroup::class, $entry->affixGroup);
            $this->assertGreaterThan(0, $entry->week);
            $this->assertInstanceOf(Carbon::class, $entry->date);
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getWeeklyAffixGroupsSinceStart_GivenTwwS2_ShouldReturnWeeksInSequentialOrder(): void
    {
        // Arrange
        $service  = app(SeasonAffixGroupServiceInterface::class);
        $twwS2    = Season::findOrFail(Season::SEASON_TWW_S2);
        $usRegion = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($twwS2, $usRegion);

        // Assert
        $this->assertGreaterThan(1, $result->count());
        $expectedWeek = 1;
        foreach ($result as $entry) {
            $this->assertEquals($expectedWeek, $entry->week);
            $expectedWeek++;
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getWeeklyAffixGroupsSinceStart_GivenTwwS2_FirstWeekDateShouldMatchSeasonStart(): void
    {
        // Arrange
        $service  = app(SeasonAffixGroupServiceInterface::class);
        $twwS2    = Season::findOrFail(Season::SEASON_TWW_S2);
        $usRegion = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($twwS2, $usRegion);

        // Assert
        $firstEntry      = $result->first();
        $seasonStartDate = $twwS2->start($usRegion);

        $this->assertNotNull($firstEntry);
        $this->assertTrue($firstEntry->date->eq($seasonStartDate));
    }

    /**
     * Ground truth from the seeded season, not from the service: week k of the first rotation shows the affix group
     * at start_affix_group_index + k - 1.
     *
     * @throws Exception
     */
    #[Test]
    public function getWeeklyAffixGroupsSinceStart_givenTwwS2_returnsTheSeasonsRotationFromItsStartAffixGroup(): void
    {
        // Arrange
        $service  = app(SeasonAffixGroupServiceInterface::class);
        $twwS2    = Season::findOrFail(Season::SEASON_TWW_S2);
        $usRegion = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $this->assertGreaterThan(1, $twwS2->affix_group_count);
        $this->assertCount($twwS2->affix_group_count, $twwS2->affixGroups);

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($twwS2, $usRegion);

        // Assert
        $this->assertGreaterThanOrEqual($twwS2->affix_group_count, $result->count());
        for ($week = 1; $week <= $twwS2->affix_group_count; $week++) {
            $expectedAffixGroup = self::itemAt($twwS2->affixGroups, ($twwS2->start_affix_group_index + $week - 1) % $twwS2->affix_group_count);
            $this->assertSame(
                $expectedAffixGroup->id,
                self::itemAt($result, $week - 1)->affixGroup->id,
                sprintf('Week %d should show the affix group at index %d', $week, ($twwS2->start_affix_group_index + $week - 1) % $twwS2->affix_group_count),
            );
        }
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('endedSeasonProvider')]
    public function getWeeklyAffixGroupsSinceStart_givenSeasonThatHasEnded_returnsOnlyTheWeeksBeforeTheNextSeason(
        int $seasonId,
        int $nextSeasonId,
    ): void {
        // Arrange
        $service         = app(SeasonAffixGroupServiceInterface::class);
        $usRegion        = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $season          = Season::findOrFail($seasonId);
        $nextSeasonStart = Season::findOrFail($nextSeasonId)->start($usRegion);
        $this->assertTrue($nextSeasonStart->lessThan(Carbon::now()));

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($season, $usRegion);

        // Assert
        $this->assertNotEmpty($result);
        $this->assertNotNull($result->last());
        $this->assertSame($result->count(), $result->last()->week);
        $this->assertNotNull($result->last());
        $this->assertTrue(
            $result->last()->date->lessThan($nextSeasonStart),
            sprintf('The last week (%s) must start before the next season does (%s)', $result->last()->date, $nextSeasonStart),
        );
        $this->assertNotNull($result->last());
        $this->assertTrue(
            $result->last()->date->copy()->addWeek()->greaterThanOrEqualTo($nextSeasonStart),
            sprintf('The last week (%s) must be the one the next season starts after (%s)', $result->last()->date, $nextSeasonStart),
        );
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function endedSeasonProvider(): array
    {
        return [
            'next season in the same expansion' => [Season::SEASON_TWW_S2, Season::SEASON_TWW_S3],
            'next season in the next expansion' => [Season::SEASON_TWW_S3, Season::SEASON_MIDNIGHT_S1],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getWeeklyAffixGroupsSinceStart_givenRunningSeasonWithAnUpcomingSuccessor_returnsWeeksUpToTheCurrentWeek(): void
    {
        // Arrange
        $usRegion            = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $latestStartedSeason = Season::query()->where('start', '<=', Carbon::now())->orderByDesc('start')->firstOrFail();
        // A successor of our own: a seeded upcoming season starts eventually, and then the running season has ended.
        // Created before the scoped SeasonService loads its seasons, or it never sees this one.
        $this->createSeason([
            'expansion_id' => $latestStartedSeason->expansion_id,
            'start'        => Carbon::now()->addWeeks(4)->toDateTimeString(),
        ]);
        $runningSeason = app(SeasonServiceInterface::class)->findSeasonWithAffixGroupsAt(Carbon::now(), $usRegion);
        $this->assertNotNull($runningSeason);
        $service = app(SeasonAffixGroupServiceInterface::class);
        $now     = Carbon::now();

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($runningSeason, $usRegion);

        // Assert
        $this->assertNotEmpty($result);
        $this->assertNotNull($result->last());
        $this->assertSame($result->count(), $result->last()->week);
        $this->assertNotNull($result->last());
        $this->assertTrue(
            $result->last()->date->lessThanOrEqualTo($now),
            sprintf('The last week (%s) must have started by now (%s)', $result->last()->date, $now),
        );
        $this->assertNotNull($result->last());
        $this->assertTrue(
            $result->last()->date->copy()->addWeek()->greaterThan($now),
            sprintf('The last week (%s) must be the current week (%s)', $result->last()->date, $now),
        );
    }

    /**
     * Midnight season 1 started in winter time and ended in summer time, 24 resets later.
     *
     * @throws Exception
     */
    #[Test]
    #[DataProvider('getWeeklyAffixGroupsSinceStart_givenSeasonAcrossADstChange_dataProvider')]
    public function getWeeklyAffixGroupsSinceStart_givenSeasonAcrossADstChange_returnsEveryWeekAtTheRegionsReset(
        string $regionKey,
        string $expectedFirstReset,
    ): void {
        // Arrange
        $service        = app(SeasonAffixGroupServiceInterface::class);
        $region         = GameServerRegion::where('key', $regionKey)->firstOrFail();
        $season         = Season::findOrFail(Season::SEASON_MIDNIGHT_S1);
        $firstReset     = Carbon::parse($expectedFirstReset, 'UTC');
        $expectedResets = collect(range(0, 23))->map(static fn(int $week): string => $firstReset->copy()->addWeeks($week)->toDateTimeString());

        // Act
        $result = $service->getWeeklyAffixGroupsSinceStart($season, $region);

        // Assert
        $this->assertSame(
            $expectedResets->all(),
            $result->map(static fn(WeeklyAffixGroup $week): string => $week->date->copy()->setTimezone('UTC')->toDateTimeString())->all(),
        );
        $this->assertSame($region->timezone, $result->firstOrFail()->date->timezoneName);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function getWeeklyAffixGroupsSinceStart_givenSeasonAcrossADstChange_dataProvider(): array
    {
        return [
            'americas' => [GameServerRegion::AMERICAS, '2026-03-03 15:00:00'],
            'europe'   => [GameServerRegion::EUROPE, '2026-03-04 04:00:00'],
            'korea'    => [GameServerRegion::KOREA, '2026-03-04 23:00:00'],
        ];
    }
}
