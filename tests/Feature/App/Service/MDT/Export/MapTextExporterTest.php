<?php

namespace Tests\Feature\App\Service\MDT\Export;

use App\Models\MapText;
use App\Service\MDT\Export\MapTextExporter;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\App\Service\MDT\MDTExportStringServiceTestBase;
use Tests\Tier\Tier;

#[Group('MDTExportStringService')]
#[Group('MapTexts')]
#[Group(Tier::FULL)]
final class MapTextExporterTest extends MDTExportStringServiceTestBase
{
    #[Test]
    #[DataProvider('export_pipes_dataProvider')]
    public function export_givenPipesInAMapText_escapesTheOnesTheMapShows(string $text, string $expected): void
    {
        $dungeonRoute = null;

        try {
            // Arrange
            $dungeonRoute = $this->getMDTCompatibleNonFacadeDungeonRoute();
            MapText::factory()->create(['dungeon_route_id' => $dungeonRoute->id, 'text' => $text]);

            // Act
            $objects = app(MapTextExporter::class)->export($dungeonRoute, collect());

            // Assert
            $this->assertCount(1, $objects);
            $this->assertSame($expected, $objects[0]['d'][5]);
        } finally {
            $dungeonRoute?->delete();
        }
    }

    /**
     * The same table as in maptextmarkup.test.js.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public static function export_pipes_dataProvider(): array
    {
        $cases = json_decode((string)file_get_contents(__DIR__ . '/../../../../../Fixtures/map_text_pipes.json'), true, flags: JSON_THROW_ON_ERROR);

        return array_map(static fn(array $case): array => [$case['text'], $case['mdt']], array_column($cases, null, 'name'));
    }
}
