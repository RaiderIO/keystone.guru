<?php

namespace Tests\Feature\App\Logic\MapContext;

use App\Models\Mapping\MapFacadeStyle;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\NpcBolsteringWhitelist;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Service\MapContext\MapContextServiceInterface;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\Fixtures\Traits\CreatesSpell;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Tests\Traits\AssertsPayloadTypes;

/**
 * Ties the cached parts of the map context to the interfaces the front-end reads them through. A failure here means
 * the payload changed: change the interface with it, and bump DATA_VERSION of the class that caches it.
 */
#[Group('MapContext')]
#[Group(Tier::FULL)]
final class MapContextPayloadTypesTest extends PublicTestCase
{
    use AssertsPayloadTypes;
    use CreatesNpc;
    use CreatesSpell;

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
