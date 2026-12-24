<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonHeatmap')]
#[Group(Tier::FULL)]
final class DungeonHeatmapControllerFloorResolutionTest extends PublicTestCase
{
    use ProvidesDungeon;

    private ?MapFacadeStyle $originalAdminMapFacadeStyle = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $admin                             = User::findOrFail(1);
        $this->originalAdminMapFacadeStyle = $admin->map_facade_style;
        $admin->update(['map_facade_style' => MapFacadeStyle::SplitFloors]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            User::findOrFail(1)->update(['map_facade_style' => $this->originalAdminMapFacadeStyle]);
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @return array{0: Dungeon, 1: \App\Models\Mapping\MappingVersion}
     */
    private function findHeatmapDungeon(): array
    {
        [$dungeon, $mappingVersion] = $this->findDungeon(
            facadeEnabled:       false,
            dungeonActive:       true,
            requireDefaultFloor: true,
            constraint:          static fn(Builder $query) => $query->where('heatmap_enabled', 1),
        );

        return [$dungeon, $mappingVersion];
    }

    #[Test]
    public function viewDungeonFloor_givenExistingFloorIndex_returnsOk(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;
        /** @var Floor $floor */
        $floor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        // Act
        $response = $this->get(route('dungeon.heatmap.gameversion.view.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $floor->index,
        ]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function viewDungeonFloor_givenNonExistentFloorIndex_redirectsToDefaultFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        // Act
        $response = $this->get(route('dungeon.heatmap.gameversion.view.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => 999999,
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.heatmap.gameversion.view.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $defaultFloor->index,
        ]));
    }

    #[Test]
    public function embed_givenExistingFloorIndex_returnsOk(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;
        /** @var Floor $floor */
        $floor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        // Act
        $response = $this->get(route('dungeon.heatmap.gameversion.embed.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $floor->index,
        ]));

        // Assert
        $response->assertOk();
    }

    #[Test]
    public function embed_givenNonExistentFloorIndex_redirectsToDefaultFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        // Act
        $response = $this->get(route('dungeon.heatmap.gameversion.embed.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => 999999,
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.heatmap.gameversion.embed.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $defaultFloor->index,
        ]));
    }

    #[Test]
    public function embed_givenDungeonWithoutHeatmapSupport_returnsUnsupportedView(): void
    {
        // Arrange - a dungeon the heatmap otherwise supports, so the flag is the only reason it can be turned away
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;

        try {
            Dungeon::query()->whereKey($dungeon->id)->update(['heatmap_enabled' => 0]);

            // Act
            $response = $this->get(route('dungeon.heatmap.gameversion.embed.floor', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
                'floorIndex'  => 1,
            ]));

            // Assert
            $response->assertOk();
            $response->assertViewIs('dungeon.heatmap.gameversion.embedunsupported');
        } finally {
            Dungeon::query()->whereKey($dungeon->id)->update(['heatmap_enabled' => 1]);
        }
    }

    #[Test]
    public function viewDungeon_givenDungeonWithoutHeatmapSupport_redirectsToGameVersionDungeonContext(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;

        try {
            Dungeon::query()->whereKey($dungeon->id)->update(['heatmap_enabled' => 0]);

            // Act
            $response = $this->get(route('dungeon.heatmap.gameversion.view', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
            ]));

            // Assert
            $response->assertRedirect(route('dungeon.heatmap.gameversion', ['gameVersion' => $gameVersion]));
        } finally {
            Dungeon::query()->whereKey($dungeon->id)->update(['heatmap_enabled' => 1]);
        }
    }

    #[Test]
    public function viewDungeonFloor_givenDungeonWithoutHeatmapSupport_redirectsToGameVersionDungeonContext(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;
        /** @var Floor $floor */
        $floor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        try {
            Dungeon::query()->whereKey($dungeon->id)->update(['heatmap_enabled' => 0]);

            // Act
            $response = $this->get(route('dungeon.heatmap.gameversion.view.floor', [
                'gameVersion' => $gameVersion,
                'dungeon'     => $dungeon,
                'floorIndex'  => $floor->index,
            ]));

            // Assert
            $response->assertRedirect(route('dungeon.heatmap.gameversion', ['gameVersion' => $gameVersion]));
        } finally {
            Dungeon::query()->whereKey($dungeon->id)->update(['heatmap_enabled' => 1]);
        }
    }

    #[Test]
    public function viewDungeon_givenActiveDungeon_redirectsToDefaultFloor(): void
    {
        // Arrange
        [$dungeon, $mappingVersion] = $this->findHeatmapDungeon();
        $gameVersion                = $mappingVersion->gameVersion;
        /** @var Floor $defaultFloor */
        $defaultFloor = Floor::where('dungeon_id', $dungeon->id)->defaultOrFacade($mappingVersion, User::DEFAULT_MAP_FACADE_STYLE)->first();

        // Act
        $response = $this->get(route('dungeon.heatmap.gameversion.view', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.heatmap.gameversion.view.floor', [
            'gameVersion' => $gameVersion,
            'dungeon'     => $dungeon,
            'floorIndex'  => $defaultFloor->index,
        ]));
    }
}
