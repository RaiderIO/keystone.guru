<?php

namespace Tests\Feature\App\Service\Season\SeasonService;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Season\SeasonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group(Tier::FULL)]
#[Group('SeasonService')]
final class GetStartedSeasonsTest extends PublicTestCase
{
    #[Test]
    public function getStartedSeasons_givenASeasonThatStartedInOneRegionOnly_returnsItForThatRegionFirst(): void
    {
        // Arrange
        $americas = GameServerRegion::query()->where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $europe   = GameServerRegion::query()->where('key', GameServerRegion::EUROPE)->firstOrFail();
        $this->travelTo(Season::query()->findOrFail(Season::SEASON_MIDNIGHT_S2)->start($americas)->addHour());
        $seasonService = app(SeasonServiceInterface::class);

        // Act
        $inAmericas = $seasonService->getStartedSeasons($americas)->take(3)->pluck('id')->all();
        $inEurope   = $seasonService->getStartedSeasons($europe)->take(2)->pluck('id')->all();

        // Assert
        $this->assertSame([Season::SEASON_MIDNIGHT_S2, Season::SEASON_MIDNIGHT_S1, Season::SEASON_TWW_S3], $inAmericas);
        $this->assertSame([Season::SEASON_MIDNIGHT_S1, Season::SEASON_TWW_S3], $inEurope);
    }
}
