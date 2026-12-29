<?php

namespace Tests\Feature\App\Service\MapObject;

use App\Events\Models\Arrow\ArrowChangedEvent;
use App\Events\Models\Arrow\ArrowDeletedEvent;
use App\Events\Models\Brushline\BrushlineChangedEvent;
use App\Events\Models\Brushline\BrushlineDeletedEvent;
use App\Events\Models\DungeonStart\DungeonStartChangedEvent;
use App\Events\Models\DungeonStart\DungeonStartDeletedEvent;
use App\Events\Models\Enemy\EnemyChangedEvent;
use App\Events\Models\Enemy\EnemyDeletedEvent;
use App\Events\Models\EnemyPack\EnemyPackChangedEvent;
use App\Events\Models\EnemyPack\EnemyPackDeletedEvent;
use App\Events\Models\MapIcon\MapIconChangedEvent;
use App\Events\Models\MapIcon\MapIconDeletedEvent;
use App\Events\Models\MapText\MapTextChangedEvent;
use App\Events\Models\MapText\MapTextDeletedEvent;
use App\Events\Models\ModelChangedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Events\Models\Path\PathChangedEvent;
use App\Events\Models\Path\PathDeletedEvent;
use App\Events\Models\Polygon\PolygonChangedEvent;
use App\Events\Models\Polygon\PolygonDeletedEvent;
use App\Logic\Structs\LatLng;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\DungeonStart;
use App\Models\Enemy;
use App\Models\EnemyPack;
use App\Models\Floor\Floor;
use App\Models\Interfaces\HasPolylineInterface;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\MapTextAlign;
use App\Models\Path;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\MapObject\MapObjectServiceInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesFacadeLocation;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Writes map objects without a request and without a logged in user, as a command or an MCP tool would.
 */
#[Group('MapObject')]
#[Group(Tier::FULL)]
final class MapObjectServiceTest extends PublicTestCase
{
    use ProvidesFacadeLocation;

    private MapObjectServiceInterface $mapObjectService;

    private MappingVersion $mappingVersion;

    private Floor $facadeFloor;

    private LatLng $facadeLatLng;

    private Floor $realFloor;

    private DungeonRoute $dungeonRoute;

    private User $user;

    private int $lastMappingChangeLogId;

    /** @var list<Model> */
    private array $mapObjects = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->mapObjectService       = app(MapObjectServiceInterface::class);
        $this->lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');

        [$this->mappingVersion, $this->facadeFloor, $this->facadeLatLng, $this->realFloor] = $this->findConvertibleFacadeLocation(precision: 2);

        $this->user         = User::factory()->create();
        $this->dungeonRoute = DungeonRoute::factory()->create([
            'author_id'          => $this->user->id,
            'dungeon_id'         => $this->mappingVersion->dungeon_id,
            'mapping_version_id' => $this->mappingVersion->id,
        ]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        foreach ($this->mapObjects as $mapObject) {
            Polyline::query()->where('model_id', $mapObject->getKey())->where('model_class', $mapObject::class)->delete();
            $mapObject->newQuery()->whereKey($mapObject->getKey())->delete();
        }
        MappingChangeLog::query()->where('id', '>', $this->lastMappingChangeLogId)->delete();
        DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
        $this->dungeonRoute->delete();
        $this->user->delete();

        parent::tearDown();
    }

    /**
     * @param class-string<Model>             $modelClass
     * @param class-string<ModelChangedEvent> $changedEventClass
     */
    #[Test]
    #[DataProvider('savedMapObject_dataProvider')]
    public function saveMapObject_givenNewObjectOnFacadeFloor_storesItOnTheRealFloorAndBroadcastsIt(
        string $modelClass,
        bool   $onRoute,
        string $changedEventClass,
    ): void {
        // Arrange
        Event::fake([$changedEventClass]);
        $realLatLng = $this->toRealLatLng($this->facadeLatLng);

        // Act
        $mapObject = $this->save($modelClass, null, $this->facadeLatLng, $onRoute);

        // Assert
        $this->assertStoredAt($realLatLng, $mapObject);
        $this->assertHasLocation($this->facadeLatLng, $mapObject);
        $this->assertChangeBroadcast($changedEventClass, $mapObject, $onRoute);
    }

    /**
     * @param class-string<Model>             $modelClass
     * @param class-string<ModelChangedEvent> $changedEventClass
     */
    #[Test]
    #[DataProvider('savedMapObject_dataProvider')]
    public function saveMapObject_givenNewObjectOnRealFloor_storesItWhereItWasDrawnAndBroadcastsIt(
        string $modelClass,
        bool   $onRoute,
        string $changedEventClass,
    ): void {
        // Arrange
        Event::fake([$changedEventClass]);
        $latLng = new LatLng(-100.5, 100.25, $this->realFloor);

        // Act
        $mapObject = $this->save($modelClass, null, $latLng, $onRoute);

        // Assert
        $this->assertStoredAt($latLng, $mapObject);
        $this->assertChangeBroadcast($changedEventClass, $mapObject, $onRoute);
    }

    /**
     * @param class-string<Model>             $modelClass
     * @param class-string<ModelChangedEvent> $changedEventClass
     */
    #[Test]
    #[DataProvider('savedMapObject_dataProvider')]
    public function saveMapObject_givenExistingObjectMovedOnFacadeFloor_updatesItOnTheRealFloorAndBroadcastsIt(
        string $modelClass,
        bool   $onRoute,
        string $changedEventClass,
    ): void {
        // Arrange
        $existing = $this->save($modelClass, null, new LatLng(-100.5, 100.25, $this->realFloor), $onRoute);
        Event::fake([$changedEventClass]);

        // Act
        $mapObject = $this->save($modelClass, $modelClass::query()->whereKey($existing->getKey())->firstOrFail(), $this->facadeLatLng, $onRoute);

        // Assert
        $this->assertSame($existing->getKey(), $mapObject->getKey());
        $this->assertStoredAt($this->toRealLatLng($this->facadeLatLng), $mapObject);
        $this->assertHasLocation($this->facadeLatLng, $mapObject);
        $this->assertChangeBroadcast($changedEventClass, $mapObject, $onRoute);
    }

    /**
     * @return array<string, array{class-string<Model>, bool, class-string<ModelChangedEvent>}>
     */
    public static function savedMapObject_dataProvider(): array
    {
        return [
            'arrow'            => [Arrow::class, true, ArrowChangedEvent::class],
            'brushline'        => [Brushline::class, true, BrushlineChangedEvent::class],
            'path'             => [Path::class, true, PathChangedEvent::class],
            'polygon'          => [Polygon::class, true, PolygonChangedEvent::class],
            'map text'         => [MapText::class, true, MapTextChangedEvent::class],
            'map icon'         => [MapIcon::class, true, MapIconChangedEvent::class],
            'mapping map icon' => [MapIcon::class, false, MapIconChangedEvent::class],
            'enemy'            => [Enemy::class, false, EnemyChangedEvent::class],
            'enemy pack'       => [EnemyPack::class, false, EnemyPackChangedEvent::class],
            'dungeon start'    => [DungeonStart::class, false, DungeonStartChangedEvent::class],
        ];
    }

    /**
     * @param class-string<Model>             $modelClass
     * @param class-string<ModelDeletedEvent> $deletedEventClass
     */
    #[Test]
    #[DataProvider('deletedMapObject_dataProvider')]
    public function deleteMapObject_givenObjectOnFacadeFloor_deletesItAndBroadcastsIt(
        string $modelClass,
        bool   $onRoute,
        string $deletedEventClass,
    ): void {
        // Arrange
        $mapObject = $this->save($modelClass, null, $this->facadeLatLng, $onRoute);
        $existing  = $modelClass::query()->whereKey($mapObject->getKey())->firstOrFail();
        Event::fake([$deletedEventClass]);

        // Act
        $deleted = $this->mapObjectService->deleteMapObject($existing, $onRoute ? $this->dungeonRoute : null, $this->user);

        // Assert
        $this->assertTrue($deleted);
        $this->assertFalse($modelClass::query()->whereKey($mapObject->getKey())->exists());
        Event::assertDispatchedTimes($deletedEventClass, 1);
        Event::assertDispatched(
            $deletedEventClass,
            fn(ModelDeletedEvent $event): bool => $event->broadcastWith()['model_id'] === $mapObject->getKey()
                && $event->broadcastWith()['model_class'] === $modelClass
                && $event->broadcastWith()['context_route_key'] === $this->getContext($onRoute)->getRouteKey()
                && $event->broadcastWith()['user']['public_key'] === $this->user->public_key,
        );
    }

    /**
     * @return array<string, array{class-string<Model>, bool, class-string<ModelDeletedEvent>}>
     */
    public static function deletedMapObject_dataProvider(): array
    {
        return [
            'arrow'            => [Arrow::class, true, ArrowDeletedEvent::class],
            'brushline'        => [Brushline::class, true, BrushlineDeletedEvent::class],
            'path'             => [Path::class, true, PathDeletedEvent::class],
            'polygon'          => [Polygon::class, true, PolygonDeletedEvent::class],
            'map text'         => [MapText::class, true, MapTextDeletedEvent::class],
            'map icon'         => [MapIcon::class, true, MapIconDeletedEvent::class],
            'mapping map icon' => [MapIcon::class, false, MapIconDeletedEvent::class],
            'enemy'            => [Enemy::class, false, EnemyDeletedEvent::class],
            'enemy pack'       => [EnemyPack::class, false, EnemyPackDeletedEvent::class],
            'dungeon start'    => [DungeonStart::class, false, DungeonStartDeletedEvent::class],
        ];
    }

    #[Test]
    public function saveMapObject_givenNoUser_storesItWithoutBroadcasting(): void
    {
        // Arrange
        Event::fake([MapTextChangedEvent::class]);

        // Act
        $mapText = $this->mapObjectService->saveMapObject(
            MapText::class,
            null,
            $this->getData(MapText::class, $this->facadeLatLng),
            null,
            $this->dungeonRoute,
            null,
        );

        // Assert
        $this->assertStoredAt($this->toRealLatLng($this->facadeLatLng), $mapText);
        Event::assertNotDispatched(MapTextChangedEvent::class);
    }

    #[Test]
    public function saveMapObject_givenUserThatIsNotLoggedIn_logsTheRouteChangesForThatUser(): void
    {
        // Act
        $brushline = $this->save(Brushline::class, null, $this->facadeLatLng, true);

        // Assert
        $changes = DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->orderBy('id')->get();
        $this->assertSame([Polyline::class, Brushline::class], $changes->pluck('model_class')->all());
        $this->assertSame([$this->user->id, $this->user->id], $changes->pluck('user_id')->all());
        $this->assertSame($this->realFloor->id, json_decode((string)json_decode((string)$changes[1]->getRawOriginal('after')), true)['floor_id']);
        $this->assertSame($this->facadeFloor->id, $brushline->floor_id);
    }

    #[Test]
    public function saveMapObject_givenMappingObjectOnFacadeFloor_logsItsRealLocation(): void
    {
        // Act
        $dungeonStart = $this->save(DungeonStart::class, null, $this->facadeLatLng, false);

        // Assert
        $changeLogs = MappingChangeLog::query()->where('id', '>', $this->lastMappingChangeLogId)->get();
        $this->assertCount(1, $changeLogs);
        $changeLog = $changeLogs[0];
        $this->assertSame(DungeonStart::class, $changeLog->model_class);
        $this->assertSame($dungeonStart->id, $changeLog->model_id);
        $after = json_decode((string)$changeLog->after_model, true);
        $this->assertSame($this->realFloor->id, $after['floor_id']);
        $this->assertEqualsWithDelta($this->toRealLatLng($this->facadeLatLng)->getLat(), $after['lat'], 0.0001);
    }

    #[Test]
    public function saveMapObject_givenMappingObjectOutsideEveryFloorUnionArea_throwsAndStoresNothing(): void
    {
        // Arrange
        Event::fake([DungeonStartChangedEvent::class]);
        [$mappingVersion, $outsideLatLng] = $this->findFacadeLocationOutsideFloorUnionAreas();
        $count                            = DungeonStart::query()->count();
        $errors                           = [];

        // Act
        try {
            $this->mapObjectService->saveMapObject(
                DungeonStart::class,
                null,
                $this->getData(DungeonStart::class, $outsideLatLng),
                $mappingVersion,
                null,
                $this->user,
            );
        } catch (ValidationException $validationException) {
            $errors = $validationException->errors();
        }

        // Assert
        $this->assertSame(['lat'], array_keys($errors));
        $this->assertSame($count, DungeonStart::query()->count());
        Event::assertNotDispatched(DungeonStartChangedEvent::class);
    }

    #[Test]
    public function deleteMapObject_givenRouteObject_broadcastsOnlyOnceTheDeleteIsCommitted(): void
    {
        // Arrange
        $path             = $this->save(Path::class, null, $this->facadeLatLng, true);
        $outerLevel       = DB::transactionLevel();
        $levelOnBroadcast = null;
        Event::listen(PathDeletedEvent::class, static function () use (&$levelOnBroadcast): void {
            $levelOnBroadcast = DB::transactionLevel();
        });

        // Act
        $this->mapObjectService->deleteMapObject($path, $this->dungeonRoute, $this->user);

        // Assert
        $this->assertSame($outerLevel, $levelOnBroadcast);
    }

    #[Test]
    public function deleteMapObject_givenModelThatRefusesTheDelete_returnsFalseWithoutLoggingOrBroadcasting(): void
    {
        // Arrange
        $path = $this->save(Path::class, null, $this->facadeLatLng, true);
        DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
        Event::fake([PathDeletedEvent::class]);
        Path::deleting(static fn(Path $deleting): bool => $deleting->id !== $path->id);

        // Act
        $deleted = $this->mapObjectService->deleteMapObject($path, $this->dungeonRoute, $this->user);

        // Assert
        $this->assertFalse($deleted);
        $this->assertFalse(DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->exists());
        Event::assertNotDispatched(PathDeletedEvent::class);
    }

    /**
     * @template TModel of Model
     *
     * @param  class-string<TModel> $modelClass
     * @param  TModel|null          $mapObject
     * @return TModel
     */
    private function save(string $modelClass, ?Model $mapObject, LatLng $latLng, bool $onRoute): Model
    {
        $saved = $this->mapObjectService->saveMapObject(
            $modelClass,
            $mapObject,
            $this->getData($modelClass, $latLng),
            $onRoute ? null : $this->mappingVersion,
            $onRoute ? $this->dungeonRoute : null,
            $this->user,
        );

        $this->mapObjects[] = $saved;

        return $saved;
    }

    /**
     * @param  class-string<Model>  $modelClass
     * @return array<string, mixed>
     */
    private function getData(string $modelClass, LatLng $latLng): array
    {
        $data = ['id' => -1, 'floor_id' => $latLng->getFloor()?->id];

        if (is_a($modelClass, HasPolylineInterface::class, true)) {
            $data['polyline'] = [
                'color'          => '#ff0000',
                'color_animated' => null,
                'weight'         => 3,
                'vertices_json'  => json_encode([$latLng->toArray(), $latLng->toArray()], JSON_THROW_ON_ERROR),
            ];
        } else {
            $data['lat'] = $latLng->getLat();
            $data['lng'] = $latLng->getLng();
        }

        return $data + match ($modelClass) {
            Enemy::class     => ['faction' => 'any', 'kill_priority' => null],
            EnemyPack::class => ['faction' => 'any', 'label' => 'Enemy pack'],
            MapIcon::class   => ['map_icon_type_id' => MapIconType::query()->firstOrFail()->id, 'comment' => 'Icon', 'permanent_tooltip' => false],
            MapText::class   => [
                'text'       => 'Text',
                'color'      => '#112233',
                'font_size'  => MapText::FONT_SIZES[0],
                'align'      => MapTextAlign::cases()[0]->value,
                'background' => false,
                'rotation'   => null,
            ],
            default => [],
        };
    }

    private function toRealLatLng(LatLng $facadeLatLng): LatLng
    {
        return app(CoordinatesServiceInterface::class)->convertFacadeMapLocationToMapLocation($this->mappingVersion, $facadeLatLng);
    }

    private function getContext(bool $onRoute): Model
    {
        return $onRoute ? $this->dungeonRoute : $this->mappingVersion->dungeon()->firstOrFail();
    }

    private function assertStoredAt(LatLng $expected, Model $mapObject): void
    {
        $this->assertHasLocation($expected, $mapObject->newQuery()->whereKey($mapObject->getKey())->firstOrFail());
    }

    private function assertHasLocation(LatLng $expected, Model $mapObject): void
    {
        $this->assertSame($expected->getFloor()?->id, $mapObject->getAttribute('floor_id'));

        $latLngs = [$mapObject->getAttributes()];
        if ($mapObject instanceof HasPolylineInterface) {
            $latLngs = json_decode((string)$mapObject->getAttribute('polyline')?->vertices_json, true);
            $this->assertIsArray($latLngs);
            $this->assertCount(2, $latLngs);
        }

        foreach ($latLngs as $latLng) {
            $this->assertEqualsWithDelta($expected->getLat(), $latLng['lat'], 0.0001);
            $this->assertEqualsWithDelta($expected->getLng(), $latLng['lng'], 0.0001);
        }
    }

    /**
     * @param class-string<ModelChangedEvent> $changedEventClass
     */
    private function assertChangeBroadcast(string $changedEventClass, Model $mapObject, bool $onRoute): void
    {
        Event::assertDispatchedTimes($changedEventClass, 1);
        Event::assertDispatched(
            $changedEventClass,
            fn(ModelChangedEvent $event): bool => $this->getBroadcastModelId($event) === $mapObject->getKey()
                && $event->broadcastWith()['model_class'] === $mapObject::class
                && $event->broadcastWith()['context_route_key'] === $this->getContext($onRoute)->getRouteKey()
                && $event->broadcastWith()['user']['public_key'] === $this->user->public_key,
        );
    }

    /**
     * Some events broadcast the model itself, others only a part of its attributes.
     */
    private function getBroadcastModelId(ModelChangedEvent $event): ?int
    {
        $model = $event->broadcastWith()['model'];

        return $model instanceof Model ? $model->getKey() : $model['id'] ?? null;
    }

    /**
     * @return array{MappingVersion, LatLng}
     */
    private function findFacadeLocationOutsideFloorUnionAreas(): array
    {
        $coordinatesService = app(CoordinatesServiceInterface::class);

        return $this->findDungeon(
            facadeEnabled: true,
            resolve:       static function ($dungeon, MappingVersion $mappingVersion) use ($coordinatesService): ?array {
                $facadeFloor = $mappingVersion->floorUnions()->with('floor')->first()?->floor;
                if ($facadeFloor === null) {
                    return null;
                }

                $latLng = new LatLng(-0.5, 0.5, $facadeFloor);

                return $coordinatesService->convertFacadeMapLocationToMapLocation($mappingVersion, $latLng)->getFloor()?->facade ?
                    [$mappingVersion, $latLng] : null;
            },
        )[2];
    }
}
