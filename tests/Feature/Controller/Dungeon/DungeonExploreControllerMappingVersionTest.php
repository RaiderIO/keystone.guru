<?php

namespace Tests\Feature\Controller\Dungeon;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use ArrayObject;
use Illuminate\Support\Facades\View as ViewFacade;
use Illuminate\View\View;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('DungeonExplore')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class DungeonExploreControllerMappingVersionTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function viewDungeonFloor_givenUserOnAnotherGameVersionForDungeonMappedInSeveral_rendersTheMapOfThatGameVersionsMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $user       = User::factory()->create(['game_version_id' => $classicEra->id]);
        unset($_COOKIE['game_version']);

        try {
            $dungeon               = $this->createDungeon(['active' => true, 'abbreviation' => 'TEST']);
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            $classicMappingVersion = $this->createMappingVersion($dungeon, $classicEra);
            $floor                 = Floor::query()->where('dungeon_id', $dungeon->id)->sole();
            $mapMappingVersionIds  = $this->captureMapMappingVersionIds();

            // Act
            $response = $this->actingAs($user)->get(route('dungeon.explore.gameversion.view.floor', [
                'gameVersion' => $classicEra,
                'dungeon'     => $dungeon,
                'floorIndex'  => $floor->index,
            ]));

            // Assert
            $response->assertOk();
            $this->assertNotSame($defaultMappingVersion->id, $classicMappingVersion->id);
            $this->assertSame([$classicMappingVersion->id], $mapMappingVersionIds->getArrayCopy());
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function viewDungeonFloor_givenGuestOnTheDefaultGameVersionOpeningAnotherGameVersionsPage_rendersTheMapOfThePagesMappingVersion(): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        unset($_COOKIE['game_version']);
        $dungeon               = $this->createDungeon(['active' => true, 'abbreviation' => 'TEST']);
        $defaultMappingVersion = $dungeon->mappingVersions()->sole();
        $classicMappingVersion = $this->createMappingVersion($dungeon, $classicEra);
        $floor                 = Floor::query()->where('dungeon_id', $dungeon->id)->sole();
        $mapMappingVersionIds  = $this->captureMapMappingVersionIds();

        // Act
        $response = $this->get(route('dungeon.explore.gameversion.view.floor', [
            'gameVersion' => $classicEra,
            'dungeon'     => $dungeon,
            'floorIndex'  => $floor->index,
        ]));

        // Assert
        $response->assertOk();
        $this->assertNotSame($defaultMappingVersion->id, $classicMappingVersion->id);
        $this->assertSame([$classicMappingVersion->id], $mapMappingVersionIds->getArrayCopy());
    }

    /**
     * @return ArrayObject<int, int|null> The id of the mapping version every rendered map was handed
     */
    private function captureMapMappingVersionIds(): ArrayObject
    {
        $mappingVersionIds = new ArrayObject();
        ViewFacade::composer('common.maps.map', static function (View $view) use ($mappingVersionIds): void {
            $mappingVersionIds[] = $view->getData()['mappingVersion']?->id;
        });

        return $mappingVersionIds;
    }

    private function createMappingVersion(Dungeon $dungeon, GameVersion $gameVersion): MappingVersion
    {
        $mappingVersion = MappingVersion::create([
            'game_version_id'       => $gameVersion->id,
            'dungeon_id'            => $dungeon->id,
            'version'               => 2,
            'enemy_forces_required' => 100,
            'timer_max_seconds'     => 1800,
            'facade_enabled'        => false,
            'mdt_changes_pending'   => false,
        ]);

        $dungeon->unsetRelation('mappingVersions');

        return $mappingVersion;
    }
}
