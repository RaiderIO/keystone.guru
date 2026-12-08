<?php

namespace Tests\Feature\App\Logic\MapContext;

use App\Models\Dungeon;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\MapContext\MapContextServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

#[Group('MapContext')]
final class MapContextMappingVersionEditTest extends PublicTestCase
{
    use CreatesDungeon;
    use ProvidesDungeon;

    #[Test]
    public function toArray_givenMappingVersionEditContext_returnsFactionKeyInsteadOfTranslatedName(): void
    {
        // Arrange
        $mappingVersion = MappingVersion::query()->firstOrFail();
        $dungeon        = Dungeon::query()->findOrFail($mappingVersion->dungeon_id);

        // Act
        $context = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion)
            ->toArray();

        // Assert
        $this->assertSame(MapObjectFaction::Any->value, $context['faction']);
    }

    #[Test]
    public function toArray_givenMappingVersionEditContext_listsEveryDungeonForTheTargetDungeonSelect(): void
    {
        // Arrange
        $mappingVersion = MappingVersion::query()->firstOrFail();
        $dungeon        = Dungeon::query()->findOrFail($mappingVersion->dungeon_id);
        /** @var Dungeon $otherDungeon */
        $otherDungeon = Dungeon::query()->whereKeyNot($dungeon->id)->firstOrFail();

        // Act
        /** @var array<int, array{id: int, name: string}> $dungeonSelectValues */
        $dungeonSelectValues = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion)
            ->toArray()['dungeonSelectValues'];
        $dungeonSelectValues = collect($dungeonSelectValues);

        // Assert
        $this->assertSame(Dungeon::query()->count(), $dungeonSelectValues->count());
        $this->assertContains(['id' => $otherDungeon->id, 'name' => $otherDungeon->name], $dungeonSelectValues->all());
        $this->assertContains(['id' => $dungeon->id, 'name' => $dungeon->name], $dungeonSelectValues->all());
    }

    #[Test]
    public function toArray_givenAnInactiveDungeon_listsItForTheTargetDungeonSelect(): void
    {
        // Arrange
        $mappingVersion  = MappingVersion::query()->firstOrFail();
        $dungeon         = Dungeon::query()->findOrFail($mappingVersion->dungeon_id);
        $inactiveDungeon = $this->createDungeon(['active' => false], withMappingVersion: false);

        // Act
        /** @var array<int, array{id: int, name: string}> $dungeonSelectValues */
        $dungeonSelectValues = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion)
            ->toArray()['dungeonSelectValues'];

        // Assert
        $this->assertContains(['id' => $inactiveDungeon->id, 'name' => $inactiveDungeon->name], $dungeonSelectValues);
    }

    #[Test]
    public function getVisibleFloors_givenFacadeStyleOnFacadeEnabledMappingVersion_returnsOnlyTheFacadeFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        $facadeFloor                = $dungeon->floors->firstWhere('facade', true);
        self::assertNotNull($facadeFloor);

        // Act
        $visibleFloors = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, User::MAP_FACADE_STYLE_FACADE)
            ->getVisibleFloors();

        // Assert
        $this->assertSame([$facadeFloor->id], array_column($visibleFloors, 'id'));
    }

    #[Test]
    public function getVisibleFloors_givenSplitFloorsOnFacadeEnabledMappingVersion_returnsEveryFloorButTheFacade(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        $expectedIds                = $dungeon->floors->where('facade', false)->pluck('id')->sort()->values()->all();
        self::assertNotEmpty($expectedIds);

        // Act
        $visibleFloors = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, User::MAP_FACADE_STYLE_SPLIT_FLOORS)
            ->getVisibleFloors();

        // Assert
        $visibleFloorIds = array_column($visibleFloors, 'id');
        sort($visibleFloorIds);
        $this->assertSame($expectedIds, $visibleFloorIds);
    }

    #[Test]
    public function getVisibleFloors_givenFacadeStyleOnMappingVersionWithoutFacade_returnsEveryFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false);
        $expectedIds                = $dungeon->floors->pluck('id')->sort()->values()->all();

        // Act
        $visibleFloors = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, User::MAP_FACADE_STYLE_FACADE)
            ->getVisibleFloors();

        // Assert
        $visibleFloorIds = array_column($visibleFloors, 'id');
        sort($visibleFloorIds);
        $this->assertSame($expectedIds, $visibleFloorIds);
    }

    #[Test]
    public function toArray_givenFacadeStyle_listsEveryFloorOfTheDungeon(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        $expectedIds                = $dungeon->floors->pluck('id')->sort()->values()->all();

        // Act
        /** @var array<int, array{id: int}> $floors */
        $floors = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, User::MAP_FACADE_STYLE_FACADE)
            ->toArray()['floors'];

        // Assert
        $floorIds = array_column($floors, 'id');
        sort($floorIds);
        $this->assertSame($expectedIds, $floorIds);
    }
}
