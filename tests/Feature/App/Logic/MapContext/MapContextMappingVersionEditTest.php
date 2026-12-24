<?php

namespace Tests\Feature\App\Logic\MapContext;

use App\Logic\MapContext\Map\MapContextMappingVersionEdit;
use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\FacadeNotConfiguredException;
use App\Models\Dungeon;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MapObjectFaction;
use App\Models\Mapping\MappingVersion;
use App\Service\Cache\CacheServiceInterface;
use App\Service\MapContext\MapContextServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MapContext')]
#[Group(Tier::FULL)]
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
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, MapFacadeStyle::Facade)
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
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, MapFacadeStyle::SplitFloors)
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
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, MapFacadeStyle::Facade)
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
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, MapFacadeStyle::Facade)
            ->toArray()['floors'];

        // Assert
        $floorIds = array_column($floors, 'id');
        sort($floorIds);
        $this->assertSame($expectedIds, $floorIds);
    }

    #[Test]
    public function getEnemies_givenADungeonMdtKnows_returnsMdtsEnemiesLinkedToOurs(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findMdtDungeon(facadeEnabled: false);

        // Act
        $enemies = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion)
            ->getEnemies();

        // Assert
        self::assertNotNull($enemies);
        /** @var array<int, array<string, mixed>> $enemiesMdt */
        $enemiesMdt = $enemies['enemiesMdt'];
        $mdtEnemies = collect($enemiesMdt);
        $this->assertNotEmpty($mdtEnemies);
        $this->assertTrue($mdtEnemies->every(static fn(array $mdtEnemy): bool => $mdtEnemy['is_mdt'] === true));
        $this->assertNotEmpty($mdtEnemies->pluck('enemy_id')->intersect(array_column($enemies['enemies'], 'id')));
    }

    #[Test]
    public function getEnemies_givenFacadeStyleOnAFacadeEnabledMappingVersion_returnsMdtsEnemiesOnTheFacadeFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findMdtDungeon(facadeEnabled: true);
        $facadeFloor                = $dungeon->floors->firstWhere('facade', true);
        self::assertNotNull($facadeFloor);

        // Act
        $enemies = app(MapContextServiceInterface::class)
            ->createMapContextMappingVersionEdit($dungeon, $mappingVersion, MapFacadeStyle::Facade)
            ->getEnemies();

        // Assert
        self::assertNotNull($enemies);
        $this->assertSame([$facadeFloor->id], array_values(array_unique(array_column($enemies['enemiesMdt'], 'floor_id'))));
    }

    #[Test]
    public function getEnemies_givenAnIncompleteFacadeSetup_returnsOurEnemiesWithoutMdts(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findMdtDungeon(facadeEnabled: true);
        $cacheService               = $this->createStub(CacheServiceInterface::class);
        $cacheService->method('remember')->willThrowException(new FacadeNotConfiguredException());

        // Act
        $enemies = $this->app->make(MapContextMappingVersionEdit::class, [
            'cacheService'   => $cacheService,
            'dungeon'        => $dungeon,
            'mappingVersion' => $mappingVersion,
            'mapFacadeStyle' => MapFacadeStyle::SplitFloors,
        ])->getEnemies();

        // Assert
        self::assertNotNull($enemies);
        $this->assertNotEmpty($enemies['enemies']);
        $this->assertSame([], $enemies['enemiesMdt']);
    }

    /**
     * @return array{Dungeon, MappingVersion}
     */
    private function findMdtDungeon(bool $facadeEnabled): array
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled: $facadeEnabled,
            minEnemies:    1,
            resolve:       static fn(Dungeon $dungeon, MappingVersion $mappingVersion): ?bool => Conversion::hasMDTDungeonName($dungeon->key) &&
                (!$mappingVersion->facade_enabled || $mappingVersion->floorUnions()->exists()) &&
                $mappingVersion->enemies()->whereNotNull('mdt_id')->exists() ?: null,
        );

        return [$dungeon, $mappingVersion];
    }
}
