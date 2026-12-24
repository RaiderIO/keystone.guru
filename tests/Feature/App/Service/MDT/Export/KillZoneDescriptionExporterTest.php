<?php

namespace Tests\Feature\App\Service\MDT\Export;

use App\Logic\Structs\LatLng;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MDT\Export\KillZoneDescriptionExporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\App\Service\MDT\MDTExportStringServiceTestBase;
use Tests\Tier\Tier;

#[Group('MDT')]
#[Group('KillZoneDescriptionExporter')]
#[Group(Tier::FULL)]
final class KillZoneDescriptionExporterTest extends MDTExportStringServiceTestBase
{
    #[Test]
    public function export_givenKillZoneWithDescription_returnsOneNoteWithThatText(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            /** @var Enemy $enemy */
            $enemy = $this->getSafeMdtEnemies($dungeonRoute)->first();
            $this->createKillZone($dungeonRoute, $enemy, '<p>Pull with <b>lust</b></p>');

            $warnings = collect();

            // Act
            $objects = app(KillZoneDescriptionExporter::class)->export($dungeonRoute, $warnings);

            // Assert
            $this->assertEmpty($warnings);
            $this->assertCount(1, $objects);
            $this->assertTrue($objects[0]['n']);
            $this->assertSame('Pull with lust', $objects[0]['d'][5]);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    #[DataProvider('blankDescriptionProvider')]
    public function export_givenKillZoneWithBlankDescription_returnsNoObjects(?string $description): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleDungeonRouteWithSafeEnemies();
            /** @var Enemy $enemy */
            $enemy = $this->getSafeMdtEnemies($dungeonRoute)->first();
            $this->createKillZone($dungeonRoute, $enemy, $description);

            $warnings = collect();

            // Act
            $objects = app(KillZoneDescriptionExporter::class)->export($dungeonRoute, $warnings);

            // Assert
            $this->assertEmpty($warnings);
            $this->assertEmpty($objects);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    /**
     * @return array<string, array{?string}>
     */
    public static function blankDescriptionProvider(): array
    {
        return [
            'null'         => [null],
            'empty string' => [''],
            'only tags'    => ['<p></p>'],
            'whitespace'   => ['<p> </p>'],
        ];
    }

    #[Test]
    public function export_givenFacadeRouteWithKillZoneOnLowerFloor_returnsNoteOnTheFacadeSubLevel(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $coordinatesService = app(CoordinatesServiceInterface::class);
            $dungeon            = Dungeon::query()->where('key', DungeonKey::ALTAR_OF_FANGS->value)->firstOrFail();
            $mappingVersion     = $dungeon->getCurrentMappingVersionOrFail();
            $this->assertTrue((bool)$mappingVersion->facade_enabled);

            /** @var Enemy|null $enemy */
            $enemy = $mappingVersion->enemies()
                ->with('floor')
                ->get()
                ->first(static fn(Enemy $enemy): bool => !$enemy->floor->facade &&
                    ($enemy->floor->mdt_sub_level ?? $enemy->floor->index) !== 1 &&
                    $mappingVersion->getFloorUnionForLatLng(
                        $coordinatesService,
                        new LatLng($enemy->lat, $enemy->lng, $enemy->floor),
                    ) !== null);
            $this->assertNotNull($enemy);

            $dungeonRoute = DungeonRoute::factory()->create([
                'dungeon_id'         => $dungeon->id,
                'mapping_version_id' => $mappingVersion->id,
            ]);
            $this->createKillZone($dungeonRoute, $enemy, 'Facade note');

            $facadeFloor = $coordinatesService->convertMapLocationToFacadeMapLocation(
                $mappingVersion,
                new LatLng($enemy->lat, $enemy->lng, $enemy->floor),
            )->getFloor();
            $this->assertNotNull($facadeFloor);
            $this->assertTrue((bool)$facadeFloor->facade);

            $warnings = collect();

            // Act
            $objects = app(KillZoneDescriptionExporter::class)->export($dungeonRoute, $warnings);

            // Assert
            $this->assertEmpty($warnings);
            $this->assertCount(1, $objects);
            $this->assertSame($facadeFloor->mdt_sub_level ?? $facadeFloor->index, $objects[0]['d'][3]);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    private function createKillZone(DungeonRoute $dungeonRoute, Enemy $enemy, ?string $description): KillZone
    {
        return KillZone::factory()
            ->withEnemies($enemy)
            ->create([
                'dungeon_route_id' => $dungeonRoute->id,
                'index'            => 1,
                'description'      => $description,
                'floor_id'         => null,
                'lat'              => null,
                'lng'              => null,
            ]);
    }
}
