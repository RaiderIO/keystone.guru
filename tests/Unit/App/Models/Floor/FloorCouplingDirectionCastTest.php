<?php

namespace Tests\Unit\App\Models\Floor;

use App\Models\DungeonFloorSwitchMarker;
use App\Models\Floor\FloorCoupling;
use App\Models\Floor\FloorCouplingDirection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * floor_couplings.direction and dungeon_floor_switch_markers.direction read as FloorCouplingDirection cases, while
 * everything that serializes them (map context, broadcasts, mapping:save) keeps seeing the stored string.
 */
#[Group('Models')]
#[Group('Floor')]
final class FloorCouplingDirectionCastTest extends PublicTestCase
{
    #[Test]
    #[DataProvider('floorCouplingDirectionProvider')]
    public function getAttribute_givenAStoredFloorCouplingDirection_returnsTheEnumCase(string $storedValue, FloorCouplingDirection $expectedCase): void
    {
        // Arrange
        $floorCoupling = new FloorCoupling();
        $floorCoupling->setRawAttributes(['direction' => $storedValue]);

        // Act
        $result = $floorCoupling->getAttribute('direction');

        // Assert
        $this->assertSame($expectedCase, $result);
    }

    #[Test]
    #[DataProvider('floorCouplingDirectionProvider')]
    public function attributesToArray_givenAStoredFloorCouplingDirection_returnsTheStoredString(string $storedValue, FloorCouplingDirection $expectedCase): void
    {
        // Arrange
        $floorCoupling = new FloorCoupling();
        $floorCoupling->setRawAttributes([
            'id'        => 1,
            'floor1_id' => 1,
            'floor2_id' => 2,
            'direction' => $storedValue,
        ]);

        // Act
        $result = $floorCoupling->attributesToArray();

        // Assert
        $this->assertSame($storedValue, $result['direction'] ?? null);
    }

    /**
     * @return array<string, array{string, FloorCouplingDirection}>
     */
    public static function floorCouplingDirectionProvider(): array
    {
        return [
            'up'    => ['up', FloorCouplingDirection::Up],
            'down'  => ['down', FloorCouplingDirection::Down],
            'left'  => ['left', FloorCouplingDirection::Left],
            'right' => ['right', FloorCouplingDirection::Right],
        ];
    }

    #[Test]
    public function getAttribute_givenANewFloorCoupling_returnsTheColumnDefaultUp(): void
    {
        // Arrange
        $floorCoupling = new FloorCoupling();

        // Act
        $result = $floorCoupling->getAttribute('direction');

        // Assert
        $this->assertSame(FloorCouplingDirection::Up, $result);
    }

    #[Test]
    #[DataProvider('dungeonFloorSwitchMarkerDirectionProvider')]
    public function getAttribute_givenAStoredDungeonFloorSwitchMarkerDirection_returnsTheEnumCase(?string $storedValue, ?FloorCouplingDirection $expectedCase): void
    {
        // Arrange
        $marker = new DungeonFloorSwitchMarker();
        $marker->setRawAttributes(['direction' => $storedValue]);

        // Act
        $result = $marker->getAttribute('direction');

        // Assert
        $this->assertSame($expectedCase, $result);
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('dungeonFloorSwitchMarkerDirectionProvider')]
    public function attributesToArray_givenAStoredDungeonFloorSwitchMarkerDirection_returnsTheStoredString(?string $storedValue, ?FloorCouplingDirection $expectedCase): void
    {
        // Arrange
        $marker = new DungeonFloorSwitchMarker();
        $marker->setRawAttributes([
            'id'              => 1,
            'floor_id'        => 1,
            'target_floor_id' => 2,
            'direction'       => $storedValue,
        ]);

        // Act
        $result = $marker->attributesToArray();

        // Assert
        $this->assertSame(['direction' => $storedValue], array_intersect_key($result, ['direction' => true]));
    }

    /**
     * @return array<string, array{string|null, FloorCouplingDirection|null}>
     */
    public static function dungeonFloorSwitchMarkerDirectionProvider(): array
    {
        return [
            'null'  => [null, null],
            'none'  => ['none', FloorCouplingDirection::None],
            'up'    => ['up', FloorCouplingDirection::Up],
            'down'  => ['down', FloorCouplingDirection::Down],
            'left'  => ['left', FloorCouplingDirection::Left],
            'right' => ['right', FloorCouplingDirection::Right],
        ];
    }

    #[Test]
    #[DataProvider('mdtDirectionProvider')]
    public function getMdtDirection_givenADirection_returnsTheMdtDirection(?string $storedValue, int $expectedMdtDirection): void
    {
        // Arrange
        $marker = new DungeonFloorSwitchMarker();
        $marker->setRawAttributes(['direction' => $storedValue]);

        // Act
        $result = $marker->getMdtDirection();

        // Assert
        $this->assertSame($expectedMdtDirection, $result);
    }

    /**
     * @return array<string, array{string|null, int}>
     */
    public static function mdtDirectionProvider(): array
    {
        return [
            'up'    => ['up', 1],
            'down'  => ['down', -1],
            'left'  => ['left', -2],
            'right' => ['right', 2],
            'null'  => [null, 2],
        ];
    }
}
