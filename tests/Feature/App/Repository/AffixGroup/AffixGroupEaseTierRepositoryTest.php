<?php

namespace Tests\Feature\App\Repository\AffixGroup;

use App\Models\AffixGroup\AffixGroupEaseTier;
use App\Models\AffixGroup\AffixGroupEaseTierPull;
use App\Repositories\Database\AffixGroup\AffixGroupEaseTierRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('AffixGroupEaseTierRepository')]
#[Group(Tier::FULL)]
final class AffixGroupEaseTierRepositoryTest extends PublicTestCase
{
    private AffixGroupEaseTierRepository $repository;

    private AffixGroupEaseTierPull $pull;

    private AffixGroupEaseTierPull $otherPull;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new AffixGroupEaseTierRepository();
        $this->pull       = $this->createPull();
        $this->otherPull  = $this->createPull();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $pullIds = [$this->pull->id, $this->otherPull->id];
            AffixGroupEaseTier::query()->whereIn('affix_group_ease_tier_pull_id', $pullIds)->delete();
            AffixGroupEaseTierPull::query()->whereKey($pullIds)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function findInPull_givenTiersOfOtherPullsAffixGroupsAndDungeons_returnsTheOneThatMatchesAll(): void
    {
        // Arrange
        $this->createTier($this->otherPull, 2, 2);
        $this->createTier($this->pull, 1, 2);
        $this->createTier($this->pull, 2, 1);
        $expected = $this->createTier($this->pull, 2, 2);

        // Act
        $result = $this->repository->findInPull($this->pull, 2, 2);

        // Assert
        $this->assertSame($expected->id, $result?->id);
    }

    #[Test]
    public function getInPullByAffixGroupIds_givenTiersOfOtherPullsAndAffixGroups_returnsOnlyTheRequestedOnes(): void
    {
        // Arrange
        $this->createTier($this->otherPull, 1, 1);
        $this->createTier($this->pull, 3, 1);
        $first  = $this->createTier($this->pull, 1, 1);
        $second = $this->createTier($this->pull, 2, 1);

        // Act
        $result = $this->repository->getInPullByAffixGroupIds($this->pull, [1, 2]);

        // Assert
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $result->pluck('id')->all());
    }

    #[Test]
    public function getInPullByAffixGroupIds_givenNoAffixGroupIds_returnsNothing(): void
    {
        // Arrange
        $this->createTier($this->pull, 1, 1);

        // Act
        $result = $this->repository->getInPullByAffixGroupIds($this->pull, []);

        // Assert
        $this->assertSame([], $result->all());
    }

    private function createPull(): AffixGroupEaseTierPull
    {
        return AffixGroupEaseTierPull::create([
            'affix_group_id'  => 1,
            'tiers_hash'      => 'affix-group-ease-tier-repository-test',
            'last_updated_at' => now(),
        ]);
    }

    private function createTier(AffixGroupEaseTierPull $pull, int $affixGroupId, int $dungeonId): AffixGroupEaseTier
    {
        return AffixGroupEaseTier::create([
            'affix_group_ease_tier_pull_id' => $pull->id,
            'affix_group_id'                => $affixGroupId,
            'dungeon_id'                    => $dungeonId,
            'tier'                          => 'S',
        ]);
    }
}
