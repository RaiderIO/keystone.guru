<?php

namespace Tests\Feature\Controller\Ajax;

use App\Events\Models\DungeonFloorSwitchMarker\DungeonFloorSwitchMarkerDeletedEvent;
use App\Events\Models\Enemy\EnemyDeletedEvent;
use App\Events\Models\FloorUnion\FloorUnionDeletedEvent;
use App\Events\Models\FloorUnionArea\FloorUnionAreaDeletedEvent;
use App\Events\Models\ModelDeletedEvent;
use App\Models\Dungeon;
use App\Models\DungeonFloorSwitchMarker;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorUnion;
use App\Models\Floor\FloorUnionArea;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('MappingVersion')]
#[Group(Tier::FULL)]
final class AjaxMappingObjectDeleteTest extends AjaxPublicTestCase
{
    use CreatesDungeon;

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    private Floor $floor;

    private int $lastMappingChangeLogId;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The endpoints under test are admin-only
        $this->be(User::findOrFail(1));

        $this->dungeon = $this->createDungeon();
        /** @var MappingVersion $mappingVersion */
        $mappingVersion       = $this->dungeon->mappingVersions()->firstOrFail();
        $this->mappingVersion = $mappingVersion;
        /** @var Floor $floor */
        $floor       = $this->dungeon->floors()->firstOrFail();
        $this->floor = $floor;

        $this->lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        MappingChangeLog::query()->where('id', '>', $this->lastMappingChangeLogId)->delete();

        parent::tearDown();
    }

    #[Test]
    public function delete_givenEnemyOfTheMappingVersion_returnsNoContentDeletesItLogsTheChangeAndBroadcasts(): void
    {
        // Arrange
        Event::fake([EnemyDeletedEvent::class]);
        $enemy = Enemy::factory()->create([
            'mapping_version_id' => $this->mappingVersion->id,
            'floor_id'           => $this->floor->id,
        ]);

        // Act
        $response = $this->delete($this->childUrl('enemy', $enemy->id));

        // Assert
        $response->assertNoContent();
        $this->assertFalse(Enemy::query()->whereKey($enemy->id)->exists());
        $this->assertChangeLogged(Enemy::class, $enemy->id);
        $this->assertDeletedEventBroadcast(EnemyDeletedEvent::class, $enemy->id);
    }

    #[Test]
    public function delete_givenFloorUnionOfTheMappingVersion_returnsNoContentDeletesItAndBroadcasts(): void
    {
        // Arrange
        Event::fake([FloorUnionDeletedEvent::class]);
        $floorUnion = $this->createFloorUnion();

        // Act
        $response = $this->delete($this->childUrl('floorunion', $floorUnion->id));

        // Assert
        $response->assertNoContent();
        $this->assertFalse(FloorUnion::query()->whereKey($floorUnion->id)->exists());
        $this->assertDeletedEventBroadcast(FloorUnionDeletedEvent::class, $floorUnion->id);
    }

    #[Test]
    public function delete_givenFloorUnionAreaOfTheMappingVersion_returnsNoContentDeletesItLogsTheChangeAndBroadcasts(): void
    {
        // Arrange
        Event::fake([FloorUnionAreaDeletedEvent::class]);
        $floorUnionArea = FloorUnionArea::query()->create([
            'mapping_version_id' => $this->mappingVersion->id,
            'floor_id'           => $this->floor->id,
            'floor_union_id'     => $this->createFloorUnion()->id,
            'vertices_json'      => '[{"lat":-100,"lng":100},{"lat":-120,"lng":120},{"lat":-110,"lng":130}]',
        ]);

        // Act
        $response = $this->delete($this->childUrl('floorunionarea', $floorUnionArea->id));

        // Assert
        $response->assertNoContent();
        $this->assertFalse(FloorUnionArea::query()->whereKey($floorUnionArea->id)->exists());
        $this->assertChangeLogged(FloorUnionArea::class, $floorUnionArea->id);
        $this->assertDeletedEventBroadcast(FloorUnionAreaDeletedEvent::class, $floorUnionArea->id);
    }

    #[Test]
    public function delete_givenDungeonFloorSwitchMarkerOfTheMappingVersion_returnsNoContentDeletesItLogsTheChangeAndBroadcasts(): void
    {
        // Arrange
        Event::fake([DungeonFloorSwitchMarkerDeletedEvent::class]);
        $dungeonFloorSwitchMarker = DungeonFloorSwitchMarker::query()->create([
            'mapping_version_id' => $this->mappingVersion->id,
            'floor_id'           => $this->floor->id,
            'target_floor_id'    => $this->floor->id,
            'hidden_in_facade'   => false,
            'lat'                => -100,
            'lng'                => 100,
        ]);

        // Act
        $response = $this->delete($this->childUrl('dungeonfloorswitchmarker', $dungeonFloorSwitchMarker->id));

        // Assert
        $response->assertNoContent();
        $this->assertFalse(DungeonFloorSwitchMarker::query()->whereKey($dungeonFloorSwitchMarker->id)->exists());
        $this->assertChangeLogged(DungeonFloorSwitchMarker::class, $dungeonFloorSwitchMarker->id);
        $this->assertDeletedEventBroadcast(DungeonFloorSwitchMarkerDeletedEvent::class, $dungeonFloorSwitchMarker->id);
    }

    private function createFloorUnion(): FloorUnion
    {
        return FloorUnion::query()->create([
            'mapping_version_id' => $this->mappingVersion->id,
            'floor_id'           => $this->floor->id,
            'target_floor_id'    => $this->floor->id,
            'lat'                => -100,
            'lng'                => 100,
            'size'               => 50,
            'rotation'           => 0,
        ]);
    }

    private function childUrl(string $urlSegment, int $childId): string
    {
        return sprintf('/ajax/admin/mappingVersion/%d/%s/%d', $this->mappingVersion->id, $urlSegment, $childId);
    }

    private function assertChangeLogged(string $modelClass, int $modelId): void
    {
        /** @var MappingChangeLog|null $mappingChangeLog */
        $mappingChangeLog = MappingChangeLog::query()
            ->where('id', '>', $this->lastMappingChangeLogId)
            ->where('model_class', $modelClass)
            ->where('model_id', $modelId)
            ->first();

        $this->assertNotNull($mappingChangeLog);
        $this->assertSame($this->dungeon->id, $mappingChangeLog->dungeon_id);
        $this->assertNotNull($mappingChangeLog->before_model);
        $this->assertNull($mappingChangeLog->after_model);
    }

    /**
     * @param class-string<ModelDeletedEvent> $eventClass
     */
    private function assertDeletedEventBroadcast(string $eventClass, int $modelId): void
    {
        Event::assertDispatched($eventClass, function (ModelDeletedEvent $event) use ($modelId): bool {
            $payload = $event->broadcastWith();

            return $payload['model_id'] === $modelId
                && $payload['context_class'] === Dungeon::class
                && $payload['context_route_key'] === $this->dungeon->getRouteKey();
        });
    }
}
