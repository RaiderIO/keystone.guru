<?php

namespace Tests\Feature\Controller\Ajax;

use App\Logic\Structs\LatLng;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\EnemyPack;
use App\Models\EnemyPatrol;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\MountableArea;
use App\Models\Path;
use App\Models\Polyline;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Closure;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Fixtures\PolylineFixtures;
use Tests\Feature\Traits\GeneratesDungeonRoutes;
use Tests\TestCases\AjaxPublicTestCase;

/**
 * The map editor posts facade coordinates whenever the user drew on the facade floor - the floor id
 * it sends is the facade floor's. AjaxMappingModelBaseController::storeModel() converts those onto
 * the floor they actually belong to before writing, and echoes the facade coordinates back so the
 * client that drew them can still place what it gets in return.
 */
#[Group('Controller')]
#[Group('MapIcon')]
final class AjaxMapEditorFacadeCoordinatesTest extends AjaxPublicTestCase
{
    use GeneratesDungeonRoutes;

    private const int TOO_LONG_VERTEX_COUNT = 2000;

    #[Test]
    public function store_givenMapIconOnFacadeFloor_savesOnRealFloorAndEchoesFacadeCoordinates(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/mapicon', $dungeonRoute->getRouteKey()), $this->mapIconPayload($facadeFloor, $facadeLatLng));

            // Assert - the client gets back exactly what it drew, on the floor it drew it on
            $response->assertCreated();
            $responseArr = json_decode($response->content(), true);
            $this->assertEquals($facadeFloor->id, $responseArr['floor_id']);
            $this->assertEqualsWithDelta($facadeLatLng->getLat(), $responseArr['lat'], 0.0001);
            $this->assertEqualsWithDelta($facadeLatLng->getLng(), $responseArr['lng'], 0.0001);

            // ... while what was stored sits on the real floor, at converted coordinates
            /** @var MapIcon $storedMapIcon */
            $storedMapIcon = MapIcon::query()->findOrFail($responseArr['id']);
            $this->assertEquals($expectedFloor->id, $storedMapIcon->floor_id);
            $this->assertNotEqualsWithDelta($facadeLatLng->getLat(), $storedMapIcon->lat, 0.0001);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenMapIconOnRealFloor_storesCoordinatesVerbatim(): void
    {
        // Arrange
        [$mappingVersion, , , $expectedFloor] = $this->findConvertibleFacadeLocation();

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);
        $latLng       = new LatLng(-100.5, 100.5, $expectedFloor);

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/mapicon', $dungeonRoute->getRouteKey()), $this->mapIconPayload($expectedFloor, $latLng));

            // Assert
            $response->assertCreated();
            $responseArr = json_decode($response->content(), true);

            /** @var MapIcon $storedMapIcon */
            $storedMapIcon = MapIcon::query()->findOrFail($responseArr['id']);
            $this->assertEquals($expectedFloor->id, $storedMapIcon->floor_id);
            $this->assertEqualsWithDelta($latLng->getLat(), $storedMapIcon->lat, 0.0001);
            $this->assertEqualsWithDelta($latLng->getLng(), $storedMapIcon->lng, 0.0001);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenPathOnFacadeFloor_savesVerticesOnRealFloorAndEchoesFacadeVertices(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);
        $polyline     = PolylineFixtures::createPolyline($facadeFloor, collect([$facadeLatLng, $facadeLatLng]));

        try {
            // Act
            $response = $this->post(route('ajax.dungeonroute.path.create', ['dungeonRoute' => $dungeonRoute]), [
                'floor_id' => $facadeFloor->id,
                'polyline' => $polyline,
            ]);

            // Assert - the client gets its own facade vertices back on the facade floor
            $response->assertCreated();
            $responseArr = json_decode($response->content(), true);
            $this->assertEquals($facadeFloor->id, $responseArr['floor_id']);
            $this->assertEquals($polyline['vertices_json'], $responseArr['polyline']['vertices_json']);

            // ... while the stored path and its vertices sit on the real floor
            /** @var Path $storedPath */
            $storedPath = Path::query()->findOrFail($responseArr['id']);
            $this->assertEquals($expectedFloor->id, $storedPath->floor_id);

            /** @var Polyline $storedPolyline */
            $storedPolyline = Polyline::query()->findOrFail($storedPath->polyline_id);
            $this->assertNotEquals($polyline['vertices_json'], $storedPolyline->vertices_json);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenPathOnFacadeFloor_storesItsRealFloorVerticesAtTheBrowsersPrecision(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng] = $this->findConvertibleFacadeLocation();

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);
        $polyline     = PolylineFixtures::createPolyline($facadeFloor, collect([$facadeLatLng, $facadeLatLng]));

        try {
            // Act
            $response = $this->post(route('ajax.dungeonroute.path.create', ['dungeonRoute' => $dungeonRoute]), [
                'floor_id' => $facadeFloor->id,
                'polyline' => $polyline,
            ]);

            // Assert
            $response->assertCreated();
            /** @var Path $storedPath */
            $storedPath = Path::query()->findOrFail($response->json('id'));
            /** @var Polyline $storedPolyline */
            $storedPolyline = Polyline::query()->findOrFail($storedPath->polyline_id);
            $storedVertices = json_decode($storedPolyline->vertices_json, true);
            $this->assertCount(2, $storedVertices);
            foreach ($storedVertices as $storedVertex) {
                $this->assertSame(round($storedVertex['lat'], 6), $storedVertex['lat']);
                $this->assertSame(round($storedVertex['lng'], 6), $storedVertex['lng']);
            }
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenPathOnFacadeFloorTooLongOnceOnItsRealFloor_returnsAVerticesErrorAndCreatesNothing(): void
    {
        // Arrange - one-decimal facade vertices fit the limit, their six-decimal real-floor equivalents do not
        [$mappingVersion, $facadeFloor, $facadeLatLng] = $this->findFacadeLocationTooLongOnlyOnItsRealFloor(self::TOO_LONG_VERTEX_COUNT);

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);
        $polyline     = PolylineFixtures::createPolyline($facadeFloor, collect(array_fill(0, self::TOO_LONG_VERTEX_COUNT, $facadeLatLng)));
        $this->assertLessThanOrEqual(Polyline::VERTICES_JSON_MAX_LENGTH, strlen($polyline['vertices_json']));

        try {
            // Act
            $response = $this->postJson(route('ajax.dungeonroute.path.create', ['dungeonRoute' => $dungeonRoute]), [
                'floor_id' => $facadeFloor->id,
                'polyline' => $polyline,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['polyline.vertices_json']);
            $this->assertSame(0, Path::query()->where('dungeon_route_id', $dungeonRoute->id)->count());
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenBrushlineOnFacadeFloorTooLongOnceOnItsRealFloor_returnsAVerticesErrorAndCreatesNothing(): void
    {
        // Arrange - one-decimal facade vertices fit the limit, their six-decimal real-floor equivalents do not
        [$mappingVersion, $facadeFloor, $facadeLatLng] = $this->findFacadeLocationTooLongOnlyOnItsRealFloor(self::TOO_LONG_VERTEX_COUNT);

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);
        $polyline     = PolylineFixtures::createPolyline($facadeFloor, collect(array_fill(0, self::TOO_LONG_VERTEX_COUNT, $facadeLatLng)));

        try {
            // Act
            $response = $this->postJson(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $dungeonRoute]), [
                'floor_id' => $facadeFloor->id,
                'polyline' => $polyline,
            ]);

            // Assert
            $response->assertUnprocessable();
            $response->assertJsonValidationErrors(['polyline.vertices_json']);
            $this->assertSame(0, Brushline::query()->where('dungeon_route_id', $dungeonRoute->id)->count());
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenMapTextOnFacadeFloor_savesItOnTheRealFloorAndEchoesTheFacadeLocation(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);

        try {
            // Act
            $response = $this->postJson(route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $dungeonRoute]), [
                'floor_id'   => $facadeFloor->id,
                'lat'        => $facadeLatLng->getLat(),
                'lng'        => $facadeLatLng->getLng(),
                'text'       => 'Wait here',
                'color'      => '#ffffff',
                'font_size'  => 12,
                'align'      => 'left',
                'background' => 0,
            ]);

            // Assert
            $response->assertCreated();
            $response->assertJsonPath('floor_id', $facadeFloor->id);
            $this->assertEqualsWithDelta($facadeLatLng->getLat(), $response->json('lat'), 0.001);

            $mapText = $dungeonRoute->mapTexts()->sole();
            $this->assertSame($expectedFloor->id, $mapText->floor_id);

            // The page that shows the facade gets it back on the facade
            $contextMapText = $dungeonRoute->mapContextMapTexts(app(CoordinatesServiceInterface::class), true)->sole();
            $this->assertSame($facadeFloor->id, $contextMapText->floor_id);
            $this->assertEqualsWithDelta($facadeLatLng->getLat(), $contextMapText->lat, 0.001);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function mapText_givenAFacadeAtAnotherScale_coversAsMuchOfTheRoomInEitherStyle(): void
    {
        // Arrange
        $coordinatesService = app(CoordinatesServiceInterface::class);

        [$mappingVersion, $facadeFloor, $facadeLatLng] = $this->findConvertibleFacadeLocation(
            accept: static fn(MappingVersion $mappingVersion, LatLng $latLng): bool => $mappingVersion->getFloorUnionForLatLng(
                $coordinatesService,
                $coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $latLng),
            )?->size < 200,
        );

        // Two points a distance apart on the facade are this much further apart on the floor itself
        $toFloor = static fn(float $lngOffset): LatLng => $coordinatesService->convertFacadeMapLocationToMapLocation(
            $mappingVersion,
            new LatLng($facadeLatLng->getLat(), $facadeLatLng->getLng() + $lngOffset, $facadeFloor),
        );
        $expectedScale = hypot($toFloor(0.1)->getLat() - $toFloor(0)->getLat(), $toFloor(0.1)->getLng() - $toFloor(0)->getLng()) / 0.1;

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);

        try {
            // Act
            $storeResponse = $this->postJson(route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $dungeonRoute]), [
                'floor_id'   => $facadeFloor->id,
                'lat'        => $facadeLatLng->getLat(),
                'lng'        => $facadeLatLng->getLng(),
                'text'       => 'Wait here',
                'color'      => '#ffffff',
                'font_size'  => 24,
                'align'      => 'left',
                'background' => 0,
            ])->assertCreated();
            $mapText        = $dungeonRoute->mapTexts()->sole();
            $showResponse   = $this->getJson(route('ajax.dungeonroute.maptext.show', ['dungeonRoute' => $dungeonRoute, 'mapText' => $mapText]));
            $updateResponse = $this->putJson(
                route('ajax.dungeonroute.maptext.update', ['dungeonRoute' => $dungeonRoute, 'mapText' => $mapText]),
                $mapText->only(['floor_id', 'lat', 'lng', 'text', 'color', 'font_size', 'align', 'background']),
            )->assertOk();

            // Assert: the size itself is that on the facade, whichever style it was saved in
            $this->assertGreaterThan(1.2, $expectedScale);
            $this->assertSame(24, $dungeonRoute->mapTexts()->sole()->font_size);

            $this->assertEquals(1, $storeResponse->json('font_scale'));
            $this->assertEquals(1, $showResponse->json('model_data.coordinates.facade.font_scale'));
            $this->assertEquals(1, $dungeonRoute->mapContextMapTexts($coordinatesService, true)->sole()->font_scale);

            $this->assertEqualsWithDelta($expectedScale, $updateResponse->json('font_scale'), 0.001);
            $this->assertEqualsWithDelta($expectedScale, $showResponse->json('model_data.coordinates.split_floors.font_scale'), 0.001);
            $this->assertEqualsWithDelta($expectedScale, $dungeonRoute->mapContextMapTexts($coordinatesService, false)->sole()->font_scale, 0.001);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function store_givenPolygonOnFacadeFloor_savesVerticesOnRealFloorAndEchoesFacadeVertices(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);
        $polyline     = PolylineFixtures::createPolyline($facadeFloor, collect([$facadeLatLng, $facadeLatLng, $facadeLatLng]));

        try {
            // Act
            $response = $this->postJson(route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $dungeonRoute]), [
                'floor_id' => $facadeFloor->id,
                'polyline' => $polyline,
            ]);

            // Assert
            $response->assertCreated();
            $response->assertJsonPath('floor_id', $facadeFloor->id);
            $response->assertJsonPath('polyline.vertices_json', $polyline['vertices_json']);

            $polygon = $dungeonRoute->polygons()->sole();
            $this->assertSame($expectedFloor->id, $polygon->floor_id);
            $this->assertNotSame($polyline['vertices_json'], $polygon->polyline?->vertices_json);
        } finally {
            $dungeonRoute->delete();
        }
    }

    /**
     * Whether the coordinates need converting is decided by the floor they came in on, not by the
     * acting user's map facade style preference. A client that drew on the facade floor while its
     * user preference says split floors used to have its facade coordinates stored verbatim, which
     * put the object nowhere near where it was drawn.
     */
    #[Test]
    public function store_givenFacadeFloorAndSplitFloorsUserPreference_stillConvertsToTheRealFloor(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $dungeonRoute = $this->createFacadeDungeonRoute($mappingVersion);

        // A persisted preference: the style the request under test resolves for this user
        $user             = User::findOrFail(1);
        $originalMapStyle = $user->map_facade_style;
        $user->update(['map_facade_style' => MapFacadeStyle::SplitFloors]);
        // The authenticated instance is what RequestViewContext::getMapFacadeStyle() reads, so re-auth it
        $this->actingAs(self::freshModel($user));

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/mapicon', $dungeonRoute->getRouteKey()), $this->mapIconPayload($facadeFloor, $facadeLatLng));

            // Assert
            $response->assertCreated();

            /** @var MapIcon $storedMapIcon */
            $storedMapIcon = MapIcon::query()->findOrFail(json_decode($response->content(), true)['id']);
            $this->assertEquals($expectedFloor->id, $storedMapIcon->floor_id);
        } finally {
            $user->update(['map_facade_style' => $originalMapStyle]);

            $dungeonRoute->delete();
        }
    }

    /**
     * The admin map editor never renders the facade, so it posts real floors even for a mapping
     * version that has one. Those coordinates must be stored exactly as they came in - the endpoint
     * used to force the mapping version's facade_enabled to false to guarantee that.
     */
    #[Test]
    public function store_givenEnemyPatrolOnRealFloorOfFacadeMappingVersion_storesVerticesVerbatim(): void
    {
        // Arrange
        [$mappingVersion, , , $realFloor] = $this->findConvertibleFacadeLocation();

        $verticesJson  = json_encode([['lat' => -100.5, 'lng' => 100.5], ['lat' => -120.5, 'lng' => 120.5]]);
        $enemyPatrolId = null;

        try {
            // Act
            $response = $this->post(route('ajax.admin.enemypatrol.create', ['mappingVersion' => $mappingVersion]), [
                'mapping_version_id' => $mappingVersion->id,
                'floor_id'           => $realFloor->id,
                'teeming'            => null,
                'faction'            => 'any',
                'polyline'           => [
                    'color'          => '#f00000',
                    'color_animated' => null,
                    'weight'         => 2,
                    'vertices_json'  => $verticesJson,
                ],
            ]);

            // Assert
            $response->assertCreated();
            $enemyPatrolId = json_decode($response->content(), true)['id'];

            /** @var EnemyPatrol $storedEnemyPatrol */
            $storedEnemyPatrol = EnemyPatrol::query()->findOrFail($enemyPatrolId);
            $this->assertEquals($realFloor->id, $storedEnemyPatrol->floor_id);

            /** @var Polyline $storedPolyline */
            $storedPolyline = Polyline::query()->findOrFail($storedEnemyPatrol->polyline_id);
            $this->assertEquals($verticesJson, $storedPolyline->vertices_json);
        } finally {
            if ($enemyPatrolId !== null) {
                Polyline::query()->where('model_id', $enemyPatrolId)->where('model_class', EnemyPatrol::class)->delete();
                EnemyPatrol::query()->whereKey($enemyPatrolId)->delete();
            }
        }
    }

    /**
     * The admin map editor draws packs on real floors: those vertices and that floor are stored exactly as they came
     * in, the same as when the pack still held its own vertices.
     */
    #[Test]
    public function store_givenEnemyPackOnRealFloorOfFacadeMappingVersion_storesVerticesVerbatim(): void
    {
        // Arrange
        [$mappingVersion, , , $realFloor] = $this->findConvertibleFacadeLocation();

        $verticesJson = json_encode([['lat' => -100.5, 'lng' => 100.5], ['lat' => -120.5, 'lng' => 120.5], ['lat' => -110.5, 'lng' => 130.5]], JSON_THROW_ON_ERROR);
        $enemyPackId  = null;

        try {
            // Act
            $response = $this->post(route('ajax.admin.enemypack.create', ['mappingVersion' => $mappingVersion]), $this->enemyPackPayload($mappingVersion, $realFloor, $verticesJson));

            // Assert
            $response->assertCreated();
            $enemyPackId = json_decode($response->content(), true)['id'];

            /** @var EnemyPack $storedEnemyPack */
            $storedEnemyPack = EnemyPack::query()->findOrFail($enemyPackId);
            $this->assertEquals($realFloor->id, $storedEnemyPack->floor_id);
            self::assertNotNull($storedEnemyPack->polyline);
            $this->assertEquals($verticesJson, $storedEnemyPack->polyline->vertices_json);
        } finally {
            $this->deleteEnemyPack($enemyPackId);
        }
    }

    /**
     * A pack posted on the facade floor goes through the same conversion as every other polyline owner: stored on the
     * real floor its first vertex belongs to - where its enemies live - with the facade vertices echoed back. It used
     * to be stored verbatim on the facade floor, which left it on a floor that the split floors view never shows.
     */
    #[Test]
    public function store_givenEnemyPackOnFacadeFloor_savesVerticesOnRealFloorAndEchoesFacadeVertices(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $verticesJson = json_encode([$facadeLatLng->toArray(), $facadeLatLng->toArray(), $facadeLatLng->toArray()], JSON_THROW_ON_ERROR);
        $enemyPackId  = null;

        try {
            // Act
            $response = $this->post(route('ajax.admin.enemypack.create', ['mappingVersion' => $mappingVersion]), $this->enemyPackPayload($mappingVersion, $facadeFloor, $verticesJson));

            // Assert - the client gets its own facade vertices back on the facade floor
            $response->assertCreated();
            $responseArr = json_decode($response->content(), true);
            $enemyPackId = $responseArr['id'];
            $this->assertEquals($facadeFloor->id, $responseArr['floor_id']);
            $this->assertEquals($verticesJson, $responseArr['polyline']['vertices_json']);

            // ... while the stored pack and its vertices sit on the real floor
            /** @var EnemyPack $storedEnemyPack */
            $storedEnemyPack = EnemyPack::query()->findOrFail($enemyPackId);
            $this->assertEquals($expectedFloor->id, $storedEnemyPack->floor_id);
            self::assertNotNull($storedEnemyPack->polyline);
            $this->assertNotEquals($verticesJson, $storedEnemyPack->polyline->vertices_json);

            // ... and the facade map context converts them back to what was drawn
            $mapContextEnemyPack = $mappingVersion->mapContextEnemyPacks(app(CoordinatesServiceInterface::class), true)
                ->firstOrFail(static fn(EnemyPack $enemyPack) => $enemyPack->id === $enemyPackId);
            $this->assertEquals($facadeFloor->id, $mapContextEnemyPack->floor_id);
            self::assertNotNull($mapContextEnemyPack->polyline);
            foreach (json_decode($mapContextEnemyPack->polyline->vertices_json, true) as $vertex) {
                $this->assertEqualsWithDelta($facadeLatLng->getLat(), $vertex['lat'], 0.0001);
                $this->assertEqualsWithDelta($facadeLatLng->getLng(), $vertex['lng'], 0.0001);
            }
        } finally {
            $this->deleteEnemyPack($enemyPackId);
        }
    }

    /**
     * The admin map editor draws mountable areas on real floors: those vertices and that floor are stored exactly as
     * they came in.
     */
    #[Test]
    public function store_givenMountableAreaOnRealFloorOfFacadeMappingVersion_storesVerticesVerbatim(): void
    {
        // Arrange
        [$mappingVersion, , , $realFloor] = $this->findConvertibleFacadeLocation();

        $verticesJson    = json_encode([['lat' => -100.5, 'lng' => 100.5], ['lat' => -120.5, 'lng' => 120.5], ['lat' => -110.5, 'lng' => 130.5]], JSON_THROW_ON_ERROR);
        $mountableAreaId = null;

        try {
            // Act
            $response = $this->post(route('ajax.admin.mountablearea.create', ['mappingVersion' => $mappingVersion]), $this->mountableAreaPayload($mappingVersion, $realFloor, $verticesJson));

            // Assert
            $response->assertCreated();
            $mountableAreaId = json_decode($response->content(), true)['id'];

            /** @var MountableArea $storedMountableArea */
            $storedMountableArea = MountableArea::query()->findOrFail($mountableAreaId);
            $this->assertEquals($realFloor->id, $storedMountableArea->floor_id);
            self::assertNotNull($storedMountableArea->polyline);
            $this->assertEquals($verticesJson, $storedMountableArea->polyline->vertices_json);
        } finally {
            $this->deleteMountableArea($mountableAreaId);
        }
    }

    /**
     * A mountable area posted on the facade floor is stored on the real floor its first vertex belongs to, with the
     * facade vertices echoed back, and the facade map context converts it back to what was drawn.
     */
    #[Test]
    public function store_givenMountableAreaOnFacadeFloor_savesVerticesOnRealFloorAndEchoesFacadeVertices(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $verticesJson    = json_encode([$facadeLatLng->toArray(), $facadeLatLng->toArray(), $facadeLatLng->toArray()], JSON_THROW_ON_ERROR);
        $mountableAreaId = null;

        try {
            // Act
            $response = $this->post(route('ajax.admin.mountablearea.create', ['mappingVersion' => $mappingVersion]), $this->mountableAreaPayload($mappingVersion, $facadeFloor, $verticesJson));

            // Assert - the client gets its own facade vertices back on the facade floor
            $response->assertCreated();
            $responseArr     = json_decode($response->content(), true);
            $mountableAreaId = $responseArr['id'];
            $this->assertEquals($facadeFloor->id, $responseArr['floor_id']);
            $this->assertEquals($verticesJson, $responseArr['polyline']['vertices_json']);

            // ... while the stored area and its vertices sit on the real floor
            /** @var MountableArea $storedMountableArea */
            $storedMountableArea = MountableArea::query()->findOrFail($mountableAreaId);
            $this->assertEquals($expectedFloor->id, $storedMountableArea->floor_id);
            self::assertNotNull($storedMountableArea->polyline);
            $this->assertNotEquals($verticesJson, $storedMountableArea->polyline->vertices_json);

            // ... and the facade map context converts them back to what was drawn
            $mapContextMountableArea = $mappingVersion->mapContextMountableAreas(app(CoordinatesServiceInterface::class), true)
                ->firstOrFail(static fn(MountableArea $mountableArea) => $mountableArea->id === $mountableAreaId);
            $this->assertEquals($facadeFloor->id, $mapContextMountableArea->floor_id);
            self::assertNotNull($mapContextMountableArea->polyline);
            foreach (json_decode($mapContextMountableArea->polyline->vertices_json, true) as $vertex) {
                $this->assertEqualsWithDelta($facadeLatLng->getLat(), $vertex['lat'], 0.0001);
                $this->assertEqualsWithDelta($facadeLatLng->getLng(), $vertex['lng'], 0.0001);
            }
        } finally {
            $this->deleteMountableArea($mountableAreaId);
        }
    }

    /**
     * A floor union positions a floor onto the facade floor, so its own floor_id IS the facade floor
     * and its lat/lng are facade coordinates. Converting them would move every floor it places.
     */
    #[Test]
    public function store_givenFloorUnionOnFacadeFloor_storesCoordinatesVerbatim(): void
    {
        // Arrange
        [$mappingVersion, $facadeFloor, $facadeLatLng, $expectedFloor] = $this->findConvertibleFacadeLocation();

        $floorUnionId = null;

        try {
            // Act
            $response = $this->post(sprintf('/ajax/admin/mappingVersion/%d/floorunion', $mappingVersion->id), [
                'id'                 => -1,
                'mapping_version_id' => $mappingVersion->id,
                'floor_id'           => $facadeFloor->id,
                'target_floor_id'    => $expectedFloor->id,
                'lat'                => $facadeLatLng->getLat(),
                'lng'                => $facadeLatLng->getLng(),
                'size'               => 100,
                'rotation'           => 0,
            ]);

            // Assert
            $response->assertCreated();
            $floorUnionId = json_decode($response->content(), true)['id'];

            /** @var FloorUnion $storedFloorUnion */
            $storedFloorUnion = FloorUnion::query()->findOrFail($floorUnionId);
            $this->assertEquals($facadeFloor->id, $storedFloorUnion->floor_id);
            // The column itself only holds 2 decimals - a conversion would move it far further than that
            $this->assertEqualsWithDelta($facadeLatLng->getLat(), $storedFloorUnion->lat, 0.01);
            $this->assertEqualsWithDelta($facadeLatLng->getLng(), $storedFloorUnion->lng, 0.01);
        } finally {
            if ($floorUnionId !== null) {
                FloorUnion::query()->whereKey($floorUnionId)->delete();
            }
        }
    }

    /**
     * Finds a seeded facade mapping version together with a facade lat/lng that genuinely converts
     * onto another floor at other coordinates. A facade point outside every floor union area converts
     * to itself, which would make these tests assert nothing.
     *
     * @param  int|null                                                $precision Decimals to round the facade location to before it is checked
     * @param  (Closure(MappingVersion, LatLng): bool)|null            $accept    Further requirement the facade location must meet
     * @return array{0: MappingVersion, 1: Floor, 2: LatLng, 3: Floor}
     */
    private function findConvertibleFacadeLocation(?int $precision = null, ?Closure $accept = null): array
    {
        /** @var CoordinatesServiceInterface $coordinatesService */
        $coordinatesService = app(CoordinatesServiceInterface::class);

        return $this->findDungeon(
            facadeEnabled: true,
            resolve:       static function ($dungeon, MappingVersion $mappingVersion) use ($coordinatesService, $precision, $accept) {
                $mappingVersion->load(['floorUnions.floor', 'floorUnions.floorUnionAreas']);

                /** @var FloorUnion $floorUnion */
                foreach ($mappingVersion->floorUnions as $floorUnion) {
                    /** @var FloorUnionArea $floorUnionArea */
                    foreach ($floorUnion->floorUnionAreas as $floorUnionArea) {
                        /** @var Collection<int, LatLng> $vertices */
                        $vertices = $floorUnionArea->getDecodedLatLngs();

                        if ($vertices->isEmpty()) {
                            continue;
                        }

                        // The centroid of the area is the point most likely to sit inside it
                        $facadeLatLng = new LatLng(
                            (float)$vertices->avg(static fn(LatLng $latLng) => $latLng->getLat()),
                            (float)$vertices->avg(static fn(LatLng $latLng) => $latLng->getLng()),
                            $floorUnion->floor,
                        );

                        if ($precision !== null) {
                            $facadeLatLng = new LatLng($facadeLatLng->getLat($precision), $facadeLatLng->getLng($precision), $floorUnion->floor);
                        }

                        $converted = $coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $facadeLatLng);

                        // A floor union can overlay its target floor 1:1 (Darkflame Cleft), changing the floor but not the coordinates
                        if ($converted->getFloor()?->id !== $floorUnion->floor_id
                            && abs($converted->getLat() - $facadeLatLng->getLat()) > 0.0001
                            && ($accept === null || $accept($mappingVersion, $facadeLatLng))) {
                            return [$mappingVersion, $floorUnion->floor, $facadeLatLng, $converted->getFloor()];
                        }
                    }
                }

                return null;
            },
        )[2];
    }

    /**
     * Finds a one-decimal facade location that fits Polyline::VERTICES_JSON_MAX_LENGTH $vertexCount times over while
     * its six-decimal real-floor equivalent does not. Not every location qualifies: a floor union with a round size
     * and no rotation (size 80 scales by 3.2) maps one-decimal facade coordinates onto three-decimal real ones.
     *
     * @return array{0: MappingVersion, 1: Floor, 2: LatLng, 3: Floor}
     */
    private function findFacadeLocationTooLongOnlyOnItsRealFloor(int $vertexCount): array
    {
        /** @var CoordinatesServiceInterface $coordinatesService */
        $coordinatesService = app(CoordinatesServiceInterface::class);

        return $this->findConvertibleFacadeLocation(
            precision: 1,
            accept:    static function (MappingVersion $mappingVersion, LatLng $facadeLatLng) use ($coordinatesService, $vertexCount): bool {
                // As SavesPolylines converts them: the first vertex picks the real floor, the others are forced onto it
                $firstLatLng = $coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $facadeLatLng);
                $otherLatLng = $coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $facadeLatLng, $firstLatLng->getFloor());

                $facadeVertices = array_fill(0, $vertexCount, $facadeLatLng->toArray());
                $realVertices   = [
                    ['lat' => $firstLatLng->getLat(6), 'lng' => $firstLatLng->getLng(6)],
                    ...array_fill(0, $vertexCount - 1, ['lat' => $otherLatLng->getLat(6), 'lng' => $otherLatLng->getLng(6)]),
                ];

                return strlen(json_encode($facadeVertices, JSON_THROW_ON_ERROR)) <= Polyline::VERTICES_JSON_MAX_LENGTH
                    && strlen(json_encode($realVertices, JSON_THROW_ON_ERROR)) > Polyline::VERTICES_JSON_MAX_LENGTH;
            },
        );
    }

    private function createFacadeDungeonRoute(MappingVersion $mappingVersion): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'dungeon_id'         => $mappingVersion->dungeon_id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
    }

    /** @return array<string, mixed> */
    private function enemyPackPayload(MappingVersion $mappingVersion, Floor $floor, string $verticesJson): array
    {
        return [
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $floor->id,
            'teeming'            => null,
            'faction'            => 'any',
            'label'              => 'Enemy pack',
            'polyline'           => [
                'color'          => '#f00000',
                'color_animated' => null,
                'weight'         => EnemyPack::DEFAULT_WEIGHT,
                'vertices_json'  => $verticesJson,
            ],
        ];
    }

    private function deleteEnemyPack(?int $enemyPackId): void
    {
        if ($enemyPackId === null) {
            return;
        }

        Polyline::query()->where('model_id', $enemyPackId)->where('model_class', EnemyPack::class)->delete();
        EnemyPack::query()->whereKey($enemyPackId)->delete();
    }

    /** @return array<string, mixed> */
    private function mountableAreaPayload(MappingVersion $mappingVersion, Floor $floor, string $verticesJson): array
    {
        return [
            'id'                 => 0,
            'mapping_version_id' => $mappingVersion->id,
            'floor_id'           => $floor->id,
            'speed'              => null,
            'polyline'           => [
                'color'          => MountableArea::DEFAULT_COLOR,
                'color_animated' => null,
                'weight'         => MountableArea::DEFAULT_WEIGHT,
                'vertices_json'  => $verticesJson,
            ],
        ];
    }

    private function deleteMountableArea(?int $mountableAreaId): void
    {
        if ($mountableAreaId === null) {
            return;
        }

        Polyline::query()->where('model_id', $mountableAreaId)->where('model_class', MountableArea::class)->delete();
        MountableArea::query()->whereKey($mountableAreaId)->delete();
    }

    /** @return array<string, mixed> */
    private function mapIconPayload(Floor $floor, LatLng $latLng): array
    {
        return [
            'floor_id'                   => $floor->id,
            'lat'                        => $latLng->getLat(),
            'lng'                        => $latLng->getLng(),
            'map_icon_type_id'           => MapIconType::query()->firstOrFail()->id,
            'team_id'                    => null,
            'linked_awakened_obelisk_id' => null,
            'comment'                    => 'Facade coordinate test',
            'permanent_tooltip'          => false,
            'seasonal_index'             => null,
        ];
    }
}
