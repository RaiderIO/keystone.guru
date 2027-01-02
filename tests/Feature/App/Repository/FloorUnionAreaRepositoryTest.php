<?php

namespace Tests\Feature\App\Repository;

use App\Models\Floor\FloorUnionArea;
use App\Repositories\Database\Floor\FloorUnionAreaRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('FloorUnionAreaRepository')]
#[Group(Tier::FULL)]
final class FloorUnionAreaRepositoryTest extends PublicTestCase
{
    private const int FLOOR_UNION_ID = -65890001;

    private const int OTHER_FLOOR_UNION_ID = -65890002;

    #[Test]
    public function deleteByFloorUnionId_givenAreasOfTwoFloorUnions_deletesOnlyThoseOfTheGivenOne(): void
    {
        // Arrange
        try {
            $this->createFloorUnionArea(self::FLOOR_UNION_ID);
            $this->createFloorUnionArea(self::FLOOR_UNION_ID);
            $otherArea = $this->createFloorUnionArea(self::OTHER_FLOOR_UNION_ID);

            // Act
            $deleted = new FloorUnionAreaRepository()->deleteByFloorUnionId(self::FLOOR_UNION_ID);

            // Assert
            $this->assertSame(2, $deleted);
            $this->assertSame(
                [$otherArea->id],
                FloorUnionArea::query()->whereIn('floor_union_id', [self::FLOOR_UNION_ID, self::OTHER_FLOOR_UNION_ID])->pluck('id')->all(),
            );
        } finally {
            FloorUnionArea::query()->whereIn('floor_union_id', [self::FLOOR_UNION_ID, self::OTHER_FLOOR_UNION_ID])->delete();
        }
    }

    private function createFloorUnionArea(int $floorUnionId): FloorUnionArea
    {
        return FloorUnionArea::create([
            'mapping_version_id' => -65890001,
            'floor_id'           => -65890001,
            'floor_union_id'     => $floorUnionId,
            'vertices_json'      => '[]',
        ]);
    }
}
