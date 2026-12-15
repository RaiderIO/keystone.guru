<?php

namespace Tests\Feature\App\Service\CombatLog\DataExtractors;

use App\Models\GameVersion\GameVersion;
use App\Repositories\Database\CombatLog\CombatLogNpcWorthObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogPullObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogWalkGraphContributionRepository;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionService;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorInterface;
use App\Service\CombatLog\DataExtractors\FixedDataExtractorFactory;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorthDataExtractor;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphFacts;
use App\Service\CombatLog\DataExtractors\WalkGraphDataExtractor;
use App\Service\CombatLog\FactSet\FactSet;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
use App\Service\CombatLog\FactSet\WalkGraphFactsPersister;
use App\Service\CombatLog\Logging\CombatLogDataExtractionServiceLoggingInterface;
use ArrayObject;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesDungeon;
use Tests\TestCases\PublicTestCase;

/**
 * The committed fixture FactSets are produced by combatlog:dumpfacts and the Rust binary, which read the dungeon and its
 * floors' ui maps from the reference. This holds the production path with the subprocess flag off -
 * CombatLogDataExtractionService detecting the dungeon by model, then WalkGraphDataExtractor reading the floors from
 * the database and NpcWorthDataExtractor - to the same FactSet.
 */
#[Group('CombatLog')]
#[Group('NpcWorth')]
#[Group('WalkGraph')]
final class FactSetProductionConformanceTest extends PublicTestCase
{
    use CreatesDungeon;

    private const string FIXTURES = 'rust/ingest/tests/fixtures';

    #[Test]
    public function extractData_givenTheWalkGraphFixture_persistsTheCommittedFactSet(): void
    {
        // Arrange - the fixture's synthetic dungeons 1 and 2, with the floors and ids its reference gives them
        $first = $this->createDungeon(['challenge_mode_id' => 9001, 'map_id' => 9101, 'zone_id' => 9101], withMappingVersion: false);
        $first->floors()->update(['ui_map_id' => 2096]);
        $second = $this->createDungeon(['challenge_mode_id' => 9002, 'map_id' => 9102, 'zone_id' => 9102], withMappingVersion: false);
        $second->floors()->update(['ui_map_id' => 2093]);

        $logPath = tempnam(sys_get_temp_dir(), 'factset-conformance-');
        $this->assertIsString($logPath);
        copy(base_path(sprintf('%s/walkgraph_challenge_mode.txt', self::FIXTURES)), $logPath);

        /** @var ArrayObject<string, NpcWorthFacts|WalkGraphFacts> $captured */
        $captured  = new ArrayObject();
        $reference = FactSetReference::fromJson((string)file_get_contents(base_path(sprintf('%s/reference.json', self::FIXTURES))));
        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect([
            new WalkGraphDataExtractor($this->createWalkGraphPersister($captured)),
            new NpcWorthDataExtractor($this->createNpcWorthPersister($captured), $reference),
        ]);
        $service = new CombatLogDataExtractionService(
            app(CombatLogServiceInterface::class),
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractors),
        );

        try {
            // Act
            $service->extractData($logPath, true);
        } finally {
            unlink($logPath);
        }

        // Assert
        $this->assertSame([WalkGraphFacts::EXTRACTOR, NpcWorthFacts::EXTRACTOR], array_keys($captured->getArrayCopy()));
        $npcWorth = $captured[NpcWorthFacts::EXTRACTOR];
        $this->assertInstanceOf(NpcWorthFacts::class, $npcWorth);
        $walkGraph = $captured[WalkGraphFacts::EXTRACTOR];
        $this->assertInstanceOf(WalkGraphFacts::class, $walkGraph);
        $syntheticDungeonIds = [$first->id => 1, $second->id => 2];
        $toSynthetic         = static fn(array $row) => ['dungeon_id' => $syntheticDungeonIds[$row['dungeon_id']] ?? -1] + $row;
        $this->assertSame(
            (string)file_get_contents(base_path(sprintf('%s/walkgraph_challenge_mode.facts.json', self::FIXTURES))),
            new FactSet(
                new NpcWorthFacts(array_map($toSynthetic, $npcWorth->npcRows), array_map($toSynthetic, $npcWorth->pullRows)),
                $walkGraph,
            )->toJson() . "\n",
        );
    }

    #[Test]
    public function extractData_givenTheProjectDungeonFixture_persistsTheCommittedFactSet(): void
    {
        // Arrange - the fixture's synthetic dungeons 3 (Retail) and 4 (Classic Era), which share a challenge mode and map
        $retail  = $this->createDungeon(['challenge_mode_id' => 9003, 'map_id' => 9103, 'zone_id' => 9103]);
        $classic = $this->createDungeon(
            ['challenge_mode_id' => 9003, 'map_id' => 9103, 'zone_id' => 9103],
            mappingVersionAttributes: ['game_version_id' => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA]],
        );

        $logPath = tempnam(sys_get_temp_dir(), 'factset-conformance-');
        $this->assertIsString($logPath);
        copy(base_path(sprintf('%s/npcworth_project_dungeon.txt', self::FIXTURES)), $logPath);

        /** @var ArrayObject<string, NpcWorthFacts|WalkGraphFacts> $captured */
        $captured  = new ArrayObject();
        $reference = FactSetReference::fromJson((string)file_get_contents(base_path(sprintf('%s/reference.json', self::FIXTURES))));
        /** @var Collection<int, DataExtractorInterface> $extractors */
        $extractors = collect([
            new WalkGraphDataExtractor($this->createWalkGraphPersister($captured)),
            new NpcWorthDataExtractor($this->createNpcWorthPersister($captured), $reference),
        ]);
        $service = new CombatLogDataExtractionService(
            app(CombatLogServiceInterface::class),
            app(CombatLogAffixGroupResolver::class),
            app(ParsedCombatLogRepositoryInterface::class),
            $this->createStubPublic(CombatLogDataExtractionServiceLoggingInterface::class),
            new FixedDataExtractorFactory($extractors),
        );

        try {
            // Act
            $service->extractData($logPath, true);
        } finally {
            unlink($logPath);
        }

        // Assert
        $npcWorth = $captured[NpcWorthFacts::EXTRACTOR];
        $this->assertInstanceOf(NpcWorthFacts::class, $npcWorth);
        $walkGraph = $captured[WalkGraphFacts::EXTRACTOR];
        $this->assertInstanceOf(WalkGraphFacts::class, $walkGraph);
        $syntheticDungeonIds = [$retail->id => 3, $classic->id => 4];
        $toSynthetic         = static fn(array $row) => ['dungeon_id' => $syntheticDungeonIds[$row['dungeon_id']] ?? -1] + $row;
        $this->assertSame(
            (string)file_get_contents(base_path(sprintf('%s/npcworth_project_dungeon.facts.json', self::FIXTURES))),
            new FactSet(
                new NpcWorthFacts(array_map($toSynthetic, $npcWorth->npcRows), array_map($toSynthetic, $npcWorth->pullRows)),
                $walkGraph,
            )->toJson() . "\n",
        );
    }

    /**
     * @param ArrayObject<string, NpcWorthFacts|WalkGraphFacts> $captured
     */
    private function createWalkGraphPersister(ArrayObject $captured): WalkGraphFactsPersister
    {
        return new class($captured) extends WalkGraphFactsPersister {
            /**
             * @param ArrayObject<string, NpcWorthFacts|WalkGraphFacts> $captured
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
     * @param ArrayObject<string, NpcWorthFacts|WalkGraphFacts> $captured
     */
    private function createNpcWorthPersister(ArrayObject $captured): NpcWorthFactsPersister
    {
        return new class($captured) extends NpcWorthFactsPersister {
            /**
             * @param ArrayObject<string, NpcWorthFacts|WalkGraphFacts> $captured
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
}
