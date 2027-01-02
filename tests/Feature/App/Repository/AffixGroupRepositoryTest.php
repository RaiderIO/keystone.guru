<?php

namespace Tests\Feature\App\Repository;

use App\Models\AffixGroup\AffixGroup;
use App\Models\AffixGroup\AffixGroupCoupling;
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

    #[Test]
    public function getAllWithAffixGroupCouplings_givenAffixGroupWithCouplings_returnsItWithTheCouplingsInIdOrderInsteadOfAffixes(): void
    {
        // Arrange
        $season     = $this->createSeason();
        $affixGroup = AffixGroup::create(['season_id' => $season->id, 'expansion_id' => $season->expansion_id, 'seasonal_index' => 0, 'confirmed' => true]);

        try {
            $first  = AffixGroupCoupling::create(['affix_group_id' => $affixGroup->id, 'affix_id' => 3, 'key_level' => 10]);
            $second = AffixGroupCoupling::create(['affix_group_id' => $affixGroup->id, 'affix_id' => 1, 'key_level' => 2]);

            // Act
            $result = app(AffixGroupRepositoryInterface::class)->getAllWithAffixGroupCouplings();

            // Assert
            $this->assertSame(AffixGroup::query()->pluck('id')->sort()->values()->all(), $result->pluck('id')->all());
            $created = $result->firstOrFail('id', $affixGroup->id);
            $this->assertFalse($created->relationLoaded('affixes'));
            $this->assertTrue($created->relationLoaded('affixGroupCouplings'));
            $this->assertSame([$first->id, $second->id], $created->affixGroupCouplings->pluck('id')->all());
        } finally {
            AffixGroupCoupling::query()->where('affix_group_id', $affixGroup->id)->delete();
            AffixGroup::query()->whereKey($affixGroup->id)->delete();
        }
    }
}
