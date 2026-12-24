<?php

namespace Tests\Feature\App\Service\MDT\Import;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\ImportError;
use App\Logic\MDT\Exception\ImportWarning;
use App\Logic\Structs\LatLng;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use App\Models\Path;
use App\Service\MDT\Import\ObjectImporter;
use App\Service\MDT\Models\ImportStringObjects;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('MDT')]
#[Group('ObjectImporter')]
#[Group(Tier::FULL)]
final class ObjectImporterLinesTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[Test]
    public function parseObjects_givenAnEnabledLine_returnsAPath(): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [$this->createLine($floor, $coordinate)]);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertSame([Path::class], $this->polylineModelClasses($result));
    }

    #[Test]
    public function parseObjects_givenADisabledLine_returnsNoPathAndNoWarning(): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [$this->createLine($floor, $coordinate, enabled: false)]);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertSame([], $this->polylineModelClasses($result));
    }

    #[Test]
    #[DataProvider('parseObjects_malformedLine_dataProvider')]
    public function parseObjects_givenAMalformedLine_returnsNoPathAndNoWarning(int $coordinateCount): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [$this->createLine($floor, $coordinate, coordinateCount: $coordinateCount)]);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertSame([], $this->polylineModelClasses($result));
    }

    /**
     * @return array<string, array{0: int}>
     */
    public static function parseObjects_malformedLine_dataProvider(): array
    {
        return [
            'a single point'    => [2],
            'an odd coordinate' => [5],
        ];
    }

    #[Test]
    public function parseObjects_givenAFreeDrawnLine_returnsABrushline(): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [$this->createLine($floor, $coordinate, freeDrawn: true)]);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertSame([Brushline::class], $this->polylineModelClasses($result));
    }

    /**
     * MDT drops a nil drawlayer from the detail table, so its keys arrive 1-based with a gap at 6.
     */
    #[Test]
    public function parseObjects_givenAFreeDrawnLineWithoutDrawLayer_returnsABrushline(): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();
        $line                                  = $this->createLine($floor, $coordinate);
        $line['d']                             = [
            1 => 3,
            2 => 1.1,
            3 => $floor->mdt_sub_level ?? $floor->index,
            4 => true,
            5 => 'ff0000',
            7 => true,
        ];

        // Act
        $result = $this->parseObjects($mappingVersion, [$line]);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertSame([Brushline::class], $this->polylineModelClasses($result));
    }

    #[Test]
    #[DataProvider('parseObjects_weight_dataProvider')]
    public function parseObjects_givenALineOrArrowWeight_returnsTheWeightClampedBetweenOneAndFive(bool $isArrow, int $mdtWeight, int $expectedWeight): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [$this->createLine($floor, $coordinate, weight: $mdtWeight, isArrow: $isArrow)]);

        // Assert
        $polylines = $isArrow ? $result->getArrows() : $result->getPaths();
        $this->assertSame([$expectedWeight], $polylines->pluck('polyline.weight')->all());
    }

    /**
     * @return array<string, array{0: bool, 1: int, 2: int}>
     */
    public static function parseObjects_weight_dataProvider(): array
    {
        return [
            'line too heavy'  => [false, 9, 5],
            'line too light'  => [false, 0, 1],
            'line in range'   => [false, 3, 3],
            'arrow too heavy' => [true, 9, 5],
            'arrow too light' => [true, 0, 1],
            'arrow in range'  => [true, 3, 3],
        ];
    }

    #[Test]
    public function parseObjects_givenAnArrow_returnsAnArrow(): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [$this->createLine($floor, $coordinate, isArrow: true)]);

        // Assert
        $this->assertSame([], $this->warningCategoriesAndMessages($result));
        $this->assertSame([Arrow::class], $this->polylineModelClasses($result));
    }

    #[Test]
    public function parseObjects_givenAnUnknownSublevel_returnsAFloorWarningWithoutPath(): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();
        $line                                  = $this->createLine($floor, $coordinate);
        $line['d'][2]                          = 99;

        // Act
        $result = $this->parseObjects($mappingVersion, [$line]);

        // Assert
        $this->assertSame([
            [
                sprintf(__('services.mdt.io.import_string.category.object'), 0),
                sprintf(__('services.mdt.io.import_string.unable_to_find_floor_for_object'), 99),
            ],
        ], $this->warningCategoriesAndMessages($result));
        $this->assertSame([], $this->polylineModelClasses($result));
    }

    #[Test]
    #[DataProvider('parseObjects_tooLongLine_dataProvider')]
    public function parseObjects_givenALineOrArrowTooLongForAPolyline_returnsALineTooLongWarning(bool $isArrow): void
    {
        // Arrange
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [$this->createLine($floor, $coordinate, coordinateCount: 10000, isArrow: $isArrow)]);

        // Assert
        $this->assertSame([
            [
                __('services.mdt.io.import_string.category.lines'),
                __('services.mdt.io.import_string.line_too_long'),
            ],
        ], $this->warningCategoriesAndMessages($result));
        $this->assertSame([], $this->polylineModelClasses($result));
    }

    /**
     * @return array<string, array{0: bool}>
     */
    public static function parseObjects_tooLongLine_dataProvider(): array
    {
        return [
            'line'  => [false],
            'arrow' => [true],
        ];
    }

    #[Test]
    public function parseObjects_givenMoreObjectsThanTheNoteLimit_returnsALimitErrorAndParsesNothing(): void
    {
        // Arrange
        config(['keystoneguru.dungeon_route_limits.map_icons' => 1]);
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [
            $this->createLine($floor, $coordinate),
            $this->createLine($floor, $coordinate),
        ]);

        // Assert
        $this->assertSame([
            [
                __('services.mdt.io.import_string.category.notes'),
                __('services.mdt.io.import_string.limit_reached_notes', ['limit' => 1]),
            ],
        ], $this->errorCategoriesAndMessages($result));
        $this->assertSame([], $this->polylineModelClasses($result));
    }

    #[Test]
    public function parseObjects_givenAsManyObjectsAsTheNoteLimit_returnsNoLimitError(): void
    {
        // Arrange
        config(['keystoneguru.dungeon_route_limits.map_icons' => 2]);
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();

        // Act
        $result = $this->parseObjects($mappingVersion, [
            $this->createLine($floor, $coordinate),
            $this->createLine($floor, $coordinate),
        ]);

        // Assert
        $this->assertSame([], $this->errorCategoriesAndMessages($result));
        $this->assertSame([Path::class, Path::class], $this->polylineModelClasses($result));
    }

    #[Test]
    #[DataProvider('parseObjects_typeLimit_dataProvider')]
    public function parseObjects_givenMoreLinesOfATypeThanItsLimit_returnsALimitError(
        string $limitKey,
        bool   $freeDrawn,
        bool   $isArrow,
        string $categoryKey,
        string $messageKey,
    ): void {
        // Arrange
        config([sprintf('keystoneguru.dungeon_route_limits.%s', $limitKey) => 1]);
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();
        $line                                  = $this->createLine($floor, $coordinate, freeDrawn: $freeDrawn, isArrow: $isArrow);

        // Act
        $result = $this->parseObjects($mappingVersion, [$line, $line]);

        // Assert
        $this->assertSame([[__($categoryKey), __($messageKey, ['limit' => 1])]], $this->errorCategoriesAndMessages($result));
        $this->assertNotSame($categoryKey, __($categoryKey));
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool, 3: string, 4: string}>
     */
    public static function parseObjects_typeLimit_dataProvider(): array
    {
        return [
            'brushlines' => [
                'brushlines',
                true,
                false,
                'services.mdt.io.import_string.category.brushlines',
                'services.mdt.io.import_string.limit_reached_brushlines',
            ],
            'paths' => [
                'paths',
                false,
                false,
                'services.mdt.io.import_string.category.paths',
                'services.mdt.io.import_string.limit_reached_paths',
            ],
            'arrows' => [
                'arrows',
                false,
                true,
                'services.mdt.io.import_string.category.arrows',
                'services.mdt.io.import_string.limit_reached_arrows',
            ],
        ];
    }

    #[Test]
    #[DataProvider('parseObjects_typeAtLimit_dataProvider')]
    public function parseObjects_givenAsManyLinesOfATypeAsItsLimit_returnsNoLimitError(string $limitKey, bool $freeDrawn, bool $isArrow): void
    {
        // Arrange
        config([sprintf('keystoneguru.dungeon_route_limits.%s', $limitKey) => 2]);
        [$mappingVersion, $floor, $coordinate] = $this->findDungeonFloorWithCoordinate();
        $line                                  = $this->createLine($floor, $coordinate, freeDrawn: $freeDrawn, isArrow: $isArrow);

        // Act
        $result = $this->parseObjects($mappingVersion, [$line, $line]);

        // Assert
        $this->assertSame([], $this->errorCategoriesAndMessages($result));
        $this->assertCount(2, $this->polylineModelClasses($result));
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function parseObjects_typeAtLimit_dataProvider(): array
    {
        return [
            'brushlines' => ['brushlines', true, false],
            'paths'      => ['paths', false, false],
            'arrows'     => ['arrows', false, true],
        ];
    }

    /**
     * @return array{0: MappingVersion, 1: Floor, 2: array{x: float, y: float}}
     */
    private function findDungeonFloorWithCoordinate(): array
    {
        /** @var Dungeon $dungeon */
        /** @var MappingVersion $mappingVersion */
        /** @var Enemy $enemy */
        [$dungeon, $mappingVersion, $enemy] = $this->findDungeon(
            facadeEnabled: false,
            minEnemies: 1,
            resolve: static fn(Dungeon $dungeon, MappingVersion $mappingVersion): ?Enemy => $mappingVersion->enemies()
                ->whereHas('floor', static fn($query) => $query->where('facade', false))
                ->first(),
        );

        /** @var Floor $floor */
        $floor = Floor::query()->findOrFail($enemy->floor_id);

        return [$mappingVersion, $floor, Conversion::convertLatLngToMDTCoordinate(new LatLng($enemy->lat, $enemy->lng, $floor))];
    }

    /**
     * @param  array{x: float, y: float} $coordinate
     * @return array<string, mixed>
     */
    private function createLine(
        Floor $floor,
        array $coordinate,
        bool  $enabled = true,
        int   $coordinateCount = 4,
        bool  $freeDrawn = false,
        int   $weight = 3,
        bool  $isArrow = false,
    ): array {
        $line = [];
        for ($i = 0; $i < $coordinateCount; $i++) {
            $line[] = ($i % 2 === 0 ? $coordinate['x'] : $coordinate['y']) + ($i * 0.001);
        }

        return array_filter([
            'l' => $line,
            'd' => [$weight, 1.1, $floor->mdt_sub_level ?? $floor->index, $enabled, 'ff0000', 0, $freeDrawn],
            't' => $isArrow ? [0.5] : null,
        ], static fn($value) => $value !== null);
    }

    /**
     * @param list<array<string, mixed>> $mdtObjects
     */
    private function parseObjects(MappingVersion $mappingVersion, array $mdtObjects): ImportStringObjects
    {
        return app()->make(ObjectImporter::class)->parseObjects(new ImportStringObjects(
            new Collection(),
            new Collection(),
            $mappingVersion->dungeon,
            $mappingVersion,
            new Collection(),
            $mdtObjects,
        ), false);
    }

    /**
     * @return array<int, string>
     */
    private function polylineModelClasses(ImportStringObjects $importStringObjects): array
    {
        return $importStringObjects->getLines()
            ->concat($importStringObjects->getPaths())
            ->concat($importStringObjects->getArrows())
            ->pluck('polyline.model_class')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function warningCategoriesAndMessages(ImportStringObjects $importStringObjects): array
    {
        return $importStringObjects->getWarnings()
            ->map(static fn(ImportWarning $warning) => [$warning->getCategory(), $warning->getMessage()])
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{0: string, 1: string}>
     */
    private function errorCategoriesAndMessages(ImportStringObjects $importStringObjects): array
    {
        return $importStringObjects->getErrors()
            ->map(static fn(ImportError $error) => [$error->getCategory(), $error->getMessage()])
            ->values()
            ->all();
    }
}
