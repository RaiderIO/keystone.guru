<?php

namespace Tests\Unit\App\Service\Expansion;

use App\Models\Affix;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Service\Expansion\ExpansionSeason;
use App\Service\Expansion\ExpansionServiceInterface;
use App\Service\Season\SeasonAffixGroupServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Expansion')]
#[Group('ExpansionSeason')]
final class ExpansionSeasonTest extends PublicTestCase
{
    #[Test]
    #[Group(Tier::FULL)]
    public function construct_givenCurrentSeasonWithTormentedAffix_returnsOnlyTormented(): void
    {
        // Arrange
        $season = new Season()->forceFill(['seasonal_affix_id' => Affix::ALL[Affix::AFFIX_TORMENTED]]);

        // Act
        $expansionSeason = $this->createExpansionSeason($season);

        // Assert
        $this->assertSame($season, $expansionSeason->getSeason());
        $this->assertTrue($expansionSeason->isTormented());
        $this->assertFalse($expansionSeason->isAwakened());
        $this->assertFalse($expansionSeason->isInfernal());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function construct_givenCurrentSeasonWithInfernalAffix_returnsOnlyInfernal(): void
    {
        // Arrange
        $season = new Season()->forceFill(['seasonal_affix_id' => Affix::ALL[Affix::AFFIX_INFERNAL]]);

        // Act
        $expansionSeason = $this->createExpansionSeason($season);

        // Assert
        $this->assertTrue($expansionSeason->isInfernal());
        $this->assertFalse($expansionSeason->isAwakened());
        $this->assertFalse($expansionSeason->isTormented());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function construct_givenCurrentSeason_returnsTheSeasonsFeaturedAffixes(): void
    {
        // Arrange
        $season          = new Season()->forceFill(['seasonal_affix_id' => null]);
        $featuredAffixes = collect([new Affix()->forceFill(['id' => 1])]);

        $seasonAffixGroupService = $this->createMockPublic(SeasonAffixGroupServiceInterface::class);
        $seasonAffixGroupService->expects($this->once())
            ->method('getFeaturedAffixes')
            ->with($season)
            ->willReturn($featuredAffixes);

        // Act
        $expansionSeason = $this->createExpansionSeason($season, $seasonAffixGroupService);

        // Assert
        $this->assertSame($featuredAffixes, $expansionSeason->getAffixGroups()->getFeaturedAffixes());
    }

    #[Test]
    public function construct_givenNoCurrentSeason_returnsNoSeasonalAffixAndNoSeasonAffixes(): void
    {
        // Arrange
        $currentAffixGroup = new AffixGroup()->forceFill(['id' => 1]);

        $seasonAffixGroupService = $this->createMockPublic(SeasonAffixGroupServiceInterface::class);
        $seasonAffixGroupService->expects($this->never())->method('getFeaturedAffixes');

        // Act
        $expansionSeason = $this->createExpansionSeason(null, $seasonAffixGroupService, $currentAffixGroup);

        // Assert
        $this->assertNull($expansionSeason->getSeason());
        $this->assertFalse($expansionSeason->isAwakened());
        $this->assertFalse($expansionSeason->isTormented());
        $this->assertFalse($expansionSeason->isInfernal());
        $this->assertCount(0, $expansionSeason->getAffixGroups()->getFeaturedAffixes());
        $this->assertCount(0, $expansionSeason->getAffixGroups()->getAllAffixGroups());
        $this->assertSame($currentAffixGroup, $expansionSeason->getAffixGroups()->getCurrentAffixGroup());
    }

    private function createExpansionSeason(
        ?Season                           $season,
        ?SeasonAffixGroupServiceInterface $seasonAffixGroupService = null,
        ?AffixGroup                       $currentAffixGroup = null,
    ): ExpansionSeason {
        $expansionService = $this->createStubPublic(ExpansionServiceInterface::class);
        $expansionService->method('getCurrentSeason')->willReturn($season);
        $expansionService->method('getCurrentAffixGroup')->willReturn($currentAffixGroup);

        if ($seasonAffixGroupService === null) {
            $seasonAffixGroupService = $this->createStubPublic(SeasonAffixGroupServiceInterface::class);
            $seasonAffixGroupService->method('getFeaturedAffixes')->willReturn(collect());
        }

        return new ExpansionSeason($expansionService, $seasonAffixGroupService, new Expansion(), new GameServerRegion());
    }
}
