<?php

namespace Tests\Feature\App\Logic\MapContext;

use App\Models\AffixGroup\AffixGroup;
use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteAffixGroup;
use App\Models\DungeonRoute\DungeonRouteEnemyRaidMarker;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\MapIcon;
use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\MapText;
use App\Models\Npc\NpcBolsteringWhitelist;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcSpell;
use App\Models\Npc\NpcWorthMetric;
use App\Models\Path;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\RaidMarker;
use App\Models\Spell\Spell;
use App\Models\Team;
use App\Service\MapContext\MapContextServiceInterface;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Tests\Traits\AssertsPayloadTypes;

/**
 * Ties the parts of the map context to the interfaces the front-end reads them through. A failure here means the
 * payload changed: change the interface with it, and bump DATA_VERSION if the class that builds it has one.
 */
#[Group('MapContext')]
#[Group(Tier::FULL)]
final class MapContextPayloadTypesTest extends PublicTestCase
{
    use AssertsPayloadTypes;
    use CreatesNpc;
    use CreatesSpell;
    use ProvidesDungeon;

    private const string TYPES_FILE = 'resources/assets/js/types/map-payload.d.ts';

    /** What a mapping version has to hold for every object of the payload to be in it. */
    private const array MAPPING_VERSION_RELATIONS = [
        'enemies',
        'enemyPacks.enemies',
        'enemyPatrols',
        'mapIcons',
        'dungeonFloorSwitchMarkers',
        'dungeonStarts',
        'dungeonTransports',
        'mountableAreas',
        'enemyForcesCheckpoints',
        'floorUnions.floorUnionAreas',
        'dungeon.dungeonSpeedrunRequiredNpcs.dungeonSpeedrunRequiredNpcNpcs',
        'dungeon.npcs.enemyForces',
    ];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        // RemembersToFile writes to a file store that survives between test runs: a payload of older code
        Cache::store('tmp_file')->flush();
    }

    #[Test]
    public function toArray_givenDungeonData_returnsTheKeysOfItsTypeScriptInterface(): void
    {
        // Arrange - the seed gives no NPC a spell
        $whitelist = NpcBolsteringWhitelist::query()
            ->whereHas('npc', static fn(Builder $query) => $query->whereHas('dungeons')->whereHas('npcHealths'))
            ->firstOrFail();
        $dungeon = $whitelist->npc->dungeons()->firstOrFail();
        $npc     = $this->createNpcInDatabase();
        NpcDungeon::query()->create(['npc_id' => $npc->id, 'dungeon_id' => $dungeon->id]);
        NpcSpell::query()->create(['npc_id' => $npc->id, 'spell_id' => $this->createSpell()->id]);

        // Act
        $payload = $this->toJsonPayload(app(MapContextServiceInterface::class)->createMapContextDungeonData($dungeon, 'en_US'));

        // Assert
        $this->assertPayloadsMatchInterface(self::TYPES_FILE, 'MapContextDungeonDataPayload', ['dungeon' => [$payload]]);
    }

    #[Test]
    public function toArray_givenMappingVersionData_returnsTheKeysOfItsTypeScriptInterface(): void
    {
        // Arrange
        $withFacade    = $this->findMappingVersions(true, self::MAPPING_VERSION_RELATIONS);
        $withoutFacade = $this->findMappingVersions(false, ['enemies', 'enemyPacks.enemies', 'dungeonStarts']);

        // Act
        $payloads = [];
        foreach (MapFacadeStyle::cases() as $mapFacadeStyle) {
            foreach ([...$withFacade, ...$withoutFacade] as $mappingVersion) {
                // The payload changes the models it is built from
                $mappingVersion = MappingVersion::query()->findOrFail($mappingVersion->id);

                $payloads[$mapFacadeStyle->value][] = $this->toJsonPayload(
                    app(MapContextServiceInterface::class)
                        ->createMapContextMappingVersionData($mappingVersion->dungeon, $mappingVersion, $mapFacadeStyle),
                );
            }
        }

        // Assert
        $this->assertPayloadsMatchInterface(self::TYPES_FILE, 'MapContextMappingVersionDataPayload', $payloads);
    }

    #[Test]
    public function toArray_givenStaticData_returnsTheKeysOfItsTypeScriptInterface(): void
    {
        // Arrange - the seed has a school for every spell with a description
        $this->createSpell(['selectable' => true, 'schools_mask' => 0, 'description_format' => 'Test']);

        // Act - only another locale than English loads the translated descriptions of the spells
        $payloads = [];
        foreach (['en_US', 'de_DE'] as $locale) {
            $payloads[$locale] = [$this->toJsonPayload(app(MapContextServiceInterface::class)->createMapContextStaticData($locale))];
        }

        // Assert
        $this->assertPayloadsMatchInterface(self::TYPES_FILE, 'MapContextStaticDataPayload', $payloads);
    }

    #[Test]
    public function toArray_givenDungeonRoute_returnsTheKeysOfItsTypeScriptInterface(): void
    {
        // Arrange
        $dungeonRoutes   = [];
        $team            = null;
        $npcWorthMetrics = [];

        try {
            $team = Team::create([
                'name'         => sprintf('Payload types test %s', uniqid()),
                'public_key'   => Team::generateRandomPublicKey(),
                'invite_code'  => Team::generateRandomPublicKey(12, 'invite_code'),
                'description'  => 'Created by MapContextPayloadTypesTest',
                'icon_file_id' => -1,
            ]);
            foreach ([true, false] as $facadeEnabled) {
                [$dungeon, $mappingVersion] = $this->findDungeon(facadeEnabled: $facadeEnabled, challengeMode: true, minEnemies: 2, shuffle: false);

                $complete = $this->createDungeonRoute($mappingVersion, ['team_id' => $team->id, 'dungeon_difficulty' => 1]);
                // The draft of an upgrade, by an author that is gone, without anything a route can do without
                $dungeonRoutes[] = $this->createDungeonRoute($mappingVersion, [
                    'upgrade_of_dungeon_route_id' => $complete->id,
                    'author_id'                   => 0,
                    'description'                 => '',
                    'level_min'                   => null,
                    'level_max'                   => null,
                ]);
                $dungeonRoutes[] = $complete;
                $this->addContent($complete);

                // Only an NPC that gives enemy forces has a score
                $npcId             = NpcEnemyForces::query()->where('mapping_version_id', $mappingVersion->id)->where('enemy_forces', '>', 0)->firstOrFail()->npc_id;
                $npcWorthMetrics[] = NpcWorthMetric::factory()->create(['dungeon_id' => $dungeon->id, 'npc_id' => $npcId]);
                app(NpcWorthScoreServiceInterface::class)->forgetMapContextScores($dungeon->id);
            }

            [, $mappingVersionWithoutScores] = $this->findDungeon(
                challengeMode: true,
                shuffle: false,
                constraint: static fn(Builder $query) => $query->whereNotIn('dungeons.id', array_column($npcWorthMetrics, 'dungeon_id')),
            );
            $dungeonRoutes[] = $this->createDungeonRoute($mappingVersionWithoutScores, []);

            // Act
            $payloads = [];
            foreach (MapFacadeStyle::cases() as $mapFacadeStyle) {
                foreach ($dungeonRoutes as $dungeonRoute) {
                    $payloads[$mapFacadeStyle->value][] = $this->toJsonPayload(
                        app(MapContextServiceInterface::class)->createMapContextDungeonRoute(self::freshModel($dungeonRoute), $mapFacadeStyle, false),
                    );
                }
            }

            // Assert
            $this->assertPayloadsMatchInterface(self::TYPES_FILE, 'MapContextDungeonRoutePayload', $payloads);
        } finally {
            foreach ($dungeonRoutes as $dungeonRoute) {
                $dungeonRoute->delete();
            }
            foreach ($npcWorthMetrics as $npcWorthMetric) {
                $npcWorthMetric->delete();
                app(NpcWorthScoreServiceInterface::class)->forgetMapContextScores($npcWorthMetric->dungeon_id);
            }
            $team?->delete();
        }
    }

    /**
     * @param array<string, mixed> $attributes
     */
    private function createDungeonRoute(MappingVersion $mappingVersion, array $attributes): DungeonRoute
    {
        return DungeonRoute::factory()->create([
            'expires_at'         => null,
            'dungeon_id'         => $mappingVersion->dungeon_id,
            'mapping_version_id' => $mappingVersion->id,
            ...$attributes,
        ]);
    }

    /**
     * Gives the route one of everything that can be on it, and one without each part that may be missing.
     */
    private function addContent(DungeonRoute $dungeonRoute): void
    {
        $enemies = Enemy::query()
            ->where('mapping_version_id', $dungeonRoute->mapping_version_id)
            ->whereNotNull('npc_id')
            ->orderBy('id')
            ->limit(2)
            ->get();
        [$enemy, $otherEnemy] = $enemies->all();

        $location = ['floor_id' => $enemy->floor_id, 'lat' => $enemy->lat, 'lng' => $enemy->lng];
        $onRoute  = ['dungeon_route_id' => $dungeonRoute->id];

        KillZone::factory()
            ->withEnemies($enemy)
            ->withSpells(Spell::query()->where('selectable', true)->firstOrFail()->id)
            ->create([...$onRoute, ...$location, 'index' => 1]);
        KillZone::factory()
            ->withEnemies($otherEnemy)
            ->create([...$onRoute, 'index' => 2, 'floor_id' => null, 'lat' => null, 'lng' => null, 'description' => null]);

        MapIcon::factory()->create([...$onRoute, ...$location]);
        MapIcon::factory()->create([...$onRoute, ...$location, 'comment' => null, 'seasonal_index' => null]);

        foreach ([Path::class, Brushline::class, Arrow::class, Polygon::class] as $lineClass) {
            // The one without a polyline comes first: it is left out on the facade, and the others then keep their place
            $lineClass::query()->create([...$onRoute, 'floor_id' => $enemy->floor_id, 'polyline_id' => -1]);
            $line = $lineClass::query()->create([...$onRoute, 'floor_id' => $enemy->floor_id, 'polyline_id' => -1]);
            Polyline::query()->create([
                'model_id'      => $line->id,
                'model_class'   => $lineClass,
                'color'         => '#ff0000',
                'weight'        => 3,
                'vertices_json' => json_encode([['lat' => $enemy->lat, 'lng' => $enemy->lng], ['lat' => $enemy->lat + 1, 'lng' => $enemy->lng]]),
            ]);
        }

        MapText::factory()->create([...$onRoute, ...$location]);
        MapText::factory()->create([...$onRoute, ...$location, 'rotation' => 45]);

        DungeonRouteEnemyRaidMarker::query()->create([
            ...$onRoute,
            'raid_marker_id' => RaidMarker::ALL[RaidMarker::RAID_MARKER_SKULL],
            'npc_id'         => $enemy->getMdtNpcId(),
            'mdt_id'         => $enemy->mdt_id,
            'enemy_id'       => $enemy->id,
        ]);
        DungeonRouteAffixGroup::query()->create([...$onRoute, 'affix_group_id' => AffixGroup::query()->has('affixes')->firstOrFail()->id]);
    }

    /**
     * @param  array<int, string>         $relations
     * @return array<int, MappingVersion> Between them, they have every relation.
     */
    private function findMappingVersions(bool $facadeEnabled, array $relations): array
    {
        $mappingVersions = [];
        while ($relations !== []) {
            $relation       = array_shift($relations);
            $mappingVersion = MappingVersion::query()
                ->where('facade_enabled', $facadeEnabled)
                ->whereHas('dungeon')
                ->whereHas($relation)
                ->orderBy('id')
                ->firstOrFail();
            $mappingVersions[] = $mappingVersion;

            $relations = array_filter(
                $relations,
                static fn(string $relation): bool => MappingVersion::query()->whereKey($mappingVersion->id)->whereHas($relation)->doesntExist(),
            );
        }

        return $mappingVersions;
    }

    /**
     * @param  Arrayable<string, mixed> $mapContextData
     * @return array<string, mixed>     What JavascriptController hands the client.
     */
    private function toJsonPayload(Arrayable $mapContextData): array
    {
        return json_decode(json_encode($mapContextData->toArray(), JSON_THROW_ON_ERROR), true, flags: JSON_THROW_ON_ERROR);
    }
}
