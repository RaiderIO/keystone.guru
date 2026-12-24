<?php

namespace Tests\Feature\Console\Commands\Mapping;

use App\Console\Commands\Mapping\Save;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\Dungeon;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteEnemyRaidMarker;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\MapText;
use App\Models\MapTextAlign;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\RaidMarker;
use App\SeederHelpers\RelationImport\Mapping\DungeonRouteRelationMapping;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DungeonDataSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * What mapping:save writes for a demo route has to come back out of DungeonDataSeeder. Both run here for
 * one dungeon only: the whole command rewrites the committed seeder files, and the whole seeder every mapping table.
 */
#[Group('MappingSave')]
#[Group('DungeonDataSeeder')]
#[Group('full')]
final class SaveDemoRoutesTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string VERTICES_JSON = '[{"lat":-100.5,"lng":100.25},{"lat":-110,"lng":120},{"lat":-120.75,"lng":110}]';

    private Dungeon $dungeon;

    private Floor $floor;

    private DungeonRoute $demoRoute;

    private string $exportDirectory;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->exportDirectory = sprintf('%s/%s', sys_get_temp_dir(), uniqid('demo_routes_'));

        // The kill zone parser looks its enemies up in the table that only exists during a seed
        $enemiesTempTable = DatabaseSeeder::getTempTableName(Enemy::class);
        DB::statement(sprintf('DROP TABLE IF EXISTS %s;', $enemiesTempTable));
        DB::statement(sprintf('CREATE TABLE %s LIKE %s;', $enemiesTempTable, (new Enemy())->getTable()));

        $this->dungeon   = $this->createDungeon();
        $this->floor     = $this->dungeon->floors()->firstOrFail();
        $this->demoRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $this->dungeon->id,
            'mapping_version_id' => $this->dungeon->mappingVersions()->firstOrFail()->id,
            'expires_at'         => null,
            'demo'               => true,
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            if (isset($this->dungeon)) {
                $this->deleteDemoRoutes();
            }
            Schema::dropIfExists(DatabaseSeeder::getTempTableName(Enemy::class));
            File::deleteDirectory($this->exportDirectory);
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function saveDungeonDungeonRoutes_givenDemoRouteWithBrushline_loadsTheSameBrushlineOnEverySeed(): void
    {
        // Arrange
        $brushline = Brushline::create(['dungeon_route_id' => $this->demoRoute->id, 'floor_id' => $this->floor->id, 'polyline_id' => -1]);
        $polyline  = $this->createPolyline($brushline);
        $brushline->update(['polyline_id' => $polyline->id]);
        $polylineCount = Polyline::query()->where('model_class', Brushline::class)->count();

        // Act
        $this->exportAndLoadTwice();

        // Assert
        $brushlines = Brushline::query()->where('floor_id', $this->floor->id)->get();
        $this->assertCount(1, $brushlines);
        $this->assertBelongsToReloadedDemoRoute($brushlines->firstOrFail());
        $this->assertPolylineRestored($brushlines->firstOrFail());
        $this->assertSame($polylineCount, Polyline::query()->where('model_class', Brushline::class)->count());
    }

    #[Test]
    public function saveDungeonDungeonRoutes_givenDemoRouteWithArrow_loadsTheSameArrowOnEverySeed(): void
    {
        // Arrange
        $arrow    = Arrow::create(['dungeon_route_id' => $this->demoRoute->id, 'floor_id' => $this->floor->id, 'polyline_id' => -1]);
        $polyline = $this->createPolyline($arrow);
        $arrow->update(['polyline_id' => $polyline->id]);
        $polylineCount = Polyline::query()->where('model_class', Arrow::class)->count();

        // Act
        $this->exportAndLoadTwice();

        // Assert
        $arrows = Arrow::query()->where('floor_id', $this->floor->id)->get();
        $this->assertCount(1, $arrows);
        $this->assertBelongsToReloadedDemoRoute($arrows->firstOrFail());
        $this->assertPolylineRestored($arrows->firstOrFail());
        $this->assertSame($polylineCount, Polyline::query()->where('model_class', Arrow::class)->count());
    }

    #[Test]
    public function saveDungeonDungeonRoutes_givenDemoRouteWithPolygon_loadsTheSamePolygonOnEverySeed(): void
    {
        // Arrange
        $polygon = Polygon::factory()->create([
            'dungeon_route_id' => $this->demoRoute->id,
            'floor_id'         => $this->floor->id,
            'fill_opacity'     => 65,
        ]);
        $polyline = $this->createPolyline($polygon);
        $polygon->update(['polyline_id' => $polyline->id]);
        $polylineCount = Polyline::query()->where('model_class', Polygon::class)->count();

        // Act
        $this->exportAndLoadTwice();

        // Assert
        $polygons = Polygon::query()->where('floor_id', $this->floor->id)->get();
        $this->assertCount(1, $polygons);
        $this->assertBelongsToReloadedDemoRoute($polygons->firstOrFail());
        $this->assertSame(65, $polygons->firstOrFail()->fill_opacity);
        $this->assertPolylineRestored($polygons->firstOrFail());
        $this->assertSame($polylineCount, Polyline::query()->where('model_class', Polygon::class)->count());
    }

    #[Test]
    public function saveDungeonDungeonRoutes_givenDemoRouteWithMapText_loadsTheSameMapTextOnEverySeed(): void
    {
        // Arrange
        $attributes = [
            'lat'        => -101.5,
            'lng'        => 222.25,
            'text'       => "Skip <this> pack\n\"é\"",
            'color'      => '#12ab34',
            'font_size'  => 24,
            'align'      => MapTextAlign::Right,
            'background' => true,
            'rotation'   => 45,
        ];
        MapText::factory()->create([
            'dungeon_route_id' => $this->demoRoute->id,
            'floor_id'         => $this->floor->id,
            ...$attributes,
        ]);

        // Act
        $this->exportAndLoadTwice();

        // Assert
        $mapTexts = MapText::query()->where('floor_id', $this->floor->id)->get();
        $this->assertCount(1, $mapTexts);
        $this->assertBelongsToReloadedDemoRoute($mapTexts->firstOrFail());
        $this->assertEquals($attributes, $mapTexts->firstOrFail()->only(array_keys($attributes)));
    }

    #[Test]
    public function saveDungeonDungeonRoutes_givenDemoRouteWithEnemyRaidMarker_loadsTheSameRaidMarkerOnEverySeed(): void
    {
        // Arrange
        /** @var Enemy $enemy */
        $enemy = Enemy::query()->whereNotNull('mdt_id')->whereNotNull('npc_id')->firstOrFail();
        DB::statement(sprintf(
            'INSERT INTO %s SELECT * FROM %s WHERE id = ?;',
            DatabaseSeeder::getTempTableName(Enemy::class),
            $enemy->getTable(),
        ), [$enemy->id]);
        DungeonRouteEnemyRaidMarker::create([
            'dungeon_route_id' => $this->demoRoute->id,
            'raid_marker_id'   => RaidMarker::ALL['skull'],
            'enemy_id'         => $enemy->id,
        ]);
        $enemyRaidMarkerCount = DungeonRouteEnemyRaidMarker::query()->count();

        // Act
        $exportedDemoRoute = $this->exportDemoRoute();

        // Assert - any other key would reach the insert of the loader, which aborts the seed on an unknown column
        $this->assertSame(
            [['enemy_id' => $enemy->id, 'raid_marker_id' => RaidMarker::ALL['skull']]],
            $exportedDemoRoute['enemy_raid_markers'],
        );

        // Act
        $this->loadDemoRoute();
        $this->loadDemoRoute();

        // Assert
        $enemyRaidMarkers = DungeonRouteEnemyRaidMarker::query()
            ->where('dungeon_route_id', $this->findReloadedDemoRoute()->id)
            ->get();
        $this->assertCount(1, $enemyRaidMarkers);
        $this->assertSame([
            'raid_marker_id' => RaidMarker::ALL['skull'],
            'enemy_id'       => $enemy->id,
            'npc_id'         => $enemy->getMdtNpcId(),
            'mdt_id'         => $enemy->mdt_id,
        ], $enemyRaidMarkers->firstOrFail()->only(['raid_marker_id', 'enemy_id', 'npc_id', 'mdt_id']));
        $this->assertSame($enemyRaidMarkerCount, DungeonRouteEnemyRaidMarker::query()->count());
    }

    #[Test]
    public function saveDungeonDungeonRoutes_givenDemoRouteUnchangedSinceTheSeed_exportsTheSameFile(): void
    {
        // Arrange
        $this->exportDemoRoute();
        $exportedJson = File::get($this->getExportFilePath());
        $this->travelTo(now()->addDay()->startOfSecond());
        $this->loadDemoRoute();

        // Act
        $this->exportDemoRoute();

        // Assert
        $this->assertSame($exportedJson, File::get($this->getExportFilePath()));
        $this->assertEquals(now(), $this->findReloadedDemoRoute()->content_updated_at);
    }

    private function exportAndLoadTwice(): void
    {
        $this->exportDemoRoute();
        $this->loadDemoRoute();
        $this->loadDemoRoute();
    }

    /**
     * @return array<string, mixed> The demo route as it is in the file
     */
    private function exportDemoRoute(): array
    {
        $this->dungeon->unsetRelation('dungeonRoutesForExport');
        new ReflectionMethod(Save::class, 'saveDungeonDungeonRoutes')->invoke(app(Save::class), $this->dungeon, $this->exportDirectory);

        $exportedDemoRoutes = json_decode(File::get($this->getExportFilePath()), true, 512, JSON_THROW_ON_ERROR);
        $this->assertCount(1, $exportedDemoRoutes);

        return $exportedDemoRoutes[0];
    }

    /**
     * Does what a seed does: delete the demo routes, then load the file.
     */
    private function loadDemoRoute(): void
    {
        $this->deleteDemoRoutes();

        new ReflectionMethod(DungeonDataSeeder::class, 'loadModelsFromFile')->invoke(
            new DungeonDataSeeder(),
            $this->getExportFilePath(),
            new DungeonRouteRelationMapping(),
        );
    }

    private function getExportFilePath(): string
    {
        return sprintf('%s/%s', $this->exportDirectory, new DungeonRouteRelationMapping()->getFileName());
    }

    private function findReloadedDemoRoute(): DungeonRoute
    {
        $reloadedDemoRoute = DungeonRoute::query()->where('public_key', $this->demoRoute->public_key)->firstOrFail();
        $this->assertNotSame($this->demoRoute->id, $reloadedDemoRoute->id);

        return $reloadedDemoRoute;
    }

    private function deleteDemoRoutes(): void
    {
        foreach (DungeonRoute::query()->where('dungeon_id', $this->dungeon->id)->pluck('id') as $dungeonRouteId) {
            DungeonRoute::findOrFail((int)$dungeonRouteId)->delete();
        }
    }

    private function createPolyline(Arrow|Brushline|Polygon $model): Polyline
    {
        return Polyline::create([
            'model_id'       => $model->id,
            'model_class'    => $model::class,
            'color'          => '#ff0000',
            'color_animated' => '#00ff00',
            'weight'         => 7,
            'vertices_json'  => self::VERTICES_JSON,
        ]);
    }

    private function assertBelongsToReloadedDemoRoute(Arrow|Brushline|Polygon|MapText $model): void
    {
        $this->assertSame($this->findReloadedDemoRoute()->id, $model->dungeon_route_id);
    }

    private function assertPolylineRestored(Arrow|Brushline|Polygon $model): void
    {
        $polyline = $model->polyline;

        $this->assertNotNull($polyline);
        $this->assertSame($polyline->id, $model->polyline_id);
        $this->assertSame([
            'color'          => '#ff0000',
            'color_animated' => '#00ff00',
            'weight'         => 7,
            'vertices_json'  => self::VERTICES_JSON,
        ], $polyline->only(['color', 'color_animated', 'weight', 'vertices_json']));
    }
}
