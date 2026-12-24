<?php

namespace Tests\Feature\App\Service\Season\SeasonService;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\TravelsToSeasonlessExpansion;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SeasonService')]
#[Group('GetCurrentSeason')]
#[Group(Tier::FULL)]
final class GetCurrentSeasonTest extends PublicTestCase
{
    use TravelsToSeasonlessExpansion;

    #[Test]
    public function getCurrentSeason_GivenMidnightExpansion_ShouldReturnMidnightS1(): void
    {
        // Arrange - Midnight S1 started 2026-03-02, today is 2026-05-28
        $this->travelTo(Carbon::createStrict(2026, 05, 28));

        $service           = app(SeasonServiceInterface::class);
        $midnightExpansion = Expansion::where('key', Expansion::EXPANSION_MIDNIGHT)->firstOrFail();
        $usRegion          = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $result = $service->getCurrentSeason($usRegion, $midnightExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_MIDNIGHT_S1, $result->id);
    }

    #[Test]
    public function getCurrentSeason_GivenBfaExpansion_ShouldReturnBfaS4(): void
    {
        // Arrange - BFA S4 is the last BFA season (2020-01-21), so it's the "current" BFA season
        $service      = app(SeasonServiceInterface::class);
        $bfaExpansion = Expansion::where('key', Expansion::EXPANSION_BFA)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $result = $service->getCurrentSeason($usRegion, $bfaExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_BFA_S4, $result->id);
    }

    #[Test]
    public function getCurrentSeason_GivenBfaExpansion_ShouldReturnSeasonForSameExpansion(): void
    {
        // Arrange
        $service      = app(SeasonServiceInterface::class);
        $bfaExpansion = Expansion::where('key', Expansion::EXPANSION_BFA)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();

        // Act
        $result = $service->getCurrentSeason($usRegion, $bfaExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals($bfaExpansion->id, $result->expansion_id);
    }

    #[Test]
    public function getCurrentSeason_GivenOneMinuteBeforeSeasonEnd_ShouldReturnOldSeason(): void
    {
        // Arrange - TWW S3 starts 2025-03-03
        $service      = app(SeasonServiceInterface::class);
        $twwExpansion = Expansion::where('key', Expansion::EXPANSION_TWW)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $this->travelTo(
            Carbon::createStrict(2025, 03, 03)
                ->addDays($usRegion->reset_day_offset)->addHours($usRegion->reset_hours_offset)->subMinute(),
        );

        // Act
        $result = $service->getCurrentSeason($usRegion, $twwExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_TWW_S1, $result->id);
    }

    #[Test]
    public function getCurrentSeason_GivenOneMinuteIntoNewSeason_ShouldReturnNewSeason(): void
    {
        // Arrange - TWW S3 starts 2025-03-03
        $service      = app(SeasonServiceInterface::class);
        $twwExpansion = Expansion::where('key', Expansion::EXPANSION_TWW)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $this->travelTo(
            Carbon::createStrict(2025, 03, 03)
                ->addDays($usRegion->reset_day_offset)->addHours($usRegion->reset_hours_offset)->addMinute(),
        );

        // Act
        $result = $service->getCurrentSeason($usRegion, $twwExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_TWW_S2, $result->id);
    }

    #[Test]
    public function getCurrentSeason_GivenOneMinuteBeforeExpansionEnd_ShouldReturnOldSeason(): void
    {
        // Arrange - Midnight S1 starts 2026-03-02
        $service      = app(SeasonServiceInterface::class);
        $twwExpansion = Expansion::where('key', Expansion::EXPANSION_TWW)->firstOrFail();
        $usRegion     = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $this->travelTo(
            Carbon::createStrict(2026, 03, 02)
                ->addDays($usRegion->reset_day_offset)->addHours($usRegion->reset_hours_offset)->subMinute(),
        );

        // Act
        $result = $service->getCurrentSeason($usRegion, $twwExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_TWW_S3, $result->id);
    }

    #[Test]
    public function getCurrentSeason_GivenOneMinuteIntoNewExpansion_ShouldReturnNewSeason(): void
    {
        // Arrange - Midnight S1 starts 2026-03-02
        $service           = app(SeasonServiceInterface::class);
        $midnightExpansion = Expansion::where('key', Expansion::EXPANSION_MIDNIGHT)->firstOrFail();
        $usRegion          = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $this->travelTo(
            Carbon::createStrict(2026, 03, 02)
                ->addDays($usRegion->reset_day_offset)->addHours($usRegion->reset_hours_offset)->addMinute(),
        );

        // Act
        $result = $service->getCurrentSeason($usRegion, $midnightExpansion);

        // Assert
        $this->assertNotNull($result);
        $this->assertEquals(Season::SEASON_MIDNIGHT_S1, $result->id);
    }

    #[Test]
    public function getCurrentSeason_givenTheCurrentExpansionHasNoStartedSeason_returnsTheLastStartedSeason(): void
    {
        // Arrange
        $lastStartedSeason = $this->travelToSeasonlessExpansion();
        $region            = GameServerRegion::getDefaultRegion();
        $currentExpansion  = Expansion::query()->where('key', Expansion::EXPANSION_TLT)->firstOrFail();
        $service           = app(SeasonServiceInterface::class);

        // Act
        $result             = $service->getCurrentSeason($region);
        $resultForExpansion = $service->getCurrentSeason($region, $currentExpansion);

        // Assert
        $this->assertSame($lastStartedSeason->id, $result?->id);
        $this->assertSame($lastStartedSeason->id, $resultForExpansion?->id);
        $this->assertTrue($result->relationLoaded('dungeons'));
    }

    #[Test]
    public function getCurrentSeason_givenAnotherExpansionWithoutSeasons_returnsNull(): void
    {
        // Arrange - Classic Era lists all of its dungeons because its expansion has no season
        $this->travelToSeasonlessExpansion();
        $classicExpansion = Expansion::query()->where('key', Expansion::EXPANSION_CLASSIC)->firstOrFail();

        // Act
        $result = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion(), $classicExpansion);

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    public function getCurrentSeason_givenTheDefaultRegionWhileAEuropeanUserIsLoggedIn_returnsTheDefaultRegionsSeason(): void
    {
        // Arrange - Tuesday 2026-08-11 20:00 UTC: Midnight S2 has started in the Americas (the default region), not in Europe
        $this->travelTo(Carbon::create(2026, 8, 11, 20, 0, 0, 'UTC'));

        $service      = app(SeasonServiceInterface::class);
        $europe       = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();
        $europeanUser = User::factory()->create(['game_server_region_id' => $europe->id]);

        $defaultSeason = $service->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $europeSeason  = $service->getCurrentSeason($europe);
        $this->assertNotSame($defaultSeason?->id, $europeSeason?->id, 'The regions should be in different seasons at this time');

        try {
            $this->actingAs($europeanUser);

            // Act
            $result = $service->getCurrentSeason(GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertNotNull($result);
            $this->assertSame($defaultSeason?->id, $result->id);
        } finally {
            $europeanUser->delete();
        }
    }
}
