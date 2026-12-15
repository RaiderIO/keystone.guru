<?php

namespace Tests\Feature\App\Service\CombatLog\NpcWorthFacts;

use App\Models\AffixGroup\AffixGroup;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\Dungeon;
use App\Repositories\Database\CombatLog\CombatLogNpcWorthObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogPullObservationRepository;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\DataExtractorFactoryInterface;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFactsReference;
use App\Service\CombatLog\DataExtractors\NpcWorthDataExtractor;
use App\Service\CombatLog\Dtos\CombatLogRunContext;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\NpcWorthFacts\Logging\NpcWorthSubprocessDataExtractorLoggingInterface;
use App\Service\CombatLog\NpcWorthFacts\NpcWorthFactsPersister;
use App\Service\CombatLog\NpcWorthFacts\NpcWorthFactsProcess;
use App\Service\CombatLog\NpcWorthFacts\NpcWorthFactsProcessException;
use App\Service\CombatLog\NpcWorthFacts\NpcWorthFactsProcessInterface;
use App\Service\CombatLog\NpcWorthFacts\NpcWorthFactsReferenceFactory;
use App\Service\CombatLog\NpcWorthFacts\NpcWorthSubprocessDataExtractor;
use App\Service\Season\SeasonServiceInterface;
use ArrayObject;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use UnexpectedValueException;

#[Group('CombatLog')]
#[Group('NpcWorth')]
final class NpcWorthSubprocessDataExtractorTest extends PublicTestCase
{
    private const string COMBAT_LOG_PATH = '/tmp/run_9995850_segment_1.txt';

    private const int AFFIX_GROUP_ID = 9_995_851;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->cleanUpTestData();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->cleanUpTestData();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function extractFile_givenSubprocessFacts_persistsThemUnderTheFileWithTheResolvedAffixGroup(): void
    {
        // Arrange
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        $calls     = new ArrayObject();
        $facts     = new NpcWorthFacts([[
            'affix_ids'           => [9, 10],
            'damage_done'         => 1_550,
            'damage_taken'        => 11_250,
            'dungeon_id'          => $dungeonId,
            'engaged_ms'          => 1_700,
            'key_level'           => 12,
            'killed_damage_taken' => 10_000,
            'killed_max_hp'       => 10_000,
            'max_hp'              => 22_000,
            'npc_id'              => 500_001,
            'player_deaths'       => 1,
            'run_index'           => 0,
            'spells'              => [600_002 => ['casts_completed' => 0, 'casts_interrupted' => 1, 'casts_started' => 1, 'debuffs_applied' => 0, 'dispelled' => 0, 'healing' => 0, 'purged' => 0]],
            'units_engaged'       => 2,
            'units_killed'        => 1,
            'units_seen'          => 3,
            'units_summoned'      => 0,
        ]], [[
            'affix_ids'      => null,
            'dungeon_id'     => $dungeonId,
            'duration_ms'    => 7_800,
            'encounter_id'   => null,
            'key_level'      => null,
            'killed_max_hp'  => 18_000,
            'npcs'           => [500_001 => ['engaged' => 2, 'killed' => 1]],
            'party_spec_ids' => [63, 105],
            'player_deaths'  => 1,
            'pull_index'     => 0,
            'run_index'      => 1,
        ]]);
        $extractor = $this->createExtractor($facts, $calls);

        // Act
        $extractor->extractFile(new ExtractedDataResult(), self::COMBAT_LOG_PATH, new CombatLogRunContext(12, [9, 10]));

        // Assert
        $this->assertSame([
            sprintf('process %s 12 9,10', self::COMBAT_LOG_PATH),
            sprintf('resolve %d 9,10', $dungeonId),
            sprintf('resolve %d null', $dungeonId),
        ], $calls->getArrayCopy());
        $npcRow = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame('run:9995850', $npcRow->run_key);
        $this->assertSame(500_001, $npcRow->npc_id);
        $this->assertSame(self::AFFIX_GROUP_ID, $npcRow->affix_group_id);
        $this->assertSame(3, $npcRow->units_seen);
        $this->assertEquals([600_002 => ['casts_completed' => 0, 'casts_interrupted' => 1, 'casts_started' => 1, 'debuffs_applied' => 0, 'dispelled' => 0, 'healing' => 0, 'purged' => 0]], $npcRow->spells);
        $pullRow = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(1, $pullRow->run_index);
        $this->assertNull($pullRow->affix_group_id);
        $this->assertSame(7_800, $pullRow->duration_ms);
        $this->assertSame([63, 105], $pullRow->party_spec_ids);
    }

    #[Test]
    public function createExtractors_givenTheFactsSubprocessFlagOn_usesTheSubprocessExtractor(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_worth_observations.facts_subprocess.enabled' => true]);

        // Act
        $extractors = app(DataExtractorFactoryInterface::class)->createExtractors();

        // Assert
        $this->assertCount(1, $extractors->filter(static fn(object $extractor) => $extractor instanceof NpcWorthSubprocessDataExtractor));
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof NpcWorthDataExtractor));
    }

    #[Test]
    public function createExtractors_givenTheFactsSubprocessFlagOff_usesThePhpExtractor(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_worth_observations.facts_subprocess.enabled' => false]);

        // Act
        $extractors = app(DataExtractorFactoryInterface::class)->createExtractors();

        // Assert
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof NpcWorthSubprocessDataExtractor));
        $this->assertCount(1, $extractors->filter(static fn(object $extractor) => $extractor instanceof NpcWorthDataExtractor));
    }

    #[Test]
    public function extract_givenABinaryThatSucceeds_passesTheRunContextAndDecodesItsFacts(): void
    {
        // Arrange - a stand-in binary that writes its arguments as an NPC row's only spell
        $binary = $this->createBinary(<<<'SH'
            printf '{"extractor":"npcworth","npc_worth_observations":[{"affix_ids":null,"damage_done":0,"damage_taken":0,"dungeon_id":1,"engaged_ms":0,"key_level":null,"killed_damage_taken":0,"killed_max_hp":0,"max_hp":0,"npc_id":1,"player_deaths":0,"run_index":0,"spells":{"args":"%s"},"units_engaged":0,"units_killed":0,"units_seen":1,"units_summoned":0}],"pull_observations":[]}\n' "$1 $2 $4 $5"
            SH);

        try {
            // Act
            $facts = new NpcWorthFactsProcess($binary, 10)->extract('/tmp/combat.txt', $this->emptyReference(), 14, [9, 152]);

            // Assert
            $this->assertSame(['args' => 'facts /tmp/combat.txt --key-level=14 --affix-ids=9,152'], $facts->npcRows[0]['spells']);
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function extract_givenABinaryThatFails_throwsWithItsError(): void
    {
        // Arrange
        $binary = $this->createBinary(<<<'SH'
            echo '{"error":"Line 4: No dungeon for challenge mode 9001"}'
            exit 1
            SH);

        try {
            // Assert
            $this->expectException(NpcWorthFactsProcessException::class);
            $this->expectExceptionMessage('ingest facts exited with 1: Line 4: No dungeon for challenge mode 9001');

            // Act
            new NpcWorthFactsProcess($binary, 10)->extract('/tmp/combat.txt', $this->emptyReference(), null, null);
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function extract_givenABinaryThatWritesOtherFacts_throwsAProcessException(): void
    {
        // Arrange
        $binary = $this->createBinary(<<<'SH'
            echo '{"extractor":"walkgraph","npc_worth_observations":[],"pull_observations":[]}'
            SH);

        try {
            // Assert
            $this->expectException(NpcWorthFactsProcessException::class);
            $this->expectExceptionMessage('ingest facts gave no usable facts: Not npcworth facts');

            // Act
            new NpcWorthFactsProcess($binary, 10)->extract('/tmp/combat.txt', $this->emptyReference(), null, null);
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function fromJson_givenARowWithoutARequiredKey_throws(): void
    {
        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('pull_observations row 0 lacks a required key');

        // Act
        NpcWorthFacts::fromJson('{"extractor":"npcworth","npc_worth_observations":[],"pull_observations":[{"npcs":{}}]}');
    }

    #[Test]
    public function extractFile_givenAMissingBinary_fallsBackToThePhpCollectorAndLogsWhy(): void
    {
        $this->assertFallsBack('/nonexistent/ingest', 'ingest binary /nonexistent/ingest is missing or not executable');
    }

    #[Test]
    public function extractFile_givenAFailingBinary_fallsBackToThePhpCollectorAndLogsWhy(): void
    {
        $binary = $this->createBinary(<<<'SH'
            echo '{"error":"Line 1: boom"}'
            exit 1
            SH);

        try {
            $this->assertFallsBack($binary, 'ingest facts exited with 1: Line 1: boom');
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function create_givenTheSeededDatabase_mapsEveryChallengeModeToItsDungeon(): void
    {
        // Arrange
        $dungeon = Dungeon::query()->where('challenge_mode_id', '>', 0)->orderBy('id')->firstOrFail();

        // Act
        $reference = new NpcWorthFactsReferenceFactory()->create();

        // Assert
        $this->assertSame($dungeon->id, $reference->dungeonIdsByChallengeModeId[(int)$dungeon->challenge_mode_id] ?? null);
        $this->assertSame($reference->toJson(), NpcWorthFactsReference::fromJson($reference->toJson())->toJson());
    }

    private function assertFallsBack(string $binary, string $expectedCause): void
    {
        // Arrange
        $dungeon  = Dungeon::query()->where('challenge_mode_id', '>', 0)->orderBy('id')->firstOrFail();
        $unit     = 'Creature-0-1-2-3-995852-0000000001';
        $logPath  = sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir());
        $advanced = sprintf('%s,0000000000000000,%%d,10000,0,0,1470,0,0,0,0,9916,9916,0,4593.88,-5211.15,2514,0.1991,90', $unit);
        file_put_contents($logPath, implode(PHP_EOL, [
            '11/25/2026 09:54:06.0002  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.0.5,PROJECT_ID,1',
            sprintf('11/25/2026 09:54:06.1002  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[9,10]', $dungeon->map_id, $dungeon->challenge_mode_id),
            sprintf('11/25/2026 09:54:07.0002  SPELL_DAMAGE,Player-1-00000001,"S",0x511,0x80000000,%s,"T",0xa48,0x80000000,900001,"Strike",0x8,%s,100,100,-1,8,0,0,0,nil,nil,nil,AOE', $unit, sprintf($advanced, 10000)),
            sprintf('11/25/2026 09:54:08.0002  UNIT_DIED,0000000000000000,nil,0x80000000,0x80000000,%s,"T",0xa48,0x80000000,0', $unit),
        ]) . PHP_EOL);

        $log     = new ArrayObject();
        $logging = new class($log) implements NpcWorthSubprocessDataExtractorLoggingInterface {
            /**
             * @param ArrayObject<int, string> $log
             */
            public function __construct(private readonly ArrayObject $log)
            {
            }

            public function extractFileSubprocessFailedFallingBack(string $combatLogFilePath, string $cause): void
            {
                $this->log->append(sprintf('%s: %s', basename($combatLogFilePath), $cause));
            }
        };
        $extractor = new NpcWorthSubprocessDataExtractor(
            new NpcWorthFactsProcess($binary, 10),
            new NpcWorthFactsReferenceFactory(),
            new NpcWorthFactsPersister(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository()),
            app(CombatLogAffixGroupResolver::class),
            app(CombatLogServiceInterface::class),
            $logging,
        );

        try {
            // Act
            $extractor->extractFile(new ExtractedDataResult(), $logPath, null);
        } finally {
            unlink($logPath);
        }

        // Assert
        $this->assertSame([sprintf('run_9995850_segment_1.txt: %s', $expectedCause)], $log->getArrayCopy());
        $this->assertSame(1, CombatLogNpcWorthObservation::query()->where('combat_log_path', $logPath)->count());
        $row = CombatLogNpcWorthObservation::query()->where('combat_log_path', $logPath)->sole();
        $this->assertSame(995_852, $row->npc_id);
        $this->assertSame($dungeon->id, $row->dungeon_id);
        $this->assertSame(1, $row->units_killed);
        $this->assertSame(12, $row->key_level);
    }

    /**
     * @param ArrayObject<int, string> $calls
     */
    private function createExtractor(NpcWorthFacts $facts, ArrayObject $calls): NpcWorthSubprocessDataExtractor
    {
        $process = new class($facts, $calls) implements NpcWorthFactsProcessInterface {
            /**
             * @param ArrayObject<int, string> $calls
             */
            public function __construct(private readonly NpcWorthFacts $facts, private readonly ArrayObject $calls)
            {
            }

            public function extract(string $filePath, NpcWorthFactsReference $reference, ?int $runKeyLevel, ?array $runAffixIds): NpcWorthFacts
            {
                $this->calls->append(sprintf('process %s %d %s', $filePath, $runKeyLevel, implode(',', $runAffixIds ?? [])));

                return $this->facts;
            }
        };

        $affixGroupResolver = new class(app(SeasonServiceInterface::class), $calls, self::AFFIX_GROUP_ID) extends CombatLogAffixGroupResolver {
            /**
             * @param ArrayObject<int, string> $calls
             */
            public function __construct(SeasonServiceInterface $seasonService, private readonly ArrayObject $calls, private readonly int $affixGroupId)
            {
                parent::__construct($seasonService);
            }

            #[\Override]
            public function resolve(Dungeon $dungeon, ?array $affixIds): ?AffixGroup
            {
                $this->calls->append(sprintf('resolve %d %s', $dungeon->id, $affixIds === null ? 'null' : implode(',', $affixIds)));
                if ($affixIds === null) {
                    return null;
                }

                $affixGroup     = new AffixGroup();
                $affixGroup->id = $this->affixGroupId;

                return $affixGroup;
            }
        };

        return new NpcWorthSubprocessDataExtractor(
            $process,
            new NpcWorthFactsReferenceFactory(),
            new NpcWorthFactsPersister(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository()),
            $affixGroupResolver,
            app(CombatLogServiceInterface::class),
            $this->createStubPublic(NpcWorthSubprocessDataExtractorLoggingInterface::class),
        );
    }

    private function createBinary(string $script): string
    {
        $binary = tempnam(sys_get_temp_dir(), 'ingest-');
        $this->assertIsString($binary);
        file_put_contents($binary, sprintf("#!/bin/sh\n%s\n", $script));
        chmod($binary, 0o755);

        return $binary;
    }

    private function emptyReference(): NpcWorthFactsReference
    {
        return new NpcWorthFactsReference([], [], [], [], [], []);
    }

    private function cleanUpTestData(): void
    {
        $paths = [self::COMBAT_LOG_PATH, sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir())];
        CombatLogNpcWorthObservation::query()->whereIn('combat_log_path', $paths)->delete();
        CombatLogPullObservation::query()->whereIn('combat_log_path', $paths)->delete();
    }
}
