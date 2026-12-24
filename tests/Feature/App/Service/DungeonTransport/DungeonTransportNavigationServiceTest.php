<?php

namespace Tests\Feature\App\Service\DungeonTransport;

use App\Models\Dungeon;
use App\Models\DungeonTransport;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Service\DungeonTransport\DungeonTransportNavigationServiceInterface;
use Database\Factories\FloorFactory;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('DungeonTransport')]
#[Group('DungeonTransportNavigationService')]
#[Group(Tier::FULL)]
final class DungeonTransportNavigationServiceTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function resolveNavigation_givenPartnerWithSameLinkKey_returnsPartnerFloorAndId(): void
    {
        // Arrange
        $continent   = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $target      = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $targetFloor = FloorFactory::new()->createOne([
            'dungeon_id' => $target->id,
            'index'      => 3,
            'name'       => 'Test Harbor',
            'default'    => false,
        ]);
        $this->createTransport($target, null, 'boat-other');
        $partner          = $this->createTransport($target, null, 'boat-test', $targetFloor);
        $dungeonTransport = $this->createTransport($continent, $target, 'boat-test');

        // Act
        $navigation = $this->getService()->resolveNavigation($dungeonTransport, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));

        // Assert
        $this->assertNotNull($navigation);
        $this->assertSame($target->id, $navigation->dungeon->id);
        $this->assertSame(GameVersion::GAME_VERSION_CLASSIC_ERA, $navigation->gameVersion->key);
        $this->assertSame($partner->id, $navigation->partner?->id);
        $this->assertSame(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $target,
            'floorIndex'  => 3,
            'transport'   => $partner->id,
        ]), $navigation->getUrl(MapFacadeStyle::SplitFloors));
    }

    #[Test]
    public function resolveNavigation_givenSeveralPartnersWithSameLinkKey_returnsLowestId(): void
    {
        // Arrange
        $continent    = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $target       = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $firstPartner = $this->createTransport($target, null, 'boat-test');
        $this->createTransport($target, null, 'boat-test');
        $dungeonTransport = $this->createTransport($continent, $target, 'boat-test');

        // Act
        $navigation = $this->getService()->resolveNavigation($dungeonTransport, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));

        // Assert
        $this->assertSame($firstPartner->id, $navigation?->partner?->id);
    }

    #[Test]
    public function resolveNavigation_givenNoPartner_returnsTargetDungeonDefaultFloor(): void
    {
        // Arrange
        $continent = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $target    = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $this->createTransport($target, null, 'boat-other');
        $dungeonTransport = $this->createTransport($continent, $target, 'boat-test');

        // Act
        $navigation = $this->getService()->resolveNavigation($dungeonTransport, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));

        // Assert
        $this->assertNotNull($navigation);
        $this->assertSame($target->id, $navigation->dungeon->id);
        $this->assertNull($navigation->partner);
        $this->assertSame(route('dungeon.explore.gameversion.view', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $target,
        ]), $navigation->getUrl(MapFacadeStyle::SplitFloors));
    }

    #[Test]
    public function resolveNavigation_givenPartnerOnlyInOlderMappingVersion_returnsTargetDungeonDefaultFloor(): void
    {
        // Arrange
        $continent              = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $target                 = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $outdatedMappingVersion = $target->mappingVersions()->firstOrFail();
        $currentMappingVersion  = $this->createMappingVersion($target, GameVersion::GAME_VERSION_CLASSIC_ERA, 2);
        $this->createTransport($target, null, 'boat-test', null, $outdatedMappingVersion);
        $currentPartner   = $this->createTransport($target, null, 'boat-other', null, $currentMappingVersion);
        $dungeonTransport = $this->createTransport($continent, $target, 'boat-test');
        $positiveControl  = $this->createTransport($continent, $target, 'boat-other');

        // Act
        $navigation                = $this->getService()->resolveNavigation($dungeonTransport, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));
        $positiveControlNavigation = $this->getService()->resolveNavigation($positiveControl, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));

        // Assert
        $this->assertNotNull($navigation);
        $this->assertSame($target->id, $navigation->dungeon->id);
        $this->assertNull($navigation->partner);
        $this->assertSame($currentPartner->id, $positiveControlNavigation?->partner?->id);
    }

    #[Test]
    public function resolveNavigation_givenInactiveTargetDungeon_returnsNull(): void
    {
        // Arrange
        $continent = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $target    = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA, false);
        $this->createTransport($target, null, 'boat-test');
        $dungeonTransport = $this->createTransport($continent, $target, 'boat-test');

        // Act
        $navigation = $this->getService()->resolveNavigation($dungeonTransport, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));

        // Assert
        $this->assertNull($navigation);
    }

    #[Test]
    public function resolveNavigation_givenTargetWithoutMappingInGameVersion_returnsOtherGameVersion(): void
    {
        // Arrange
        $continent = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $target    = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_MOP);
        $this->createTransport($target, null, 'boat-test');
        $retailMappingVersion = $this->createMappingVersion($target, GameVersion::GAME_VERSION_RETAIL);
        $retailPartner        = $this->createTransport($target, null, 'boat-test', null, $retailMappingVersion);
        $dungeonTransport     = $this->createTransport($continent, $target, 'boat-test');

        // Act
        $navigation = $this->getService()->resolveNavigation($dungeonTransport, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));

        // Assert
        $this->assertNotNull($navigation);
        $this->assertSame(GameVersion::GAME_VERSION_RETAIL, $navigation->gameVersion->key);
        $this->assertSame($retailPartner->id, $navigation->partner?->id);
    }

    #[Test]
    public function getNavigationsForMappingVersion_givenSeveralBoats_runsOnePartnerQueryPerTargetMappingVersion(): void
    {
        // Arrange
        $gameVersion = $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $continent   = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $firstTarget = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $otherTarget = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $partners    = [
            'boat-a' => $this->createTransport($firstTarget, null, 'boat-a'),
            'boat-b' => $this->createTransport($firstTarget, null, 'boat-b'),
            'boat-c' => $this->createTransport($firstTarget, null, 'boat-c'),
            'boat-d' => $this->createTransport($otherTarget, null, 'boat-d'),
        ];
        $boats = [
            'boat-a' => $this->createTransport($continent, $firstTarget, 'boat-a'),
            'boat-b' => $this->createTransport($continent, $firstTarget, 'boat-b'),
            'boat-c' => $this->createTransport($continent, $firstTarget, 'boat-c'),
            'boat-d' => $this->createTransport($continent, $otherTarget, 'boat-d'),
        ];
        $unpairedBoat = $this->createTransport($continent, null, 'boat-e');

        $linkKeyQueryCount = 0;
        DB::listen(static function (QueryExecuted $query) use (&$linkKeyQueryCount): void {
            if (str_contains($query->sql, '`link_key`')) {
                $linkKeyQueryCount++;
            }
        });

        // Act
        $navigations = $this->getService()->getNavigationsForMappingVersion($continent->mappingVersions()->firstOrFail(), $gameVersion);

        // Assert
        $this->assertSame(2, $linkKeyQueryCount);
        $this->assertFalse($navigations->has($unpairedBoat->id));
        $this->assertCount(4, $navigations);
        foreach ($boats as $linkKey => $boat) {
            $this->assertSame($partners[$linkKey]->id, $navigations->get($boat->id)?->partner?->id);
        }
    }

    #[Test]
    #[DataProvider('facadeTargetUrlProvider')]
    public function getUrl_givenTargetShowingFacade_landsOnFloorForMapFacadeStyle(MapFacadeStyle $mapFacadeStyle, int $expectedFloorIndex): void
    {
        // Arrange
        $continent = $this->createDungeonInGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA);
        $target    = $this->createDungeon(['active' => true], mappingVersionAttributes: [
            'game_version_id' => $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA)->id,
            'facade_enabled'  => true,
        ]);
        $targetFloor = FloorFactory::new()->createOne([
            'dungeon_id' => $target->id,
            'index'      => 3,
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
        $navigation       = $this->getService()->resolveNavigation($dungeonTransport, $this->getGameVersion(GameVersion::GAME_VERSION_CLASSIC_ERA));
        $this->assertNotNull($navigation);

        // Act
        $url = $navigation->getUrl($mapFacadeStyle);

        // Assert
        $this->assertSame(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => GameVersion::GAME_VERSION_CLASSIC_ERA,
            'dungeon'     => $target,
            'floorIndex'  => $expectedFloorIndex,
            'transport'   => $partner->id,
        ]), $url);
    }

    /**
     * @return array<string, array{MapFacadeStyle, int}>
     */
    public static function facadeTargetUrlProvider(): array
    {
        return [
            'facade'       => [MapFacadeStyle::Facade, 9],
            'split floors' => [MapFacadeStyle::SplitFloors, 3],
        ];
    }

    private function getService(): DungeonTransportNavigationServiceInterface
    {
        return app(DungeonTransportNavigationServiceInterface::class);
    }

    private function getGameVersion(string $key): GameVersion
    {
        return GameVersion::query()->where('key', $key)->firstOrFail();
    }

    private function createDungeonInGameVersion(string $gameVersionKey, bool $active = true): Dungeon
    {
        return $this->createDungeon(['active' => $active], mappingVersionAttributes: [
            'game_version_id' => $this->getGameVersion($gameVersionKey)->id,
        ]);
    }

    private function createMappingVersion(Dungeon $dungeon, string $gameVersionKey, int $version = 1): MappingVersion
    {
        return MappingVersion::create([
            'game_version_id'                 => $this->getGameVersion($gameVersionKey)->id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => $version,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
            'mdt_mapping_hash'                => null,
            'mdt_changes_pending'             => false,
        ]);
    }

    /**
     * Deleted with its mapping version when the test's dungeons are torn down.
     */
    private function createTransport(
        Dungeon         $dungeon,
        ?Dungeon        $targetDungeon,
        string          $linkKey,
        ?Floor          $floor = null,
        ?MappingVersion $mappingVersion = null,
    ): DungeonTransport {
        return DungeonTransport::factory()->create([
            'mapping_version_id' => ($mappingVersion ?? $dungeon->mappingVersions()->orderBy('version')->firstOrFail())->id,
            'floor_id'           => ($floor ?? $dungeon->floors()->firstOrFail())->id,
            'target_dungeon_id'  => $targetDungeon?->id,
            'link_key'           => $linkKey,
        ]);
    }
}
