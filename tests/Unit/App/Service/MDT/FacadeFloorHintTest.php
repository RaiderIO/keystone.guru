<?php

namespace Tests\Unit\App\Service\MDT;

use App\Logic\MDT\Conversion;
use App\Logic\Structs\LatLng;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\Mapping\MappingVersion;
use App\Service\MDT\FacadeFloorHint;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\ServiceFixtures;
use Tests\TestCases\PublicTestCase;

/**
 * The facade in these tests shows floor 2 in its left third and floor 3 in its right third, with dead space between.
 */
#[Group('MDT')]
#[Group('FacadeFloorHint')]
final class FacadeFloorHintTest extends PublicTestCase
{
    private const array IN_LEFT_AREA = ['lat' => -100, 'lng' => 50];

    private const array IN_RIGHT_AREA = ['lat' => -100, 'lng' => 300];

    private const array IN_DEAD_SPACE = ['lat' => -100, 'lng' => 192];

    /**
     * @param list<array{lat: int, lng: int}> $points
     */
    #[Test]
    #[DataProvider('export_givenPointsTheImportPutsOnTheirOwnFloor_dataProvider')]
    public function export_givenPointsTheImportPutsOnTheirOwnFloor_returnsNothing(array $points): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $leftFloor] = $this->createFacade();

        // Act
        $result = $this->createFacadeFloorHint()->export($mappingVersion, $leftFloor, $this->toLatLngs($points, $facadeFloor));

        // Assert
        $this->assertSame([], $result);
    }

    /**
     * @return array<string, array{0: list<array{lat: int, lng: int}>}>
     */
    public static function export_givenPointsTheImportPutsOnTheirOwnFloor_dataProvider(): array
    {
        return [
            'a point in its own area'          => [[self::IN_LEFT_AREA]],
            'a line that leaves its own area'  => [[self::IN_LEFT_AREA, self::IN_RIGHT_AREA]],
            'a line that starts in dead space' => [[self::IN_DEAD_SPACE, self::IN_LEFT_AREA]],
        ];
    }

    /**
     * @param list<array{lat: int, lng: int}> $points
     */
    #[Test]
    #[DataProvider('export_givenPointsTheImportPutsElsewhere_dataProvider')]
    public function export_givenPointsTheImportPutsElsewhere_returnsTheFloorAndTheFirstPoint(array $points, string $expectedX): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $leftFloor] = $this->createFacade();

        // Act
        $result = $this->createFacadeFloorHint()->export($mappingVersion, $leftFloor, $this->toLatLngs($points, $facadeFloor));

        // Assert
        $this->assertSame(['kg' => ['floor' => 12, 'x' => $expectedX, 'y' => '-218.5']], $result);
    }

    /**
     * @return array<string, array{0: list<array{lat: int, lng: int}>, 1: string}>
     */
    public static function export_givenPointsTheImportPutsElsewhere_dataProvider(): array
    {
        return [
            'a point in the area of another floor'          => [[self::IN_RIGHT_AREA], '655.5'],
            'a point in dead space'                         => [[self::IN_DEAD_SPACE], '419.5'],
            'a line that starts in the area of another one' => [[self::IN_RIGHT_AREA, self::IN_LEFT_AREA], '655.5'],
        ];
    }

    #[Test]
    public function export_givenAPointThatIsNotOnTheFacade_returnsNothing(): void
    {
        // Arrange
        [$mappingVersion, , $leftFloor, $rightFloor] = $this->createFacade();

        // Act
        $result = $this->createFacadeFloorHint()->export($mappingVersion, $leftFloor, $this->toLatLngs([self::IN_RIGHT_AREA], $rightFloor));

        // Assert
        $this->assertSame([], $result);
    }

    #[Test]
    public function import_givenAnObjectAtTheHintedLocation_returnsTheHintedFloor(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $leftFloor] = $this->createFacade();
        $object                                     = ['kg' => ['floor' => 12, 'x' => '655.5', 'y' => '-218.5']];

        // Act
        $result = $this->createFacadeFloorHint()->import($mappingVersion, $facadeFloor, $object, 655.5, -218.5);

        // Assert
        $this->assertSame($leftFloor, $result);
    }

    /**
     * @param array<mixed> $object
     */
    #[Test]
    #[DataProvider('import_givenAnUnusableHint_dataProvider')]
    public function import_givenAnUnusableHint_returnsNull(array $object): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor] = $this->createFacade();

        // Act
        $result = $this->createFacadeFloorHint()->import($mappingVersion, $facadeFloor, $object, 655.5, -218.5);

        // Assert
        $this->assertNull($result);
    }

    /**
     * @return array<string, array{0: array<mixed>}>
     */
    public static function import_givenAnUnusableHint_dataProvider(): array
    {
        return [
            'none'                            => [[]],
            'not an array'                    => [['kg' => 'floor']],
            'no floor'                        => [['kg' => ['x' => '655.5', 'y' => '-218.5']]],
            'a floor that is an array'        => [['kg' => ['floor' => [12], 'x' => '655.5', 'y' => '-218.5']]],
            'a floor that is unknown'         => [['kg' => ['floor' => 99, 'x' => '655.5', 'y' => '-218.5']]],
            'a floor that is no whole number' => [['kg' => ['floor' => 12.5, 'x' => '655.5', 'y' => '-218.5']]],
            'no location'                     => [['kg' => ['floor' => 12]]],
            'moved along x'                   => [['kg' => ['floor' => 12, 'x' => '655.4', 'y' => '-218.5']]],
            'moved along y'                   => [['kg' => ['floor' => 12, 'x' => '655.5', 'y' => '-218.4']]],
        ];
    }

    #[Test]
    #[DataProvider('offTheMap_dataProvider')]
    public function import_givenAnObjectOutsideTheFacadeImage_returnsNull(int $lat, int $lng): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor] = $this->createFacade();
        $mdtCoordinates                 = Conversion::convertLatLngToMDTCoordinateString(new LatLng($lat, $lng, $facadeFloor));

        // Act
        $result = $this->createFacadeFloorHint()->import(
            $mappingVersion,
            $facadeFloor,
            ['kg' => ['floor' => 12, ...$mdtCoordinates]],
            $mdtCoordinates['x'],
            $mdtCoordinates['y'],
        );

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    #[DataProvider('offTheMap_dataProvider')]
    public function export_givenAnObjectOutsideTheFacadeImage_returnsNothing(int $lat, int $lng): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $leftFloor] = $this->createFacade();

        // Act
        $result = $this->createFacadeFloorHint()->export($mappingVersion, $leftFloor, [new LatLng($lat, $lng, $facadeFloor)]);

        // Assert
        $this->assertSame([], $result);
    }

    /**
     * @return array<string, array{0: int, 1: int}>
     */
    public static function offTheMap_dataProvider(): array
    {
        return [
            'above'        => [5, 192],
            'below'        => [-261, 192],
            'to the left'  => [-100, -5],
            'to the right' => [-100, 389],
        ];
    }

    private function createFacadeFloorHint(): FacadeFloorHint
    {
        return new FacadeFloorHint(ServiceFixtures::getCoordinatesServiceMock($this));
    }

    /**
     * @param  list<array{lat: int, lng: int}> $points
     * @return list<LatLng>
     */
    private function toLatLngs(array $points, Floor $floor): array
    {
        return array_map(static fn(array $point): LatLng => new LatLng($point['lat'], $point['lng'], $floor), $points);
    }

    /**
     * @return array{0: MappingVersion, 1: Floor, 2: Floor, 3: Floor} The mapping version, facade, left and right floor
     */
    private function createFacade(): array
    {
        $facadeFloor = new Floor()->forceFill(['id' => 1, 'index' => 11, 'facade' => true]);
        $leftFloor   = new Floor()->forceFill(['id' => 2, 'index' => 12, 'facade' => false]);
        $rightFloor  = new Floor()->forceFill(['id' => 3, 'index' => 13, 'facade' => false]);

        $floorUnions = new EloquentCollection([
            $this->createFloorUnion(10, $facadeFloor, $leftFloor, 0, 128),
            $this->createFloorUnion(20, $facadeFloor, $rightFloor, 256, 384),
        ]);

        $mappingVersion = $this->createPartialStubPublic(MappingVersion::class, ['getFloorUnionsOnFloor']);
        $mappingVersion->method('getFloorUnionsOnFloor')->willReturnCallback(
            static fn(int $floorId): EloquentCollection => $floorUnions->where('floor_id', $floorId)->values(),
        );
        $mappingVersion->facade_enabled = true;

        return [$mappingVersion, $facadeFloor, $leftFloor, $rightFloor];
    }

    private function createFloorUnion(int $id, Floor $facadeFloor, Floor $targetFloor, int $lngMin, int $lngMax): FloorUnion
    {
        $floorUnionArea = new FloorUnionArea()->forceFill([
            'id'             => $id,
            'floor_union_id' => $id,
            'vertices_json'  => json_encode([
                ['lat' => 0, 'lng' => $lngMin],
                ['lat' => 0, 'lng' => $lngMax],
                ['lat' => -256, 'lng' => $lngMax],
                ['lat' => -256, 'lng' => $lngMin],
            ]),
        ]);

        return new FloorUnion()
            ->forceFill([
                'id'              => $id,
                'floor_id'        => $facadeFloor->id,
                'target_floor_id' => $targetFloor->id,
                'lat'             => -128,
                'lng'             => ($lngMin + $lngMax) / 2,
                'size'            => 85,
                'rotation'        => 0,
            ])
            ->setRelation('floor', $facadeFloor)
            ->setRelation('targetFloor', $targetFloor)
            ->setRelation('floorUnionAreas', new EloquentCollection([$floorUnionArea]));
    }
}
