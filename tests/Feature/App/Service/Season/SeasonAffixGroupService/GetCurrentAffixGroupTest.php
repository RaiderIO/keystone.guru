<?php

namespace Tests\Feature\App\Service\Season\SeasonAffixGroupService;

use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use Exception;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Between the Americas' Tuesday reset and Europe's Wednesday reset the two regions are a week apart, so the current
 * affix group depends on the region it is asked for.
 */
#[Group('SeasonAffixGroupService')]
#[Group('GetCurrentAffixGroup')]
#[Group(Tier::FULL)]
final class GetCurrentAffixGroupTest extends PublicTestCase
{
    /**
     * @throws Exception
     */
    #[Test]
    public function getCurrentAffixGroup_givenEuropeBetweenTheAmericasAndEuropeResets_returnsEuropesAffixGroup(): void
    {
        // Arrange - Tuesday 2026-09-15 20:00 UTC: the Americas have reset, Europe has not
        $this->travelTo(Carbon::create(2026, 9, 15, 20, 0, 0, 'UTC'));

        $service    = app(SeasonAffixGroupServiceInterface::class);
        $midnightS2 = Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
        $americas   = GameServerRegion::where('key', GameServerRegion::AMERICAS)->firstOrFail();
        $europe     = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();

        $europeAffixGroup   = $service->getAffixGroupAt($midnightS2, Carbon::now(), $europe);
        $americasAffixGroup = $service->getAffixGroupAt($midnightS2, Carbon::now(), $americas);
        $this->assertNotSame($americasAffixGroup?->id, $europeAffixGroup?->id, 'The regions should be a week apart at this time');

        // Act
        $affixGroup = $service->getCurrentAffixGroup($midnightS2, $europe);

        // Assert
        $this->assertNotNull($affixGroup);
        $this->assertSame($europeAffixGroup?->id, $affixGroup->id);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCurrentAffixGroup_givenTheDefaultRegionWhileAEuropeanUserIsLoggedIn_returnsTheDefaultRegionsAffixGroup(): void
    {
        // Arrange - Tuesday 2026-09-15 20:00 UTC: the Americas (the default region) have reset, Europe has not
        $this->travelTo(Carbon::create(2026, 9, 15, 20, 0, 0, 'UTC'));

        $service       = app(SeasonAffixGroupServiceInterface::class);
        $midnightS2    = Season::findOrFail(Season::SEASON_MIDNIGHT_S2);
        $defaultRegion = GameServerRegion::getDefaultRegion();
        $europe        = GameServerRegion::where('key', GameServerRegion::EUROPE)->firstOrFail();
        $europeanUser  = User::factory()->create(['game_server_region_id' => $europe->id]);

        $defaultAffixGroup = $service->getAffixGroupAt($midnightS2, Carbon::now(), $defaultRegion);
        $europeAffixGroup  = $service->getAffixGroupAt($midnightS2, Carbon::now(), $europe);
        $this->assertNotSame($defaultAffixGroup?->id, $europeAffixGroup?->id, 'The regions should be a week apart at this time');

        try {
            $this->actingAs($europeanUser);

            // Act
            $affixGroup = $service->getCurrentAffixGroup($midnightS2, GameServerRegion::getDefaultRegion());

            // Assert
            $this->assertNotNull($affixGroup);
            $this->assertSame($defaultAffixGroup?->id, $affixGroup->id);
        } finally {
            $europeanUser->delete();
        }
    }
}
