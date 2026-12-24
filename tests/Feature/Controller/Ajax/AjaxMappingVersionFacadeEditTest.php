<?php

namespace Tests\Feature\Controller\Ajax;

use App\Logic\Structs\LatLng;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\Enemy;
use App\Models\EnemyForcesCheckpoint;
use App\Models\EnemyPack;
use App\Models\EnemyPatrol;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Mapping\MappingVersion;
use App\Models\MountableArea;
use App\Models\Polyline;
use App\Service\Coordinates\CoordinatesServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

/**
 * The mapping version editor's facade mode posts every map object on the facade floor. Each save must end up on the
 * zone floor under it, and a location that belongs to no zone floor must never be stored on the facade.
 */
#[Group('Controller')]
#[Group('Mapping')]
#[Group(Tier::FULL)]
final class AjaxMappingVersionFacadeEditTest extends AjaxPublicTestCase
{
    use ProvidesDungeon;

    private const string TYPE_ENEMY                       = 'enemy';
    private const string TYPE_MAP_ICON                    = 'mapicon';
    private const string TYPE_DUNGEON_START               = 'dungeonstart';
    private const string TYPE_DUNGEON_FLOOR_SWITCH_MARKER = 'dungeonfloorswitchmarker';
    private const string TYPE_ENEMY_FORCES_CHECKPOINT     = 'enemyforcescheckpoint';
    private const string TYPE_DUNGEON_TRANSPORT           = 'dungeontransport';

    private const string TYPE_ENEMY_PATROL   = 'enemypatrol';
    private const string TYPE_ENEMY_PACK     = 'enemypack';
    private const string TYPE_MOUNTABLE_AREA = 'mountablearea';

    private const array MODEL_CLASSES = [
        self::TYPE_ENEMY                       => Enemy::class,
        self::TYPE_MAP_ICON                    => MapIcon::class,
        self::TYPE_DUNGEON_START               => DungeonStart::class,
        self::TYPE_DUNGEON_FLOOR_SWITCH_MARKER => DungeonFloorSwitchMarker::class,
        self::TYPE_ENEMY_FORCES_CHECKPOINT     => EnemyForcesCheckpoint::class,
        self::TYPE_DUNGEON_TRANSPORT           => DungeonTransport::class,
        self::TYPE_ENEMY_PATROL                => EnemyPatrol::class,
        self::TYPE_ENEMY_PACK                  => EnemyPack::class,
        self::TYPE_MOUNTABLE_AREA              => MountableArea::class,
    ];

    /**
     * The facade location search scans every facade mapping version and is the bulk of this class' runtime; the seeded
     * floor union areas it reads are never written here, so the result is kept as ids and coordinates per class.
     *
     * @var array{mappingVersionId: int, facadeFloorId: int, firstFloorId: int, secondFloorId: int, inFirstArea: array{float, float, int}, inSecondArea: array{float, float, int}, outside: array{float, float, int}}|null
     */
    private static ?array $facadeLocationIds = null;

    private int $lastMappingChangeLogId;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        MappingChangeLog::query()->where('id', '>', $this->lastMappingChangeLogId)->delete();

        parent::tearDown();
    }

    #[\Override]
    public static function tearDownAfterClass(): void
    {
        self::$facadeLocationIds = null;

        parent::tearDownAfterClass();
    }

    #[Test]
    #[DataProvider('pointType_dataProvider')]
    public function store_givenPointOnFacadeFloor_storesItOnTheZoneFloorUnderIt(string $type): void
    {
        // Arrange
        $locations = $this->findFacadeLocations();
        $expected  = $this->convert($locations, $locations['inFirstArea']);
        $modelId   = null;

        try {
            // Act
            $response = $this->postJson(
                $this->storeUrl($locations['mappingVersion'], $type),
                $this->pointPayload($type, $locations, $locations['inFirstArea']),
            );

            // Assert
            $response->assertSuccessful();
            $modelId = $response->json('id');
            $this->assertSame($locations['facadeFloor']->id, $response->json('floor_id'));

            /** @var Model $stored */
            $stored = self::MODEL_CLASSES[$type]::query()->findOrFail($modelId);
            $this->assertSame($locations['firstFloor']->id, $stored->getAttribute('floor_id'));
            $this->assertEqualsWithDelta($expected->getLat(), $stored->getAttribute('lat'), 0.01);
            $this->assertEqualsWithDelta($expected->getLng(), $stored->getAttribute('lng'), 0.01);
        } finally {
            $this->deleteModel($type, $modelId);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function pointType_dataProvider(): array
    {
        return [
            'enemy'                       => [self::TYPE_ENEMY],
            'map icon'                    => [self::TYPE_MAP_ICON],
            'dungeon start'               => [self::TYPE_DUNGEON_START],
            'dungeon floor switch marker' => [self::TYPE_DUNGEON_FLOOR_SWITCH_MARKER],
            'enemy forces checkpoint'     => [self::TYPE_ENEMY_FORCES_CHECKPOINT],
            'dungeon transport'           => [self::TYPE_DUNGEON_TRANSPORT],
        ];
    }

    #[Test]
    #[DataProvider('polylineType_dataProvider')]
    public function store_givenPolylineOnFacadeFloor_storesItOnTheZoneFloorUnderIt(string $type): void
    {
        // Arrange
        $locations = $this->findFacadeLocations();
        $inside    = $locations['inFirstArea'];
        $expected  = $this->convert($locations, $inside);
        $modelId   = null;

        try {
            // Act
            $response = $this->postJson(
                $this->storeUrl($locations['mappingVersion'], $type),
                $this->polylinePayload($type, $locations, [$inside, $inside, $inside]),
            );

            // Assert
            $response->assertSuccessful();
            $modelId = $response->json('id');

            /** @var Model&EnemyPatrol $stored */
            $stored = self::MODEL_CLASSES[$type]::query()->findOrFail($modelId);
            $this->assertSame($locations['firstFloor']->id, $stored->getAttribute('floor_id'));
            $vertices = json_decode($stored->polyline->vertices_json ?? '[]', true);
            $this->assertCount(3, $vertices);
            $this->assertEqualsWithDelta($expected->getLat(), $vertices[0]['lat'], 0.0001);
            $this->assertEqualsWithDelta($expected->getLng(), $vertices[0]['lng'], 0.0001);
        } finally {
            $this->deleteModel($type, $modelId);
        }
    }

    /**
     * @return array<string, array{string}>
     */
    public static function polylineType_dataProvider(): array
    {
        return [
            'enemy patrol'   => [self::TYPE_ENEMY_PATROL],
            'enemy pack'     => [self::TYPE_ENEMY_PACK],
            'mountable area' => [self::TYPE_MOUNTABLE_AREA],
        ];
    }

    #[Test]
    public function store_givenNewPointOutsideEveryFloorUnionArea_returnsAValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        $locations = $this->findFacadeLocations();
        $before    = MapIcon::query()->where('mapping_version_id', $locations['mappingVersion']->id)->count();

        // Act
        $response = $this->postJson(
            $this->storeUrl($locations['mappingVersion'], self::TYPE_MAP_ICON),
            $this->pointPayload(self::TYPE_MAP_ICON, $locations, $locations['outside']),
        );

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['lat' => __('validation.custom.facade_location.outside_floor_union_areas')]);
        $this->assertSame($before, MapIcon::query()->where('mapping_version_id', $locations['mappingVersion']->id)->count());
    }

    #[Test]
    public function store_givenExistingPointMovedOutsideEveryFloorUnionArea_keepsItOnItsOwnFloor(): void
    {
        // Arrange
        $locations    = $this->findFacadeLocations();
        $expected     = $this->convert($locations, $locations['outside'], $locations['secondFloor']);
        $dungeonStart = DungeonStart::factory()->create([
            'mapping_version_id' => $locations['mappingVersion']->id,
            'floor_id'           => $locations['secondFloor']->id,
            'lat'                => -10,
            'lng'                => 10,
        ]);

        try {
            // Act
            $response = $this->putJson(
                route('ajax.admin.dungeonstart.update', ['mappingVersion' => $locations['mappingVersion'], 'dungeonStart' => $dungeonStart]),
                $this->pointPayload(self::TYPE_DUNGEON_START, $locations, $locations['outside']),
            );

            // Assert
            $response->assertOk();
            $dungeonStart->refresh();
            $this->assertSame($locations['secondFloor']->id, $dungeonStart->floor_id);
            $this->assertEqualsWithDelta($expected->getLat(), $dungeonStart->lat, 0.01);
            $this->assertEqualsWithDelta($expected->getLng(), $dungeonStart->lng, 0.01);
        } finally {
            $dungeonStart->delete();
        }
    }

    #[Test]
    public function store_givenPolylineInTheFloorUnionAreasOfTwoFloors_returnsAValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        $locations = $this->findFacadeLocations();
        $before    = MountableArea::query()->where('mapping_version_id', $locations['mappingVersion']->id)->count();

        // Act
        $response = $this->postJson(
            $this->storeUrl($locations['mappingVersion'], self::TYPE_MOUNTABLE_AREA),
            $this->polylinePayload(self::TYPE_MOUNTABLE_AREA, $locations, [
                $locations['inFirstArea'],
                $locations['inSecondArea'],
                $locations['inFirstArea'],
            ]),
        );

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['polyline.vertices_json' => __('validation.custom.facade_location.straddles_floor_union_areas')]);
        $this->assertSame($before, MountableArea::query()->where('mapping_version_id', $locations['mappingVersion']->id)->count());
    }

    #[Test]
    public function store_givenNewPolylineOutsideEveryFloorUnionArea_returnsAValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        $locations = $this->findFacadeLocations();
        $outside   = $locations['outside'];
        $before    = EnemyPatrol::query()->where('mapping_version_id', $locations['mappingVersion']->id)->count();

        // Act
        $response = $this->postJson(
            $this->storeUrl($locations['mappingVersion'], self::TYPE_ENEMY_PATROL),
            $this->polylinePayload(self::TYPE_ENEMY_PATROL, $locations, [$outside, $outside]),
        );

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['polyline.vertices_json' => __('validation.custom.facade_location.outside_floor_union_areas')]);
        $this->assertSame($before, EnemyPatrol::query()->where('mapping_version_id', $locations['mappingVersion']->id)->count());
    }

    #[Test]
    public function store_givenPolylinePartlyOutsideEveryFloorUnionArea_storesItOnTheFloorOfTheVerticesInside(): void
    {
        // Arrange
        $locations = $this->findFacadeLocations();
        $outside   = $locations['outside'];
        $expected  = $this->convert($locations, $outside, $locations['firstFloor']);
        $modelId   = null;

        try {
            // Act
            $response = $this->postJson(
                $this->storeUrl($locations['mappingVersion'], self::TYPE_ENEMY_PACK),
                $this->polylinePayload(self::TYPE_ENEMY_PACK, $locations, [$outside, $locations['inFirstArea'], $outside]),
            );

            // Assert
            $response->assertCreated();
            $modelId = $response->json('id');

            /** @var EnemyPack $stored */
            $stored = EnemyPack::query()->findOrFail($modelId);
            $this->assertSame($locations['firstFloor']->id, $stored->floor_id);
            $vertices = json_decode($stored->polyline->vertices_json ?? '[]', true);
            $this->assertEqualsWithDelta($expected->getLat(), $vertices[0]['lat'], 0.0001);
            $this->assertEqualsWithDelta($expected->getLng(), $vertices[0]['lng'], 0.0001);
        } finally {
            $this->deleteModel(self::TYPE_ENEMY_PACK, $modelId);
        }
    }

    /**
     * A route's own map icons are not part of the mapping: the facade view may still place them anywhere.
     */
    #[Test]
    public function store_givenRouteMapIconOutsideEveryFloorUnionArea_storesItOnTheFacade(): void
    {
        // Arrange
        $locations    = $this->findFacadeLocations();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $locations['mappingVersion']->dungeon_id,
            'mapping_version_id' => $locations['mappingVersion']->id,
        ]);

        try {
            // Act
            $response = $this->postJson(
                sprintf('/ajax/%s/mapicon', $dungeonRoute->getRouteKey()),
                $this->pointPayload(self::TYPE_MAP_ICON, $locations, $locations['outside']),
            );

            // Assert
            $response->assertCreated();
            /** @var MapIcon $stored */
            $stored = MapIcon::query()->findOrFail($response->json('id'));
            $this->assertSame($locations['facadeFloor']->id, $stored->floor_id);
        } finally {
            MapIcon::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
            $dungeonRoute->delete();
        }
    }

    /**
     * @param  array{mappingVersion: MappingVersion, facadeFloor: Floor} $locations
     * @return LatLng                                                    The real floor location of $facadeLatLng
     */
    private function convert(array $locations, LatLng $facadeLatLng, ?Floor $forceFloor = null): LatLng
    {
        return app(CoordinatesServiceInterface::class)->convertFacadeMapLocationToMapLocation(
            $locations['mappingVersion'],
            $facadeLatLng,
            $forceFloor,
        );
    }

    private function storeUrl(MappingVersion $mappingVersion, string $type): string
    {
        return sprintf('/ajax/admin/mappingVersion/%d/%s', $mappingVersion->id, $type);
    }

    /**
     * @param  array{mappingVersion: MappingVersion, facadeFloor: Floor, firstFloor: Floor} $locations
     * @return array<string, mixed>
     */
    private function pointPayload(string $type, array $locations, LatLng $latLng): array
    {
        $payload = [
            'id'                 => -1,
            'mapping_version_id' => $locations['mappingVersion']->id,
            'floor_id'           => $locations['facadeFloor']->id,
            'lat'                => $latLng->getLat(),
            'lng'                => $latLng->getLng(),
        ];

        return array_merge($payload, match ($type) {
            self::TYPE_ENEMY => [
                'faction'       => 'any',
                'required'      => 0,
                'skippable'     => 0,
                'hyper_respawn' => 0,
                'kill_priority' => 0,
            ],
            self::TYPE_MAP_ICON => [
                'map_icon_type_id'           => MapIconType::query()->firstOrFail()->id,
                'team_id'                    => null,
                'linked_awakened_obelisk_id' => null,
                'comment'                    => 'Facade edit test',
                'permanent_tooltip'          => false,
                'seasonal_index'             => null,
            ],
            self::TYPE_DUNGEON_FLOOR_SWITCH_MARKER => [
                'target_floor_id'  => $locations['firstFloor']->id,
                'hidden_in_facade' => 0,
            ],
            self::TYPE_DUNGEON_TRANSPORT => [
                'map_icon_type_id' => MapIconType::query()->firstOrFail()->id,
            ],
            default => [],
        });
    }

    /**
     * @param  array{mappingVersion: MappingVersion, facadeFloor: Floor} $locations
     * @param  array<int, LatLng>                                        $vertices
     * @return array<string, mixed>
     */
    private function polylinePayload(string $type, array $locations, array $vertices): array
    {
        return [
            'id'                 => -1,
            'mapping_version_id' => $locations['mappingVersion']->id,
            'floor_id'           => $locations['facadeFloor']->id,
            'teeming'            => null,
            'faction'            => 'any',
            'speed'              => null,
            'label'              => 'Facade edit test',
            'polyline'           => [
                'color'          => '#f00000',
                'color_animated' => null,
                'weight'         => 2,
                'vertices_json'  => json_encode(array_map(static fn(LatLng $latLng) => $latLng->toArray(), $vertices), JSON_THROW_ON_ERROR),
            ],
        ];
    }

    private function deleteModel(string $type, mixed $modelId): void
    {
        if ($modelId === null) {
            return;
        }

        $modelClass = self::MODEL_CLASSES[$type];
        Polyline::query()->where('model_id', $modelId)->where('model_class', $modelClass)->delete();
        $modelClass::query()->whereKey($modelId)->delete();
    }

    /**
     * Finds a facade mapping version with a facade location inside the floor union area of one floor, one inside the
     * area of another floor, and one outside every floor union area.
     *
     * @return array{mappingVersion: MappingVersion, facadeFloor: Floor, inFirstArea: LatLng, firstFloor: Floor, inSecondArea: LatLng, secondFloor: Floor, outside: LatLng}
     */
    private function findFacadeLocations(): array
    {
        if (self::$facadeLocationIds === null) {
            $locations = $this->searchFacadeLocations();

            self::$facadeLocationIds = [
                'mappingVersionId' => $locations['mappingVersion']->id,
                'facadeFloorId'    => $locations['facadeFloor']->id,
                'firstFloorId'     => $locations['firstFloor']->id,
                'secondFloorId'    => $locations['secondFloor']->id,
                'inFirstArea'      => $this->toLatLngIds($locations['inFirstArea']),
                'inSecondArea'     => $this->toLatLngIds($locations['inSecondArea']),
                'outside'          => $this->toLatLngIds($locations['outside']),
            ];

            return $locations;
        }

        $ids = self::$facadeLocationIds;

        /** @var MappingVersion $mappingVersion */
        $mappingVersion = MappingVersion::query()->findOrFail($ids['mappingVersionId']);
        $mappingVersion->load(['floorUnions.floor', 'floorUnions.floorUnionAreas']);
        /** @var Floor $facadeFloor */
        $facadeFloor = Floor::query()->findOrFail($ids['facadeFloorId']);

        return [
            'mappingVersion' => $mappingVersion,
            'facadeFloor'    => $facadeFloor,
            'inFirstArea'    => $this->fromLatLngIds($ids['inFirstArea']),
            'firstFloor'     => Floor::query()->findOrFail($ids['firstFloorId']),
            'inSecondArea'   => $this->fromLatLngIds($ids['inSecondArea']),
            'secondFloor'    => Floor::query()->findOrFail($ids['secondFloorId']),
            'outside'        => $this->fromLatLngIds($ids['outside']),
        ];
    }

    /**
     * @return array{float, float, int}
     */
    private function toLatLngIds(LatLng $latLng): array
    {
        $floor = $latLng->getFloor() ?? throw new \LogicException('A facade location always carries its floor');

        return [$latLng->getLat(), $latLng->getLng(), $floor->id];
    }

    /**
     * @param array{float, float, int} $latLngIds
     */
    private function fromLatLngIds(array $latLngIds): LatLng
    {
        return new LatLng($latLngIds[0], $latLngIds[1], Floor::query()->findOrFail($latLngIds[2]));
    }

    /**
     * @return array{mappingVersion: MappingVersion, facadeFloor: Floor, inFirstArea: LatLng, firstFloor: Floor, inSecondArea: LatLng, secondFloor: Floor, outside: LatLng}
     */
    private function searchFacadeLocations(): array
    {
        /** @var CoordinatesServiceInterface $coordinatesService */
        $coordinatesService = app(CoordinatesServiceInterface::class);

        return $this->findDungeon(
            facadeEnabled: true,
            resolve:       static function ($dungeon, MappingVersion $mappingVersion) use ($coordinatesService): ?array {
                $mappingVersion->load(['floorUnions.floor', 'floorUnions.floorUnionAreas']);

                /** @var array<int, array{0: LatLng, 1: Floor}> $insideByFloorId */
                $insideByFloorId = [];
                $facadeFloor     = null;

                /** @var FloorUnion $floorUnion */
                foreach ($mappingVersion->floorUnions as $floorUnion) {
                    /** @var FloorUnionArea $floorUnionArea */
                    foreach ($floorUnion->floorUnionAreas as $floorUnionArea) {
                        /** @var Collection<int, LatLng> $vertices */
                        $vertices = $floorUnionArea->getDecodedLatLngs();
                        if ($vertices->isEmpty()) {
                            continue;
                        }

                        $facadeLatLng = new LatLng(
                            (float)$vertices->avg(static fn(LatLng $latLng) => $latLng->getLat()),
                            (float)$vertices->avg(static fn(LatLng $latLng) => $latLng->getLng()),
                            $floorUnion->floor,
                        );

                        $converted = $coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $facadeLatLng);
                        $floor     = $converted->getFloor();
                        // A floor union can overlay its target floor 1:1, changing the floor but not the coordinates
                        if ($floor === null || $floor->facade || abs($converted->getLat() - $facadeLatLng->getLat()) < 0.0001) {
                            continue;
                        }

                        $facadeFloor = $floorUnion->floor;
                        $insideByFloorId[$floor->id] ??= [$facadeLatLng, $floor];
                    }
                }

                if ($facadeFloor === null || count($insideByFloorId) < 2) {
                    return null;
                }

                $outside = null;
                for ($lat = -5; $lat > -256 && $outside === null; $lat -= 10) {
                    for ($lng = 5; $lng < 384 && $outside === null; $lng += 10) {
                        $candidate = new LatLng($lat, $lng, $facadeFloor);
                        if ($coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $candidate)->getFloor()?->facade) {
                            $outside = $candidate;
                        }
                    }
                }

                if ($outside === null) {
                    return null;
                }

                [$first, $second] = array_values($insideByFloorId);

                return [
                    'mappingVersion' => $mappingVersion,
                    'facadeFloor'    => $facadeFloor,
                    'inFirstArea'    => $first[0],
                    'firstFloor'     => $first[1],
                    'inSecondArea'   => $second[0],
                    'secondFloor'    => $second[1],
                    'outside'        => $outside,
                ];
            },
        )[2];
    }
}
