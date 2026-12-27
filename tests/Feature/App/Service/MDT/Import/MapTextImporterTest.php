<?php

namespace Tests\Feature\App\Service\MDT\Import;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\Exception\ImportWarning;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\FacadeFloorHint;
use App\Service\MDT\Import\MapTextImporter;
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
#[Group('MapTextImporter')]
#[Group(Tier::FULL)]
final class MapTextImporterTest extends PublicTestCase
{
    use ProvidesDungeon;

    /** @var array<int, mixed> A text as MDT writes it, apart from its sublevel */
    private const array DETAILS = [1 => 218.5, 2 => -437, 3 => null, 4 => true, 5 => 'Wait', 6 => 'ff3030', 7 => 24, 8 => 'RIGHT', 9 => true, 10 => 30];

    #[Test]
    public function parseObjects_givenAMapText_keepsEveryField(): void
    {
        // Act
        $result = $this->parse([$this->mapText()]);

        // Assert
        $this->assertSame([], $this->warningsOf($result));
        $this->assertCount(1, $result->getMapTexts());
        $mapText = $result->getMapTexts()->firstOrFail();
        $this->assertSame($this->mappingVersionAndEnemy()[1]->floor_id, $mapText['floor_id']);
        $this->assertEqualsWithDelta(-200, $mapText['lat'], 0.001);
        $this->assertEqualsWithDelta(100, $mapText['lng'], 0.001);
        $this->assertSame(
            ['text' => 'Wait', 'color' => '#ff3030', 'font_size' => 24, 'align' => 'right', 'background' => true, 'rotation' => 30],
            collect($mapText)->except(['floor_id', 'lat', 'lng'])->all(),
        );
    }

    /**
     * A Lua table with a gap arrives keyed from 1, one without a gap as a list.
     */
    #[Test]
    public function parseObjects_givenARotatedMapTextWithoutBackground_doesNotShiftTheRotation(): void
    {
        // Arrange
        $mapText = $this->mapText();
        unset($mapText['d'][9]);

        // Act
        $result = $this->parse([$mapText])->getMapTexts()->firstOrFail();

        // Assert
        $this->assertSame(30, $result['rotation'] ?? null);
        $this->assertFalse($result['background']);
    }

    #[Test]
    public function parseObjects_givenAMapTextNextToAPull_leavesThePullAlone(): void
    {
        // Arrange
        [$mappingVersion, $enemy] = $this->mappingVersionAndEnemy();
        $mdtCoordinate            = Conversion::convertLatLngToMDTCoordinate($enemy->getLatLng());
        $killZone                 = ['index' => 1, 'killZoneEnemies' => [['enemy' => $enemy]], 'spells' => []];

        // Act
        $result = $this->parse(
            [$this->mapText([1 => $mdtCoordinate['x'], 2 => $mdtCoordinate['y'], 5 => 'Bloodlust'])],
            new Collection([1 => $killZone]),
            assignNotesToPulls: true,
        );

        // Assert
        $this->assertCount(1, $result->getMapTexts());
        $this->assertCount(0, $result->getMapIcons());
        $this->assertSame($killZone, $result->getKillZoneAttributes()->get(1));
    }

    #[Test]
    #[DataProvider('parseObjects_style_dataProvider')]
    public function parseObjects_givenAStyleField_readsItLikeMdt(int $field, mixed $value, string $attribute, mixed $expected): void
    {
        // Act
        $result = $this->parse([$this->mapText([$field => $value])]);

        // Assert
        $this->assertCount(1, $result->getMapTexts());
        $this->assertSame($expected, $result->getMapTexts()->firstOrFail()[$attribute]);
    }

    /**
     * @return array<string, array{0: int, 1: mixed, 2: string, 3: mixed}>
     */
    public static function parseObjects_style_dataProvider(): array
    {
        return [
            'colour missing'                => [6, null, 'color', '#ffffff'],
            'colour as a table'             => [6, ['ff0000'], 'color', '#ffffff'],
            'colour with markup'            => [6, 'red;background:url(x)', 'color', '#ffffff'],
            'colour of three digits'        => [6, 'f00', 'color', '#ffffff'],
            'colour with a pound sign'      => [6, '#00ff00', 'color', '#00ff00'],
            'size missing'                  => [7, null, 'font_size', 12],
            'size as a table'               => [7, [], 'font_size', 12],
            'size that is not a number'     => [7, NAN, 'font_size', 12],
            'size too small'                => [7, -5, 'font_size', 6],
            'size too large'                => [7, 1.0e300, 'font_size', 48],
            'size between two of the sizes' => [7, 13.2, 'font_size', 14],
            'size as text'                  => [7, '32', 'font_size', 32],
            'align missing'                 => [8, null, 'align', 'left'],
            'align unknown'                 => [8, 'JUSTIFY', 'align', 'left'],
            'align centre'                  => [8, 'CENTER', 'align', 'center'],
            'background missing'            => [9, null, 'background', false],
            'background not a boolean'      => [9, 'yes', 'background', false],
            'rotation missing'              => [10, null, 'rotation', null],
            'rotation as a table'           => [10, [30], 'rotation', null],
            'rotation that is not a number' => [10, NAN, 'rotation', null],
            'rotation over a full turn'     => [10, 400, 'rotation', null],
            'rotation of a full turn'       => [10, 360, 'rotation', null],
            'rotation clockwise'            => [10, -45, 'rotation', 315],
            'rotation with a fraction'      => [10, 29.6, 'rotation', 30],
        ];
    }

    #[Test]
    #[DataProvider('parseObjects_unusable_dataProvider')]
    public function parseObjects_givenAnUnusableMapText_leavesItOutWithAWarning(mixed $details): void
    {
        // Arrange
        $unusable = is_array($details) && $details !== [] ? $this->mapText($details) : ['n' => true, 'tx' => true, 'd' => [4 => true, 5 => 'Wait', 6 => $details]];

        // Act
        $result = $this->parse([$unusable, $this->mapText()]);

        // Assert
        $this->assertCount(1, $result->getMapTexts());
        $this->assertSame([trans_choice('services.mdt.io.import_string.map_texts_left_out', 1)], $this->warningsOf($result));
        $this->assertCount(0, $result->getErrors());
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function parseObjects_unusable_dataProvider(): array
    {
        return [
            'no position at all'           => [null],
            'position that is no number'   => [[1 => 'left']],
            'position as a table'          => [[2 => [1]]],
            'position that is infinite'    => [[1 => INF]],
            'position far off the map'     => [[1 => 100000]],
            'position past any integer'    => [[1 => 1.0E+300]],
            'sublevel that does not exist' => [[3 => 99]],
            'sublevel as a table'          => [[3 => []]],
            'text as a table'              => [[5 => ['Wait']]],
            'text as a boolean'            => [[5 => true]],
        ];
    }

    /** @param array<string, mixed> $mapText */
    #[Test]
    #[DataProvider('parseObjects_invisible_dataProvider')]
    public function parseObjects_givenAMapTextMdtDoesNotShow_skipsItSilently(array $mapText): void
    {
        // Act
        $result = $this->parse([array_replace($this->mapText(), $mapText), $this->mapText()]);

        // Assert
        $this->assertCount(1, $result->getMapTexts());
        $this->assertCount(0, $result->getMapIcons());
        $this->assertSame([], $this->warningsOf($result));
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function parseObjects_invisible_dataProvider(): array
    {
        return [
            'hidden'                => [['d' => [4 => false] + self::DETAILS]],
            'only colour and space' => [['d' => [5 => "|cffff0000 \n|r"] + self::DETAILS]],
            'no text'               => [['d' => [5 => null] + self::DETAILS]],
            'no details'            => [['d' => 'x']],
        ];
    }

    #[Test]
    #[DataProvider('parseObjects_text_dataProvider')]
    public function parseObjects_givenMarkupInAMapText_keepsTheTextAsItIs(string $text): void
    {
        // Act
        $result = $this->parse([$this->mapText([5 => $text])]);

        // Assert
        $this->assertSame([$text], $result->getMapTexts()->pluck('text')->all());
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function parseObjects_text_dataProvider(): array
    {
        return [
            'MDT markup'  => ["|cffff3030Lust|r {spell:2825} {rt8}\n {foo} a || b |cff"],
            'HTML'        => ['<img src=x onerror="alert(1)"> & <b>go</b>'],
            'an icon'     => ['{tank}'],
            'other chars' => ['Débuff 你好'],
        ];
    }

    #[Test]
    public function parseObjects_givenAMapTextThatIsNotUtf8_replacesTheBrokenBytes(): void
    {
        // Act
        $text = $this->parse([$this->mapText([5 => "Wait \xC3\x28"])])->getMapTexts()->firstOrFail()['text'];

        // Assert
        $this->assertTrue(mb_check_encoding($text, 'UTF-8'));
        $this->assertStringStartsWith('Wait ', $text);
    }

    #[Test]
    public function parseObjects_givenAMapTextOverTheMaximumLength_shortensItWithAWarning(): void
    {
        // Act
        $result = $this->parse([$this->mapText([5 => str_repeat('é', 500000)])]);

        // Assert
        $this->assertSame([str_repeat('é', MapText::TEXT_MAX_LENGTH)], $result->getMapTexts()->pluck('text')->all());
        $this->assertSame([trans_choice('services.mdt.io.import_string.map_texts_shortened', 1, ['max' => MapText::TEXT_MAX_LENGTH])], $this->warningsOf($result));
    }

    #[Test]
    public function parseObjects_givenMoreMapTextsThanARouteHolds_keepsTheFirstOnesWithOneWarning(): void
    {
        // Arrange
        $limit    = config('keystoneguru.dungeon_route_limits.map_texts');
        $mapTexts = Collection::times($limit + 2000, fn(int $index): array => $this->mapText([5 => sprintf('Text %d', $index)]))->all();

        // Act
        $result = $this->parse($mapTexts);

        // Assert
        $this->assertCount($limit, $result->getMapTexts());
        $this->assertSame('Text 1', $result->getMapTexts()->firstOrFail()['text']);
        $this->assertSame([trans_choice('services.mdt.io.import_string.map_texts_over_limit', 2000, ['limit' => $limit])], $this->warningsOf($result));
        $this->assertCount(0, $result->getErrors());
    }

    #[Test]
    public function parseMapTexts_givenMoreMapTextsThanARouteHolds_stopsConvertingOnceTheLimitIsReached(): void
    {
        // Arrange
        $limit                          = config('keystoneguru.dungeon_route_limits.map_texts');
        [$mappingVersion, $facadeFloor] = $this->mappingVersionAndFacadeFloor();
        $importStringObjects            = $this->importStringObjects($mappingVersion, []);
        $mapText                        = $this->mapText([3 => $facadeFloor->mdt_sub_level ?? $facadeFloor->index]);

        $coordinatesService = $this->createMock(CoordinatesServiceInterface::class);
        $coordinatesService->expects($this->exactly($limit))
            ->method('convertFacadeMapLocationToMapLocation')
            ->willReturnArgument(1);

        // Act
        new MapTextImporter($coordinatesService, new FacadeFloorHint($coordinatesService))->parseMapTexts($importStringObjects, collect(array_fill(0, $limit + 5, $mapText)), collect([$facadeFloor]));

        // Assert
        $this->assertCount($limit, $importStringObjects->getMapTexts());
    }

    #[Test]
    public function parseObjects_givenAMapTextBehindTooManyOthers_countsItAsOverTheLimit(): void
    {
        // Arrange
        $hidden = $this->mapText([4 => false]);

        // Act
        $lastOneRead = $this->parse([...array_fill(0, 499, $hidden), $this->mapText()]);
        $firstUnread = $this->parse([...array_fill(0, 500, $hidden), $this->mapText()]);

        // Assert
        $this->assertCount(1, $lastOneRead->getMapTexts());
        $this->assertSame([], $this->warningsOf($lastOneRead));
        $this->assertCount(0, $firstUnread->getMapTexts());
        $this->assertSame(
            [trans_choice('services.mdt.io.import_string.map_texts_over_limit', 1, ['limit' => config('keystoneguru.dungeon_route_limits.map_texts')])],
            $this->warningsOf($firstUnread),
        );
    }

    #[Test]
    public function parseObjects_givenAMapTextBesideTheRoomsOfAFacade_keepsItThereOnTheFacade(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor] = $this->mappingVersionAndFacadeFloor();
        $mapText                        = $this->mapText([1 => -109.25, 2 => 218.5, 3 => $facadeFloor->mdt_sub_level ?? $facadeFloor->index]);

        // Act
        $result = app()->make(ObjectImporter::class)->parseObjects($this->importStringObjects($mappingVersion, [$mapText]), false);

        // Assert
        $this->assertSame([], $this->warningsOf($result));
        $this->assertCount(1, $result->getMapTexts());
        $imported = $result->getMapTexts()->firstOrFail();
        $this->assertSame($facadeFloor->id, $imported['floor_id']);
        $this->assertEqualsWithDelta(100, $imported['lat'], 0.001);
        $this->assertEqualsWithDelta(-50, $imported['lng'], 0.001);
    }

    #[Test]
    public function parseObjects_givenTheMaximumOfNotesAndAMapText_doesNotCountTheMapTextAsANote(): void
    {
        // Arrange
        $note = $this->mapText();
        unset($note['tx']);

        // Act
        $result = $this->parse([...array_fill(0, config('keystoneguru.dungeon_route_limits.map_icons'), $note), $this->mapText()]);

        // Assert
        $this->assertCount(0, $result->getErrors());
        $this->assertCount(1, $result->getMapTexts());
        $this->assertCount(config('keystoneguru.dungeon_route_limits.map_icons'), $result->getMapIcons());
    }

    /**
     * @param  array<int, mixed>                              $details By MDT's own field number
     * @return array{n: bool, tx: bool, d: array<int, mixed>}
     */
    private function mapText(array $details = []): array
    {
        $floor = $this->mappingVersionAndEnemy()[1]->floor;

        return ['n' => true, 'tx' => true, 'd' => array_replace(self::DETAILS, [3 => $floor->mdt_sub_level ?? $floor->index], $details)];
    }

    /**
     * @param array<int, mixed>           $mdtObjects
     * @param Collection<int, mixed>|null $killZoneAttributes
     */
    private function parse(array $mdtObjects, ?Collection $killZoneAttributes = null, bool $assignNotesToPulls = false): ImportStringObjects
    {
        return app()->make(ObjectImporter::class)->parseObjects(
            $this->importStringObjects($this->mappingVersionAndEnemy()[0], $mdtObjects, $killZoneAttributes),
            $assignNotesToPulls,
        );
    }

    /**
     * @param array<int, mixed>           $mdtObjects
     * @param Collection<int, mixed>|null $killZoneAttributes
     */
    private function importStringObjects(MappingVersion $mappingVersion, array $mdtObjects, ?Collection $killZoneAttributes = null): ImportStringObjects
    {
        return new ImportStringObjects(
            new Collection(),
            new Collection(),
            $mappingVersion->dungeon,
            $mappingVersion,
            $killZoneAttributes ?? new Collection(),
            $mdtObjects,
        );
    }

    /** @return list<string> */
    private function warningsOf(ImportStringObjects $importStringObjects): array
    {
        return array_values($importStringObjects->getWarnings()->map(static fn(ImportWarning $warning): string => $warning->getMessage())->all());
    }

    /**
     * @return array{0: MappingVersion, 1: Enemy}
     */
    private function mappingVersionAndEnemy(): array
    {
        return once(function (): array {
            [, $mappingVersion, $enemy] = $this->findDungeon(
                facadeEnabled: false,
                minEnemies: 1,
                resolve: static fn(Dungeon $dungeon, MappingVersion $mappingVersion): ?Enemy => $mappingVersion->enemies()
                    ->whereHas('floor', static fn($query) => $query->where('facade', false))
                    ->first(),
            );

            return [$mappingVersion, $enemy];
        });
    }

    /**
     * @return array{0: MappingVersion, 1: Floor}
     */
    private function mappingVersionAndFacadeFloor(): array
    {
        [, $mappingVersion, $facadeFloor] = $this->findDungeon(
            facadeEnabled: true,
            resolve: static function (Dungeon $dungeon, MappingVersion $mappingVersion): ?Floor {
                $facadeFloor = $dungeon->loadMissing('floors')->getFacadeFloor();

                return $facadeFloor !== null && $mappingVersion->getFloorUnionsOnFloor($facadeFloor->id)->isNotEmpty() ? $facadeFloor : null;
            },
        );

        return [$mappingVersion, $facadeFloor];
    }
}
