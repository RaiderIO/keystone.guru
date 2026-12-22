<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Logic\WalkGraph\WalkGrid;
use App\Models\AffixGroup\AffixGroup;
use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogEncounterObservation;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\CombatLogWalkGraphContribution;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\CombatLog\SpellProperty;
use App\Models\Dungeon;
use App\Models\Floor\Floor;
use App\Models\GameVersion\GameVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Npc\NpcWorthMetric;
use App\Models\Season;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellCounter;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellImmunity;
use App\Models\Spell\SpellMechanic;
use App\Repositories\Database\CombatLog\CombatLogEncounterObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogNpcWorthObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogPullObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogWalkGraphContributionRepository;
use App\Repositories\Swoole\Interfaces\SpellRepositorySwooleInterface;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\CombatLogAffixGroupResolver;
use App\Service\CombatLog\CombatLogDataExtractionServiceInterface;
use App\Service\CombatLog\CombatLogGameVersionResolver;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\CreateMissingNpcFacts;
use App\Service\CombatLog\DataExtractors\CreateMissingNpc\NpcSighting;
use App\Service\CombatLog\DataExtractors\CreateMissingNpcDataExtractor;
use App\Service\CombatLog\DataExtractors\DataExtractorFactoryInterface;
use App\Service\CombatLog\DataExtractors\EncounterMechanicDataExtractor;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterMechanicFacts;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterObservationRow;
use App\Service\CombatLog\DataExtractors\ImmunityBypassDataExtractor;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypass;
use App\Service\CombatLog\DataExtractors\ImmunityBypasses\ImmunityBypassFacts;
use App\Service\CombatLog\DataExtractors\Logging\CreateMissingNpcDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\Logging\ImmunityBypassDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\NpcCharacteristic\AuraSighting;
use App\Service\CombatLog\DataExtractors\NpcCharacteristic\NpcCharacteristicFacts;
use App\Service\CombatLog\DataExtractors\NpcCharacteristicDataExtractor;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthFacts;
use App\Service\CombatLog\DataExtractors\NpcWorth\NpcWorthObservation;
use App\Service\CombatLog\DataExtractors\NpcWorth\PullObservation;
use App\Service\CombatLog\DataExtractors\NpcWorthDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellCounter\AbandonedCastCandidate;
use App\Service\CombatLog\DataExtractors\SpellCounter\RemovalCandidate;
use App\Service\CombatLog\DataExtractors\SpellCounter\SpellCounterFacts;
use App\Service\CombatLog\DataExtractors\SpellCounterDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellData\NpcSpellCandidate;
use App\Service\CombatLog\DataExtractors\SpellData\SchoolsMaskRepair;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDataFacts;
use App\Service\CombatLog\DataExtractors\SpellData\SpellDungeonCandidate;
use App\Service\CombatLog\DataExtractors\SpellData\SpellPropertySighting;
use App\Service\CombatLog\DataExtractors\SpellData\SpellSighting;
use App\Service\CombatLog\DataExtractors\SpellDataExtractor;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationBuffer;
use App\Service\CombatLog\DataExtractors\SpellPropertyObservationFlushDataExtractor;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphContribution;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphFacts;
use App\Service\CombatLog\DataExtractors\WalkGraph\WalkGraphSettings;
use App\Service\CombatLog\DataExtractors\WalkGraphDataExtractor;
use App\Service\CombatLog\Dtos\CombatLogRunContext;
use App\Service\CombatLog\Dtos\CombatLogSeasonRunContext;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\CombatLog\FactSet\CreateMissingNpcFactsPersister;
use App\Service\CombatLog\FactSet\EncounterMechanicFactsPersister;
use App\Service\CombatLog\FactSet\FactSet;
use App\Service\CombatLog\FactSet\FactSetApplier;
use App\Service\CombatLog\FactSet\FactSetCreateMissingNpcDataExtractor;
use App\Service\CombatLog\FactSet\FactSetFileExtractor;
use App\Service\CombatLog\FactSet\FactSetImmunityBypassDataExtractor;
use App\Service\CombatLog\FactSet\FactSetNpcCharacteristicDataExtractor;
use App\Service\CombatLog\FactSet\FactSetProcess;
use App\Service\CombatLog\FactSet\FactSetProcessException;
use App\Service\CombatLog\FactSet\FactSetProcessInterface;
use App\Service\CombatLog\FactSet\FactSetReference;
use App\Service\CombatLog\FactSet\FactSetReferenceFactory;
use App\Service\CombatLog\FactSet\FactSetSpellCounterDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSpellDataDataExtractor;
use App\Service\CombatLog\FactSet\FactSetSubprocessDataExtractor;
use App\Service\CombatLog\FactSet\ImmunityBypassFactsPersister;
use App\Service\CombatLog\FactSet\LastDungeon;
use App\Service\CombatLog\FactSet\Logging\FactSetSubprocessDataExtractorLoggingInterface;
use App\Service\CombatLog\FactSet\NpcCharacteristicFactsPersister;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use App\Service\CombatLog\FactSet\WalkGraphFactsPersister;
use App\Service\CombatLog\Logging\CombatLogServiceLoggingInterface;
use App\Service\Npc\NpcWorthMetricServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use ArrayObject;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use stdClass;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\Traits\CreatesParseCountingCombatLogService;
use Tests\TestCases\PublicTestCase;
use UnexpectedValueException;
use ZipArchive;

#[Group('CombatLog')]
#[Group('EncounterMechanics')]
#[Group('NpcWorth')]
#[Group('WalkGraph')]
final class FactSetSubprocessDataExtractorTest extends PublicTestCase
{
    use CreatesParseCountingCombatLogService;

    private const string COMBAT_LOG_PATH = '/tmp/run_9995850_segment_1.txt';

    private const int AFFIX_GROUP_ID = 9_995_851;

    private const int FALLBACK_NPC_ID = 995_852;

    /** Priory of the Sacred Flame: a dungeon of {@see Season::SEASON_TWW_S2} and {@see Season::SEASON_TWW_S3} */
    private const int TWW_S2_AND_S3_DUNGEON_ID = 112;

    private const int SIGHTED_NPC_ID = 995_854;

    private const int FALLBACK_SPELL_ID = 995_855;

    private const int KNOWN_SPELL_ID = 995_856;

    private const int NEW_SPELL_ID = 995_857;

    private const int STUN_SPELL_ID = 995_858;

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
    public function extractFile_givenZippedCombatLog_readsTheExtractedFileAndRemovesItAfterwards(): void
    {
        // Arrange
        $zipPath = sprintf('%s/run_0_segment_%d.zip', sys_get_temp_dir(), random_int(1, PHP_INT_MAX));
        $zip     = new ZipArchive();
        $this->assertTrue($zip->open($zipPath, ZipArchive::CREATE));
        $zip->addFromString('WoWCombatLog-1.txt', 'combat log');
        $zip->close();

        $log    = $this->createStubPublic(CombatLogServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);
        app()->instance(CombatLogServiceLoggingInterface::class, $log);

        /** @var ArrayObject<int, string> $calls */
        $calls     = new ArrayObject();
        $factSet   = new FactSet(new NpcWorthFacts([], []), new WalkGraphFacts([]), new EncounterMechanicFacts([]), new CreateMissingNpcFacts([]));
        $extractor = $this->createExtractor($factSet, $calls);

        try {
            // Act
            $extractor->extractFile(new ExtractedDataResult(), $zipPath, new CombatLogRunContext(12, [9, 10]));

            // Assert
            $extractedFilePath = (string)$events->context('extractCombatLogExtractedArchive')['extractedFilePath'];
            $this->assertSame([sprintf('process %s 12 9,10', $extractedFilePath)], $calls->getArrayCopy());
            $this->assertDirectoryDoesNotExist(dirname($extractedFilePath));
        } finally {
            unlink($zipPath);
        }
    }

    #[Test]
    public function afterExtract_givenSubprocessFacts_persistsEverySectionUnderTheFileWithTheResolvedAffixGroup(): void
    {
        // Arrange
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        $calls     = new ArrayObject();
        $facts     = new NpcWorthFacts([NpcWorthObservation::fromArray([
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
        ])], [PullObservation::fromArray([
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
        ])]);
        $edgeKeys               = array_values(array_filter([WalkGrid::edgeKey(0, 0, 1, 0), WalkGrid::edgeKey(1, 0, 2, 0)]));
        $walkGraphFacts         = new WalkGraphFacts([new WalkGraphContribution(9_995_853, 2, $edgeKeys)]);
        $encounterMechanicFacts = new EncounterMechanicFacts([new EncounterObservationRow(
            [9, 10],
            '{"npcs":{"500001":{"min_hp_pct":12.5}},"cast_counts":[]}',
            $dungeonId,
            61_000,
            3_208,
            12,
            true,
        )]);
        $createMissingNpcFacts = new CreateMissingNpcFacts([new NpcSighting($dungeonId, false, 'Sighted', self::SIGHTED_NPC_ID)]);
        $extractor             = $this->createExtractor(new FactSet($facts, $walkGraphFacts, $encounterMechanicFacts, $createMissingNpcFacts), $calls);
        $result                = new ExtractedDataResult();

        // Act
        $extractor->extractFile($result, self::COMBAT_LOG_PATH, new CombatLogSeasonRunContext(new CombatLogRunContext(12, [9, 10]), Season::SEASON_TWW_S2));
        $extractor->afterExtract($result, self::COMBAT_LOG_PATH);

        // Assert
        $this->assertSame('Sighted', Npc::query()->whereKey(self::SIGHTED_NPC_ID)->value('name'));
        $this->assertSame([$dungeonId], NpcDungeon::query()->where('npc_id', self::SIGHTED_NPC_ID)->pluck('dungeon_id')->all());
        $this->assertSame(1, $result->toArray()['createdNpcs']);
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
        $this->assertSame(Season::SEASON_TWW_S2, $npcRow->season_id);
        $this->assertSame(Season::SEASON_TWW_S2, $pullRow->season_id);
        $this->assertSame(1, CombatLogWalkGraphContribution::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
        $contribution = CombatLogWalkGraphContribution::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame('run:9995850', $contribution->run_key);
        $this->assertSame(9_995_853, $contribution->ui_map_id);
        $this->assertSame(2, $contribution->edge_count);
        $this->assertSame($edgeKeys, WalkGrid::decodeEdgeKeys($contribution->edges));
        $observation = CombatLogEncounterObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame('run:9995850', $observation->run_key);
        $this->assertSame(3_208, $observation->encounter_id);
        $this->assertSame(self::AFFIX_GROUP_ID, $observation->affix_group_id);
        $this->assertTrue($observation->success);
        $this->assertSame(61_000, $observation->duration_ms);
        $this->assertSame(['npcs' => [500_001 => ['min_hp_pct' => 12.5]], 'cast_counts' => []], $observation->data);
    }

    #[Test]
    public function afterExtract_givenTheCreateMissingNpcStandIn_createsTheNpcsAheadOfTheOtherSectionsOnce(): void
    {
        // Arrange
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        $factSet   = new FactSet(
            new NpcWorthFacts([], []),
            new WalkGraphFacts([new WalkGraphContribution(9_995_853, 1, array_filter([WalkGrid::edgeKey(0, 0, 1, 0)]))]),
            new EncounterMechanicFacts([]),
            new CreateMissingNpcFacts([new NpcSighting($dungeonId, false, 'Sighted', self::SIGHTED_NPC_ID)]),
        );
        $extractor = $this->createExtractor($factSet, new ArrayObject());
        $standIn   = new FactSetCreateMissingNpcDataExtractor($extractor);
        $result    = new ExtractedDataResult();
        $extractor->beforeExtract($result, self::COMBAT_LOG_PATH);
        $standIn->extractFile($result, self::COMBAT_LOG_PATH, null);
        $extractor->extractFile($result, self::COMBAT_LOG_PATH, null);
        $npcSelectCount = 0;
        DB::listen(function (QueryExecuted $query) use (&$npcSelectCount): void {
            if (str_starts_with($query->sql, 'select `id` from `npcs`')) {
                $npcSelectCount++;
            }
        });

        // Act
        $standIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $npcExistedBeforeTheOtherSections    = Npc::query()->whereKey(self::SIGHTED_NPC_ID)->exists();
        $contributionsBeforeTheOtherSections = CombatLogWalkGraphContribution::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count();
        $extractor->afterExtract($result, self::COMBAT_LOG_PATH);

        // Assert
        $this->assertTrue($npcExistedBeforeTheOtherSections);
        $this->assertSame(0, $contributionsBeforeTheOtherSections);
        $this->assertSame(1, CombatLogWalkGraphContribution::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
        $this->assertSame(1, $npcSelectCount);
        $this->assertSame(1, $result->toArray()['createdNpcs']);
    }

    #[Test]
    public function afterExtract_givenTheSpellDataStandIn_appliesTheSpellDataOnceAfterTheNpcsOnTheSharedBuffer(): void
    {
        // Arrange - an uncategorised spell the database has, cast by an NPC this file creates, and a new spell
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        Spell::create(['id' => self::KNOWN_SPELL_ID, 'category' => SpellCategory::Unknown->translationKey(), 'dispel_type' => '', 'icon_name' => '', 'name' => 'Known', 'schools_mask' => 1, 'aura' => false]);
        $factSet = new FactSet(
            new NpcWorthFacts([], []),
            new WalkGraphFacts([]),
            new EncounterMechanicFacts([]),
            new CreateMissingNpcFacts([new NpcSighting($dungeonId, false, 'Sighted', self::SIGHTED_NPC_ID)]),
            new SpellDataFacts(
                [new SpellSighting('Known', 1, self::KNOWN_SPELL_ID), new SpellSighting('New', 4, self::NEW_SPELL_ID)],
                [new SchoolsMaskRepair(1, self::KNOWN_SPELL_ID), new SchoolsMaskRepair(4, self::NEW_SPELL_ID)],
                [new SpellDungeonCandidate($dungeonId, self::KNOWN_SPELL_ID), new SpellDungeonCandidate($dungeonId, self::NEW_SPELL_ID)],
                [new NpcSpellCandidate($dungeonId, self::SIGHTED_NPC_ID, self::KNOWN_SPELL_ID), new NpcSpellCandidate($dungeonId, self::SIGHTED_NPC_ID, self::NEW_SPELL_ID)],
                [new SpellPropertySighting(SpellProperty::Debuff->value, self::KNOWN_SPELL_ID)],
            ),
        );
        $extractor         = $this->createExtractor($factSet, new ArrayObject());
        $observationBuffer = new SpellPropertyObservationBuffer();
        $npcStandIn        = new FactSetCreateMissingNpcDataExtractor($extractor);
        $spellDataStandIn  = new FactSetSpellDataDataExtractor($extractor, $observationBuffer);
        $result            = new ExtractedDataResult();
        $extractor->beforeExtract($result, self::COMBAT_LOG_PATH);
        $extractor->extractFile($result, self::COMBAT_LOG_PATH, null);

        // Act
        $npcStandIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $spellDataStandIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $observationsBeforeTheFlush = CombatLogSpellPropertyObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count();
        $extractor->afterExtract($result, self::COMBAT_LOG_PATH);
        $observationsBeforeTheBufferFlush = CombatLogSpellPropertyObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count();
        $observationBuffer->flush();

        // Assert - the NPC existed when its spell was assigned; the new spell has no category, so it is not assigned
        $this->assertSame([self::KNOWN_SPELL_ID], NpcSpell::query()->where('npc_id', self::SIGHTED_NPC_ID)->pluck('spell_id')->all());
        $this->assertSame([$dungeonId], SpellDungeon::query()->where('spell_id', self::KNOWN_SPELL_ID)->pluck('dungeon_id')->all());
        $this->assertSame(0, SpellDungeon::query()->where('spell_id', self::NEW_SPELL_ID)->count());
        $this->assertSame(1, CombatLogSpellEvent::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->where('event_type', CombatLogSpellEventType::SpellCreated->value)->count());
        $this->assertSame(['createdNpcSpells' => 1, 'createdSpells' => 1, 'createdSpellDungeon' => 1], array_intersect_key($result->toArray(), ['createdSpells' => 0, 'createdNpcSpells' => 0, 'createdSpellDungeon' => 0]));
        $this->assertSame(0, $observationsBeforeTheFlush);
        $this->assertSame(0, $observationsBeforeTheBufferFlush);
        $this->assertSame(1, CombatLogSpellPropertyObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
        $this->assertTrue((bool)Spell::query()->whereKey(self::KNOWN_SPELL_ID)->value('debuff'));
    }

    #[Test]
    public function apply_givenAFactSet_persistsTheRetrySafeSectionBeforeThePlainInserts(): void
    {
        // Arrange
        $calls   = new ArrayObject();
        $applier = new FactSetApplier(
            new class($calls) extends WalkGraphFactsPersister {
                /**
                 * @param ArrayObject<int, string> $calls
                 */
                public function __construct(private readonly ArrayObject $calls)
                {
                    parent::__construct(new CombatLogWalkGraphContributionRepository());
                }

                #[\Override]
                public function persist(WalkGraphFacts $facts, string $combatLogFilePath): void
                {
                    $this->calls->append(WalkGraphFacts::EXTRACTOR);
                }
            },
            new class($calls) extends EncounterMechanicFactsPersister {
                /**
                 * @param ArrayObject<int, string> $calls
                 */
                public function __construct(private readonly ArrayObject $calls)
                {
                    parent::__construct(new CombatLogEncounterObservationRepository());
                }

                #[\Override]
                public function persist(EncounterMechanicFacts $facts, string $combatLogFilePath, callable $resolveAffixGroupId): void
                {
                    $this->calls->append(EncounterMechanicFacts::EXTRACTOR);
                }
            },
            new class($calls) extends NpcWorthFactsPersister {
                /**
                 * @param ArrayObject<int, string> $calls
                 */
                public function __construct(private readonly ArrayObject $calls)
                {
                    parent::__construct(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository());
                }

                #[\Override]
                public function persist(NpcWorthFacts $facts, string $combatLogFilePath, callable $resolveAffixGroupId, ?int $seasonId = null, array $runAtByRunIndex = []): void
                {
                    $this->calls->append(NpcWorthFacts::EXTRACTOR);
                }
            },
            new class($calls) extends CreateMissingNpcFactsPersister {
                /**
                 * @param ArrayObject<int, string> $calls
                 */
                public function __construct(private readonly ArrayObject $calls)
                {
                    parent::__construct(app(CreateMissingNpcDataExtractorLoggingInterface::class));
                }

                #[\Override]
                public function persist(CreateMissingNpcFacts $facts, ExtractedDataResult $result): void
                {
                    $this->calls->append(CreateMissingNpcFacts::EXTRACTOR);
                }
            },
            new class($calls) extends SpellDataFactsPersister {
                /**
                 * @param ArrayObject<int, string> $calls
                 */
                public function __construct(private readonly ArrayObject $calls)
                {
                    parent::__construct(app(SpellDataExtractorLoggingInterface::class), app(CombatLogActivityEventServiceInterface::class), app(SpellRepositorySwooleInterface::class));
                }

                #[\Override]
                public function persist(SpellDataFacts $facts, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
                {
                    $this->calls->append(SpellDataFacts::EXTRACTOR);
                }
            },
            app(NpcCharacteristicFactsPersister::class),
            immunityBypassFactsPersister: new class($calls) extends ImmunityBypassFactsPersister {
                /**
                 * @param ArrayObject<int, string> $calls
                 */
                public function __construct(private readonly ArrayObject $calls)
                {
                    parent::__construct(app(ImmunityBypassDataExtractorLoggingInterface::class), app(CombatLogActivityEventServiceInterface::class));
                }

                #[\Override]
                public function persist(ImmunityBypassFacts $facts, ExtractedDataResult $result, string $combatLogFilePath, SpellPropertyObservationBuffer $observationBuffer): void
                {
                    $this->calls->append(ImmunityBypassFacts::EXTRACTOR);
                }
            },
        );

        // Act
        $applier->apply(new FactSet(new NpcWorthFacts([], []), new WalkGraphFacts([]), new EncounterMechanicFacts([]), new CreateMissingNpcFacts([])), self::COMBAT_LOG_PATH, static fn() => null);

        // Assert - NpcWorth's insertOrIgnore skips a retried file's rows, the plain inserts would store them twice; the
        // NPC sightings and the spell data are applied on their own, at the places of the extractors they replace
        $this->assertSame([NpcWorthFacts::EXTRACTOR, EncounterMechanicFacts::EXTRACTOR, WalkGraphFacts::EXTRACTOR], $calls->getArrayCopy());
    }

    #[Test]
    public function apply_givenAWalkGraphInsertThatFailsOnce_storesEachEncounterAttemptOnceAfterTheRetry(): void
    {
        // Arrange - the walk graph write fails after the encounter rows were inserted, then the job retries the file
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        $applier   = new FactSetApplier(
            new class() extends WalkGraphFactsPersister {
                private bool $failed = false;

                public function __construct()
                {
                    parent::__construct(new CombatLogWalkGraphContributionRepository());
                }

                #[\Override]
                public function persist(WalkGraphFacts $facts, string $combatLogFilePath): void
                {
                    if (!$this->failed) {
                        $this->failed = true;

                        throw new RuntimeException('walk graph insert failed');
                    }

                    parent::persist($facts, $combatLogFilePath);
                }
            },
            new EncounterMechanicFactsPersister(new CombatLogEncounterObservationRepository()),
            new NpcWorthFactsPersister(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository()),
            app(CreateMissingNpcFactsPersister::class),
            app(SpellDataFactsPersister::class),
            app(NpcCharacteristicFactsPersister::class),
            immunityBypassFactsPersister: app(ImmunityBypassFactsPersister::class),
        );
        $attempt = static fn(bool $success) => new EncounterObservationRow(null, '{}', $dungeonId, 5, 3_208, null, $success);
        $factSet = new FactSet(
            new NpcWorthFacts([], []),
            new WalkGraphFacts([new WalkGraphContribution(9_995_853, 1, [8_796_097_216_512])]),
            new EncounterMechanicFacts([$attempt(false), $attempt(true)]),
            new CreateMissingNpcFacts([]),
        );

        // Act
        try {
            $applier->apply($factSet, self::COMBAT_LOG_PATH, static fn() => null);
            $this->fail('The first attempt should have failed');
        } catch (RuntimeException $exception) {
            $this->assertSame('walk graph insert failed', $exception->getMessage());
        }

        $applier->apply($factSet, self::COMBAT_LOG_PATH, static fn() => null);

        // Assert
        $this->assertSame(
            [false, true],
            CombatLogEncounterObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->pluck('success')->all(),
        );
        $this->assertSame(1, CombatLogWalkGraphContribution::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
    }

    #[Test]
    public function createExtractors_givenTheFactsSubprocessFlagOn_usesTheSubprocessExtractor(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_facts_subprocess.enabled' => true]);

        // Act
        $extractors = app(DataExtractorFactoryInterface::class)->createExtractors();

        // Assert
        $this->assertInstanceOf(FactSetCreateMissingNpcDataExtractor::class, $extractors->first());
        $this->assertInstanceOf(FactSetSpellDataDataExtractor::class, $extractors->get(1));
        $this->assertInstanceOf(FactSetNpcCharacteristicDataExtractor::class, $extractors->get(2));
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof NpcCharacteristicDataExtractor));
        $this->assertInstanceOf(SpellPropertyObservationFlushDataExtractor::class, $extractors->last());
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof CreateMissingNpcDataExtractor));
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof SpellDataExtractor));
        $this->assertCount(1, $extractors->filter(static fn(object $extractor) => $extractor instanceof FactSetSubprocessDataExtractor));
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof NpcWorthDataExtractor));
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof WalkGraphDataExtractor));
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof EncounterMechanicDataExtractor));
    }

    #[Test]
    public function createExtractors_givenTheFactsSubprocessFlagOff_usesThePhpExtractors(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_facts_subprocess.enabled' => false]);

        // Act
        $extractors = app(DataExtractorFactoryInterface::class)->createExtractors();

        // Assert
        $this->assertInstanceOf(CreateMissingNpcDataExtractor::class, $extractors->first());
        $this->assertInstanceOf(SpellDataExtractor::class, $extractors->get(1));
        $this->assertInstanceOf(NpcCharacteristicDataExtractor::class, $extractors->get(2));
        $this->assertInstanceOf(SpellPropertyObservationFlushDataExtractor::class, $extractors->last());
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof FactSetSubprocessDataExtractor));
        $this->assertCount(0, $extractors->filter(static fn(object $extractor) => $extractor instanceof FactSetSpellDataDataExtractor));
        $this->assertCount(1, $extractors->filter(static fn(object $extractor) => $extractor instanceof NpcWorthDataExtractor));
        $this->assertCount(1, $extractors->filter(static fn(object $extractor) => $extractor instanceof WalkGraphDataExtractor));
        $this->assertCount(1, $extractors->filter(static fn(object $extractor) => $extractor instanceof EncounterMechanicDataExtractor));
    }

    #[Test]
    public function extract_givenABinaryThatSucceeds_passesTheRunContextAndDecodesItsFacts(): void
    {
        // Arrange - a stand-in binary that writes its arguments as an encounter observation's data
        $binary = $this->createBinary(<<<'SH'
            printf '{"createmissingnpc":{"extractor":"createmissingnpc","npc_sightings":[{"dungeon_id":1,"has_owner":true,"name":"N","npc_id":7}]},"encountermechanic":{"encounter_observations":[{"affix_ids":null,"data":"%s","dungeon_id":1,"duration_ms":5,"encounter_id":8001,"key_level":null,"success":false}],"extractor":"encountermechanic"},"immunitybypass":{"bypasses":[{"dungeon_id":1,"npc_id":7,"property":"bypass_ice_block","spell_id":5}],"extractor":"immunitybypass"},"last_dungeon":{"dungeon_id":1,"project_id":2},"npccharacteristic":{"aura_sightings":[{"npc_id":7,"spell_id":5}],"extractor":"npccharacteristic"},"npcworth":{"extractor":"npcworth","npc_worth_observations":[{"affix_ids":null,"damage_done":0,"damage_taken":0,"dungeon_id":1,"engaged_ms":0,"key_level":null,"killed_damage_taken":0,"killed_max_hp":0,"max_hp":0,"npc_id":1,"player_deaths":0,"run_index":0,"spells":{},"units_engaged":0,"units_killed":0,"units_seen":1,"units_summoned":0}],"pull_observations":[]},"spellcounter":{"candidates":[{"debuff_spell_ids":[6],"dungeon_id":1,"kind":"abandoned_cast","npc_id":7,"property":"counter_vanish","spell_id":5}],"extractor":"spellcounter"},"spelldata":{"extractor":"spelldata","npc_spell_candidates":[{"dungeon_id":1,"npc_id":7,"spell_id":5}],"schools_mask_repairs":[{"schools_mask":32,"spell_id":5}],"spell_dungeon_candidates":[{"dungeon_id":1,"spell_id":5}],"spell_properties":[{"property":"aura","spell_id":5}],"spells":[{"name":"S","schools_mask":32,"spell_id":5}]},"version":1,"walkgraph":{"extractor":"walkgraph","walk_graph_contributions":[{"edge_count":1,"edges":[8796097216512],"ui_map_id":2096}]}}\n' "$1 $2 $4 $5"
            SH);

        try {
            // Act
            $facts = new FactSetProcess($binary, 10)->extract('/tmp/combat.txt', $this->emptyReference(), 14, [9, 152]);

            // Assert
            $this->assertEquals([new WalkGraphContribution(2096, 1, [8_796_097_216_512])], $facts->walkGraph->contributions);
            $this->assertEquals([new EncounterObservationRow(null, 'facts /tmp/combat.txt --key-level=14 --affix-ids=9,152', 1, 5, 8001, null, false)], $facts->encounterMechanic->observations);
            $this->assertEquals([new NpcSighting(1, true, 'N', 7)], $facts->createMissingNpc->npcSightings);
            $this->assertEquals([new SpellSighting('S', 32, 5)], $facts->spellData->spells);
            $this->assertEquals([new SchoolsMaskRepair(32, 5)], $facts->spellData->schoolsMaskRepairs);
            $this->assertEquals([new SpellDungeonCandidate(1, 5)], $facts->spellData->spellDungeonCandidates);
            $this->assertEquals([new NpcSpellCandidate(1, 7, 5)], $facts->spellData->npcSpellCandidates);
            $this->assertEquals([new AbandonedCastCandidate([6], 1, 7, 'counter_vanish', 5)], $facts->spellCounter->candidates);
            $this->assertEquals([new SpellPropertySighting('aura', 5)], $facts->spellData->spellProperties);
            $this->assertEquals([new AuraSighting(7, 5)], $facts->npcCharacteristic->auraSightings);
            $this->assertEquals([new ImmunityBypass(1, 7, 'bypass_ice_block', 5)], $facts->immunityBypass->bypasses);
            $this->assertEquals(new LastDungeon(1, 2), $facts->lastDungeon);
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
            $this->expectException(FactSetProcessException::class);
            $this->expectExceptionMessage('ingest facts exited with 1: Line 4: No dungeon for challenge mode 9001');

            // Act
            new FactSetProcess($binary, 10)->extract('/tmp/combat.txt', $this->emptyReference(), null, null);
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function extract_givenABinaryThatWritesNoFactSet_throwsAProcessException(): void
    {
        // Arrange - the bare NpcWorth facts the binary wrote before the envelope
        $binary = $this->createBinary(<<<'SH'
            echo '{"extractor":"npcworth","npc_worth_observations":[],"pull_observations":[]}'
            SH);

        try {
            // Assert
            $this->expectException(FactSetProcessException::class);
            $this->expectExceptionMessage('ingest facts gave no usable facts: The FactSet does not match factset.schema.json at / (required)');

            // Act
            new FactSetProcess($binary, 10)->extract('/tmp/combat.txt', $this->emptyReference(), null, null);
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function fromJson_givenAnAffixIdThatIsNotAnInt_throws(): void
    {
        // Arrange
        $json = $this->factSetJsonWith(EncounterMechanicFacts::EXTRACTOR, ['extractor' => EncounterMechanicFacts::EXTRACTOR, 'encounter_observations' => [[
            'affix_ids'    => [9, '10'],
            'data'         => '{}',
            'dungeon_id'   => 1,
            'duration_ms'  => 5,
            'encounter_id' => 8001,
            'key_level'    => 12,
            'success'      => true,
        ]]]);

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('The FactSet does not match factset.schema.json at /encountermechanic/encounter_observations/0/affix_ids/1 (type)');

        // Act
        FactSet::fromJson($json);
    }

    #[Test]
    public function fromJson_givenARowWithoutARequiredKey_throws(): void
    {
        // Arrange
        $json = $this->factSetJsonWith(NpcWorthFacts::EXTRACTOR, ['extractor' => NpcWorthFacts::EXTRACTOR, 'npc_worth_observations' => [], 'pull_observations' => [['npcs' => new stdClass()]]]);

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('The FactSet does not match factset.schema.json at /npcworth/pull_observations/0 (required)');

        // Act
        FactSet::fromJson($json);
    }

    #[Test]
    public function fromJson_givenAnUnknownSection_ignoresIt(): void
    {
        // Arrange - unknown keys pass, as they did before the schema
        $json = $this->factSetJsonWith('futureextractor', ['extractor' => 'futureextractor']);

        // Act
        $facts = FactSet::fromJson($json);

        // Assert
        $this->assertNotSame([], $facts->spellCounter->candidates);
    }

    #[Test]
    public function fromJson_givenEveryCommittedFixture_acceptsIt(): void
    {
        // Arrange
        $paths = glob(base_path('rust/ingest/tests/fixtures/*.facts.json')) ?: [];
        $this->assertGreaterThanOrEqual(5, count($paths));
        $lastDungeons = [];

        foreach ($paths as $path) {
            $json = (string)file_get_contents($path);

            // Act
            $facts          = FactSet::fromJson($json);
            $lastDungeons[] = $facts->lastDungeon;

            // Assert - the committed fixtures are canonical, so a FactSet that maps every section back gives the same bytes
            $this->assertSame($json, $facts->toJson() . "\n", basename($path));
        }

        // Assert - both a log that names no dungeon and one that does went through the round trip
        $this->assertContains(null, $lastDungeons);
        $this->assertNotEmpty(array_filter($lastDungeons, static fn(?LastDungeon $lastDungeon) => $lastDungeon instanceof LastDungeon));
    }

    #[Test]
    public function fromArray_givenAnUnknownSpellProperty_throws(): void
    {
        // Arrange
        $facts = [
            'extractor'                => SpellDataFacts::EXTRACTOR,
            'npc_spell_candidates'     => [],
            'schools_mask_repairs'     => [],
            'spell_dungeon_candidates' => [],
            'spell_properties'         => [
                ['property' => SpellProperty::MissDodge->value, 'spell_id' => 1],
                ['property' => 'miss_sideways', 'spell_id' => 1],
            ],
            'spells' => [],
        ];

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('spell_properties row 1 is malformed');

        // Act
        SpellDataFacts::fromArray($facts);
    }

    /**
     * @param array<mixed> $auraSightings
     */
    #[Test]
    #[DataProvider('malformedAuraSightingsProvider')]
    public function fromJson_givenMalformedAuraSightings_throws(array $auraSightings, string $expectedMessage): void
    {
        // Arrange
        $json = $this->factSetJsonWith(NpcCharacteristicFacts::EXTRACTOR, ['aura_sightings' => $auraSightings, 'extractor' => NpcCharacteristicFacts::EXTRACTOR]);

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage($expectedMessage);

        // Act
        FactSet::fromJson($json);
    }

    /**
     * @return array<string, array{array<mixed>, string}>
     */
    public static function malformedAuraSightingsProvider(): array
    {
        return [
            'npc id not an int'    => [[['npc_id' => 1, 'spell_id' => 2], ['npc_id' => '1', 'spell_id' => 2]], 'at /npccharacteristic/aura_sightings/1/npc_id (type)'],
            'negative spell id'    => [[['npc_id' => 1, 'spell_id' => -2]], 'at /npccharacteristic/aura_sightings/0/spell_id (minimum)'],
            'missing spell id'     => [[['npc_id' => 1]], 'at /npccharacteristic/aura_sightings/0 (required)'],
            'repeated sighting'    => [[['npc_id' => 1, 'spell_id' => 2], ['npc_id' => 3, 'spell_id' => 2], ['npc_id' => 1, 'spell_id' => 2]], 'aura_sightings row 2 repeats an earlier row'],
            'sightings not a list' => [['a' => ['npc_id' => 1, 'spell_id' => 2]], 'at /npccharacteristic/aura_sightings (type)'],
        ];
    }

    #[Test]
    public function afterExtract_givenABinaryWithAMalformedNpcCharacteristicSection_fallsBackToThePhpCollectorsAndLogsWhy(): void
    {
        $json   = $this->factSetJsonWith(NpcCharacteristicFacts::EXTRACTOR, ['aura_sightings' => [['npc_id' => 1, 'spell_id' => 'Polymorph']], 'extractor' => NpcCharacteristicFacts::EXTRACTOR]);
        $binary = $this->createBinary(sprintf("cat <<'JSON'\n%s\nJSON", $json));

        try {
            $this->assertFallsBack($binary, ['run_9995850_segment_1.txt: ingest facts gave no usable facts: The FactSet does not match factset.schema.json at /npccharacteristic/aura_sightings/0/spell_id (type)'], prefixOnly: true);
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function afterExtract_givenAMissingBinary_fallsBackToThePhpCollectorsAndLogsWhy(): void
    {
        $this->assertFallsBack('/nonexistent/ingest', ['run_9995850_segment_1.txt: ingest binary /nonexistent/ingest is missing or not executable']);
    }

    #[Test]
    public function afterExtract_givenAMissingSchema_fallsBackForEveryFileAndLogsTheErrorOnce(): void
    {
        // Arrange - a schema directory no process has loaded from, and a binary whose facts would otherwise be used
        $schemaPath = sprintf('%s/missing-schema-%s', sys_get_temp_dir(), uniqid());
        config(['keystoneguru.combat_log_facts_subprocess.schema_path' => $schemaPath]);
        $binary = $this->createBinary(sprintf("cat <<'JSON'\n%s\nJSON", trim((string)file_get_contents(base_path('rust/ingest/tests/fixtures/spellcounter_counters.facts.json')))));

        try {
            $this->assertFallsBack($binary, [sprintf('schema unavailable run_9995850_segment_1.txt: JSON Schema %s/factset.schema.json is missing, unreadable or invalid', $schemaPath)], files: 2);
        } finally {
            unlink($binary);
        }
    }

    #[Test]
    public function afterExtract_givenAFailingBinary_fallsBackToThePhpCollectorsAndLogsWhy(): void
    {
        $binary = $this->createBinary(<<<'SH'
            echo '{"error":"Line 1: boom"}'
            exit 1
            SH);

        try {
            $this->assertFallsBack($binary, ['run_9995850_segment_1.txt: ingest facts exited with 1: Line 1: boom']);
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
        $reference = app(FactSetReferenceFactory::class)->create();

        // Assert
        $this->assertSame($dungeon->id, $reference->dungeonIdsByChallengeModeId[(int)$dungeon->challenge_mode_id] ?? null);
        $this->assertSame($reference->toJson(), FactSetReference::fromJson($reference->toJson())->toJson());
    }

    #[Test]
    public function create_givenAMapRetailAndClassicEraShare_mapsItToTheDungeonOfTheLogProject(): void
    {
        // Arrange
        $retail  = Dungeon::query()->where('key', 'naxxramas')->firstOrFail();
        $classic = Dungeon::query()->where('key', 'naxxramas_classic')->firstOrFail();
        $mapId   = (int)$retail->map_id;
        $this->assertSame($mapId, $classic->map_id);

        // Act
        $reference = FactSetReference::fromJson(app(FactSetReferenceFactory::class)->create()->toJson());

        // Assert
        $this->assertSame($retail->id, $reference->dungeonIdByMapId($mapId, 1));
        $this->assertSame($classic->id, $reference->dungeonIdByMapId($mapId, 2));
        $this->assertSame($retail->id, $reference->dungeonIdByMapId($mapId, null));
        $this->assertSame($retail->id, $reference->dungeonIdByMapId($mapId, 3));
    }

    #[Test]
    public function create_givenTheSeededDatabase_choosesTheDungeonOfEverySharedIdLikeFindDungeonInAFixedNumberOfQueries(): void
    {
        // Arrange
        $resolver = app(CombatLogGameVersionResolver::class);
        $expected = ['challenge_mode_id' => [], 'map_id' => []];
        foreach (array_keys($expected) as $column) {
            $sharedIds = Dungeon::query()->whereNotNull($column)->groupBy($column)->havingRaw('COUNT(*) > 1')->pluck($column);
            foreach ($resolver->getKnownProjectIds() as $projectId) {
                foreach ($sharedIds as $id) {
                    $dungeon = $resolver->findDungeon($column, (int)$id, $projectId);
                    if ($dungeon !== null) {
                        $expected[$column][$projectId][(int)$id] = $dungeon->id;
                    }
                }
            }
        }

        $this->assertNotEmpty($expected['map_id']);
        $dungeonQueries = new ArrayObject();
        DB::listen(static function (QueryExecuted $query) use ($dungeonQueries) {
            if (str_contains($query->sql, '`dungeons`') || str_contains($query->sql, '`mapping_versions`')) {
                $dungeonQueries->append($query->sql);
            }
        });

        // Act
        $reference = new FactSetReferenceFactory($resolver)->create();

        // Assert
        $this->assertEquals($expected['challenge_mode_id'], $reference->projectDungeonIdsByChallengeModeId);
        $this->assertEquals($expected['map_id'], $reference->projectDungeonIdsByMapId);
        $this->assertLessThanOrEqual(5, count($dungeonQueries), implode(PHP_EOL, $dungeonQueries->getArrayCopy()));
    }

    #[Test]
    public function afterExtract_givenTheImmunityBypassStandIn_appliesTheBypassesOnceOnTheSharedBuffer(): void
    {
        // Arrange - an uncategorised spell the database has, landing through Divine Shield from an NPC this file creates
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        Spell::create(['id' => self::KNOWN_SPELL_ID, 'category' => SpellCategory::Unknown->translationKey(), 'dispel_type' => '', 'icon_name' => '', 'name' => 'Known', 'schools_mask' => 1, 'aura' => false]);
        $factSet = new FactSet(
            new NpcWorthFacts([], []),
            new WalkGraphFacts([]),
            new EncounterMechanicFacts([]),
            new CreateMissingNpcFacts([new NpcSighting($dungeonId, false, 'Sighted', self::SIGHTED_NPC_ID)]),
            immunityBypass: new ImmunityBypassFacts([new ImmunityBypass($dungeonId, self::SIGHTED_NPC_ID, SpellProperty::BypassDivineShield->value, self::KNOWN_SPELL_ID)]),
        );
        $extractor             = $this->createExtractor($factSet, new ArrayObject());
        $observationBuffer     = new SpellPropertyObservationBuffer();
        $npcStandIn            = new FactSetCreateMissingNpcDataExtractor($extractor);
        $immunityBypassStandIn = new FactSetImmunityBypassDataExtractor($extractor, $observationBuffer);
        $result                = new ExtractedDataResult();
        $extractor->beforeExtract($result, self::COMBAT_LOG_PATH);
        $extractor->extractFile($result, self::COMBAT_LOG_PATH, null);

        // Act
        $npcStandIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $immunityBypassStandIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $extractor->afterExtract($result, self::COMBAT_LOG_PATH);
        $observationsBeforeTheBufferFlush = CombatLogSpellPropertyObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count();
        $observationBuffer->flush();

        // Assert
        $this->assertSame(0, $observationsBeforeTheBufferFlush);
        $this->assertSame(1, CombatLogSpellPropertyObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
        $this->assertSame(SpellImmunity::DivineShield->value, Spell::query()->whereKey(self::KNOWN_SPELL_ID)->value('bypasses_immunities_mask'));
        $this->assertSame([self::KNOWN_SPELL_ID], NpcSpell::query()->where('npc_id', self::SIGHTED_NPC_ID)->pluck('spell_id')->all());
        $this->assertSame(['createdNpcSpells' => 1, 'addedSpellImmunityBypasses' => 1], array_intersect_key($result->toArray(), ['addedSpellImmunityBypasses' => 0, 'createdNpcSpells' => 0]));
    }

    #[Test]
    public function createExtractors_givenTheFactsSubprocessFlagOn_putsTheImmunityBypassStandInInImmunityBypassesPlace(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_facts_subprocess.enabled' => true]);

        // Act
        $classes = app(DataExtractorFactoryInterface::class)->createExtractors()->map(static fn(object $extractor) => $extractor::class)->values()->all();

        // Assert - right ahead of the subprocess extractor, which sits at WalkGraph's place
        $this->assertNotContains(ImmunityBypassDataExtractor::class, $classes);
        $this->assertSame(array_search(FactSetSubprocessDataExtractor::class, $classes, true), array_search(FactSetImmunityBypassDataExtractor::class, $classes, true) + 1);
    }

    #[Test]
    public function createExtractors_givenTheFactsSubprocessFlagOff_keepsImmunityBypassRightAheadOfWalkGraph(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_facts_subprocess.enabled' => false]);

        // Act
        $classes = app(DataExtractorFactoryInterface::class)->createExtractors()->map(static fn(object $extractor) => $extractor::class)->values()->all();

        // Assert
        $this->assertNotContains(FactSetImmunityBypassDataExtractor::class, $classes);
        $this->assertSame(array_search(WalkGraphDataExtractor::class, $classes, true), array_search(ImmunityBypassDataExtractor::class, $classes, true) + 1);
    }

    #[Test]
    public function fromArray_givenAPropertyNoImmunityDefines_throws(): void
    {
        // Arrange - a valid spell property, but not one an immunity bypass can carry
        $facts = [
            'bypasses' => [
                ['dungeon_id' => 1, 'npc_id' => 2, 'property' => SpellProperty::BypassAntiMagicShell->value, 'spell_id' => 3],
                ['dungeon_id' => 1, 'npc_id' => 2, 'property' => SpellProperty::Debuff->value, 'spell_id' => 3],
            ],
            'extractor' => ImmunityBypassFacts::EXTRACTOR,
        ];

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('bypasses row 1 is malformed');

        // Act
        ImmunityBypassFacts::fromArray($facts);
    }

    #[Test]
    public function fromJson_givenABypassWithoutADungeon_throws(): void
    {
        // Arrange
        $json = $this->factSetJsonWith(ImmunityBypassFacts::EXTRACTOR, [
            'bypasses'  => [['dungeon_id' => null, 'npc_id' => 2, 'property' => SpellProperty::BypassIceBlock->value, 'spell_id' => 3]],
            'extractor' => ImmunityBypassFacts::EXTRACTOR,
        ]);

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('at /immunitybypass/bypasses/0/dungeon_id (type)');

        // Act
        FactSet::fromJson($json);
    }

    /**
     * The fixture's FactSet with one section replaced.
     *
     * @param array<string, mixed> $section
     */
    private function factSetJsonWith(string $extractor, array $section): string
    {
        $facts = json_decode((string)file_get_contents(base_path('rust/ingest/tests/fixtures/spellcounter_counters.facts.json')), false, 512, JSON_THROW_ON_ERROR);
        $this->assertInstanceOf(stdClass::class, $facts);
        $facts->{$extractor} = $section;

        return json_encode($facts, JSON_THROW_ON_ERROR);
    }

    /**
     * Extracts `$files` copies of one log through the binary; each must fall back to the PHP collectors.
     *
     * @param list<non-empty-string> $expectedLog what the logging received, in order; with `$prefixOnly` each entry is a prefix
     */
    private function assertFallsBack(string $binary, array $expectedLog, int $files = 1, bool $prefixOnly = false): void
    {
        // Arrange - a player walks one cell east on the dungeon's floor while killing an NPC
        $floor = Floor::query()
            ->whereNotNull('ui_map_id')
            ->whereNotIn('ui_map_id', array_keys(Floor::UI_MAP_ID_MAPPING))
            ->whereHas('dungeon', static fn($query) => $query->where('challenge_mode_id', '>', 0))
            ->orderBy('dungeon_id')
            ->firstOrFail();
        $dungeon  = $floor->dungeon;
        $unit     = sprintf('Creature-0-1-2-3-%d-0000000001', self::FALLBACK_NPC_ID);
        $walk     = '%s  SPELL_CAST_SUCCESS,Player-1-00000001,"P",0x511,0x80000000,0000000000000000,nil,0x80000000,0x80000000,900002,"Step",0x1,Player-1-00000001,0000000000000000,10000,10000,0,0,1470,0,0,0,0,9916,9916,0,1.50,%s,%d,0.1991,90';
        $logPaths = array_map(static fn(int $segment) => sprintf('%s/run_9995850_segment_%d.txt', sys_get_temp_dir(), $segment), range(1, $files));
        $advanced = sprintf('%s,0000000000000000,%%d,10000,0,0,1470,0,0,0,0,9916,9916,0,4593.88,-5211.15,2514,0.1991,90', $unit);
        $contents = implode(PHP_EOL, [
            '11/25/2026 09:54:06.0002  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.0.5,PROJECT_ID,1',
            sprintf('11/25/2026 09:54:06.1002  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[9,10]', $dungeon->map_id, $dungeon->challenge_mode_id),
            '11/25/2026 09:54:06.5002  ENCOUNTER_START,3208,"Boss",8,5,2825',
            '11/25/2026 09:54:06.6002  SPELL_AURA_APPLIED,Player-1-00000001,"P",0x511,0x0,Player-1-00000001,"P",0x511,0x0,642,"Divine Shield",0x2,BUFF',
            sprintf('11/25/2026 09:54:06.9002  SPELL_AURA_APPLIED,%s,"T",0xa48,0x0,Player-1-00000001,"P",0x511,0x0,%d,"Fallback Hex",0x20,DEBUFF', $unit, self::FALLBACK_SPELL_ID),
            sprintf('11/25/2026 09:54:07.0002  SPELL_DAMAGE,Player-1-00000001,"S",0x511,0x80000000,%s,"T",0xa48,0x80000000,900001,"Strike",0x8,%s,100,100,-1,8,0,0,0,nil,nil,nil,AOE', $unit, sprintf($advanced, 10000)),
            sprintf('11/25/2026 09:54:08.0002  UNIT_DIED,0000000000000000,nil,0x80000000,0x80000000,%s,"T",0xa48,0x80000000,0', $unit),
            sprintf($walk, '11/25/2026 09:54:08.1002', '-1.50', $floor->ui_map_id),
            sprintf($walk, '11/25/2026 09:54:08.6002', '-4.50', $floor->ui_map_id),
            '11/25/2026 09:54:09.0002  ENCOUNTER_END,3208,"Boss",8,5,1,2500',
        ]) . PHP_EOL;

        $log     = new ArrayObject();
        $logging = new class($log) implements FactSetSubprocessDataExtractorLoggingInterface {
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

            public function extractFileBinaryMissingFallingBack(string $combatLogFilePath, string $cause): void
            {
                $this->log->append(sprintf('%s: %s', basename($combatLogFilePath), $cause));
            }

            public function extractFileSchemaUnavailableFallingBack(string $combatLogFilePath, string $cause): void
            {
                $this->log->append(sprintf('schema unavailable %s: %s', basename($combatLogFilePath), $cause));
            }
        };
        $extractor = new FactSetSubprocessDataExtractor(
            new FactSetProcess($binary, 10),
            app(FactSetReferenceFactory::class),
            $this->createApplier(),
            app(CombatLogAffixGroupResolver::class),
            app(CombatLogServiceInterface::class),
            $logging,
            app(CombatLogGameVersionResolver::class),
        );

        try {
            foreach ($logPaths as $logPath) {
                file_put_contents($logPath, $contents);

                // Act
                $extractor->extractFile(new ExtractedDataResult(), $logPath, null);
                $extractor->afterExtract(new ExtractedDataResult(), $logPath);
            }
        } finally {
            array_map(unlink(...), $logPaths);
        }

        // Assert
        /** @var list<string> $entries */
        $entries = $log->getArrayCopy();
        $this->assertCount(count($expectedLog), $entries);
        foreach ($expectedLog as $index => $expected) {
            $prefixOnly ? $this->assertStringStartsWith($expected, $entries[$index]) : $this->assertSame($expected, $entries[$index]);
        }

        foreach ($logPaths as $index => $logPath) {
            $this->assertFallenBack($logPath, $floor, $dungeon, $index === 0);
        }
    }

    /**
     * @param bool $firstFile a later copy of the file observes no spell property the first did not already
     */
    private function assertFallenBack(string $logPath, Floor $floor, Dungeon $dungeon, bool $firstFile): void
    {
        $this->assertSame(1, CombatLogNpcWorthObservation::query()->where('combat_log_path', $logPath)->count());
        $row = CombatLogNpcWorthObservation::query()->where('combat_log_path', $logPath)->sole();
        $this->assertSame(995_852, $row->npc_id);
        $this->assertSame($dungeon->id, $row->dungeon_id);
        $this->assertSame(1, $row->units_killed);
        $this->assertSame(12, $row->key_level);
        $this->assertSame(1, CombatLogWalkGraphContribution::query()->where('combat_log_path', $logPath)->count());
        $contribution = CombatLogWalkGraphContribution::query()->where('combat_log_path', $logPath)->sole();
        $this->assertSame($floor->ui_map_id, $contribution->ui_map_id);
        $this->assertSame([WalkGrid::edgeKey(0, 0, 1, 0)], WalkGrid::decodeEdgeKeys($contribution->edges));
        $this->assertSame(1, CombatLogEncounterObservation::query()->where('combat_log_path', $logPath)->count());
        $observation = CombatLogEncounterObservation::query()->where('combat_log_path', $logPath)->sole();
        $this->assertSame(3_208, $observation->encounter_id);
        $this->assertSame(2_500, $observation->duration_ms);
        $this->assertSame([995_852], array_keys($observation->data['npcs']));
        $this->assertSame('T', Npc::query()->whereKey(self::FALLBACK_NPC_ID)->value('name'));
        $this->assertSame([$dungeon->id], NpcDungeon::query()->where('npc_id', self::FALLBACK_NPC_ID)->pluck('dungeon_id')->all());
        $this->assertSame(32, Spell::query()->whereKey(self::FALLBACK_SPELL_ID)->value('schools_mask'));
        if (!$firstFile) {
            return;
        }

        $this->assertEqualsCanonicalizing([SpellProperty::Debuff->value, SpellProperty::BypassDivineShield->value], CombatLogSpellPropertyObservation::query()->where('combat_log_path', $logPath)->pluck('property')->map(static fn($property) => $property instanceof SpellProperty ? $property->value : $property)->all());
        $this->assertSame(SpellImmunity::DivineShield->value, Spell::query()->whereKey(self::FALLBACK_SPELL_ID)->value('bypasses_immunities_mask'));
    }

    /**
     * @param ArrayObject<int, string> $calls
     */
    private function createExtractor(FactSet $facts, ArrayObject $calls): FactSetSubprocessDataExtractor
    {
        $process = new class($facts, $calls) implements FactSetProcessInterface {
            /**
             * @param ArrayObject<int, string> $calls
             */
            public function __construct(private readonly FactSet $facts, private readonly ArrayObject $calls)
            {
            }

            public function extract(string $filePath, FactSetReference $reference, ?int $runKeyLevel, ?array $runAffixIds): FactSet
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

        return new FactSetSubprocessDataExtractor(
            $process,
            app(FactSetReferenceFactory::class),
            $this->createApplier(),
            $affixGroupResolver,
            app(CombatLogServiceInterface::class),
            $this->createStubPublic(FactSetSubprocessDataExtractorLoggingInterface::class),
            app(CombatLogGameVersionResolver::class),
        );
    }

    private function createApplier(): FactSetApplier
    {
        return new FactSetApplier(
            new WalkGraphFactsPersister(new CombatLogWalkGraphContributionRepository()),
            new EncounterMechanicFactsPersister(new CombatLogEncounterObservationRepository()),
            new NpcWorthFactsPersister(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository()),
            app(CreateMissingNpcFactsPersister::class),
            app(SpellDataFactsPersister::class),
            app(NpcCharacteristicFactsPersister::class),
            immunityBypassFactsPersister: app(ImmunityBypassFactsPersister::class),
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

    private function emptyReference(): FactSetReference
    {
        return new FactSetReference([], [], [], [], [], [], [], [], [], [], new WalkGraphSettings(3.0, 2.0, 15.0, 14.0), []);
    }

    private function cleanUpTestData(): void
    {
        $paths = [self::COMBAT_LOG_PATH, sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir()), sprintf('%s/run_9995850_segment_2.txt', sys_get_temp_dir())];
        CombatLogNpcWorthObservation::query()->whereIn('combat_log_path', $paths)->delete();
        CombatLogPullObservation::query()->whereIn('combat_log_path', $paths)->delete();
        CombatLogWalkGraphContribution::query()->whereIn('combat_log_path', $paths)->delete();
        CombatLogEncounterObservation::query()->whereIn('combat_log_path', $paths)->delete();
        Npc::query()->whereKey([self::FALLBACK_NPC_ID, self::SIGHTED_NPC_ID])->get()->each(static fn(Npc $npc) => $npc->delete());
        NpcDungeon::query()->whereIn('npc_id', [self::FALLBACK_NPC_ID, self::SIGHTED_NPC_ID])->delete();
        NpcCharacteristic::query()->whereIn('npc_id', [self::FALLBACK_NPC_ID, self::SIGHTED_NPC_ID])->delete();
        CombatLogNpcCharacteristicObservation::query()->whereIn('npc_id', [self::FALLBACK_NPC_ID, self::SIGHTED_NPC_ID])->delete();
        $spellIds = [self::FALLBACK_SPELL_ID, self::KNOWN_SPELL_ID, self::NEW_SPELL_ID, self::STUN_SPELL_ID];
        NpcSpell::query()->whereIn('spell_id', $spellIds)->delete();
        SpellDungeon::query()->whereIn('spell_id', $spellIds)->delete();
        Spell::query()->whereIn('id', $spellIds)->delete();
        CombatLogSpellEvent::query()->whereIn('combat_log_path', $paths)->delete();
        CombatLogNpcEvent::query()->whereIn('combat_log_path', $paths)->delete();
        CombatLogSpellPropertyObservation::query()->whereIn('combat_log_path', $paths)->delete();
        ParsedCombatLog::query()->whereIn('combat_log_path', $paths)->delete();
    }

    #[Test]
    public function afterExtract_givenTheSpellCounterStandIn_appliesTheCountersOnceAfterTheSpellDataOnTheSharedBuffer(): void
    {
        // Arrange - an uncategorised spell the database has, a debuff of the file's spell data and a Vanish counter
        // on it, cast by an NPC this file creates
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        $dungeonId = Dungeon::query()->orderBy('id')->firstOrFail()->id;
        Spell::create(['id' => self::KNOWN_SPELL_ID, 'category' => SpellCategory::Unknown->translationKey(), 'dispel_type' => '', 'icon_name' => '', 'name' => 'Known', 'schools_mask' => 1, 'aura' => false]);
        $factSet = new FactSet(
            new NpcWorthFacts([], []),
            new WalkGraphFacts([]),
            new EncounterMechanicFacts([]),
            new CreateMissingNpcFacts([new NpcSighting($dungeonId, false, 'Sighted', self::SIGHTED_NPC_ID)]),
            new SpellDataFacts([], [], [], [], [new SpellPropertySighting(SpellProperty::Debuff->value, self::KNOWN_SPELL_ID)]),
            spellCounter: new SpellCounterFacts([RemovalCandidate::fromArray($this->removalCandidate($dungeonId, self::SIGHTED_NPC_ID, self::KNOWN_SPELL_ID, [SpellProperty::CounterVanish->value]))]),
        );
        $extractor           = $this->createExtractor($factSet, new ArrayObject());
        $observationBuffer   = new SpellPropertyObservationBuffer();
        $npcStandIn          = new FactSetCreateMissingNpcDataExtractor($extractor);
        $spellDataStandIn    = new FactSetSpellDataDataExtractor($extractor, $observationBuffer);
        $spellCounterStandIn = new FactSetSpellCounterDataExtractor($extractor, $observationBuffer);
        $result              = new ExtractedDataResult();
        $extractor->beforeExtract($result, self::COMBAT_LOG_PATH);
        $extractor->extractFile($result, self::COMBAT_LOG_PATH, null);

        // Act
        $npcStandIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $spellDataStandIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $spellCounterStandIn->afterExtract($result, self::COMBAT_LOG_PATH);
        $extractor->afterExtract($result, self::COMBAT_LOG_PATH);
        $observationsBeforeTheBufferFlush = CombatLogSpellPropertyObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count();
        $observationBuffer->flush();

        // Assert - one flush wrote both observations, then applied the spell data's property before the counter
        $this->assertSame(0, $observationsBeforeTheBufferFlush);
        $this->assertSame(2, CombatLogSpellPropertyObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
        $this->assertSame(SpellCounter::Vanish->value, Spell::query()->whereKey(self::KNOWN_SPELL_ID)->value('counters_mask'));
        $this->assertSame(
            [SpellProperty::Debuff->value, SpellProperty::CounterVanish->value],
            CombatLogSpellEvent::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->where('event_type', CombatLogSpellEventType::PropertyChanged->value)->orderBy('id')->pluck('property')->map(static fn($property) => $property instanceof SpellProperty ? $property->value : $property)->all(),
        );
        $this->assertSame([self::KNOWN_SPELL_ID], NpcSpell::query()->where('npc_id', self::SIGHTED_NPC_ID)->pluck('spell_id')->all());
        $this->assertSame(['createdNpcSpells' => 1, 'addedSpellCounters' => 1], array_intersect_key($result->toArray(), ['addedSpellCounters' => 0, 'createdNpcSpells' => 0]));
    }

    #[Test]
    public function createExtractors_givenTheFactsSubprocessFlag_putsTheSpellCounterStandInInSpellCountersPlace(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_facts_subprocess.enabled' => true]);

        // Act
        $flagOn = app(DataExtractorFactoryInterface::class)->createExtractors();
        config(['keystoneguru.combat_log_facts_subprocess.enabled' => false]);
        $flagOff = app(DataExtractorFactoryInterface::class)->createExtractors();

        // Assert
        $this->assertInstanceOf(FactSetSpellCounterDataExtractor::class, $flagOn->get(3));
        $this->assertCount(0, $flagOn->filter(static fn(object $extractor) => $extractor instanceof SpellCounterDataExtractor));
        $this->assertInstanceOf(SpellCounterDataExtractor::class, $flagOff->get(3));
        $this->assertCount(0, $flagOff->filter(static fn(object $extractor) => $extractor instanceof FactSetSpellCounterDataExtractor));
    }

    #[Test]
    public function afterExtract_givenAFailingBinary_countersTheSpellTheFallbackCreated(): void
    {
        // Arrange - an NPC's debuff on a player falls off at the player's Vanish
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        $dungeon = Dungeon::query()->where('challenge_mode_id', '>', 0)->orderBy('id')->firstOrFail();
        $unit    = sprintf('Creature-0-1-2-3-%d-0000000001', self::FALLBACK_NPC_ID);
        $logPath = sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir());
        file_put_contents($logPath, implode(PHP_EOL, [
            '11/25/2026 09:54:06.0002  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.0.5,PROJECT_ID,1',
            sprintf('11/25/2026 09:54:06.1002  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[9,10]', $dungeon->map_id, $dungeon->challenge_mode_id),
            sprintf('11/25/2026 09:54:06.9002  SPELL_AURA_APPLIED,%s,"T",0xa48,0x0,Player-1-00000001,"P",0x511,0x0,%d,"Fallback Hex",0x20,DEBUFF', $unit, self::FALLBACK_SPELL_ID),
            '11/25/2026 09:54:08.0002  SPELL_CAST_SUCCESS,Player-1-00000001,"P",0x511,0x80000000,0000000000000000,nil,0x80000000,0x80000000,1856,"Vanish",0x1,Player-1-00000001,0000000000000000,10000,10000,0,0,1470,0,0,0,0,9916,9916,0,1.50,-1.50,0,0.1991,90',
            sprintf('11/25/2026 09:54:08.0002  SPELL_AURA_REMOVED,%s,"T",0xa48,0x0,Player-1-00000001,"P",0x511,0x0,%d,"Fallback Hex",0x20,DEBUFF', $unit, self::FALLBACK_SPELL_ID),
        ]) . PHP_EOL);
        $binary    = $this->createBinary("echo '{\"error\":\"Line 1: boom\"}'\nexit 1");
        $extractor = new FactSetSubprocessDataExtractor(
            new FactSetProcess($binary, 10),
            app(FactSetReferenceFactory::class),
            $this->createApplier(),
            app(CombatLogAffixGroupResolver::class),
            app(CombatLogServiceInterface::class),
            $this->createStubPublic(FactSetSubprocessDataExtractorLoggingInterface::class),
            app(CombatLogGameVersionResolver::class),
        );
        $result = new ExtractedDataResult();

        try {
            // Act
            $extractor->extractFile($result, $logPath, null);
            $extractor->afterExtract($result, $logPath);
        } finally {
            unlink($logPath);
            unlink($binary);
        }

        // Assert
        $this->assertSame(SpellCounter::Vanish->value, Spell::query()->whereKey(self::FALLBACK_SPELL_ID)->value('counters_mask'));
        $this->assertTrue(CombatLogSpellPropertyObservation::query()->where('combat_log_path', $logPath)->where('spell_id', self::FALLBACK_SPELL_ID)->where('property', SpellProperty::CounterVanish->value)->exists());
        $this->assertSame(1, $result->toArray()['addedSpellCounters']);
    }

    /**
     * @param array<string, int> $expectedParsedFileCounts
     */
    #[Test]
    #[DataProvider('extractDataFlagProvider')]
    public function extractData_givenTheFactsSubprocessFlagAndAFailingBinary_parsesTheLinesOnlyWithTheFlagOff(bool $flag, array $expectedParsedFileCounts): void
    {
        // Arrange - an NPC's debuff on a player falls off at the player's Vanish
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        $dungeon = Dungeon::query()->where('challenge_mode_id', '>', 0)->orderBy('id')->firstOrFail();
        $unit    = sprintf('Creature-0-1-2-3-%d-0000000001', self::FALLBACK_NPC_ID);
        $logPath = sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir());
        file_put_contents($logPath, implode(PHP_EOL, [
            '11/25/2026 09:54:06.0002  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.0.5,PROJECT_ID,1',
            sprintf('11/25/2026 09:54:06.1002  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[9,10]', $dungeon->map_id, $dungeon->challenge_mode_id),
            sprintf('11/25/2026 09:54:06.9002  SPELL_AURA_APPLIED,%s,"T",0xa48,0x0,Player-1-00000001,"P",0x511,0x0,%d,"Fallback Hex",0x20,DEBUFF', $unit, self::FALLBACK_SPELL_ID),
            '11/25/2026 09:54:08.0002  SPELL_CAST_SUCCESS,Player-1-00000001,"P",0x511,0x80000000,0000000000000000,nil,0x80000000,0x80000000,1856,"Vanish",0x1,Player-1-00000001,0000000000000000,10000,10000,0,0,1470,0,0,0,0,9916,9916,0,1.50,-1.50,0,0.1991,90',
            sprintf('11/25/2026 09:54:08.0002  SPELL_AURA_REMOVED,%s,"T",0xa48,0x0,Player-1-00000001,"P",0x511,0x0,%d,"Fallback Hex",0x20,DEBUFF', $unit, self::FALLBACK_SPELL_ID),
        ]) . PHP_EOL);
        $binary = $this->createBinary("echo '{\"error\":\"Line 1: boom\"}'\nexit 1");
        config([
            'keystoneguru.combat_log_facts_subprocess.enabled'     => $flag,
            'keystoneguru.combat_log_facts_subprocess.binary_path' => $binary,
        ]);
        $parsedFilePaths = new ArrayObject();
        $this->app->instance(CombatLogServiceInterface::class, $this->createParseCountingCombatLogService($parsedFilePaths));

        try {
            // Act
            $result = $this->app->make(CombatLogDataExtractionServiceInterface::class)->extractData($logPath, true);
        } finally {
            unlink($logPath);
            unlink($binary);
        }

        // Assert
        $this->assertSame($expectedParsedFileCounts, array_count_values($parsedFilePaths->getArrayCopy()));
        $this->assertSame(SpellCounter::Vanish->value, Spell::query()->whereKey(self::FALLBACK_SPELL_ID)->value('counters_mask'));
        $this->assertSame(1, $result?->toArray()['addedSpellCounters']);
    }

    /**
     * @return array<string, array{bool, array<string, int>}>
     */
    public static function extractDataFlagProvider(): array
    {
        $logPath = sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir());

        return [
            'flag off' => [false, [$logPath => 1]],
            'flag on'  => [true, []],
        ];
    }

    #[Test]
    #[DataProvider('gameVersionFlagProvider')]
    public function extractData_givenTheFactsSubprocessFlagAndALogOfAGameVersion_recordsItOnTheEventsAndTheParsedLog(
        bool    $flag,
        string  $versionHeader,
        int     $mapId,
        ?string $expectedGameVersionKey,
    ): void {
        // Arrange - in a dungeon of the map, an NPC the database has debuffs a player, with a spell the database does not
        // have and with an uncategorised spell it has without a school, then a player stuns the NPC
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        Npc::create([
            'id'                => self::FALLBACK_NPC_ID,
            'classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_NORMAL],
            'npc_type_id'       => 1,
            'npc_class_id'      => 1,
            'display_id'        => null,
            'name'              => 'T',
            'aggressiveness'    => NpcAggressiveness::Aggressive,
            'dangerous'         => 0,
            'truesight'         => 0,
        ]);
        Spell::create(['id' => self::KNOWN_SPELL_ID, 'category' => SpellCategory::Unknown->translationKey(), 'dispel_type' => '', 'icon_name' => '', 'name' => 'Known', 'schools_mask' => 0, 'aura' => false]);
        Spell::create([
            'id'                => self::STUN_SPELL_ID,
            'category'          => SpellCategory::Unknown->translationKey(),
            'dispel_type'       => '',
            'mechanic'          => SpellMechanic::Stunned->translationKey(),
            'icon_name'         => '',
            'name'              => 'Stun',
            'schools_mask'      => 1,
            'aura'              => false,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN],
        ]);
        $unit    = sprintf('Creature-0-1-2-3-%d-0000000001', self::FALLBACK_NPC_ID);
        $logPath = sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir());
        file_put_contents($logPath, implode(PHP_EOL, [
            $versionHeader,
            sprintf('5/13 16:22:53.381  ZONE_CHANGE,%d,"Dungeon",23', $mapId),
            sprintf('5/13 16:22:54.381  SPELL_AURA_APPLIED,%s,"T",0xa48,0x0,Player-1-00000001,"P",0x511,0x0,%d,"Fallback Hex",0x20,DEBUFF', $unit, self::FALLBACK_SPELL_ID),
            sprintf('5/13 16:22:55.381  SPELL_AURA_APPLIED,%s,"T",0xa48,0x0,Player-1-00000001,"P",0x511,0x0,%d,"Known Hex",0x20,DEBUFF', $unit, self::KNOWN_SPELL_ID),
            sprintf('5/13 16:22:56.381  SPELL_AURA_APPLIED,Player-1-00000001,"P",0x511,0x0,%s,"T",0xa48,0x0,%d,"Stun",0x1,DEBUFF', $unit, self::STUN_SPELL_ID),
        ]) . PHP_EOL);
        $binary = $this->createBinary("echo '{\"error\":\"Line 1: boom\"}'\nexit 1");
        config([
            'keystoneguru.combat_log_facts_subprocess.enabled'     => $flag,
            'keystoneguru.combat_log_facts_subprocess.binary_path' => $binary,
        ]);
        $parsedFilePaths = new ArrayObject();
        $this->app->instance(CombatLogServiceInterface::class, $this->createParseCountingCombatLogService($parsedFilePaths));

        try {
            // Act
            $this->app->make(CombatLogDataExtractionServiceInterface::class)->extractData($logPath);
        } finally {
            unlink($logPath);
            unlink($binary);
        }

        // Assert
        $expectedGameVersionId = $expectedGameVersionKey === null ? null : GameVersion::ALL[$expectedGameVersionKey];
        $this->assertSame($flag ? [] : [$logPath => 1], array_count_values($parsedFilePaths->getArrayCopy()));
        $this->assertSame(
            [
                ['event_type' => CombatLogSpellEventType::SpellCreated->value, 'game_version_id' => $expectedGameVersionId],
                ['event_type' => CombatLogSpellEventType::PropertyChanged->value, 'game_version_id' => $expectedGameVersionId],
            ],
            CombatLogSpellEvent::query()->toBase()->where('combat_log_path', $logPath)->where('spell_id', self::FALLBACK_SPELL_ID)->orderBy('id')->get(['event_type', 'game_version_id'])->map(static fn(object $row) => (array)$row)->all(),
        );
        $this->assertSame(
            [['event_type' => CombatLogSpellEventType::SchoolRecorded->value, 'game_version_id' => $expectedGameVersionId]],
            CombatLogSpellEvent::query()->toBase()->where('combat_log_path', $logPath)->where('spell_id', self::KNOWN_SPELL_ID)->where('event_type', CombatLogSpellEventType::SchoolRecorded->value)->get(['event_type', 'game_version_id'])->map(static fn(object $row) => (array)$row)->all(),
        );
        $this->assertSame(
            [
                ['event_type' => CombatLogNpcEventType::CharacteristicAdded->value, 'model_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN], 'game_version_id' => $expectedGameVersionId],
                ['event_type' => CombatLogNpcEventType::SpellAssigned->value, 'model_id' => self::KNOWN_SPELL_ID, 'game_version_id' => $expectedGameVersionId],
            ],
            CombatLogNpcEvent::query()->toBase()->where('combat_log_path', $logPath)->where('npc_id', self::FALLBACK_NPC_ID)->whereIn('event_type', [CombatLogNpcEventType::SpellAssigned->value, CombatLogNpcEventType::CharacteristicAdded->value])->get(['event_type', 'model_id', 'game_version_id'])->map(static fn(object $row) => (array)$row)->sortBy('event_type')->values()->all(),
        );
        $this->assertSame($expectedGameVersionId, ParsedCombatLog::query()->where('combat_log_path', $logPath)->firstOrFail()->game_version_id);
    }

    /**
     * @return array<string, array{bool, string, int, string|null}>
     */
    public static function gameVersionFlagProvider(): array
    {
        $retail     = '5/13 16:22:53.381  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.1.5,PROJECT_ID,1';
        $classicEra = '5/13 16:22:53.381  COMBAT_LOG_VERSION,9,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,1.15.7,PROJECT_ID,2';
        $cases      = [
            'retail log, map shared with classic era'                    => [$retail, 533, GameVersion::GAME_VERSION_RETAIL],
            'classic era log, map shared with retail'                    => [$classicEra, 533, GameVersion::GAME_VERSION_CLASSIC_ERA],
            'classic era project, gnomeregan map in classic era and sod' => [$classicEra, 90, null],
        ];

        $result = [];
        foreach ([false => 'flag off', true => 'flag on'] as $flag => $flagName) {
            foreach ($cases as $name => $case) {
                $result[sprintf('%s, %s', $flagName, $name)] = [(bool)$flag, ...$case];
            }
        }

        return $result;
    }

    #[Test]
    #[DataProvider('runSeasonFlagProvider')]
    public function extractData_givenTheFactsSubprocessFlagAndARunContextSeason_storesItAndTheLogsRunDateOnTheWorthObservations(bool $flag, bool $challengeMode): void
    {
        // Arrange - a player hits an NPC in a dungeon the log enters by its key or by zone
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        $dungeon = Dungeon::query()->where('challenge_mode_id', '>', 0)->orderBy('id')->firstOrFail();
        $unit    = sprintf('Creature-0-1-2-3-%d-0000000001', self::FALLBACK_NPC_ID);
        $logPath = sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir());
        file_put_contents($logPath, implode(PHP_EOL, [
            '11/25/2026 09:54:06.0002  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.0.5,PROJECT_ID,1',
            $challengeMode
                ? sprintf('11/25/2026 09:54:06.1002  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[9,10]', $dungeon->map_id, $dungeon->challenge_mode_id)
                : sprintf('11/25/2026 09:54:06.1002  ZONE_CHANGE,%d,"Dungeon",8', $dungeon->map_id),
            sprintf('11/25/2026 09:54:07.0002  SPELL_DAMAGE,Player-1-00000001,"S",0x511,0x80000000,%s,"T",0xa48,0x80000000,900001,"Strike",0x8,%s,0000000000000000,10000,10000,0,0,1470,0,0,0,0,9916,9916,0,4593.88,-5211.15,2514,0.1991,90,100,100,-1,8,0,0,0,nil,nil,nil,AOE', $unit, $unit),
        ]) . PHP_EOL);
        $binary = $this->createBinary("echo '{\"error\":\"Line 1: boom\"}'\nexit 1");
        config([
            'keystoneguru.combat_log_facts_subprocess.enabled'     => $flag,
            'keystoneguru.combat_log_facts_subprocess.binary_path' => $binary,
        ]);

        try {
            // Act
            $this->app->make(CombatLogDataExtractionServiceInterface::class)->extractData($logPath, true, null, new CombatLogSeasonRunContext(new CombatLogRunContext(12, [9, 10]), Season::SEASON_TWW_S2));
        } finally {
            unlink($logPath);
            unlink($binary);
        }

        // Assert
        $this->assertSame(
            [Season::SEASON_TWW_S2],
            CombatLogNpcWorthObservation::query()->where('combat_log_path', $logPath)->where('npc_id', self::FALLBACK_NPC_ID)->pluck('season_id')->all(),
        );
        $this->assertSame([Season::SEASON_TWW_S2], CombatLogPullObservation::query()->where('combat_log_path', $logPath)->pluck('season_id')->all());
        $this->assertSame(
            ['2026-11-25 09:54'],
            CombatLogNpcWorthObservation::query()->where('combat_log_path', $logPath)->where('npc_id', self::FALLBACK_NPC_ID)->get()->map(static fn(CombatLogNpcWorthObservation $row) => $row->run_at?->format('Y-m-d H:i'))->all(),
        );
        $this->assertSame(
            ['2026-11-25 09:54'],
            CombatLogPullObservation::query()->where('combat_log_path', $logPath)->get()->map(static fn(CombatLogPullObservation $row) => $row->run_at?->format('Y-m-d H:i'))->all(),
        );
    }

    /**
     * @return array<string, array{bool, bool}>
     */
    public static function runSeasonFlagProvider(): array
    {
        return [
            'flag off, key started'  => [false, true],
            'flag off, zone entered' => [false, false],
            'flag on, key started'   => [true, true],
            'flag on, zone entered'  => [true, false],
        ];
    }

    #[Test]
    #[DataProvider('subprocessFlagProvider')]
    public function extractData_givenARawLogOfTwoRunsAcrossASeasonBoundary_attributesEachRunToItsOwnSeason(bool $flag): void
    {
        // Arrange - two keys of Priory of the Sacred Flame (TWW S2 and S3), the second a day after TWW S3 started
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);
        $dungeon = Dungeon::query()->findOrFail(self::TWW_S2_AND_S3_DUNGEON_ID);
        $unit    = sprintf('Creature-0-1-2-3-%d-0000000001', self::FALLBACK_NPC_ID);
        $logPath = sprintf('%s/raw_upload_9995850.txt', sys_get_temp_dir());
        $lines   = ['8/11/2025 20:00:00.0001  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,11.2.0,PROJECT_ID,1'];
        foreach (['8/11/2025 20:00', '8/12/2025 20:00'] as $runStart) {
            $lines[] = sprintf('%s:01.0001  CHALLENGE_MODE_START,"Dungeon",%d,%d,12,[9,10]', $runStart, $dungeon->map_id, $dungeon->challenge_mode_id);
            $lines[] = sprintf('%s:02.0001  SPELL_DAMAGE,Player-1-00000001,"S",0x511,0x80000000,%s,"T",0xa48,0x80000000,900001,"Strike",0x8,%s,0000000000000000,10000,10000,0,0,1470,0,0,0,0,9916,9916,0,4593.88,-5211.15,2514,0.1991,90,100,100,-1,8,0,0,0,nil,nil,nil,AOE', $runStart, $unit, $unit);
        }
        file_put_contents($logPath, implode(PHP_EOL, $lines) . PHP_EOL);
        $binary = $this->createBinary("echo '{\"error\":\"Line 1: boom\"}'\nexit 1");
        config([
            'keystoneguru.combat_log_facts_subprocess.enabled'     => $flag,
            'keystoneguru.combat_log_facts_subprocess.binary_path' => $binary,
        ]);

        try {
            // Act
            $this->app->make(CombatLogDataExtractionServiceInterface::class)->extractData($logPath, true);
            $this->app->make(NpcWorthMetricServiceInterface::class)->buildDungeon(self::TWW_S2_AND_S3_DUNGEON_ID);

            // Assert
            $this->assertSame(
                [0 => '2025-08-11 20:00:01', 1 => '2025-08-12 20:00:01'],
                CombatLogNpcWorthObservation::query()
                    ->where('combat_log_path', $logPath)
                    ->where('npc_id', self::FALLBACK_NPC_ID)
                    ->get()
                    ->mapWithKeys(static fn(CombatLogNpcWorthObservation $row) => [$row->run_index => $row->run_at?->format('Y-m-d H:i:s')])
                    ->sortKeys()
                    ->all(),
            );
            $this->assertSame(
                [Season::SEASON_TWW_S2, Season::SEASON_TWW_S3],
                NpcWorthMetric::query()
                    ->where('dungeon_id', self::TWW_S2_AND_S3_DUNGEON_ID)
                    ->where('npc_id', self::FALLBACK_NPC_ID)
                    ->orderBy('season_id')
                    ->pluck('season_id')
                    ->map(intval(...))
                    ->all(),
            );
        } finally {
            unlink($logPath);
            unlink($binary);
            NpcWorthMetric::query()->where('dungeon_id', self::TWW_S2_AND_S3_DUNGEON_ID)->where('npc_id', self::FALLBACK_NPC_ID)->delete();
            CombatLogNpcWorthObservation::query()->where('combat_log_path', $logPath)->delete();
            CombatLogPullObservation::query()->where('combat_log_path', $logPath)->delete();
            CombatLogWalkGraphContribution::query()->where('combat_log_path', $logPath)->delete();
            CombatLogEncounterObservation::query()->where('combat_log_path', $logPath)->delete();
        }
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function subprocessFlagProvider(): array
    {
        return [
            'flag off' => [false],
            'flag on'  => [true],
        ];
    }

    #[Test]
    public function extract_givenAnUnknownChallengeMode_throwsACombatLogParseExceptionWithTheLine(): void
    {
        // Arrange
        $logPath = sprintf('%s/run_9995850_segment_1.txt', sys_get_temp_dir());
        file_put_contents($logPath, implode(PHP_EOL, [
            '11/25/2026 09:54:06.0002  COMBAT_LOG_VERSION,22,ADVANCED_LOG_ENABLED,1,BUILD_VERSION,12.0.5,PROJECT_ID,1',
            '11/25/2026 09:54:06.1002  CHALLENGE_MODE_START,"Dungeon",1,9001,12,[9,10]',
        ]) . PHP_EOL);

        try {
            // Act
            new FactSetFileExtractor(app(FactSetReferenceFactory::class)->create())->extract($logPath);
            $this->fail('An unknown challenge mode should not extract');
        } catch (CombatLogParseException $exception) {
            // Assert
            $this->assertSame(2, $exception->lineNumber);
            $this->assertSame('Line 2: No dungeon for challenge mode 9001', $exception->getMessage());
        } finally {
            unlink($logPath);
        }
    }

    #[Test]
    public function fromJson_givenASpellPropertyThatIsNoCounter_throws(): void
    {
        // Arrange
        $json = $this->factSetJsonWith(SpellCounterFacts::EXTRACTOR, [
            'candidates' => [
                $this->removalCandidate(1, null, 1, [SpellProperty::CounterVanish->value]),
                $this->removalCandidate(1, 2, 1, [SpellProperty::Debuff->value]),
            ],
            'extractor' => SpellCounterFacts::EXTRACTOR,
        ]);

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('at /spellcounter/candidates/1 (oneOf)');

        // Act
        FactSet::fromJson($json);
    }

    #[Test]
    public function fromJson_givenARemovalWithoutAnNpcKey_throws(): void
    {
        // Arrange
        $removal = $this->removalCandidate(1, null, 1, []);
        unset($removal['npc_id']);
        $json = $this->factSetJsonWith(SpellCounterFacts::EXTRACTOR, [
            'candidates' => [$removal],
            'extractor'  => SpellCounterFacts::EXTRACTOR,
        ]);

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('at /spellcounter/candidates/0 (oneOf)');

        // Act
        FactSet::fromJson($json);
    }

    #[Test]
    public function fromArray_givenALaterCounterOfARowThatIsNoRemoval_throws(): void
    {
        // Arrange
        $facts = [
            'candidates' => [
                ['debuff_spell_ids' => [], 'dungeon_id' => 1, 'kind' => SpellCounterFacts::KIND_ABANDONED_CAST, 'npc_id' => 2, 'property' => SpellProperty::CounterVanish->value, 'spell_id' => 1],
                ['dungeon_id' => 1, 'kind' => SpellCounterFacts::KIND_LATER_COUNTER, 'property' => SpellProperty::CounterVanish->value, 'removal' => 0, 'ts' => 1],
            ],
            'extractor' => SpellCounterFacts::EXTRACTOR,
        ];

        // Assert
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessage('candidates row 1 is malformed');

        // Act
        SpellCounterFacts::fromArray($facts);
    }

    /**
     * @param  list<string>         $properties
     * @return array<string, mixed>
     */
    private function removalCandidate(int $dungeonId, ?int $npcId, int $spellId, array $properties): array
    {
        return [
            'attributed_spell_id' => $spellId,
            'blocked'             => false,
            'dungeon_id'          => $dungeonId,
            'kind'                => SpellCounterFacts::KIND_REMOVAL,
            'lifetime_ms'         => 1,
            'npc_id'              => $npcId,
            'properties'          => $properties,
            'removed_spell_id'    => $spellId,
            'signature'           => 'B',
            'ts'                  => 1,
        ];
    }
}
