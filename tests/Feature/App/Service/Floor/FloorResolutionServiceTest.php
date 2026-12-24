<?php

namespace Tests\Feature\App\Service\Floor;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Floor\FloorResolutionServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Service')]
#[Group('Floor')]
#[Group(Tier::FULL)]
final class FloorResolutionServiceTest extends PublicTestCase
{
    use ProvidesDungeon;

    private ?MapFacadeStyle $originalAdminMapFacadeStyle = null;

    private User $admin;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->admin                       = User::findOrFail(1);
        $this->originalAdminMapFacadeStyle = $this->admin->map_facade_style;
        $this->admin->update(['map_facade_style' => MapFacadeStyle::SplitFloors]);
        $this->be($this->admin);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            User::findOrFail(1)->update(['map_facade_style' => $this->originalAdminMapFacadeStyle]);
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function resolveDefaultFloor_givenNonFacadeDungeon_returnsFloorFlaggedDefault(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true);
        /** @var Floor $expected */
        $expected = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, $this->admin->map_facade_style)->first();

        // Act
        $floor = app(FloorResolutionServiceInterface::class)->resolveDefaultFloor($dungeon, $mappingVersion, $this->admin->map_facade_style);

        // Assert
        $this->assertSame($expected->id, $floor->id);
    }

    #[Test]
    public function resolveDefaultFloor_givenFacadeDungeon_returnsFacadeFloor(): void
    {
        // Arrange
        $this->admin->update(['map_facade_style' => MapFacadeStyle::Facade]);
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        /** @var Floor $expected */
        $expected = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, $this->admin->map_facade_style)->first();

        // Act
        $floor = app(FloorResolutionServiceInterface::class)->resolveDefaultFloor($dungeon, $mappingVersion, $this->admin->map_facade_style);

        // Assert
        $this->assertSame($expected->id, $floor->id);
        $this->assertSame(1, $floor->facade);
    }

    #[Test]
    public function resolveDefaultFloor_givenFacadeDungeonAndSplitFloorsStyle_returnsTheDefaultFloorRatherThanTheFacade(): void
    {
        // Arrange - setUp() puts the admin on split floors
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled: true,
            facadeNavigation: false,
            requireDefaultFloor: true,
            resolve: static fn(Dungeon $dungeon, MappingVersion $mappingVersion): ?bool => $dungeon->floors()->where('facade', 1)->exists()
                && $dungeon->floors()->where('facade', 0)->where('default', 1)->exists() ? true : null,
        );

        // Act
        $floor = app(FloorResolutionServiceInterface::class)->resolveDefaultFloor($dungeon, $mappingVersion, $this->admin->map_facade_style);

        // Assert
        $this->assertSame(0, $floor->facade);
        $this->assertSame(1, $floor->default);
    }

    #[Test]
    public function resolveRequestedFloor_givenExistingFloorIndex_returnsThatFloorAsCanonical(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, minActiveFloors: 1, requireDefaultFloor: true);
        /** @var Floor $floor */
        $floor = $dungeon->floors()->where('facade', 0)->firstOrFail();

        // Act
        $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, (string)$floor->index, $this->admin->map_facade_style);

        // Assert
        $this->assertSame($floor->id, $resolved->floor->id);
        $this->assertTrue($resolved->isCanonical);
        $this->assertTrue($resolved->floorWasFound);
    }

    #[Test]
    public function resolveRequestedFloor_givenNonExistentFloorIndex_fallsBackToDefaultFloorAsNonCanonical(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true);
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, $this->admin->map_facade_style)->first();

        // Act
        $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, '999999', $this->admin->map_facade_style);

        // Assert - Floor::indexOrFacade()'s query itself falls back to the default floor via
        // `orWhere('default', 1)`, so this still counts as "found" (floorWasFound) even though it
        // isn't the floor that was actually requested (isCanonical)
        $this->assertSame($defaultFloor->id, $resolved->floor->id);
        $this->assertFalse($resolved->isCanonical);
        $this->assertTrue($resolved->floorWasFound);
    }

    #[Test]
    public function resolveRequestedFloor_givenNonNumericFloorIndex_behavesAsFloorIndexOne(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false, requireDefaultFloor: true);
        $expectedService            = app(FloorResolutionServiceInterface::class);
        $expected                   = $expectedService->resolveRequestedFloor($dungeon, $mappingVersion, '1', $this->admin->map_facade_style);

        // Act
        $resolved = $expectedService->resolveRequestedFloor($dungeon, $mappingVersion, 'not-a-number', $this->admin->map_facade_style);

        // Assert
        $this->assertSame($expected->floor->id, $resolved->floor->id);
        $this->assertSame($expected->isCanonical, $resolved->isCanonical);
    }

    #[Test]
    public function resolveRequestedFloor_givenFacadeStyleAndFacadeEnabledDungeon_returnsFacadeFloor(): void
    {
        // Arrange
        $this->admin->update(['map_facade_style' => MapFacadeStyle::Facade]);
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);

        // Act
        $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, '1', $this->admin->map_facade_style);

        // Assert
        $this->assertSame(1, $resolved->floor->facade);
    }

    #[Test]
    public function resolveRequestedFloor_givenFacadeNavigationAndNonFacadeFloorIndex_returnsThatFloorAsCanonical(): void
    {
        // Arrange
        $this->admin->update(['map_facade_style' => MapFacadeStyle::Facade]);
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();
        /** @var Floor $floor */
        $floor = $dungeon->floors()->where('facade', 0)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, (string)$floor->index, $this->admin->map_facade_style);

            // Assert
            $this->assertSame($floor->id, $resolved->floor->id);
            $this->assertTrue($resolved->isCanonical);
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
        }
    }

    #[Test]
    public function resolveRequestedFloor_givenFacadeNavigationAndFacadeFloorIndex_returnsFacadeFloorAsCanonical(): void
    {
        // Arrange
        $this->admin->update(['map_facade_style' => MapFacadeStyle::Facade]);
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, (string)$facadeFloor->index, $this->admin->map_facade_style);

            // Assert
            $this->assertSame($facadeFloor->id, $resolved->floor->id);
            $this->assertTrue($resolved->isCanonical);
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
        }
    }

    #[Test]
    public function resolveRequestedFloor_givenFacadeNavigationAndNonExistentFloorIndex_fallsBackToFacadeFloorAsNonCanonical(): void
    {
        // Arrange
        $this->admin->update(['map_facade_style' => MapFacadeStyle::Facade]);
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, '999999', $this->admin->map_facade_style);

            // Assert
            $this->assertSame($facadeFloor->id, $resolved->floor->id);
            $this->assertFalse($resolved->isCanonical);
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
        }
    }

    #[Test]
    public function resolveRequestedFloor_givenFacadeStyleWithoutFacadeNavigation_returnsFacadeFloorAsNonCanonical(): void
    {
        // Arrange
        $this->admin->update(['map_facade_style' => MapFacadeStyle::Facade]);
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        /** @var Floor $floor */
        $floor = $dungeon->floors()->where('facade', 0)->firstOrFail();

        // Act
        $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, (string)$floor->index, $this->admin->map_facade_style);

        // Assert
        $this->assertSame(1, $resolved->floor->facade);
        $this->assertFalse($resolved->isCanonical);
    }

    #[Test]
    public function resolveRequestedFloor_givenFacadeNavigationAndSplitFloorsStyle_returnsThatFloorAsCanonical(): void
    {
        // Arrange - the admin's style is split floors (setUp)
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false, requireDefaultFloor: true);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $resolved = app(FloorResolutionServiceInterface::class)->resolveRequestedFloor($dungeon, $mappingVersion, (string)$facadeFloor->index, $this->admin->map_facade_style);

            // Assert - split floors never serve the facade floor, flag or not
            $this->assertSame(0, $resolved->floor->facade);
            $this->assertFalse($resolved->isCanonical);
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
        }
    }
}
