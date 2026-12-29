<?php

namespace Tests\Feature\App\Models;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\LazyLoadingViolationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Dungeon')]
#[Group('Floor')]
#[Group(Tier::FULL)]
final class DungeonFloorsForMapFacadeTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function floorsForMapFacade_givenFacadeNavigationRequestedAndEnabled_returnsAllFloors(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $floorIds = $dungeon->floorsForMapFacade($mappingVersion, true, true)->pluck('id')->sort()->values()->all();

            // Assert
            $this->assertSame($dungeon->floors()->pluck('id')->sort()->values()->all(), $floorIds);
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
        }
    }

    #[Test]
    public function floorsForMapFacade_givenFacadeNavigationEnabledButNotRequested_returnsOnlyFacadeFloor(): void
    {
        // Arrange - thumbnails and MDT exports call this without asking for facade navigation
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $floorIds = $dungeon->floorsForMapFacade($mappingVersion, true)->pluck('id')->all();

            // Assert
            $this->assertSame([$facadeFloor->id], $floorIds);
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
        }
    }

    #[Test]
    public function floorsForMapFacade_givenFacadeNavigationRequestedButDisabled_returnsOnlyFacadeFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        // Act
        $floorIds = $dungeon->floorsForMapFacade($mappingVersion, true, true)->pluck('id')->all();

        // Assert
        $this->assertSame([$facadeFloor->id], $floorIds);
    }

    #[Test]
    public function floorsForMapFacade_givenFacadeNavigationAndSplitFloors_returnsOnlyNonFacadeFloors(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true, facadeNavigation: false);
        /** @var Floor $facadeFloor */
        $facadeFloor = $dungeon->floors()->where('facade', 1)->firstOrFail();

        try {
            $facadeFloor->update(['facade_navigation' => 1]);
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $floors = $dungeon->floorsForMapFacade($mappingVersion, false, true)->get();

            // Assert
            $this->assertNotEmpty($floors);
            $this->assertFalse($floors->contains('id', $facadeFloor->id));
        } finally {
            $facadeFloor->update(['facade_navigation' => 0]);
        }
    }

    #[Test]
    #[DataProvider('getActiveFloorsForMapFacade_givenReorderedFloorsAndAnInactiveFloor_returnsTheFloorsOfTheQuery_dataProvider')]
    public function getActiveFloorsForMapFacade_givenReorderedFloorsAndAnInactiveFloor_returnsTheFloorsOfTheQuery(
        bool  $facadeEnabled,
        bool  $facadeNavigation,
        ?bool $useFacade,
        bool  $withFacadeNavigation,
    ): void {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeonWithFourFloors($facadeEnabled);
        $restoreFloors              = $this->reverseDisplayOrderAndDeactivateAFloor($dungeon, $facadeNavigation);

        try {
            $mappingVersion->unsetRelation('dungeon');
            $expected = $dungeon->floorsForMapFacade($mappingVersion, $useFacade, $withFacadeNavigation)->active()->displayOrdered()->pluck('id')->all();
            $dungeon->unsetRelation('floors');
            $mappingVersion->unsetRelation('dungeon');

            // Act
            $floorIds = $dungeon->getActiveFloorsForMapFacade($mappingVersion, $useFacade, $withFacadeNavigation)->pluck('id')->all();

            // Assert
            $this->assertNotEmpty($expected);
            $this->assertSame($expected, $floorIds);
        } finally {
            $restoreFloors();
        }
    }

    /**
     * @return array<string, array{bool, bool, bool|null, bool}>
     */
    public static function getActiveFloorsForMapFacade_givenReorderedFloorsAndAnInactiveFloor_returnsTheFloorsOfTheQuery_dataProvider(): array
    {
        return [
            'facade map, shown as facade'                           => [true, false, true, false],
            'facade map, shown as facade, navigation requested'     => [true, false, true, true],
            'facade map with navigation, navigation requested'      => [true, true, true, true],
            'facade map with navigation, navigation unrequested'    => [true, true, true, false],
            'facade map, shown as split floors'                     => [true, true, false, true],
            'facade map, style left to the mapping version'         => [true, false, null, false],
            'map without facade, shown as facade'                   => [false, false, true, true],
            'map without facade, shown as split floors'             => [false, false, false, false],
            'map without facade, style left to the mapping version' => [false, false, null, true],
        ];
    }

    #[Test]
    public function getDisplayOrderedFloors_givenReorderedFloorsAndAnInactiveFloor_returnsEveryFloorInDisplayOrder(): void
    {
        // Arrange
        [$dungeon]     = $this->findDungeonWithFourFloors(true);
        $restoreFloors = $this->reverseDisplayOrderAndDeactivateAFloor($dungeon, false);

        try {
            $expected = $dungeon->floors()->displayOrdered()->pluck('id')->all();
            $dungeon->unsetRelation('floors');

            // Act
            $floorIds = $dungeon->getDisplayOrderedFloors()->pluck('id')->all();

            // Assert
            $this->assertCount($dungeon->floors()->count(), $floorIds);
            $this->assertNotSame($dungeon->floors()->pluck('id')->all(), $floorIds);
            $this->assertSame($expected, $floorIds);
        } finally {
            $restoreFloors();
        }
    }

    #[Test]
    public function getDisplayOrderedFloors_givenDungeonHydratedInACollection_returnsItsFloors(): void
    {
        // Arrange
        [$picked] = $this->findDungeonWithFourFloors(true);
        /** @var Dungeon $dungeon */
        $dungeon = Dungeon::query()->whereKey($picked->id)->orWhere('id', '!=', $picked->id)->orderByRaw('id = ? desc', [$picked->id])->limit(2)->get()->firstOrFail();

        // Act
        try {
            $floorIds = $dungeon->getDisplayOrderedFloors()->pluck('id')->all();
        } catch (LazyLoadingViolationException $exception) {
            $this->fail(sprintf('The floors are loaded explicitly: %s', $exception->getMessage()));
        }

        // Assert
        $this->assertSame($picked->id, $dungeon->id);
        $this->assertSame($picked->floors()->displayOrdered()->pluck('id')->all(), $floorIds);
    }

    /**
     * @return array{Dungeon, MappingVersion}
     */
    private function findDungeonWithFourFloors(bool $facadeEnabled): array
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled: $facadeEnabled,
            facadeNavigation: $facadeEnabled ? false : null,
            requireDefaultFloor: true,
            constraint: static fn(Builder $builder) => $builder->has('floors', '>=', 4),
        );

        return [$dungeon, $mappingVersion];
    }

    /**
     * Gives the floors a display order that is the reverse of their index, takes one floor that is neither the
     * default nor the facade floor out of use, and sets the facade floor's navigation.
     *
     * @return Closure(): void Puts the floors back as they were
     */
    private function reverseDisplayOrderAndDeactivateAFloor(Dungeon $dungeon, bool $facadeNavigation): Closure
    {
        /** @var EloquentCollection<int, Floor> $floors */
        $floors    = $dungeon->floors()->get();
        $originals = $floors->mapWithKeys(static fn(Floor $floor) => [
            $floor->id => $floor->only(['display_order', 'active', 'facade_navigation']),
        ]);
        /** @var Floor $inactiveFloor */
        $inactiveFloor = $floors->filter(static fn(Floor $floor) => !$floor->facade && !$floor->default)->firstOrFail();

        foreach ($floors->values() as $position => $floor) {
            Floor::query()->whereKey($floor->id)->update([
                'display_order'     => $floors->count() - $position,
                'active'            => $floor->id === $inactiveFloor->id ? 0 : $floor->active,
                'facade_navigation' => $floor->facade && $facadeNavigation ? 1 : $floor->facade_navigation,
            ]);
        }

        $dungeon->unsetRelation('floors');

        return static function () use ($originals, $dungeon): void {
            foreach ($originals as $floorId => $original) {
                Floor::query()->whereKey($floorId)->update($original);
            }

            $dungeon->unsetRelation('floors');
        };
    }
}
