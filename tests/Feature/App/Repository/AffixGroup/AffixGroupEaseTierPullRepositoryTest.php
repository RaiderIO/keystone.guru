<?php

namespace Tests\Feature\App\Repository\AffixGroup;

use App\Models\AffixGroup\AffixGroupEaseTierPull;
use App\Repositories\Database\AffixGroup\AffixGroupEaseTierPullRepository;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('AffixGroupEaseTierPullRepository')]
#[Group(Tier::FULL)]
final class AffixGroupEaseTierPullRepositoryTest extends PublicTestCase
{
    private AffixGroupEaseTierPullRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new AffixGroupEaseTierPullRepository();
    }

    #[Test]
    public function findLatest_givenAnOlderPullInsertedLast_returnsThePullCreatedLast(): void
    {
        // Arrange
        $latest = $this->createPull(Carbon::now()->addDays(2));
        $older  = $this->createPull(Carbon::now()->addDay());

        try {
            // Act
            $result = $this->repository->findLatest();

            // Assert
            $this->assertSame($latest->id, $result?->id);
        } finally {
            AffixGroupEaseTierPull::query()->whereKey([$latest->id, $older->id])->delete();
        }
    }

    private function createPull(Carbon $createdAt): AffixGroupEaseTierPull
    {
        return AffixGroupEaseTierPull::forceCreate([
            'affix_group_id'  => 1,
            'tiers_hash'      => 'affix-group-ease-tier-pull-repository-test',
            'last_updated_at' => $createdAt,
            'created_at'      => $createdAt,
            'updated_at'      => $createdAt,
        ]);
    }
}
