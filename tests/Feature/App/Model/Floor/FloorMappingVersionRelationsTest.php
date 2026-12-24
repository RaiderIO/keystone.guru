<?php

namespace Tests\Feature\App\Model\Floor;

use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Floor')]
#[Group('GetCurrentMappingVersion')]
#[Group(Tier::FULL)]
final class FloorMappingVersionRelationsTest extends PublicTestCase
{
    use CreatesDungeon;

    #[Test]
    #[DataProvider('mappingVersionRelationProvider')]
    public function relation_givenNoMappingVersionWhileAUserAndAGuestCookieOnAnotherGameVersion_scopesToTheDefaultMappingVersion(string $relation): void
    {
        // Arrange
        $classicEra   = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        $loggedInUser = null;
        $this->withUnencryptedCookie('game_version', $classicEra->key);
        $this->app['request']->cookies->set('game_version', $classicEra->key);

        try {
            $dungeon               = $this->createDungeon();
            $defaultMappingVersion = $dungeon->mappingVersions()->sole();
            $classicMappingVersion = $this->createMappingVersion($dungeon, $classicEra);
            $loggedInUser          = User::factory()->create(['game_version_id' => $classicEra->id]);
            $this->actingAs($loggedInUser);
            $floor = Floor::query()->where('dungeon_id', $dungeon->id)->sole();

            // Act
            $scopedMappingVersionId = $this->getScopedMappingVersionId($floor->{$relation}());

            // Assert
            $this->assertNotSame($classicMappingVersion->id, $defaultMappingVersion->id);
            $this->assertSame($defaultMappingVersion->id, $scopedMappingVersionId);
        } finally {
            unset($_COOKIE['game_version']);
            $loggedInUser?->delete();
        }
    }

    #[Test]
    #[DataProvider('mappingVersionRelationProvider')]
    public function relation_givenMappingVersion_scopesToThatMappingVersion(string $relation): void
    {
        // Arrange
        $classicEra = GameVersion::query()->where('key', GameVersion::GAME_VERSION_CLASSIC_ERA)->firstOrFail();
        unset($_COOKIE['game_version']);
        $dungeon               = $this->createDungeon();
        $defaultMappingVersion = $dungeon->mappingVersions()->sole();
        $classicMappingVersion = $this->createMappingVersion($dungeon, $classicEra);
        $floor                 = Floor::query()->where('dungeon_id', $dungeon->id)->sole();

        // Act
        $scopedMappingVersionId = $this->getScopedMappingVersionId($floor->{$relation}($classicMappingVersion));

        // Assert
        $this->assertNotSame($defaultMappingVersion->id, $classicMappingVersion->id);
        $this->assertSame($classicMappingVersion->id, $scopedMappingVersionId);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function mappingVersionRelationProvider(): array
    {
        return [
            'enemies'                   => ['enemies'],
            'enemypacks'                => ['enemypacks'],
            'enemypatrols'              => ['enemypatrols'],
            'mapIcons'                  => ['mapIcons'],
            'mountableAreas'            => ['mountableAreas'],
            'enemyForcesCheckpoints'    => ['enemyForcesCheckpoints'],
            'dungeonFloorSwitchMarkers' => ['dungeonFloorSwitchMarkers'],
        ];
    }

    /**
     * @param HasMany<Model, Floor> $relation
     */
    private function getScopedMappingVersionId(HasMany $relation): ?int
    {
        foreach ($relation->getQuery()->getQuery()->wheres as $where) {
            if (($where['type'] ?? null) === 'Basic' && str_ends_with((string)$where['column'], 'mapping_version_id')) {
                return $where['value'];
            }
        }

        return null;
    }

    private function createMappingVersion(Dungeon $dungeon, GameVersion $gameVersion): MappingVersion
    {
        $mappingVersion = MappingVersion::create([
            'game_version_id'                 => $gameVersion->id,
            'dungeon_id'                      => $dungeon->id,
            'version'                         => 2,
            'enemy_forces_required'           => 100,
            'enemy_forces_required_teeming'   => null,
            'enemy_forces_shrouded'           => 0,
            'enemy_forces_shrouded_zul_gamux' => 0,
            'timer_max_seconds'               => 1800,
            'facade_enabled'                  => false,
            'mdt_mapping_hash'                => null,
            'mdt_changes_pending'             => false,
        ]);

        $dungeon->unsetRelation('mappingVersions');

        return $mappingVersion;
    }
}
