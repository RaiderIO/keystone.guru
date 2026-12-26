<?php

namespace Tests\Feature\App\Service\MDT;

use App\Models\Polygon;
use App\Service\MDT\MDTExportStringServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;

#[Group('UsesLua')]
#[Group('MDTExportStringService')]
#[Group('MDTExportStringServiceExtractPolygons')]
class MDTExportStringServiceExtractPolygonsTest extends MDTImportStringServiceTestBase
{
    #[Test]
    public function extractObjects_givenRouteWithPolygon_exportsItsClosedOutlineAsOneLine(): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleNonFacadeDungeonRoute();
            Polygon::factory()->withPolyline()->create(['dungeon_route_id' => $dungeonRoute->id]);
            $warnings = new Collection();

            // Act
            $encodedString = app()->make(MDTExportStringServiceInterface::class)
                ->setDungeonRoute($dungeonRoute)
                ->getEncodedString($warnings);

            // Assert
            $this->assertEmpty($warnings);
            $objects = $this->decode($encodedString)['objects'] ?? [];
            $this->assertCount(1, $objects);

            $object = reset($objects);
            $this->assertArrayNotHasKey('t', $object);
            $this->assertContains('ff0000', $object['d']);

            // Three segments of x1, y1, x2, y2: every segment starts where the previous one, or for the first one the last, ended
            $segments = array_chunk(array_values($object['l']), 4);
            $this->assertCount(3, $segments);
            $this->assertEquals(array_slice($segments[2], 2), array_slice($segments[0], 0, 2));
            $this->assertEquals(array_slice($segments[0], 2), array_slice($segments[1], 0, 2));
            $this->assertEquals(array_slice($segments[1], 2), array_slice($segments[2], 0, 2));
            $this->assertNotEquals($segments[0], $segments[1]);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function extractObjects_givenRouteWithPolygon_roundTripsAsOneBrushline(): void
    {
        $dungeonRoute  = null;
        $importedRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleNonFacadeDungeonRoute();
            Polygon::factory()->withPolyline()->create(['dungeon_route_id' => $dungeonRoute->id]);

            // Act
            $importedRoute = $this->importStringToDungeonRoute($this->exportDungeonRouteToString($dungeonRoute));

            // Assert
            $this->assertSame(1, $importedRoute->brushLines()->count());
            $this->assertSame(0, $importedRoute->polygons()->count());
        } finally {
            $importedRoute?->delete();
            $dungeonRoute?->delete();
        }
    }
}
