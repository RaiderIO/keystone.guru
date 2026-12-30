<?php

namespace Tests\Feature\App\Repository;

use App\Models\SeasonDungeon;
use App\Repositories\Database\SeasonDungeonRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('SeasonDungeonRepository')]
#[Group(Tier::FULL)]
final class SeasonDungeonRepositoryTest extends PublicTestCase
{
    #[Test]
    public function getAllOrderedById_givenSeededSeasonDungeons_returnsEveryOneByIdWithoutRelations(): void
    {
        // Act
        $result = new SeasonDungeonRepository()->getAllOrderedById();

        // Assert
        $this->assertNotEmpty($result);
        $this->assertSame(SeasonDungeon::query()->pluck('id')->sort()->values()->all(), $result->pluck('id')->all());
        $this->assertSame([], $result->firstOrFail()->getRelations());
    }
}
