<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Logic\MapContext\Map\MapContextDungeonExplore;
use App\Models\Dungeon;
use App\Models\DungeonTransport;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\User;
use Database\Factories\FloorFactory;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonExplore')]
#[Group('DungeonTransport')]
#[Group(Tier::FULL)]
final class DungeonExploreControllerNavigateDungeonTransportTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function navigateDungeonTransport_givenPartner_redirectsToPartnerFloorWithTransportParameter(): void
    {
        // Arrange
        $continent   = $this->createClassicDungeon();
        $target      = $this->createClassicDungeon();
        $targetFloor = FloorFactory::new()->createOne([
            'dungeon_id' => $target->id,
            'index'      => 2,
            'name'       => 'Test Harbor',
            'default'    => false,
        ]);
        $partner          = $this->createTransport($target, null, 'boat-test', $targetFloor);
        $dungeonTransport = $this->createTransport($continent, $target, 'boat-test');

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.transport.navigate', [
            'gameVersion'      => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeonTransport' => $dungeonTransport,
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $target,
            'floorIndex'  => 2,
            'transport'   => $partner->id,
        ]));
    }

    #[Test]
    public function navigateDungeonTransport_givenFacadeViewerAndTargetShowingFacade_redirectsToFacadeFloorWithTransportParameter(): void
    {
        // Arrange
        $continent   = $this->createClassicDungeon();
        $target      = $this->createClassicDungeon(['facade_enabled' => true]);
        $targetFloor = FloorFactory::new()->createOne([
            'dungeon_id' => $target->id,
            'index'      => 2,
            'name'       => 'Test Harbor',
            'default'    => false,
        ]);
        FloorFactory::new()->createOne([
            'dungeon_id' => $target->id,
            'index'      => 9,
            'name'       => 'Test Facade',
            'default'    => false,
            'facade'     => true,
        ]);
        $partner          = $this->createTransport($target, null, 'boat-test', $targetFloor);
        $dungeonTransport = $this->createTransport($continent, $target, 'boat-test');
        $this->assertSame(MapFacadeStyle::Facade, User::DEFAULT_MAP_FACADE_STYLE);

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.transport.navigate', [
            'gameVersion'      => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeonTransport' => $dungeonTransport,
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $target,
            'floorIndex'  => 9,
            'transport'   => $partner->id,
        ]));
    }

    #[Test]
    public function navigateDungeonTransport_givenNoTargetDungeon_returnsNotFound(): void
    {
        // Arrange
        $continent        = $this->createClassicDungeon();
        $dungeonTransport = $this->createTransport($continent, null, 'boat-test');

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.transport.navigate', [
            'gameVersion'      => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeonTransport' => $dungeonTransport,
        ]));

        // Assert
        $response->assertNotFound();
    }

    #[Test]
    public function viewDungeonFloor_givenNonCanonicalFloorAndTransportParameter_keepsTransportOnRedirect(): void
    {
        // Arrange
        $dungeon          = $this->createClassicDungeon();
        $dungeonTransport = $this->createTransport($dungeon, null, 'boat-test');

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $dungeon,
            'floorIndex'  => 999,
            'transport'   => $dungeonTransport->id,
        ]));

        // Assert
        $response->assertRedirect(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $dungeon,
            'floorIndex'  => 1,
            'transport'   => $dungeonTransport->id,
        ]));
    }

    #[Test]
    public function viewDungeonFloor_givenTransportParameter_focusesThatTransportInTheMapContext(): void
    {
        // Arrange
        $dungeon          = $this->createClassicDungeon();
        $dungeonTransport = $this->createTransport($dungeon, null, 'boat-test');

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $dungeon,
            'floorIndex'  => 1,
            'transport'   => $dungeonTransport->id,
        ]));

        // Assert
        $response->assertOk();
        /** @var MapContextDungeonExplore $mapContext */
        $mapContext = $response->viewData('mapContext');
        $this->assertSame($dungeonTransport->id, $mapContext->toArray()['focusedDungeonTransportId']);
    }

    #[Test]
    public function viewDungeonFloor_givenUnknownTransportParameter_showsThePage(): void
    {
        // Arrange
        $dungeon            = $this->createClassicDungeon();
        $unknownTransportId = (int)DungeonTransport::query()->max('id') + 1000;

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $dungeon,
            'floorIndex'  => 1,
            'transport'   => $unknownTransportId,
        ]));

        // Assert
        $response->assertOk();
        /** @var MapContextDungeonExplore $mapContext */
        $mapContext = $response->viewData('mapContext');
        $this->assertSame($unknownTransportId, $mapContext->toArray()['focusedDungeonTransportId']);
    }

    /**
     * @param array<string, mixed> $mappingVersionAttributes
     */
    private function createClassicDungeon(array $mappingVersionAttributes = []): Dungeon
    {
        return $this->createDungeon(['active' => true], mappingVersionAttributes: array_merge([
            'game_version_id' => GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail()->id,
        ], $mappingVersionAttributes));
    }

    /**
     * Deleted with its mapping version when the test's dungeons are torn down.
     */
    private function createTransport(Dungeon $dungeon, ?Dungeon $targetDungeon, string $linkKey, ?Floor $floor = null): DungeonTransport
    {
        return DungeonTransport::factory()->create([
            'mapping_version_id' => $dungeon->mappingVersions()->firstOrFail()->id,
            'floor_id'           => ($floor ?? $dungeon->floors()->firstOrFail())->id,
            'target_dungeon_id'  => $targetDungeon?->id,
            'link_key'           => $linkKey,
        ]);
    }
}
