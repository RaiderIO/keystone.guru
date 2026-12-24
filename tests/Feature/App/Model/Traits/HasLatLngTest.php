<?php

namespace Tests\Feature\App\Model\Traits;

use App\Logic\Structs\LatLng;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\MapIcon;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('HasLatLng')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class HasLatLngTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    public function getCoordinatesData_givenNoMappingVersionOrRouteWhileAUserOnAnotherGameVersionIsLoggedIn_convertsWithTheDefaultMappingVersion(): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $loggedInUser = null;
        $this->withUnencryptedCookie('game_version', $classicEra->key);
        $this->app['request']->cookies->set('game_version', $classicEra->key);

        try {
            $dungeon               = $this->createDungeon();
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            MappingVersion::create([
                'game_version_id'       => $classicEra->id,
                'dungeon_id'            => $dungeon->id,
                'version'               => 2,
                'enemy_forces_required' => 100,
                'timer_max_seconds'     => 1800,
                'facade_enabled'        => false,
                'mdt_changes_pending'   => false,
            ]);
            $dungeon->unsetRelation('mappingVersions');
            $loggedInUser = User::factory()->create(['game_version_id' => $classicEra->id]);
            $this->actingAs($loggedInUser);

            $floor   = Floor::query()->where('dungeon_id', $dungeon->id)->sole();
            $mapIcon = new MapIcon(['lat' => -100, 'lng' => 100]);
            $mapIcon->setRelation('floor', $floor);
            $mapIcon->setRelation('mappingVersion', null);
            $mapIcon->setRelation('dungeonRoute', null);

            $convertedWithMappingVersionId = null;
            $coordinatesService            = $this->createStub(CoordinatesServiceInterface::class);
            $coordinatesService->method('convertMapLocationToFacadeMapLocation')
                ->willReturnCallback(static function (MappingVersion $mappingVersion, LatLng $latLng) use (&$convertedWithMappingVersionId): LatLng {
                    $convertedWithMappingVersionId = $mappingVersion->id;

                    return $latLng;
                });

            // Act
            $mapIcon->getCoordinatesData($coordinatesService);

            // Assert
            $this->assertSame($defaultMappingVersion->id, $convertedWithMappingVersionId);
        } finally {
            unset($_COOKIE['game_version']);
            $loggedInUser?->delete();
        }
    }
}
