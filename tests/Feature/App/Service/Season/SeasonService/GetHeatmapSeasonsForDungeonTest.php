<?php

namespace Tests\Feature\App\Service\Season\SeasonService;

use App\Models\Season;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;

#[Group('SeasonService')]
#[Group('GetHeatmapSeasonsForDungeon')]
final class GetHeatmapSeasonsForDungeonTest extends PublicTestCase
{
    use CreatesDungeon;
    use CreatesSeason;

    #[Test]
    public function getHeatmapSeasonsForDungeon_givenSeasonsOnEitherSideOfTheBounds_returnsTheOnesInsideNewestFirst(): void
    {
        // Arrange
        $dungeon = $this->createDungeon();
        $this->createSeason(['start' => now()->subYears(4)->toDateTimeString()], [$dungeon->id]);
        $first = $this->createSeason(['start' => now()->subYears(3)->toDateTimeString()], [$dungeon->id]);
        $last  = $this->createSeason(['start' => now()->subYear()->toDateTimeString()], [$dungeon->id]);
        $this->createSeason(['start' => now()->subYears(2)->toDateTimeString()]);
        $this->createSeason(['start' => now()->addMonth()->toDateTimeString()], [$dungeon->id]);
        config(['keystoneguru.heatmap.first_season_id' => $first->id]);

        // Act
        $result = app(SeasonServiceInterface::class)->getHeatmapSeasonsForDungeon($dungeon);

        // Assert
        $this->assertSame([$last->id, $first->id], $result->map(static fn(Season $season): int => $season->id)->all());
    }
}
