<?php

namespace Tests\Feature\App\Repository;

use App\Models\DungeonFloorSwitchMarker;
use App\Repositories\Database\DungeonFloorSwitchMarkerRepository;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonFloorSwitchMarkerRepository')]
#[Group(Tier::FULL)]
final class DungeonFloorSwitchMarkerRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private DungeonFloorSwitchMarkerRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new DungeonFloorSwitchMarkerRepository();
    }

    #[Test]
    public function getLocationsOnFloor_givenMarkersElsewhere_returnsOnlyTheLocationOfTheMarkerThere(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $otherDungeon   = $this->createDungeon();
        $floor          = $dungeon->floors()->firstOrFail();
        $otherFloor     = $otherDungeon->floors()->firstOrFail();
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        $marker         = $this->createMarker($mappingVersion->id, $floor->id);
        $this->createMarker($mappingVersion->id, $otherFloor->id);
        $this->createMarker($otherDungeon->mappingVersions()->firstOrFail()->id, $floor->id);

        // Act
        $result = $this->repository->getLocationsOnFloor($mappingVersion->id, $floor->id);

        // Assert
        $this->assertSame([$marker->id], $result->pluck('id')->all());
        $this->assertSame(['id', 'lat', 'lng'], array_keys($result->firstOrFail()->getAttributes()));
    }

    #[Test]
    public function getByMappingVersionWithFloor_givenMarkersInTwoMappingVersions_returnsThoseOfTheGivenOneOrderedByIdWithFloor(): void
    {
        // Arrange
        $dungeon        = $this->createDungeon();
        $otherDungeon   = $this->createDungeon();
        $floor          = $dungeon->floors()->firstOrFail();
        $mappingVersion = $dungeon->mappingVersions()->firstOrFail();
        $first          = $this->createMarker($mappingVersion->id, $floor->id);
        $second         = $this->createMarker($mappingVersion->id, $floor->id);
        $this->createMarker($otherDungeon->mappingVersions()->firstOrFail()->id, $floor->id);

        // Act
        $result = $this->repository->getByMappingVersionWithFloor($mappingVersion);

        // Assert
        $this->assertSame([$first->id, $second->id], $result->pluck('id')->all());
        $this->assertTrue($result->firstOrFail()->relationLoaded('floor'));
    }

    private function createMarker(int $mappingVersionId, int $floorId): DungeonFloorSwitchMarker
    {
        return DungeonFloorSwitchMarker::create([
            'mapping_version_id' => $mappingVersionId,
            'floor_id'           => $floorId,
            'source_floor_id'    => $floorId,
            'target_floor_id'    => $floorId,
            'direction'          => null,
            'hidden_in_facade'   => false,
            'lat'                => -100,
            'lng'                => 200,
        ]);
    }
}
