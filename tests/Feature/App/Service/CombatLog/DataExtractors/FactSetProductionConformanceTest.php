<?php

namespace Tests\Feature\App\Service\CombatLog\DataExtractors;

use App\Models\Dungeon;
use App\Models\GameVersion\GameVersion;
use App\Repositories\Database\CombatLog\CombatLogEncounterObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogNpcWorthObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogPullObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogWalkGraphContributionRepository;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellEventRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcDungeonRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\CreateMissingNpcFacts;
use App\Service\CombatLog\DataExtractors\CreateMissingNpcDataExtractor;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\EncounterMechanicDataExtractor;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterMechanicFacts;
use App\Service\CombatLog\DataExtractors\FixedDataExtractorFactory;
use App\Service\CombatLog\DataExtractors\ImmunityBypassDataExtractor;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypassFacts;
use App\Service\CombatLog\DataExtractors\Logging\CreateMissingNpcDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\Logging\ImmunityBypassDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\Logging\NpcCharacteristicDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellCounterDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\NpcCharacteristic\NpcCharacteristicFacts;
use App\Service\CombatLog\DataExtractors\NpcCharacteristicDataExtractor;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorthDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFacts;
use App\Service\CombatLog\DataExtractors\SpellCounterDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDataFacts;
use App\Service\CombatLog\DataExtractors\SpellDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphFacts;
use App\Service\CombatLog\DataExtractors\WalkGraphDataExtractor;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\CreateMissingNpcFactsPersister;
use App\Service\CombatLog\FactSet\EncounterMechanicFactsPersister;
use App\Service\CombatLog\FactSet\FactSet;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\ImmunityBypassFactsPersister;
use App\Service\CombatLog\FactSet\NpcCharacteristicFactsPersister;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
use App\Service\CombatLog\FactSet\SpellCounterFactsPersister;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use App\Service\CombatLog\FactSet\WalkGraphFactsPersister;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use ArrayObject;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * The committed fixture FactSets are produced by combatlog:dumpfacts and the Rust binary, which read the dungeon and its
 * floors' ui maps from the reference. This holds the production path with the subprocess flag off -
 * CombatLogDataExtractionService detecting the dungeon by model, then CreateMissingNpcDataExtractor, SpellDataExtractor, WalkGraphDataExtractor reading the floors from
 * the database, EncounterMechanicDataExtractor and NpcWorthDataExtractor - to the same FactSet.
 */
#[Group('CombatLog')]
#[Group('CreateMissingNpcDataExtractor')]
#[Group('EncounterMechanics')]
#[Group('NpcWorth')]
#[Group('SpellDataExtractor')]
#[Group('WalkGraph')]
final class FactSetProductionConformanceTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string FIXTURES = 'rust/ingest/tests/fixtures';

    #[Test]
    #[DataProvider('fixtureProvider')]
    public function extractData_givenAFixture_persistsTheCommittedFactSet(string $fixture): void
    {
        // Arrange - the fixture's synthetic dungeons 1 and 2, with the floors and ids its reference gives them, and 3
        // (Retail) and 4 (Classic Era), which share a challenge mode and map
        $first = $this->createDungeon(['challenge_mode_id' => 9001, 'map_id' => 9101, 'zone_id' => 9101], withMappingVersion: false);
        $first->floors()->update(['ui_map_id' => 2096]);
        $second = $this->createDungeon(['challenge_mode_id' => 9002, 'map_id' => 9102, 'zone_id' => 9102], withMappingVersion: false);
        $second->floors()->update(['ui_map_id' => 2093]);
        $retail  = $this->createDungeon(['challenge_mode_id' => 9003, 'map_id' => 9103, 'zone_id' => 9103]);
        $classic = $this->createDungeon(
            ['challenge_mode_id' => 9003, 'map_id' => 9103, 'zone_id' => 9103],
            mappingVersionAttributes: ['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]],
        );

        $logPath = tempnam(sys_get_temp_dir(), 'factset-conformance-');
        $this->assertIsString($logPath);
        copy(base_path(sprintf('%s/%s.txt', self::FIXTURES, $fixture)), $logPath);

        /** @var ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured */
        $captured = new ArrayObject();
        /** @var ArrayObject<int, ImmunityBypassFacts> $capturedImmunityBypass */
        $capturedImmunityBypass = new ArrayObject();
        $reference              = FactSetReference::fromJson((string)file_get_contents(base_path(sprintf('%s/reference.json', self::FIXTURES))));
        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect([
            new CreateMissingNpcDataExtractor($this->createCreateMissingNpcPersister($captured), $reference),
            new SpellDataExtractor($this->createSpellDataPersister($captured), null, $reference),
            new NpcCharacteristicDataExtractor(app(SpellRepositorySwooleInterface::class), $this->createNpcCharacteristicPersister($captured)),
            new SpellCounterDataExtractor(null, $reference->blockedSpellIds, $this->createSpellCounterPersister($captured)),
            new ImmunityBypassDataExtractor(null, $reference, $this->createImmunityBypassPersister($capturedImmunityBypass)),
            new WalkGraphDataExtractor($this->createWalkGraphPersister($captured)),
            new EncounterMechanicDataExtractor($this->createEncounterMechanicPersister($captured), $reference),
            new NpcWorthDataExtractor($this->createNpcWorthPersister($captured), $reference),
        ]);
        $service = new CombatLogDataExtractionService(
            app(CombatLogServiceInterface::class),
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractors),
            app(CombatLogGameVersionResolver::class),
        );

        try {
            // Act
            $result = $service->extractData($logPath, true);
        } finally {
            unlink($logPath);
        }

        // Assert
        $this->assertNotNull($result);
        $this->assertSame([CreateMissingNpcFacts::EXTRACTOR, SpellDataFacts::EXTRACTOR, NpcCharacteristicFacts::EXTRACTOR, SpellCounterFacts::EXTRACTOR, WalkGraphFacts::EXTRACTOR, EncounterMechanicFacts::EXTRACTOR, NpcWorthFacts::EXTRACTOR], array_keys($captured->getArrayCopy()));
        $createMissingNpc = $captured[CreateMissingNpcFacts::EXTRACTOR];
        $this->assertInstanceOf(CreateMissingNpcFacts::class, $createMissingNpc);
        $npcWorth = $captured[NpcWorthFacts::EXTRACTOR];
        $this->assertInstanceOf(NpcWorthFacts::class, $npcWorth);
        $walkGraph = $captured[WalkGraphFacts::EXTRACTOR];
        $this->assertInstanceOf(WalkGraphFacts::class, $walkGraph);
        $encounterMechanic = $captured[EncounterMechanicFacts::EXTRACTOR];
        $this->assertInstanceOf(EncounterMechanicFacts::class, $encounterMechanic);
        $spellData         = $captured[SpellDataFacts::EXTRACTOR];
        $npcCharacteristic = $captured[NpcCharacteristicFacts::EXTRACTOR];
        $this->assertInstanceOf(NpcCharacteristicFacts::class, $npcCharacteristic);
        $this->assertInstanceOf(SpellDataFacts::class, $spellData);
        $spellCounter = $captured[SpellCounterFacts::EXTRACTOR];
        $this->assertInstanceOf(SpellCounterFacts::class, $spellCounter);
        $syntheticDungeonIds = [$first->id => 1, $second->id => 2, $retail->id => 3, $classic->id => 4];
        $this->assertCount(1, $capturedImmunityBypass);
        $immunityBypass = $capturedImmunityBypass->getArrayCopy()[0] ?? null;
        $this->assertInstanceOf(ImmunityBypassFacts::class, $immunityBypass);
        // The flag-off extraction keeps no last dungeon, only the game version it resolves to
        $committedFacts = (string)file_get_contents(base_path(sprintf('%s/%s.facts.json', self::FIXTURES, $fixture)));
        /** @var array{dungeon_id: int, project_id: int|null}|null $lastDungeon */
        $lastDungeon = json_decode($committedFacts, true, 512, JSON_THROW_ON_ERROR)['last_dungeon'];
        $this->assertSame(
            $lastDungeon === null ? null : app(CombatLogGameVersionResolver::class)->resolveGameVersionId(
                Dungeon::query()->findOrFail(array_flip($syntheticDungeonIds)[$lastDungeon['dungeon_id']]),
                $lastDungeon['project_id'],
            ),
            $result->getGameVersionId(),
        );
        // The rows carry the test's dungeons where the fixture has its synthetic ones
        $facts = json_decode(
            new FactSet($npcWorth, $walkGraph, $encounterMechanic, $createMissingNpc, $spellData, $npcCharacteristic, $spellCounter, $immunityBypass)->toJson(),
            true,
            512,
            JSON_THROW_ON_ERROR,
        );
        array_walk_recursive($facts, static function (mixed &$value, int|string $key) use ($syntheticDungeonIds): void {
            if ($key === 'dungeon_id') {
                $value = $syntheticDungeonIds[$value] ?? -1;
            }
        });
        $facts['last_dungeon'] = $lastDungeon;
        $this->assertSame($committedFacts, FactSet::fromArray($facts)->toJson() . "\n");
    }

    /**
     * @return array<string, array{string}>
     */
    public static function fixtureProvider(): array
    {
        return [
            'walk graph'                   => ['walkgraph_challenge_mode'],
            'project dungeon'              => ['npcworth_project_dungeon'],
            'encounter attempts'           => ['encountermechanic_encounter_attempts'],
            'encounter data float formats' => ['encountermechanic_float_formats'],
            'npc sightings'                => ['createmissingnpc_sightings'],
            'npc spells'                   => ['spelldata_npc_spells'],
            'npc aura sightings'           => ['npccharacteristic_aura_sightings'],
            'spell counters'               => ['spellcounter_counters'],
            'immunity bypass windows'      => ['immunitybypass_windows'],
        ];
    }

    /**
     * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
     */
    private function createCreateMissingNpcPersister(ArrayObject $captured): CreateMissingNpcFactsPersister
    {
        return new class($captured) extends CreateMissingNpcFactsPersister {
            /**
             * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(
                    app(CreateMissingNpcDataExtractorLoggingInterface::class),
                    app(NpcRepositoryInterface::class),
                    app(NpcDungeonRepositoryInterface::class),
                );
            }

            #[\Override]
            public function persist(CreateMissingNpcFacts $facts, ExtractedDataResult $result): void
            {
                $this->captured[CreateMissingNpcFacts::EXTRACTOR] = $facts;
            }
        };
    }

    /**
     * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
     */
    private function createSpellDataPersister(ArrayObject $captured): SpellDataFactsPersister
    {
        return new class($captured) extends SpellDataFactsPersister {
            /**
             * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(
                    app(SpellDataExtractorLoggingInterface::class),
                    app(CombatLogActivityEventServiceInterface::class),
                    app(SpellRepositorySwooleInterface::class),
                    app(SpellRepositoryInterface::class),
                    app(SpellDungeonRepositoryInterface::class),
                    app(NpcRepositoryInterface::class),
                    app(NpcSpellRepositoryInterface::class),
                    app(CombatLogNpcEventRepositoryInterface::class),
                    app(CombatLogSpellEventRepositoryInterface::class),
                );
            }

            #[\Override]
            public function persist(SpellDataFacts $facts, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
            {
                $this->captured[SpellDataFacts::EXTRACTOR] = $facts;
            }
        };
    }

    /**
     * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
     */
    private function createNpcCharacteristicPersister(ArrayObject $captured): NpcCharacteristicFactsPersister
    {
        return new class($captured) extends NpcCharacteristicFactsPersister {
            /**
             * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(
                    app(NpcCharacteristicDataExtractorLoggingInterface::class),
                    app(CombatLogActivityEventServiceInterface::class),
                    app(NpcRepositoryInterface::class),
                    app(NpcCharacteristicRepositoryInterface::class),
                );
            }

            #[\Override]
            public function persist(NpcCharacteristicFacts $facts, Collection $conclusiveSpells, ExtractedDataResult $result, string $combatLogFilePath): void
            {
                $this->captured[NpcCharacteristicFacts::EXTRACTOR] = $facts;
            }
        };
    }

    /**
     * @param ArrayObject<int, ImmunityBypassFacts> $captured
     */
    private function createImmunityBypassPersister(ArrayObject $captured): ImmunityBypassFactsPersister
    {
        return new class($captured) extends ImmunityBypassFactsPersister {
            /**
             * @param ArrayObject<int, ImmunityBypassFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(
                    app(ImmunityBypassDataExtractorLoggingInterface::class),
                    app(CombatLogActivityEventServiceInterface::class),
                    app(SpellRepositoryInterface::class),
                    app(SpellDungeonRepositoryInterface::class),
                    app(NpcRepositoryInterface::class),
                    app(NpcSpellRepositoryInterface::class),
                    app(CombatLogNpcEventRepositoryInterface::class),
                );
            }

            #[\Override]
            public function persist(ImmunityBypassFacts $facts, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
            {
                $this->captured->append($facts);
            }
        };
    }

    /**
     * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
     */
    private function createWalkGraphPersister(ArrayObject $captured): WalkGraphFactsPersister
    {
        return new class($captured) extends WalkGraphFactsPersister {
            /**
             * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(new CombatLogWalkGraphContributionRepository());
            }

            #[\Override]
            public function persist(WalkGraphFacts $facts, string $combatLogFilePath): void
            {
                $this->captured[WalkGraphFacts::EXTRACTOR] = $facts;
            }
        };
    }

    /**
     * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
     */
    private function createEncounterMechanicPersister(ArrayObject $captured): EncounterMechanicFactsPersister
    {
        return new class($captured) extends EncounterMechanicFactsPersister {
            /**
             * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(new CombatLogEncounterObservationRepository());
            }

            #[\Override]
            public function persist(EncounterMechanicFacts $facts, string $combatLogFilePath, callable $resolveAffixGroupId): void
            {
                $this->captured[EncounterMechanicFacts::EXTRACTOR] = $facts;
            }
        };
    }

    /**
     * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
     */
    private function createNpcWorthPersister(ArrayObject $captured): NpcWorthFactsPersister
    {
        return new class($captured) extends NpcWorthFactsPersister {
            /**
             * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository());
            }

            #[\Override]
            public function persist(NpcWorthFacts $facts, string $combatLogFilePath, callable $resolveAffixGroupId): void
            {
                $this->captured[NpcWorthFacts::EXTRACTOR] = $facts;
            }
        };
    }

    /**
     * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
     */
    private function createSpellCounterPersister(ArrayObject $captured): SpellCounterFactsPersister
    {
        return new class($captured) extends SpellCounterFactsPersister {
            /**
             * @param ArrayObject<string, CreateMissingNpcFacts|EncounterMechanicFacts|NpcWorthFacts|WalkGraphFacts|SpellDataFacts|NpcCharacteristicFacts|SpellCounterFacts> $captured
             */
            public function __construct(private readonly ArrayObject $captured)
            {
                parent::__construct(
                    app(SpellCounterDataExtractorLoggingInterface::class),
                    app(CombatLogActivityEventServiceInterface::class),
                    app(SpellRepositoryInterface::class),
                    app(SpellDungeonRepositoryInterface::class),
                    app(NpcRepositoryInterface::class),
                    app(NpcSpellRepositoryInterface::class),
                    app(CombatLogNpcEventRepositoryInterface::class),
                );
            }

            #[\Override]
            public function persist(SpellCounterFacts $facts, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
            {
                $this->captured[SpellCounterFacts::EXTRACTOR] = $facts;
            }
        };
    }
}
