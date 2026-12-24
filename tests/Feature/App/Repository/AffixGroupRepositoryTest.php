<?php

namespace Tests\Feature\App\Repository;

use App\Models\AffixGroup\AffixGroup;
use App\Repositories\Interfaces\AffixGroup\AffixGroupRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesSeason;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('AffixGroupRepository')]
#[Group(Tier::FULL)]
final class AffixGroupRepositoryTest extends PublicTestCase
{
    use CreatesSeason;

    #[Test]
    public function getBySeasonId_givenSeasonWithAffixGroups_returnsOnlyThatSeasonsAffixGroups(): void
    {
        // Arrange
        $season        = $this->createSeason();
        $otherSeason   = $this->createSeason();
        $inSeasonA     = AffixGroup::create(['season_id' => $season->id, 'expansion_id' => $season->expansion_id, 'seasonal_index' => 0, 'confirmed' => true]);
        $inSeasonB     = AffixGroup::create(['season_id' => $season->id, 'expansion_id' => $season->expansion_id, 'seasonal_index' => 1, 'confirmed' => true]);
        $inOtherSeason = AffixGroup::create(['season_id' => $otherSeason->id, 'expansion_id' => $otherSeason->expansion_id, 'seasonal_index' => 0, 'confirmed' => true]);

        try {
            // Act
            $result = app(AffixGroupRepositoryInterface::class)->getBySeasonId($season->id);

            // Assert
            $this->assertEqualsCanonicalizing([$inSeasonA->id, $inSeasonB->id], $result->pluck('id')->all());
            $this->assertNotContains($inOtherSeason->id, $result->pluck('id')->all());
        } finally {
            AffixGroup::query()->whereIn('id', [$inSeasonA->id, $inSeasonB->id, $inOtherSeason->id])->delete();
        }
    }

    #[Test]
    public function getBySeasonId_givenSeasonWithoutAffixGroups_returnsEmptyCollection(): void
    {
        // Arrange
        $season        = $this->createSeason();
        $otherSeason   = $this->createSeason();
        $inOtherSeason = AffixGroup::create(['season_id' => $otherSeason->id, 'expansion_id' => $otherSeason->expansion_id, 'seasonal_index' => 0, 'confirmed' => true]);

        try {
            // Act
            $result = app(AffixGroupRepositoryInterface::class)->getBySeasonId($season->id);

            // Assert
            $this->assertCount(0, $result);
        } finally {
            AffixGroup::query()->whereKey($inOtherSeason->id)->delete();
        }
    }
}
