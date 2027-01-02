<?php

namespace Tests\Unit\App\Service\MapObject;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\Dungeon;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\DungeonStart;
use App\Models\DungeonTransport;
use App\Models\Enemy;
use App\Models\EnemyForcesCheckpoint;
use App\Models\EnemyPack;
use App\Models\EnemyPatrol;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\MapIcon;
use App\Models\MapText;
use App\Models\MountableArea;
use App\Models\Path;
use App\Models\Polygon;
use App\Models\User;
use App\Service\MapObject\Handlers\MapObjectHandlerInterface;
use App\Service\MapObject\MapObjectService;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('MapObject')]
final class MapObjectHandlersTest extends PublicTestCase
{
    private const array MAP_OBJECT_MODELS = [
        Arrow::class,
        Brushline::class,
        DungeonFloorSwitchMarker::class,
        DungeonStart::class,
        DungeonTransport::class,
        Enemy::class,
        EnemyForcesCheckpoint::class,
        EnemyPack::class,
        EnemyPatrol::class,
        FloorUnion::class,
        FloorUnionArea::class,
        MapIcon::class,
        MapText::class,
        MountableArea::class,
        Path::class,
        Polygon::class,
    ];

    #[Test]
    public function handlers_givenTheRegisteredList_answerForEveryMapObjectModelExactlyOnce(): void
    {
        // Arrange
        $handlers = array_map(
            static fn(string $handlerClass): MapObjectHandlerInterface => app($handlerClass),
            MapObjectService::HANDLERS,
        );

        // Act
        $modelClasses = array_map(static fn(MapObjectHandlerInterface $handler): string => $handler->getModelClass(), $handlers);

        // Assert
        $this->assertEqualsCanonicalizing(self::MAP_OBJECT_MODELS, $modelClasses);
    }

    #[Test]
    public function handlers_givenAMapObject_makeTheEventsOfItsOwnModel(): void
    {
        // Arrange
        $expected = [];
        foreach (self::MAP_OBJECT_MODELS as $modelClass) {
            $name       = class_basename($modelClass);
            $expected[] = [
                sprintf('App\\Events\\Models\\%1$s\\%1$sChangedEvent', $name),
                sprintf('App\\Events\\Models\\%1$s\\%1$sDeletedEvent', $name),
            ];
        }
        $handlersByModelClass = [];
        foreach (MapObjectService::HANDLERS as $handlerClass) {
            $handler                                         = app($handlerClass);
            $handlersByModelClass[$handler->getModelClass()] = $handler;
        }
        $dungeon = new Dungeon();
        $user    = new User();

        // Act
        $actual = [];
        foreach (self::MAP_OBJECT_MODELS as $modelClass) {
            $handler   = $handlersByModelClass[$modelClass];
            $mapObject = (new $modelClass())->forceFill(['id' => 1]);
            $actual[]  = [
                $handler->makeChangedEvent($dungeon, $user, $mapObject)::class,
                $handler->makeDeletedEvent($dungeon, $user, $mapObject)::class,
            ];
        }

        // Assert
        $this->assertSame($expected, $actual);
    }
}
