<?php

namespace Tests\Feature\App\Repository;

use App\Models\Dungeon;
use App\Models\DungeonStart;
use App\Repositories\Interfaces\DungeonStartRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonStartRepository')]
#[Group(Tier::FULL)]
final class DungeonStartRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function getByMappingVersionWithFloor_givenRowsInTwoMappingVersions_returnsThoseOfTheGivenOneOrderedByIdWithFloor(): void
    {
        // Arrange
        $dungeon = $this->createDungeon();
        $first   = $this->dungeonStart($dungeon);
        $second  = $this->dungeonStart($dungeon);
        $this->dungeonStart($this->createDungeon());

        // Act
        $result = app(DungeonStartRepositoryInterface::class)->getByMappingVersionWithFloor($dungeon->mappingVersions()->firstOrFail());

        // Assert
        $this->assertSame([$first->id, $second->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('floor'));
    }

    private function dungeonStart(Dungeon $dungeon): DungeonStart
    {
        return DungeonStart::create([
            'mapping_version_id' => $dungeon->mappingVersions()->firstOrFail()->id,
            'floor_id'           => $dungeon->floors()->firstOrFail()->id,
            'lat'                => -100,
            'lng'                => 100,
        ]);
    }
}
