<?php

namespace Tests\Feature\App\Service\MDT;

use App\Logic\MDT\Conversion;
use App\Logic\MDT\IO\MDT2Codec;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\MapIcon;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\MapTextAlign;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\MDTExportStringServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Tier\Tier;

/**
 * The fixture is a real string of the client, in which MDT 6.3.37's own PresetText.lua and PresetObjects.lua placed
 * three texts: they ran outside the game, with stand-ins for its interface, and MDT2Codec encoded the result.
 */
#[Group('UsesLua')]
#[Group('MDTImportStringService')]
#[Group('MDTExportStringService')]
#[Group('MapTexts')]
#[Group(Tier::FULL)]
final class MDTStringServiceMapTextsTest extends MDTImportStringServiceTestBase
{
    private const string FIXTURE = __DIR__ . '/Fixtures/mdt_import_mdt2_map_texts_kingsrest.txt';

    #[Test]
    public function getDungeonRoute_givenAStringWithMdtsTexts_importsThemAsMapTexts(): void
    {
        $dungeonRoute = null;

        try {
            // Act
            $dungeonRoute = $this->importStringToDungeonRoute((string)file_get_contents(self::FIXTURE));

            // Assert
            $this->assertSame(0, $dungeonRoute->mapIcons()->count());
            $this->assertSame([
                ["|cffff3030Kick|r this {spell:2825} {rt8}\nthen {Mage} left || right", '#ffffff', 24, 'left', true, 30],
                ['Plain été', '#ffffff', 12, 'left', false, null],
                ['{tank} here', '#a335ee', 12, 'center', false, 315],
            ], $dungeonRoute->mapTexts()->get()->map(static fn(MapText $mapText): array => [
                $mapText->text,
                $mapText->color,
                $mapText->font_size,
                $mapText->align->value,
                $mapText->background,
                $mapText->rotation,
            ])->all());
            $this->assertSame(0, $dungeonRoute->mapTexts()->whereNull('created_at')->count());
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function getEncodedString_givenARouteImportedFromMdtsTexts_writesTheSameObjects(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $encodedString = (string)file_get_contents(self::FIXTURE);
            $dungeonRoute  = $this->importStringToDungeonRoute($encodedString);

            // Act
            $exported = new MDT2Codec()->decode($this->exportDungeonRouteToString($dungeonRoute));

            // Assert: assertEquals, since a whole coordinate goes out as a float
            $this->assertEquals(new MDT2Codec()->decode($encodedString)['objects'], $exported['objects']);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function getEncodedString_givenAMapTextOnAFacadeDungeon_returnsToTheSamePlaceAndSize(): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            $coordinatesService                 = app(CoordinatesServiceInterface::class);
            [$dungeon, $mappingVersion, $enemy] = $this->findDungeon(
                facadeEnabled: true,
                minEnemies: 1,
                resolve: static fn(Dungeon $dungeon, MappingVersion $mappingVersion): ?Enemy => Conversion::hasMDTDungeonName($dungeon->key) ?
                    $mappingVersion->enemies()->with('floor')->limit(25)->get()->first(
                        static fn(Enemy $enemy): bool => !$enemy->floor->facade &&
                            $coordinatesService->convertMapLocationToFacadeMapLocation($mappingVersion, $enemy->getLatLng())->getFloor()?->facade,
                    ) : null,
            );
            $dungeonRoute = DungeonRoute::factory()->create(['dungeon_id' => $dungeon->id, 'mapping_version_id' => $mappingVersion->id]);
            $latLng       = $enemy->getLatLng();
            $mapText      = MapText::factory()->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $enemy->floor_id,
                'lat'              => $latLng->getLat(),
                'lng'              => $latLng->getLng(),
                'font_size'        => 40,
                'align'            => MapTextAlign::Right,
            ]);

            // Act
            $encodedString = $this->exportDungeonRouteToString($dungeonRoute);
            $importedRoute = $this->importStringToDungeonRoute($encodedString);

            // Assert
            $facadeFloor = $dungeon->getFacadeFloor();
            $this->assertNotNull($facadeFloor);
            $this->assertSame($facadeFloor->mdt_sub_level ?? $facadeFloor->index, array_values(new MDT2Codec()->decode($encodedString)['objects'])[0]['d'][2]);

            $importedMapText = $importedRoute->mapTexts()->firstOrFail();
            $this->assertSame($mapText->floor_id, $importedMapText->floor_id);
            $this->assertEqualsWithDelta($mapText->lat, $importedMapText->lat, 0.5);
            $this->assertEqualsWithDelta($mapText->lng, $importedMapText->lng, 0.5);
            $this->assertSame(40, $importedMapText->font_size);
            $this->assertSame(MapTextAlign::Right, $importedMapText->align);
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function getEncodedString_givenARouteWithAMapText_leavesTheRestOfTheStringAsItWas(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleNonFacadeDungeonRoute();
            MapIcon::factory()->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $dungeonRoute->dungeon->floors()->firstOrFail()->id,
            ]);
            $this->createBrushlineForRoute($dungeonRoute);
            $withoutMapText = $this->decodeFreshExport($dungeonRoute);
            MapText::factory()->create(['dungeon_route_id' => $dungeonRoute->id]);

            // Act
            $withMapText = $this->decodeFreshExport($dungeonRoute);

            // Assert
            $mapText = array_pop($withMapText['objects']);
            $this->assertTrue($mapText['tx'] ?? null);
            $this->assertNotEmpty($withoutMapText['objects']);
            $this->assertSame($withoutMapText, $withMapText);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    /** @return array<int|string, mixed> */
    private function decodeFreshExport(DungeonRoute $dungeonRoute): array
    {
        return new MDT2Codec()->decode(app()->make(MDTExportStringServiceInterface::class)
            ->setDungeonRoute($dungeonRoute)
            ->getEncodedString(new Collection(), useCache: false));
    }
}
