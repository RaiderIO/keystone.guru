<?php

namespace Tests\Feature\App\Service\Season\SeasonService;

use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Guards #4587: getSeasonAt() resolves the date against the expansion's seasons in memory instead of
 * asking the database once per date. This pins the PHP comparison to an equivalent SQL query - if the two
 * ever disagree on a reset boundary, every affix group derived from a date silently shifts a season.
 */
#[Group('SeasonService')]
#[Group('GetSeasonAt')]
#[Group(Tier::FULL)]
final class GetSeasonAtMatchesDatabaseTest extends PublicTestCase
{
    #[Test]
    public function getSeasonAt_givenEverySeasonBoundaryInEveryRegion_returnsWhatTheDatabaseComparisonReturns(): void
    {
        // Arrange
        $service = app(SeasonServiceInterface::class);
        $regions = GameServerRegion::all();
        $seasons = Season::orderBy('start')->get();

        $this->assertNotEmpty($regions);
        $this->assertNotEmpty($seasons);

        $comparisons = 0;

        foreach ($seasons as $season) {
            $expansion = Expansion::findOrFail($season->expansion_id);

            foreach ($regions as $region) {
                $resetMoment = $season->start($region);

                // One second either side of the reset moment, and the moment itself - the boundaries
                // are the only dates where an off-by-one in the arithmetic shows up
                foreach ([-1, 0, 1] as $secondsOffset) {
                    $date = $resetMoment->copy()->addSeconds($secondsOffset);

                    // Act
                    $result = $service->getSeasonAt($date, $region, $expansion);

                    // Assert
                    $this->assertSame(
                        $this->getSeasonAtThroughDatabase($date, $expansion, $region)?->id,
                        $result?->id,
                        sprintf(
                            'Season %d, region %s, %+d second(s) from its reset moment',
                            $season->id,
                            $region->key,
                            $secondsOffset,
                        ),
                    );

                    $comparisons++;
                }
            }
        }

        $this->assertGreaterThan(0, $comparisons);
    }

    /**
     * The reference implementation: the season whose first reset - its `start` snapped back to the Monday of
     * its week, plus the region's reset offsets, as `HasStart::start()` computes it - is at or before the date.
     * Europe reset at 07:00 UTC until the epoch change.
     */
    private function getSeasonAtThroughDatabase(Carbon $date, Expansion $expansion, GameServerRegion $region): ?Season
    {
        /** @var Season|null $season */
        $season = Season::whereRaw(
            'DATE_ADD(DATE_ADD(DATE_SUB(DATE(`start`), INTERVAL WEEKDAY(`start`) DAY), INTERVAL ? day), INTERVAL IF(? = ? AND `start` < ?, 7, ?) hour) <= ?',
            [
                $region->reset_day_offset,
                $region->key,
                GameServerRegion::EUROPE,
                GameServerRegion::EU_EPOCH_CHANGE_STARTED_AT_DATE,
                $region->reset_hours_offset,
                $date->copy()->setTimezone('UTC')->toDateTimeString(),
            ],
        )
            ->where('expansion_id', $expansion->id)
            ->orderBy('start', 'desc')
            ->first();

        return $season;
    }
}
