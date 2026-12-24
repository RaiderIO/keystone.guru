<?php

namespace Tests\Feature\Controller\Admin;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorCoupling;
use App\Models\Floor\FloorCouplingDirection;
use App\Models\Mapping\MappingChangeLog;
use App\Models\User;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Floor')]
#[Group(Tier::FULL)]
final class FloorControllerSaveNewTest extends PublicTestCase
{
    use CreatesDungeon;

    private Dungeon $dungeon;

    private Floor $existingFloor;

    private int $lastMappingChangeLogId;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // The endpoints under test are admin-only
        $this->be(User::findOrFail(1));

        $this->dungeon = $this->createDungeon();
        /** @var Floor $existingFloor */
        $existingFloor       = $this->dungeon->floors()->firstOrFail();
        $this->existingFloor = $existingFloor;

        $this->lastMappingChangeLogId = (int)MappingChangeLog::query()->max('id');
    }

    #[\Override]
    protected function tearDown(): void
    {
        FloorCoupling::query()->whereIn('floor1_id', $this->dungeon->floors()->pluck('id'))->delete();
        MappingChangeLog::query()->where('id', '>', $this->lastMappingChangeLogId)->delete();

        parent::tearDown();
    }

    #[Test]
    public function create_givenDungeonWithAFloor_returnsFormTitledAfterTheDungeonWithTheFloorAsConnectable(): void
    {
        // Act
        $response = $this->get(route('admin.floor.new', ['dungeon' => $this->dungeon]));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf(__('view_admin.floor.edit.header_new'), __($this->dungeon->name)));
        $response->assertSee(__('breadcrumbs.home.admin.dungeons.edit_dungeon', ['dungeon' => __($this->dungeon->name)]));
        $response->assertSee(sprintf('name="floor_%d_connected"', $this->existingFloor->id), false);
        $response->assertSee(sprintf('action="%s"', route('admin.floor.savenew', ['dungeon' => $this->dungeon])), false);
    }

    #[Test]
    public function savenew_givenFloorConnectedToAnExistingFloor_returnsRedirectToEditAndStoresTheFloorItsCouplingAndAChangeLog(): void
    {
        // Act
        $response = $this->post(route('admin.floor.savenew', ['dungeon' => $this->dungeon]), [
            'name'                                                  => 'Test floor - savenew',
            'index'                                                 => 2,
            'display_order'                                         => 3,
            'ui_map_id'                                             => 4242,
            sprintf('floor_%d_connected', $this->existingFloor->id) => 1,
            sprintf('floor_%d_direction', $this->existingFloor->id) => FloorCouplingDirection::Up->value,
        ]);

        // Assert
        /** @var Floor|null $floor */
        $floor = Floor::query()->where('dungeon_id', $this->dungeon->id)->where('name', 'Test floor - savenew')->first();
        $this->assertNotNull($floor);
        $this->assertSame(2, $floor->index);
        $this->assertSame(3, $floor->display_order);
        $this->assertSame(4242, $floor->ui_map_id);
        $response->assertRedirect(route('admin.floor.edit', ['dungeon' => $this->dungeon, 'floor' => $floor]));

        /** @var FloorCoupling|null $floorCoupling */
        $floorCoupling = FloorCoupling::query()->where('floor1_id', $floor->id)->first();
        $this->assertNotNull($floorCoupling);
        $this->assertSame($this->existingFloor->id, $floorCoupling->floor2_id);
        $this->assertSame(FloorCouplingDirection::Up, $floorCoupling->direction);

        /** @var MappingChangeLog|null $mappingChangeLog */
        $mappingChangeLog = MappingChangeLog::query()
            ->where('id', '>', $this->lastMappingChangeLogId)
            ->where('model_class', Floor::class)
            ->where('model_id', $floor->id)
            ->first();
        $this->assertNotNull($mappingChangeLog);
        $this->assertSame($this->dungeon->id, $mappingChangeLog->dungeon_id);
        $this->assertNull($mappingChangeLog->before_model);
        $this->assertNotNull($mappingChangeLog->after_model);

        $this->get(route('admin.floor.edit', ['dungeon' => $this->dungeon, 'floor' => $floor]))
            ->assertOk()
            ->assertSee(sprintf(__('view_admin.floor.edit.header_edit'), 'Test floor - savenew'));
    }

    #[Test]
    public function savenew_givenNoName_returnsValidationErrorAndStoresNothing(): void
    {
        // Arrange
        $floorCount = $this->dungeon->floors()->count();

        // Act
        $response = $this->post(route('admin.floor.savenew', ['dungeon' => $this->dungeon]), [
            'index'         => 2,
            'display_order' => 3,
            'ui_map_id'     => 4242,
        ]);

        // Assert
        $response->assertSessionHasErrors(['name']);
        $this->assertSame($floorCount, $this->dungeon->floors()->count());
    }
}
