<?php

namespace Tests\Feature\App\Models\Traits;

use App\Models\AffixGroup\AffixGroup;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRoutePlayerSpecialization;
use App\Models\Enemies\OverpulledEnemy;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZoneSpell;
use App\Models\MapIcon;
use App\Models\MapObjectToAwakenedObeliskLink;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcBolsteringWhitelist;
use App\Models\Path;
use App\Models\Patreon\PatreonUserBenefit;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCases\PublicTestCase;

#[Group('Models')]
final class SerializesLegacyRelationKeysTest extends PublicTestCase
{
    /**
     * @param class-string<Model> $modelClass
     */
    #[Test]
    #[DataProvider('legacyRelationKeyProvider')]
    public function relationsToArray_givenLoadedCamelCaseRelation_serializesItUnderTheLegacyKey(
        string $modelClass,
        string $relation,
        string $legacyKey,
    ): void {
        // Arrange
        $model = new $modelClass();
        $model->setVisible([])->setHidden([]);
        $model->setRelation($relation, new Collection());

        // Act
        $array = $model->relationsToArray();

        // Assert
        $this->assertSame($relation, (new ReflectionMethod($modelClass, $relation))->getName());
        $this->assertArrayHasKey($legacyKey, $array);
        $this->assertArrayNotHasKey(Str::snake($relation), $array);
    }

    /**
     * @return array<string, array{0: class-string<Model>, 1: string, 2: string}>
     */
    public static function legacyRelationKeyProvider(): array
    {
        return [
            'DungeonRoute brushLines'                                       => [DungeonRoute::class, 'brushLines', 'brushlines'],
            'DungeonRoute playerSpecializations'                            => [DungeonRoute::class, 'playerSpecializations', 'playerspecializations'],
            'DungeonRoute routeAttributesRaw'                               => [DungeonRoute::class, 'routeAttributesRaw', 'routeattributesraw'],
            'DungeonRoute playerClasses'                                    => [DungeonRoute::class, 'playerClasses', 'playerclasses'],
            'DungeonRoute playerRaces'                                      => [DungeonRoute::class, 'playerRaces', 'playerraces'],
            'DungeonRoute liveSessions'                                     => [DungeonRoute::class, 'liveSessions', 'livesessions'],
            'DungeonRoute mapIcons'                                         => [DungeonRoute::class, 'mapIcons', 'mapicons'],
            'DungeonRoute routeAttributes'                                  => [DungeonRoute::class, 'routeAttributes', 'routeattributes'],
            'DungeonRoute pageViews'                                        => [DungeonRoute::class, 'pageViews', 'pageviews'],
            'DungeonRoute tagsTeam'                                         => [DungeonRoute::class, 'tagsTeam', 'tagsteam'],
            'DungeonRoute tagsPersonal'                                     => [DungeonRoute::class, 'tagsPersonal', 'tagspersonal'],
            'DungeonRoute userReports'                                      => [DungeonRoute::class, 'userReports', 'userreports'],
            'Enemy userReports'                                             => [Enemy::class, 'userReports', 'userreports'],
            'AffixGroup easeTiers'                                          => [AffixGroup::class, 'easeTiers', 'easetiers'],
            'NpcBolsteringWhitelist whitelistNpc'                           => [NpcBolsteringWhitelist::class, 'whitelistNpc', 'whitelistnpc'],
            'Npc npcBolsteringWhitelists'                                   => [Npc::class, 'npcBolsteringWhitelists', 'npcbolsteringwhitelists'],
            'OverpulledEnemy liveSession'                                   => [OverpulledEnemy::class, 'liveSession', 'livesession'],
            'OverpulledEnemy killZone'                                      => [OverpulledEnemy::class, 'killZone', 'killzone'],
            'KillZoneSpell killZone'                                        => [KillZoneSpell::class, 'killZone', 'killzone'],
            'MapIcon linkedAwakenedObelisks'                                => [MapIcon::class, 'linkedAwakenedObelisks', 'linkedawakenedobelisks'],
            'Path linkedAwakenedObelisks'                                   => [Path::class, 'linkedAwakenedObelisks', 'linkedawakenedobelisks'],
            'MapObjectToAwakenedObeliskLink sourceMapObject'                => [MapObjectToAwakenedObeliskLink::class, 'sourceMapObject', 'sourcemapobject'],
            'MapObjectToAwakenedObeliskLink targetMapIcon'                  => [MapObjectToAwakenedObeliskLink::class, 'targetMapIcon', 'targetmapicon'],
            'Floor floorCouplings'                                          => [Floor::class, 'floorCouplings', 'floorcouplings'],
            'Team iconFile'                                                 => [Team::class, 'iconFile', 'iconfile'],
            'User iconFile'                                                 => [User::class, 'iconFile', 'iconfile'],
            'PatreonUserBenefit patreonUserLink'                            => [PatreonUserBenefit::class, 'patreonUserLink', 'patreonuserlink'],
            'PatreonUserBenefit patreonBenefit'                             => [PatreonUserBenefit::class, 'patreonBenefit', 'patreonbenefit'],
            'DungeonRoutePlayerSpecialization characterClassSpecialization' => [
                DungeonRoutePlayerSpecialization::class,
                'characterClassSpecialization',
                'characterclassspecialization',
            ],
        ];
    }
}
