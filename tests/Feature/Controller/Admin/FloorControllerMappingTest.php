<?php

namespace Tests\Feature\Controller\Admin;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Floor\FloorCoupling;
use App\Models\Floor\FloorCouplingDirection;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingChangeLog;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Dungeon\DungeonServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('Admin')]
#[Group('Mapping')]
#[Group(Tier::FULL)]
final class FloorControllerMappingTest extends PublicTestCase
{
    use ProvidesDungeon;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->be(User::findOrFail(1));
    }

    #[Test]
    public function mapping_asAdmin_linksOtherDungeonsToTheirNewestMappingVersion(): void
    {
        // Arrange
        // The dungeon-context strip only shows dungeons for the user's current game version - pick
        // from that same set, or the expected link would never appear in the header regardless of fix.
        $contextDungeons = app(DungeonServiceInterface::class)->getDungeonsForGameVersion(GameVersion::getUserOrDefaultGameVersion(User::findOrFail(1)), GameServerRegion::getDefaultRegion())
            ->filter(static fn(Dungeon $dungeon): bool => $dungeon->floors()->exists() && $dungeon->getCurrentMappingVersion(null, User::findOrFail(1)) !== null)
            ->values();

        if ($contextDungeons->count() < 2) {
            $this->fail('Need at least 2 mapped dungeons in the current game version context to run this test.');
        }

        $dungeon = $contextDungeons->first();
        self::assertNotNull($dungeon);
        $floor = $dungeon->floors()->firstOrFail();

        $otherDungeon = $contextDungeons->get(1);
        self::assertNotNull($otherDungeon);
        $otherDungeonNewestFloor          = $otherDungeon->floors()->firstOrFail();
        $otherDungeonNewestMappingVersion = self::currentMappingVersion($otherDungeon);

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => self::currentMappingVersion($dungeon),
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee(route('admin.floor.edit.mapping', [
            'dungeon'         => $otherDungeon,
            'floor'           => $otherDungeonNewestFloor,
            'mapping_version' => $otherDungeonNewestMappingVersion,
        ]), false);
    }

    #[Test]
    public function mapping_asAdmin_rendersMdtClonesControlsAsIconRailButtons(): void
    {
        // Arrange
        $dungeon   = Dungeon::query()->whereHas('floors')->whereHas('mappingVersions')->firstOrFail();
        $floor     = $dungeon->floors()->firstOrFail();
        $mdt       = preg_quote(e(__('view_common.maps.controls.elements.mdtclones.mdt')), '/');
        $autoSolve = preg_quote(e(__('view_common.maps.controls.elements.mdtclones.auto_solve')), '/');

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => self::currentMappingVersion($dungeon),
        ]));

        // Assert
        $response->assertOk();
        $content = $response->content();
        $this->assertMatchesRegularExpression(
            sprintf('/<input type="checkbox" class="btn-check"[^>]*id="map_enemy_visuals_map_mdt_clones_to_enemies"[^>]*aria-label="%s"/', $mdt),
            $content,
        );
        $this->assertMatchesRegularExpression(
            sprintf('/<label class="btn btn-info" for="map_enemy_visuals_map_mdt_clones_to_enemies".*?<span class="map_controls_element_label_toggle" style="display: none;">\s*%s\s*<\/span>/s', $mdt),
            $content,
        );
        $this->assertMatchesRegularExpression(
            sprintf('/<button type="button" id="map_enemy_visuals_mdt_auto_solve"[^>]*aria-label="%s".*?<span class="map_controls_element_label_toggle" style="display: none;">\s*%s\s*<\/span>/s', $autoSolve, $autoSolve),
            $content,
        );
    }

    #[Test]
    public function mapping_givenMappingVersionOfAnotherDungeon_redirectsToDungeonEdit(): void
    {
        // Arrange
        $dungeon                    = Dungeon::query()->whereHas('floors')->whereHas('mappingVersions')->firstOrFail();
        $floor                      = $dungeon->floors()->firstOrFail();
        $otherDungeonMappingVersion = MappingVersion::query()->where('dungeon_id', '!=', $dungeon->id)->firstOrFail();

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => $otherDungeonMappingVersion,
        ]));

        // Assert
        $response->assertRedirect(route('admin.dungeon.edit', ['dungeon' => $dungeon]));
        $response->assertSessionHas('warning');
    }

    #[Test]
    public function mapping_givenUnknownMappingVersion_returnsNotFound(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->whereHas('floors')->firstOrFail();
        $floor   = $dungeon->floors()->firstOrFail();

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => (int)MappingVersion::query()->max('id') + 1000,
        ]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function update_givenFloorOfAnotherDungeon_redirectsWithoutChangingTheFloor(): void
    {
        // Arrange
        $dungeon      = Dungeon::query()->whereHas('floors')->firstOrFail();
        $otherDungeon = Dungeon::query()->whereKeyNot($dungeon->id)->firstOrFail();
        $floor        = null;
        $coupling     = null;

        try {
            $floor = Floor::create([
                'dungeon_id'   => $dungeon->id,
                'index'        => 99,
                'ui_map_id'    => 1,
                'name'         => 'Test floor',
                'ingame_min_x' => 0,
                'ingame_min_y' => 0,
                'ingame_max_x' => 1000,
                'ingame_max_y' => 1000,
            ]);
            $coupling = FloorCoupling::create([
                'floor1_id' => $floor->id,
                'floor2_id' => $dungeon->floors()->whereKeyNot($floor->id)->firstOrFail()->id,
                'direction' => FloorCouplingDirection::Up,
            ]);

            // Act
            $response = $this->patch(route('admin.floor.update', ['dungeon' => $otherDungeon, 'floor' => $floor]), [
                'name'      => 'Renamed through the wrong dungeon',
                'index'     => 98,
                'ui_map_id' => 2,
            ]);

            // Assert
            $response->assertRedirect(route('admin.dungeon.edit', ['dungeon' => $otherDungeon]));
            $response->assertSessionHas('warning');
            $floor->refresh();
            $this->assertSame('Test floor', $floor->name);
            $this->assertSame(99, $floor->index);
            $this->assertSame(1, $floor->ui_map_id);
            $this->assertTrue(FloorCoupling::query()->whereKey($coupling->id)->exists());
        } finally {
            $coupling?->delete();
            $floor?->delete();
        }
    }

    #[Test]
    public function update_givenTheNoneDirectionForAConnectedFloor_storesTheCouplingAsUp(): void
    {
        // Arrange
        $dungeon        = Dungeon::query()->whereHas('floors')->firstOrFail();
        $connectedFloor = $dungeon->floors()->firstOrFail();
        $floor          = null;

        try {
            $floor = Floor::create([
                'dungeon_id'   => $dungeon->id,
                'index'        => 99,
                'ui_map_id'    => 1,
                'name'         => 'Test floor',
                'ingame_min_x' => 0,
                'ingame_min_y' => 0,
                'ingame_max_x' => 1000,
                'ingame_max_y' => 1000,
            ]);

            // Act
            $response = $this->patch(route('admin.floor.update', ['dungeon' => $dungeon, 'floor' => $floor]), [
                'name'                                             => 'Test floor',
                'index'                                            => 99,
                'ui_map_id'                                        => 1,
                sprintf('floor_%d_connected', $connectedFloor->id) => 1,
                sprintf('floor_%d_direction', $connectedFloor->id) => FloorCouplingDirection::None->value,
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame(
                [FloorCouplingDirection::Up],
                FloorCoupling::query()->where('floor1_id', $floor->id)->get()->pluck('direction')->all(),
            );
        } finally {
            if ($floor !== null) {
                FloorCoupling::query()->where('floor1_id', $floor->id)->delete();
                MappingChangeLog::query()->where('model_class', Floor::class)->where('model_id', $floor->id)->delete();
                $floor->delete();
            }
        }
    }

    #[Test]
    public function edit_givenAFloorOfADungeonWithMoreFloors_offersEveryCouplingDirectionButNone(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->has('floors', '>', 1)->firstOrFail();
        $floor   = $dungeon->floors()->firstOrFail();

        // Act
        $response = $this->get(route('admin.floor.edit', ['dungeon' => $dungeon, 'floor' => $floor]));

        // Assert
        $response->assertOk();
        $response->assertSee('<option value="up"', false);
        $response->assertSee('<option value="right"', false);
        $response->assertDontSee('<option value="none"', false);
    }

    #[Test]
    public function mapping_givenFacadeParameterOnFacadeEnabledMappingVersion_editsOnTheFacadeFloorOnly(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        $facadeFloor                = $dungeon->floors->firstWhere('facade', true);
        self::assertNotNull($facadeFloor);
        $otherFloor = $dungeon->floors->firstWhere('facade', false);
        self::assertNotNull($otherFloor);

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $otherFloor,
            'mapping_version' => $mappingVersion->id,
            'facade'          => 1,
        ]));

        // Assert
        $response->assertOk();
        $this->assertSame(MapFacadeStyle::Facade, $response->viewData('mapFacadeStyle'));
        $this->assertSame($facadeFloor->id, $response->viewData('floor')->id);
        $this->assertSame([$facadeFloor->id], $response->viewData('floorSwitchFloors')->pluck('id')->all());
    }

    #[Test]
    public function mapping_givenFacadeFloorWithoutFacadeParameter_editsAnotherFloorWithoutTheFacade(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        $facadeFloor                = $dungeon->floors->firstWhere('facade', true);
        self::assertNotNull($facadeFloor);

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $facadeFloor,
            'mapping_version' => $mappingVersion->id,
        ]));

        // Assert
        $response->assertOk();
        $this->assertSame(MapFacadeStyle::SplitFloors, $response->viewData('mapFacadeStyle'));
        $this->assertNotSame($facadeFloor->id, $response->viewData('floor')->id);
        $this->assertNotContains($facadeFloor->id, $response->viewData('floorSwitchFloors')->pluck('id')->all());
    }

    #[Test]
    public function mapping_givenFacadeParameterOnMappingVersionWithoutFacade_editsEveryFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: false);
        $floor                      = $dungeon->floors->firstOrFail();

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => $mappingVersion->id,
            'facade'          => 1,
        ]));

        // Assert
        $response->assertOk();
        $this->assertSame(MapFacadeStyle::SplitFloors, $response->viewData('mapFacadeStyle'));
        $this->assertSame($floor->id, $response->viewData('floor')->id);
        $response->assertDontSee('map_controls_element_mapping_facade_toggle_btn', false);
    }

    #[Test]
    public function mapping_givenFacadeEnabledMappingVersion_rendersTheToggleToTheFacadeEditor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        $floor                      = $dungeon->floors->firstWhere('facade', false);
        self::assertNotNull($floor);

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => $mappingVersion->id,
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('id="map_controls_element_mapping_facade_toggle_btn"'), false);
        $response->assertSee(e(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $floor,
            'mapping_version' => $mappingVersion->id,
            'facade'          => 1,
        ])), false);
    }

    #[Test]
    public function mapping_givenFacadeParameter_rendersTheToggleBackToTheFloorEditor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);
        $facadeFloor                = $dungeon->floors->firstWhere('facade', true);
        self::assertNotNull($facadeFloor);

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $facadeFloor,
            'mapping_version' => $mappingVersion->id,
            'facade'          => 1,
        ]));

        // Assert
        $response->assertOk();
        $response->assertSee(sprintf('href="%s"', e(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $facadeFloor,
            'mapping_version' => $mappingVersion->id,
        ]))), false);
    }

    #[Test]
    public function mapping_givenNonBooleanFacadeParameter_returnsAValidationError(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: true);

        // Act
        $response = $this->get(route('admin.floor.edit.mapping', [
            'dungeon'         => $dungeon,
            'floor'           => $dungeon->floors->firstOrFail(),
            'mapping_version' => $mappingVersion->id,
            'facade'          => 'sideways',
        ]));

        // Assert
        $response->assertSessionHasErrors('facade');
    }
}
