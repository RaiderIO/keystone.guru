<?php

namespace Tests\Feature\Controller\Ajax;

use App\Events\Models\MapIcon\MapIconChangedEvent;
use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\MapIcon;
use App\Models\MapIconType;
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
#[Group('MapIcon')]
#[Group(Tier::FULL)]
final class AjaxMapIconControllerAdminStoreTest extends AjaxPublicTestCase
{
    use CreatesDungeon;

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    private Floor $floor;

    private MapIconType $mapIconType;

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
        /** @var MapIconType $mapIconType */
        $mapIconType       = MapIconType::query()->where('admin_only', true)->firstOrFail();
        $this->mapIconType = $mapIconType;

        $this->lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        MappingChangeLog::query()->where('id', '>', $this->lastMappingChangeLogId)->delete();

        parent::tearDown();
    }

    #[Test]
    public function adminStore_givenANewMappingMapIcon_returnsCreatedAndStoresItOnTheMappingVersionWithAChangeLogAndBroadcast(): void
    {
        // Arrange
        Event::fake([MapIconChangedEvent::class]);

        // Act
        $response = $this->post(sprintf('/ajax/admin/mappingVersion/%d/mapicon', $this->mappingVersion->id), $this->payload('Mapping comment'));

        // Assert
        $response->assertCreated();
        /** @var MapIcon|null $mapIcon */
        $mapIcon = MapIcon::query()->where('mapping_version_id', $this->mappingVersion->id)->first();
        $this->assertNotNull($mapIcon);
        $this->assertNull($mapIcon->dungeon_route_id);
        $this->assertSame($this->floor->id, $mapIcon->floor_id);
        $this->assertSame($this->mapIconType->id, $mapIcon->map_icon_type_id);
        $this->assertSame('Mapping comment', $mapIcon->comment);
        $this->assertEquals(-100, $mapIcon->lat);
        $this->assertEquals(100, $mapIcon->lng);

        /** @var MappingChangeLog|null $mappingChangeLog */
        $mappingChangeLog = $this->findChangeLog($mapIcon);
        $this->assertNotNull($mappingChangeLog);
        $this->assertNull($mappingChangeLog->before_model);
        $this->assertNotNull($mappingChangeLog->after_model);

        Event::assertDispatched(MapIconChangedEvent::class, function (MapIconChangedEvent $event): bool {
            $payload = $event->broadcastWith();

            return $payload['context_class'] === Dungeon::class && $payload['context_route_key'] === $this->dungeon->getRouteKey();
        });
    }

    #[Test]
    public function adminStore_givenAnExistingMappingMapIcon_returnsOkAndUpdatesItWithAChangeLog(): void
    {
        // Arrange
        $mapIcon = MapIcon::factory()->create([
            'dungeon_route_id'   => null,
            'team_id'            => null,
            'mapping_version_id' => $this->mappingVersion->id,
            'floor_id'           => $this->floor->id,
            'map_icon_type_id'   => $this->mapIconType->id,
            'comment'            => 'Old comment',
        ]);

        // Act
        $response = $this->put(
            sprintf('/ajax/admin/mappingVersion/%d/mapicon/%d', $this->mappingVersion->id, $mapIcon->id),
            $this->payload('New comment'),
        );

        // Assert
        $response->assertOk();
        $this->assertSame('New comment', $mapIcon->refresh()->comment);
        $this->assertSame($this->mappingVersion->id, $mapIcon->mapping_version_id);
        $this->assertSame(1, MapIcon::query()->where('mapping_version_id', $this->mappingVersion->id)->count());

        $mappingChangeLog = $this->findChangeLog($mapIcon);
        $this->assertNotNull($mappingChangeLog);
        $this->assertStringContainsString('Old comment', (string)$mappingChangeLog->before_model);
        $this->assertStringContainsString('New comment', (string)$mappingChangeLog->after_model);
    }

    /** @return array<string, mixed> */
    private function payload(string $comment): array
    {
        return [
            'mapping_version_id'         => $this->mappingVersion->id,
            'floor_id'                   => $this->floor->id,
            'map_icon_type_id'           => $this->mapIconType->id,
            'linked_awakened_obelisk_id' => null,
            'lat'                        => -100,
            'lng'                        => 100,
            'comment'                    => $comment,
            'permanent_tooltip'          => 0,
            'seasonal_index'             => null,
        ];
    }

    private function findChangeLog(MapIcon $mapIcon): ?MappingChangeLog
    {
        /** @var MappingChangeLog|null */
        return MappingChangeLog::query()
            ->where('id', '>', $this->lastMappingChangeLogId)
            ->where('model_class', MapIcon::class)
            ->where('model_id', $mapIcon->id)
            ->first();
    }
}
