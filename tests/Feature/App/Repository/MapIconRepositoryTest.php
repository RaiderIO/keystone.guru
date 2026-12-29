<?php

namespace Tests\Feature\App\Repository;

use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Repositories\Database\MapIconRepository;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MapIconRepository')]
#[Group(Tier::FULL)]
final class MapIconRepositoryTest extends PublicTestCase
{
    use CreatesDungeon;

    private const int MAP_ICON_TYPE_ID = MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_BRUTAL];

    private const int OTHER_MAP_ICON_TYPE_ID = MapIconType::ALL[MapIconType::MAP_ICON_TYPE_AWAKENED_OBELISK_CURSED];

    private MapIconRepository $repository;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = new MapIconRepository();
    }

    #[Test]
    public function findByTypeOnFloorsOrFail_givenIconsThatDoNotMatch_returnsTheOneThatDoes(): void
    {
        // Arrange - each of the first three misses on exactly one of the conditions
        $otherFloorId     = $this->createDungeon()->floors()->firstOrFail()->id;
        $dungeon          = $this->createDungeon();
        $mappingVersionId = $dungeon->mappingVersions()->firstOrFail()->id;
        $floorId          = $dungeon->floors()->firstOrFail()->id;

        $this->createMapIcon($mappingVersionId, $floorId, self::OTHER_MAP_ICON_TYPE_ID, 2);
        $this->createMapIcon($mappingVersionId, $otherFloorId, self::MAP_ICON_TYPE_ID, 2);
        $this->createMapIcon($mappingVersionId, $floorId, self::MAP_ICON_TYPE_ID, 1);
        $expected = $this->createMapIcon($mappingVersionId, $floorId, self::MAP_ICON_TYPE_ID, 2);

        // Act
        $result = $this->repository->findByTypeOnFloorsOrFail(self::MAP_ICON_TYPE_ID, collect([$floorId]), 2);

        // Assert
        $this->assertSame($expected->id, $result->id);
    }

    #[Test]
    public function findByTypeOnFloorsOrFail_givenIconWithoutSeasonalIndex_returnsIt(): void
    {
        // Arrange
        $dungeon  = $this->createDungeon();
        $floorId  = $dungeon->floors()->firstOrFail()->id;
        $expected = $this->createMapIcon($dungeon->mappingVersions()->firstOrFail()->id, $floorId, self::MAP_ICON_TYPE_ID, null);

        // Act
        try {
            $resultId = $this->repository->findByTypeOnFloorsOrFail(self::MAP_ICON_TYPE_ID, collect([$floorId]), 2)->id;
        } catch (ModelNotFoundException) {
            $resultId = null;
        }

        // Assert
        $this->assertSame($expected->id, $resultId);
    }

    #[Test]
    public function deleteByTypes_givenIconsOfOtherTypesAndMappingVersions_deletesOnlyTheMatchingOnes(): void
    {
        // Arrange
        $dungeon               = $this->createDungeon();
        $mappingVersion        = $dungeon->mappingVersions()->firstOrFail();
        $floorId               = $dungeon->floors()->firstOrFail()->id;
        $otherMappingVersionId = $this->createDungeon()->mappingVersions()->firstOrFail()->id;

        $deleted             = $this->createMapIcon($mappingVersion->id, $floorId, self::MAP_ICON_TYPE_ID, null);
        $otherType           = $this->createMapIcon($mappingVersion->id, $floorId, self::OTHER_MAP_ICON_TYPE_ID, null);
        $otherMappingVersion = $this->createMapIcon($otherMappingVersionId, $floorId, self::MAP_ICON_TYPE_ID, null);

        // Act
        $result = $this->repository->deleteByTypes($mappingVersion, [self::MAP_ICON_TYPE_ID]);

        // Assert
        $this->assertSame(1, $result);
        $this->assertEqualsCanonicalizing(
            [$otherType->id, $otherMappingVersion->id],
            MapIcon::query()->whereKey([$deleted->id, $otherType->id, $otherMappingVersion->id])->pluck('id')->all(),
        );
    }

    /**
     * Deleted together with the mapping version, when the created dungeon is.
     */
    private function createMapIcon(int $mappingVersionId, int $floorId, int $mapIconTypeId, ?int $seasonalIndex): MapIcon
    {
        return MapIcon::factory()->create([
            'mapping_version_id' => $mappingVersionId,
            'dungeon_route_id'   => null,
            'floor_id'           => $floorId,
            'map_icon_type_id'   => $mapIconTypeId,
            'seasonal_index'     => $seasonalIndex,
        ]);
    }
}
