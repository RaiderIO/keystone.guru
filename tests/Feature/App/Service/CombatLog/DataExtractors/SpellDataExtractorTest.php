<?php

namespace Tests\Feature\App\Service\CombatLog\DataExtractors;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\SpellProperty;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell as SpellModel;
use App\Models\Spell\SpellCategory;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellMissType;
use App\Models\Spell\SpellSchool;
use App\Repositories\Swoole\SpellRepositorySwoole;
use App\Service\CombatLog\CombatLogActivityEventServiceInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\SpellDataExtractor;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\SpellDataFactsPersister;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;
use Wotuu\WowCombatLog\CombatLogVersion;

#[Group('SpellDataExtractor')]
#[Group(Tier::FULL)]
final class SpellDataExtractorTest extends PublicTestCase
{
    private const int    NPC_ID          = 999601;
    private const int    OTHER_NPC_ID    = 999603;
    private const int    SPELL_ID        = 999602;
    private const int    SECOND_SPELL_ID = 999604;
    private const int    THIRD_SPELL_ID  = 999605;
    private const string COMBAT_LOG_PATH = '/tmp/test.log';

    /** SPELL_AURA_APPLIED, source=NPC, dest=NPC, BUFF → triggers SpellProperty::Aura */
    private const string RAW_BUFF_EVENT = '8/2/2024 16:24:18.477-4  SPELL_AURA_APPLIED,Creature-0-2085-2290-22744-999601-000000000,"TestNpc",0xa48,0x0,Creature-0-2085-2290-22744-999601-000000001,"TestNpc",0xa48,0x0,999602,"TestSpell",0x1,BUFF';

    /** SPELL_INTERRUPT, source=Player, dest=NPC_ID=999601, prefix=Kick/6552, suffix=TestSpell/999602 → triggers SpellProperty::MissInterrupt */
    private const string RAW_INTERRUPT_EVENT = '8/2/2024 16:24:18.477-4  SPELL_INTERRUPT,Player-1084-0B48C032,"TestPlayer",0x512,0x80000000,Creature-0-2085-2290-22744-999601-000000000,"TestNpc",0xa48,0x0,6552,"Kick",0x1,999602,"TestSpell",32';

    /** SPELL_AURA_APPLIED for an unknown spell, prefix school 0x20 (shadow) - hex, exactly as retail logs it */
    private const string RAW_SHADOW_BUFF_EVENT = '8/2/2024 16:24:18.477-4  SPELL_AURA_APPLIED,Creature-0-2085-2290-22744-999601-000000000,"TestNpc",0xa48,0x0,Creature-0-2085-2290-22744-999601-000000001,"TestNpc",0xa48,0x0,999602,"TestSpell",0x20,BUFF';

    /** SPELL_AURA_APPLIED, source=NPC, dest=Player, DEBUFF → triggers SpellProperty::Debuff, the one nullable column */
    private const string RAW_DEBUFF_EVENT = '8/2/2024 16:24:18.477-4  SPELL_AURA_APPLIED,Creature-0-2085-2290-22744-999601-000000000,"TestNpc",0xa48,0x0,Player-1084-0B48C032,"TestPlayer",0x512,0x80000000,999602,"TestSpell",0x1,DEBUFF';

    private ExtractedDataResult $result;

    private DataExtractionCurrentDungeon $currentDungeon;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // These cases pin the pipeline itself; the density gate on its events is CombatLogActivityEventServiceTest's
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $this->app->bind(
            SpellDataExtractorLoggingInterface::class,
            fn() => Mockery::mock(SpellDataExtractorLoggingInterface::class)->shouldIgnoreMissing(),
        );

        $this->result         = new ExtractedDataResult();
        $dungeon              = Dungeon::firstOrFail();
        $this->currentDungeon = new DataExtractionCurrentDungeon($dungeon);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            NpcSpell::whereIn('npc_id', [self::NPC_ID, self::OTHER_NPC_ID])->delete();
            SpellDungeon::whereIn('spell_id', self::allTestSpellIds())->delete();
            Npc::whereIn('id', [self::NPC_ID, self::OTHER_NPC_ID])->delete();
            SpellModel::whereIn('id', self::allTestSpellIds())->delete();
            CombatLogSpellPropertyObservation::whereIn('spell_id', self::allTestSpellIds())->delete();
            CombatLogSpellEvent::whereIn('spell_id', self::allTestSpellIds())->delete();
            CombatLogNpcEvent::whereIn('npc_id', [self::NPC_ID, self::OTHER_NPC_ID])->delete();
        } finally {
            parent::tearDown();
        }
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function createTestSpell(array $overrides = []): SpellModel
    {
        return SpellModel::create(array_merge([
            'id'              => self::SPELL_ID,
            'game_version_id' => 1,
            'category'        => null,
            'cooldown_group'  => null,
            'dispel_type'     => '',
            'mechanic'        => '',
            'icon_name'       => '',
            'name'            => 'TestSpell',
            'schools_mask'    => 1,
            'miss_types_mask' => 0,
            'aura'            => false,
            'debuff'          => false,
            'cast_time'       => 0,
            'duration'        => 0,
            'selectable'      => false,
            'hidden_on_map'   => false,
            'fetched_data_at' => Carbon::now(),
        ], $overrides));
    }

    private function createTestNpc(int $npcId = self::NPC_ID): Npc
    {
        return Npc::create([
            'id'                => $npcId,
            'classification_id' => 1,
            'npc_type_id'       => 1,
            'npc_class_id'      => 1,
            'display_id'        => null,
            'name'              => 'Test NPC',
            'aggressiveness'    => NpcAggressiveness::Aggressive,
            'dangerous'         => 0,
            'truesight'         => 0,
        ]);
    }

    /**
     * @return list<int>
     */
    private static function allTestSpellIds(): array
    {
        return [self::SPELL_ID, self::SECOND_SPELL_ID, self::THIRD_SPELL_ID];
    }

    private function debuffEventForSpell(int $spellId): BaseEvent
    {
        return $this->parsedEvent(str_replace(
            sprintf('%d,"TestSpell"', self::SPELL_ID),
            sprintf('%d,"TestSpell"', $spellId),
            self::RAW_DEBUFF_EVENT,
        ));
    }

    /**
     * @param  callable(): void $callback
     * @return list<string>
     */
    private function captureSpellsTableQueries(callable $callback): array
    {
        $queries = [];
        DB::listen(function (QueryExecuted $query) use (&$queries): void {
            if (str_contains($query->sql, '`spells`')) {
                $queries[] = $query->sql;
            }
        });

        $callback();

        return $queries;
    }

    private function makeExtractor(): SpellDataExtractor
    {
        return new SpellDataExtractor(app(SpellDataFactsPersister::class));
    }

    /**
     * Runs the callback once, right after the first query that reads spells by id, as another worker would.
     *
     * @param callable(): mixed $callback
     */
    private function onFirstSpellLookup(callable $callback): void
    {
        $ran = false;
        DB::listen(static function (QueryExecuted $query) use (&$ran, $callback): void {
            if (!$ran && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from `spells` where `id` in')) {
                $ran = true;
                $callback();
            }
        });
    }

    private function parsedEvent(string $rawEvent): BaseEvent
    {
        $baseEvent = new CombatLogEntry($rawEvent)->parseEvent([], CombatLogVersion::RETAIL_11_0_5);
        self::assertNotNull($baseEvent);

        return $baseEvent;
    }

    /**
     * Runs the full extract lifecycle: beforeExtract → extractData (one or more events) → afterExtract.
     *
     * @param BaseEvent[] $events
     */
    private function runExtract(SpellDataExtractor $extractor, array $events, string $combatLogPath = self::COMBAT_LOG_PATH): void
    {
        $extractor->beforeExtract($this->result, $combatLogPath);
        foreach ($events as $event) {
            $extractor->extractData($this->result, $this->currentDungeon, $event);
        }
        $extractor->afterExtract($this->result, $combatLogPath);
    }

    #[Test]
    public function extractData_givenAnUnknownSpell_createsItWithTheHexPrefixSchool(): void
    {
        // Arrange - the spell does not exist yet, so the collector creates it from the event alone
        $this->createTestNpc();
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT)]);

        // Assert - 0x20 is 32, not the 0 a plain (int) cast produces
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Shadow->value,
        ]);

        // Assert - the creation is auditable from the activity feed
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'        => self::SPELL_ID,
            'event_type'      => CombatLogSpellEventType::SpellCreated->value,
            'combat_log_path' => self::COMBAT_LOG_PATH,
        ], 'combatlog');
        $this->assertSame(1, $this->result->toArray()['createdSpells']);
    }

    #[Test]
    public function extractData_givenAnNpcBuffedByABlockedSpell_doesNotAssignTheSpell(): void
    {
        // Arrange - the toy's aura lands on the NPC, which then reads as the NPC buffing itself
        $this->createTestNpc();
        $blockedSpellId = KnownSpell::MeerahsJukebox->value;
        $rawEvent       = str_replace(
            sprintf('%d,"TestSpell"', self::SPELL_ID),
            sprintf('%d,"Meerah\'s Jukebox"', $blockedSpellId),
            self::RAW_BUFF_EVENT,
        );

        DB::beginTransaction();
        DB::connection('combatlog')->beginTransaction();

        try {
            $extractor = $this->makeExtractor();

            // Act
            $this->runExtract($extractor, [$this->parsedEvent($rawEvent)]);

            // Assert
            $this->assertFalse(NpcSpell::where('npc_id', self::NPC_ID)->where('spell_id', $blockedSpellId)->exists());
            $this->assertFalse(CombatLogNpcEvent::where('npc_id', self::NPC_ID)->where('model_id', $blockedSpellId)->exists());
            $this->assertFalse(CombatLogSpellPropertyObservation::where('spell_id', $blockedSpellId)->where('combat_log_path', self::COMBAT_LOG_PATH)->exists());
            $this->assertSame(0, $this->result->toArray()['createdNpcSpells']);
        } finally {
            DB::rollBack();
            DB::connection('combatlog')->rollBack();
        }
    }

    #[Test]
    public function extractData_givenAPlayerInterruptingABlockedSpell_recordsNoInterruptObservation(): void
    {
        // Arrange
        $this->createTestNpc();
        $blockedSpellId = KnownSpell::MeerahsJukebox->value;
        $rawEvent       = str_replace(
            sprintf('%d,"TestSpell"', self::SPELL_ID),
            sprintf('%d,"Meerah\'s Jukebox"', $blockedSpellId),
            self::RAW_INTERRUPT_EVENT,
        );

        DB::beginTransaction();
        DB::connection('combatlog')->beginTransaction();

        try {
            $extractor = $this->makeExtractor();

            // Act
            $this->runExtract($extractor, [$this->parsedEvent($rawEvent)]);

            // Assert
            $this->assertFalse(CombatLogSpellPropertyObservation::where('spell_id', $blockedSpellId)->where('combat_log_path', self::COMBAT_LOG_PATH)->exists());
        } finally {
            DB::rollBack();
            DB::connection('combatlog')->rollBack();
        }
    }

    #[Test]
    public function extractData_givenASummonedNpcCastingABuff_ignoresTheSpell(): void
    {
        // Arrange - another creature summoned NPC_ID earlier in the log
        $this->createTestNpc();
        $extractor   = $this->makeExtractor();
        $summonEvent = $this->parsedEvent('8/2/2024 16:24:17.477-4  SPELL_SUMMON,Creature-0-2085-2290-22744-76149-000000000,"Summoner",0xa48,0x0,Creature-0-2085-2290-22744-999601-000000000,"TestNpc",0xa48,0x0,999603,"Summon TestNpc",0x1');

        // Act
        $this->runExtract($extractor, [$summonEvent, $this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT)]);

        // Assert
        $this->assertDatabaseMissing('spells', ['id' => self::SPELL_ID]);
        $this->assertSame(0, $this->result->toArray()['createdSpells']);
    }

    #[Test]
    public function extractData_givenAnNpcDebuffingAnotherNpc_ignoresTheSpell(): void
    {
        // Arrange - player abilities make NPCs debuff one another (Blinding Sleet); that is not the NPC's own spell
        $this->createTestNpc();
        $extractor = $this->makeExtractor();
        $rawEvent  = str_replace(',BUFF', ',DEBUFF', self::RAW_SHADOW_BUFF_EVENT);

        // Act
        $this->runExtract($extractor, [$this->parsedEvent($rawEvent)]);

        // Assert
        $this->assertDatabaseMissing('spells', ['id' => self::SPELL_ID]);
        $this->assertSame(0, $this->result->toArray()['createdSpells']);
    }

    #[Test]
    public function extractData_givenAnNpcBreakingAPlayerAura_ignoresTheBrokenSpell(): void
    {
        // Arrange - the NPC broke the player out of the aura, it did not cast it
        $this->createTestNpc();
        $extractor = $this->makeExtractor();
        $rawEvent  = '8/2/2024 16:24:18.477-4  SPELL_AURA_BROKEN_SPELL,Creature-0-2085-2290-22744-999601-000000000,"TestNpc",0xa48,0x0,Player-1084-0B48C032,"TestPlayer",0x512,0x0,999602,"TestSpell",0x1,457129,"Deathstalker\'s Mark",1,DEBUFF';

        // Act
        $this->runExtract($extractor, [$this->parsedEvent($rawEvent)]);

        // Assert
        $this->assertDatabaseMissing('spells', ['id' => self::SPELL_ID]);
        $this->assertSame(0, $this->result->toArray()['createdSpells']);
    }

    #[Test]
    public function extractData_givenAPetCastingABuff_ignoresTheSpell(): void
    {
        // Arrange - same npc id, but logged as a pet rather than a creature
        $this->createTestNpc();
        $extractor = $this->makeExtractor();
        $rawEvent  = str_replace(
            'SPELL_AURA_APPLIED,Creature-0-2085-2290-22744-999601-000000000',
            'SPELL_AURA_APPLIED,Pet-0-2085-2290-22744-999601-000000000',
            self::RAW_SHADOW_BUFF_EVENT,
        );

        // Act
        $this->runExtract($extractor, [$this->parsedEvent($rawEvent)]);

        // Assert
        $this->assertDatabaseMissing('spells', ['id' => self::SPELL_ID]);
        $this->assertSame(0, $this->result->toArray()['createdSpells']);
    }

    #[Test]
    public function extractData_givenASpellCreatedAfterTheCatalogWasBuilt_findsItInsteadOfCreatingADuplicate(): void
    {
        // Arrange - the extractor exists before the spell does, as in a long-lived worker whose job another worker's
        // write overtakes
        $this->createTestNpc();
        $extractor = $this->makeExtractor();
        $this->createTestSpell(['schools_mask' => 0]);

        // Act - a blind create here would die on a duplicate primary key
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT)]);

        // Assert - the existing-spell path ran: the school got repaired, and no SpellCreated event was written
        $this->assertSame(1, SpellModel::where('id', self::SPELL_ID)->count());
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Shadow->value,
        ]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::SpellCreated->value,
        ], 'combatlog');
    }

    #[Test]
    public function afterExtract_givenAnotherWorkerInsertedTheSameSpellBetweenTheLookupAndTheInsert_fallsBackToTheExistingSpellPathInsteadOfThrowing(): void
    {
        // Arrange - another worker's insert lands right after this worker's existence check; a blind create
        // dies on a duplicate primary key
        $this->createTestNpc();
        $extractor = $this->makeExtractor();
        $this->onFirstSpellLookup(fn() => $this->createTestSpell(['schools_mask' => 0, 'aura' => true]));

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT)]);

        // Assert - the existing-spell path ran instead of throwing: the school got repaired, still only one row,
        // and no SpellCreated event was written since this worker did not actually create it
        $this->assertSame(1, SpellModel::where('id', self::SPELL_ID)->count());
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Shadow->value,
        ]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::SpellCreated->value,
        ], 'combatlog');
        $this->assertSame(0, $this->result->toArray()['createdSpells']);
        $this->assertSame(1, $this->result->toArray()['updatedSpells']);
    }

    #[Test]
    public function afterExtract_givenAnotherWorkerRecordedTheSchoolBetweenTheLookupAndTheRepair_keepsTheirSchool(): void
    {
        // Arrange - a school-less spell another worker repairs right after this worker read it
        $this->createTestSpell(['schools_mask' => 0, 'aura' => true]);
        $extractor = $this->makeExtractor();
        $this->onFirstSpellLookup(static fn() => SpellModel::query()->whereKey(self::SPELL_ID)->update(['schools_mask' => SpellSchool::Fire->value]));

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT)]);

        // Assert - the repair is conditional on the school still being missing, so it neither overwrites nor audits
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Fire->value,
        ]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::SchoolRecorded->value,
        ], 'combatlog');
        $this->assertSame(0, $this->result->toArray()['updatedSpells']);
    }

    #[Test]
    public function afterExtract_givenANewSpellFirstLoggedWithoutASchool_createsItThenRecordsTheSchoolALaterLineLogs(): void
    {
        // Arrange
        $this->createTestNpc();
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [
            $this->parsedEvent(str_replace('"TestSpell",0x20', '"TestSpell",0x0', self::RAW_SHADOW_BUFF_EVENT)),
            $this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT),
        ]);

        // Assert - the school is recorded on the spell created with none, and audited before its creation
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Shadow->value,
        ]);
        $this->assertSame(
            [CombatLogSpellEventType::SchoolRecorded->value, CombatLogSpellEventType::SpellCreated->value],
            CombatLogSpellEvent::on('combatlog')
                ->where('spell_id', self::SPELL_ID)
                ->whereIn('event_type', [CombatLogSpellEventType::SchoolRecorded->value, CombatLogSpellEventType::SpellCreated->value])
                ->orderBy('id')
                ->pluck('event_type')
                ->map(static fn($eventType) => $eventType instanceof CombatLogSpellEventType ? $eventType->value : $eventType)
                ->all(),
        );
        $this->assertSame(1, $this->result->toArray()['createdSpells']);
    }

    #[Test]
    public function afterExtract_givenABuiltSpellCatalog_keepsItCurrentWithTheSpellsItCreatedRepairedAndAssigned(): void
    {
        // Arrange - one spell to repair, one to assign a dungeon and one to create
        $this->createTestSpell(['schools_mask' => 0]);
        $this->createTestSpell(['id' => self::THIRD_SPELL_ID, 'category' => SpellCategory::Unknown->translationKey()]);
        $repository = new SpellRepositorySwoole();
        $catalog    = $repository->getAllKeyedWithSpellDungeons();
        $extractor  = new SpellDataExtractor(new SpellDataFactsPersister(
            app(SpellDataExtractorLoggingInterface::class),
            app(CombatLogActivityEventServiceInterface::class),
            $repository,
        ));

        // Act
        $this->runExtract($extractor, [
            $this->debuffEventForSpell(self::SPELL_ID),
            $this->debuffEventForSpell(self::SECOND_SPELL_ID),
            $this->debuffEventForSpell(self::THIRD_SPELL_ID),
        ]);

        // Assert - the counts still match the database, so the next job reuses the catalog instead of rebuilding it
        $this->assertSame($catalog, $repository->getAllKeyedWithSpellDungeons());
        $this->assertTrue($catalog->has(self::SECOND_SPELL_ID));
        $this->assertSame(SpellSchool::Physical->value, $catalog->get(self::SPELL_ID)?->schools_mask);
        $this->assertSame(
            [$this->currentDungeon->dungeon->id],
            $catalog->get(self::THIRD_SPELL_ID)?->spellDungeons->pluck('dungeon_id')->all(),
        );
    }

    #[Test]
    public function extractData_givenAKnownSpellWithoutASchool_repairsItsSchoolsMask(): void
    {
        // Arrange - a spell created from a combat log before #3845, so its school was lost
        $this->createTestSpell(['schools_mask' => 0]);
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT)]);

        // Assert
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Shadow->value,
        ]);

        // Assert - the repair is auditable from the activity feed, like every other spell mutation here
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'        => self::SPELL_ID,
            'event_type'      => CombatLogSpellEventType::SchoolRecorded->value,
            'combat_log_path' => self::COMBAT_LOG_PATH,
        ], 'combatlog');
    }

    #[Test]
    public function extractData_givenAnInterruptedSpellWithoutASchool_repairsItsSchoolsMask(): void
    {
        // Arrange - a spell that only ever reappears as the interrupted spell of a SPELL_INTERRUPT
        $this->createTestSpell(['schools_mask' => 0]);
        $this->createTestNpc();
        $extractor = $this->makeExtractor();

        // Act - RAW_INTERRUPT_EVENT carries extraSchool 32, decimal, as retail logs it
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_INTERRUPT_EVENT)]);

        // Assert
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Shadow->value,
        ]);
    }

    #[Test]
    public function extractData_givenAKnownSpellThatAlreadyHasASchool_leavesItAlone(): void
    {
        // Arrange - the database is authoritative once a school is known; a single event must not overwrite it
        $this->createTestSpell(['schools_mask' => SpellSchool::Fire->value]);
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_SHADOW_BUFF_EVENT)]);

        // Assert
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => SpellSchool::Fire->value,
        ]);
    }

    #[Test]
    public function extractData_givenAKnownSchoollessSpellAndASchoollessEvent_leavesItAlone(): void
    {
        // Arrange - a spell that genuinely has no school must not churn a write on every event
        $this->createTestSpell(['schools_mask' => 0]);

        $log = Mockery::mock(SpellDataExtractorLoggingInterface::class)->shouldIgnoreMissing();

        /** @var Mockery\Expectation $expectation */
        $expectation = $log->shouldReceive('ensureSpellExistsRepairedSchoolsMask');
        $expectation->never();

        $this->app->bind(SpellDataExtractorLoggingInterface::class, fn() => $log);

        $extractor = $this->makeExtractor();

        // Act - RAW_BUFF_EVENT is logged as 0x1, so use an explicitly school-less event
        $schoollessEvent = str_replace('"TestSpell",0x20', '"TestSpell",0x0', self::RAW_SHADOW_BUFF_EVENT);
        $this->runExtract($extractor, [$this->parsedEvent($schoollessEvent)]);

        // Assert
        $this->assertDatabaseHas('spells', [
            'id'           => self::SPELL_ID,
            'schools_mask' => 0,
        ]);
    }

    #[Test]
    public function afterExtract_givenNewSpellProperty_writesObservationAndUpdatesSpellAndCreatesEvent(): void
    {
        // Arrange
        $this->createTestSpell(['aura' => false]);
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_BUFF_EVENT)]);

        // Assert — observation row written to combatlog DB
        $this->assertDatabaseHas('combat_log_spell_property_observations', [
            'spell_id'        => self::SPELL_ID,
            'property'        => SpellProperty::Aura->value,
            'combat_log_path' => self::COMBAT_LOG_PATH,
        ], 'combatlog');

        // Assert — spell.aura updated to true
        $this->assertDatabaseHas('spells', [
            'id'   => self::SPELL_ID,
            'aura' => true,
        ]);

        // Assert — event row written for the property change
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyChanged->value,
            'property'   => SpellProperty::Aura->value,
        ], 'combatlog');

        $this->assertSame(1, $this->result->toArray()['updatedSpells']);
    }

    #[Test]
    public function afterExtract_givenNewSpellPropertyOnSpellWithoutHistoryAndGateEnabled_updatesSpellButCreatesNoEvent(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => true]);
        $this->createTestSpell(['aura' => false]);
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_BUFF_EVENT)]);

        // Assert
        $this->assertDatabaseHas('spells', [
            'id'   => self::SPELL_ID,
            'aura' => true,
        ]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyChanged->value,
        ], 'combatlog');
    }

    #[Test]
    public function afterExtract_givenNewSpellPropertyOnSpellWithHistoryAndGateEnabled_createsEventWithEvidence(): void
    {
        // Arrange - seen with another property on the 7 days before today
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => true]);
        $this->createTestSpell(['aura' => false]);
        foreach (range(1, 7) as $daysAgo) {
            CombatLogSpellPropertyObservation::create([
                'spell_id'        => self::SPELL_ID,
                'property'        => SpellProperty::Debuff,
                'observed_on'     => Carbon::today()->subDays($daysAgo)->toDateString(),
                'combat_log_path' => self::COMBAT_LOG_PATH,
            ]);
        }
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_BUFF_EVENT)]);

        // Assert - today's own observation is not history, so the aura is new to the spell
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'     => self::SPELL_ID,
            'event_type'   => CombatLogSpellEventType::PropertyChanged->value,
            'property'     => SpellProperty::Aura->value,
            'fact_days'    => 0,
            'subject_days' => 7,
        ], 'combatlog');
    }

    #[Test]
    public function afterExtract_givenAlreadyKnownSpellProperty_writesObservationOnlyNoEvent(): void
    {
        // Arrange
        $this->createTestSpell(['aura' => true]);
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_BUFF_EVENT)]);

        // Assert — observation still written (keeps rolling window alive)
        $this->assertDatabaseHas('combat_log_spell_property_observations', [
            'spell_id' => self::SPELL_ID,
            'property' => SpellProperty::Aura->value,
        ], 'combatlog');

        // Assert — no PropertyChanged event since property was already set
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyChanged->value,
        ], 'combatlog');

        $this->assertSame(0, $this->result->toArray()['updatedSpells']);
    }

    #[Test]
    public function afterExtract_givenAnotherWorkerRecordedThePropertyAfterTheCatalogWasBuilt_doesNotEmitASecondEvent(): void
    {
        // Arrange - two ingest processes, both set up while the property was still unset, exactly as concurrent
        // workers are during an ingest burst
        $this->createTestSpell(['aura' => false]);
        $workerA = $this->makeExtractor();
        $workerB = $this->makeExtractor();

        // Act - both observe the same aura, each from its own combat log
        $this->runExtract($workerA, [$this->parsedEvent(self::RAW_BUFF_EVENT)], '/tmp/worker-a.log');
        $this->runExtract($workerB, [$this->parsedEvent(self::RAW_BUFF_EVENT)], '/tmp/worker-b.log');

        // Assert - the property was recorded, but only the worker that actually flipped it wrote an event (#4199)
        $this->assertDatabaseHas('spells', [
            'id'   => self::SPELL_ID,
            'aura' => true,
        ]);
        $this->assertSame(1, CombatLogSpellEvent::on('combatlog')
            ->where('spell_id', self::SPELL_ID)
            ->where('event_type', CombatLogSpellEventType::PropertyChanged->value)
            ->where('property', SpellProperty::Aura->value)
            ->count());
    }

    #[Test]
    public function afterExtract_givenASpellWhoseNullableDebuffColumnIsNull_recordsItAndEmitsExactlyOneEvent(): void
    {
        // Arrange - `debuff` is the one property column that is nullable, and is NULL rather than 0 on most live
        // rows, so the conditional write has to match NULL as well as false
        $this->createTestSpell(['debuff' => null]);
        $workerA = $this->makeExtractor();
        $workerB = $this->makeExtractor();

        // Act
        $this->runExtract($workerA, [$this->parsedEvent(self::RAW_DEBUFF_EVENT)], '/tmp/worker-a.log');
        $this->runExtract($workerB, [$this->parsedEvent(self::RAW_DEBUFF_EVENT)], '/tmp/worker-b.log');

        // Assert
        $this->assertDatabaseHas('spells', [
            'id'     => self::SPELL_ID,
            'debuff' => true,
        ]);
        $this->assertSame(1, CombatLogSpellEvent::on('combatlog')
            ->where('spell_id', self::SPELL_ID)
            ->where('event_type', CombatLogSpellEventType::PropertyChanged->value)
            ->where('property', SpellProperty::Debuff->value)
            ->count());
    }

    #[Test]
    public function afterExtract_givenDebuffsTheDatabaseAlreadyHolds_issuesNoSpellUpdates(): void
    {
        // Arrange
        foreach (self::allTestSpellIds() as $spellId) {
            $this->createTestSpell(['id' => $spellId, 'debuff' => true]);
        }
        $extractor = $this->makeExtractor();
        $events    = array_map(fn(int $spellId) => $this->debuffEventForSpell($spellId), self::allTestSpellIds());

        // Act
        $queries = $this->captureSpellsTableQueries(fn() => $this->runExtract($extractor, $events));

        // Assert - one batched read of the current values, and no per-spell conditional write
        $updates = array_filter($queries, static fn(string $sql) => str_starts_with($sql, 'update `spells`'));
        $reads   = array_filter($queries, static fn(string $sql) => str_starts_with($sql, 'select `id`, `debuff` from `spells`'));
        $this->assertCount(0, $updates);
        $this->assertCount(1, $reads);
        $this->assertSame(3, CombatLogSpellPropertyObservation::whereIn('spell_id', self::allTestSpellIds())
            ->where('property', SpellProperty::Debuff->value)
            ->count());
        $this->assertSame(0, $this->result->toArray()['updatedSpells']);
    }

    #[Test]
    public function afterExtract_givenDebuffsThatAreFalseNullAndRecordedByAnotherWorker_recordsOnlyTheFalseAndNullOnes(): void
    {
        // Arrange - the extractor is set up while all three are unset; another worker then records the third one
        $this->createTestSpell(['id' => self::SPELL_ID, 'debuff' => false]);
        $this->createTestSpell(['id' => self::SECOND_SPELL_ID, 'debuff' => null]);
        $this->createTestSpell(['id' => self::THIRD_SPELL_ID, 'debuff' => false]);
        $extractor = $this->makeExtractor();
        SpellModel::query()->whereKey(self::THIRD_SPELL_ID)->update(['debuff' => true]);
        $events = array_map(fn(int $spellId) => $this->debuffEventForSpell($spellId), self::allTestSpellIds());

        // Act
        $queries = $this->captureSpellsTableQueries(fn() => $this->runExtract($extractor, $events));

        // Assert
        $updates = array_filter($queries, static fn(string $sql) => str_starts_with($sql, 'update `spells` set `debuff`'));
        $this->assertCount(2, $updates);
        $this->assertSame(2, $this->result->toArray()['updatedSpells']);
        foreach (self::allTestSpellIds() as $spellId) {
            $this->assertDatabaseHas('spells', [
                'id'     => $spellId,
                'debuff' => true,
            ]);
        }
        $this->assertSame(
            [self::SPELL_ID, self::SECOND_SPELL_ID],
            CombatLogSpellEvent::on('combatlog')
                ->whereIn('spell_id', self::allTestSpellIds())
                ->where('event_type', CombatLogSpellEventType::PropertyChanged->value)
                ->where('property', SpellProperty::Debuff->value)
                ->orderBy('spell_id')
                ->pluck('spell_id')
                ->all(),
        );
    }

    #[Test]
    public function afterExtract_givenAnotherWorkerRecordedAMaskPropertyAfterTheCatalogWasBuilt_doesNotEmitASecondEvent(): void
    {
        // Arrange - the miss/counter/bypass properties live in a bitmask column instead of a boolean one, so they
        // take a different conditional-write path than aura/debuff and need their own regression cover
        $this->createTestSpell(['miss_types_mask' => 0]);
        $workerA = $this->makeExtractor();
        $workerB = $this->makeExtractor();

        // Act
        $this->runExtract($workerA, [$this->parsedEvent(self::RAW_INTERRUPT_EVENT)], '/tmp/worker-a.log');
        $this->runExtract($workerB, [$this->parsedEvent(self::RAW_INTERRUPT_EVENT)], '/tmp/worker-b.log');

        // Assert - the bit was set once, and only the worker that set it wrote an event (#4199)
        $this->assertDatabaseHas('spells', [
            'id'              => self::SPELL_ID,
            'miss_types_mask' => SpellMissType::Interrupt->value,
        ]);
        $this->assertSame(1, CombatLogSpellEvent::on('combatlog')
            ->where('spell_id', self::SPELL_ID)
            ->where('event_type', CombatLogSpellEventType::PropertyChanged->value)
            ->where('property', SpellProperty::MissInterrupt->value)
            ->count());
    }

    #[Test]
    public function afterExtract_givenNewNpcSpellAssignment_createsNpcSpellAndEvent(): void
    {
        // Arrange — spell with 'unknown' category so assignSpellToNpc runs, aura=true so no PropertyChanged noise
        $this->createTestSpell([
            'category' => SpellCategory::Unknown->translationKey(),
            'aura'     => true,
        ]);
        $this->createTestNpc();
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_BUFF_EVENT)]);

        // Assert — NpcSpell created
        $this->assertDatabaseHas('npc_spells', [
            'npc_id'   => self::NPC_ID,
            'spell_id' => self::SPELL_ID,
        ]);

        // Assert — CombatLogNpcEvent written for the new assignment
        $this->assertDatabaseHas('combat_log_npc_events', [
            'npc_id'      => self::NPC_ID,
            'event_type'  => CombatLogNpcEventType::SpellAssigned->value,
            'model_class' => SpellModel::class,
            'model_id'    => self::SPELL_ID,
        ], 'combatlog');

        $this->assertSame(1, $this->result->toArray()['createdNpcSpells']);

        // Assert - #4327: both SpellDungeonAssignmentCollector and NpcSpellAssignmentCollector assign this
        // spell to the same dungeon for this one event; that must still leave exactly one row
        $this->assertSame(
            1,
            SpellDungeon::where('spell_id', self::SPELL_ID)->where('dungeon_id', $this->currentDungeon->dungeon->id)->count(),
        );
    }

    #[Test]
    public function afterExtract_givenSpellsCastByTwoNpcs_loadsBothNpcsInOneQueryAndAssignsTheSpellToEach(): void
    {
        // Arrange
        $this->createTestSpell([
            'category' => SpellCategory::Unknown->translationKey(),
            'aura'     => true,
        ]);
        $this->createTestNpc();
        $this->createTestNpc(self::OTHER_NPC_ID);
        $extractor     = $this->makeExtractor();
        $npcQueryCount = 0;
        DB::listen(function (QueryExecuted $query) use (&$npcQueryCount): void {
            if (str_contains($query->sql, 'from `npcs`')) {
                $npcQueryCount++;
            }
        });

        // Act
        $this->runExtract($extractor, [
            $this->parsedEvent(self::RAW_BUFF_EVENT),
            $this->parsedEvent(str_replace('-999601-', sprintf('-%d-', self::OTHER_NPC_ID), self::RAW_BUFF_EVENT)),
            $this->parsedEvent(self::RAW_BUFF_EVENT),
        ]);

        // Assert
        $this->assertSame(1, $npcQueryCount);
        $this->assertSame(2, $this->result->toArray()['createdNpcSpells']);
        $this->assertSame(1, NpcSpell::where('npc_id', self::NPC_ID)->where('spell_id', self::SPELL_ID)->count());
        $this->assertSame(1, NpcSpell::where('npc_id', self::OTHER_NPC_ID)->where('spell_id', self::SPELL_ID)->count());
    }

    #[Test]
    public function afterExtract_givenASpellCastByAnUnknownNpc_assignsNothingAndLogsTheMissingNpc(): void
    {
        // Arrange - no Npc row for NPC_ID
        $this->createTestSpell([
            'category' => SpellCategory::Unknown->translationKey(),
            'aura'     => true,
        ]);
        $log = Mockery::mock(SpellDataExtractorLoggingInterface::class)->shouldIgnoreMissing();
        /** @var Mockery\Expectation $expectation */
        $expectation = $log->shouldReceive('extractDataSpellNpcNull');
        $expectation->once()->with(self::NPC_ID);
        $this->app->bind(SpellDataExtractorLoggingInterface::class, fn() => $log);
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_BUFF_EVENT)]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcSpells']);
        $this->assertSame(0, NpcSpell::where('spell_id', self::SPELL_ID)->count());
    }

    #[Test]
    public function afterExtract_givenASpellWithAKnownCategory_doesNotAssignItToTheNpc(): void
    {
        // Arrange - a categorised spell (a player class, general) is not proof the NPC casts it
        $this->createTestSpell([
            'category' => SpellCategory::General->translationKey(),
            'aura'     => true,
        ]);
        $this->createTestNpc();
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_BUFF_EVENT)]);

        // Assert
        $this->assertDatabaseMissing('npc_spells', ['npc_id' => self::NPC_ID]);
        $this->assertDatabaseMissing('combat_log_npc_events', ['npc_id' => self::NPC_ID], 'combatlog');
        $this->assertSame(0, $this->result->toArray()['createdNpcSpells']);
    }

    #[Test]
    public function collect_givenAnotherWorkerAssignedTheSpellToTheDungeonAfterTheCatalogWasBuilt_doesNotCreateADuplicateRow(): void
    {
        // Arrange - two ingest processes, both set up while neither knew about the other's dungeon assignment,
        // exactly as concurrent workers are
        $this->createTestSpell([
            'category' => SpellCategory::Unknown->translationKey(),
            'aura'     => true,
        ]);
        $this->createTestNpc();
        $workerA = $this->makeExtractor();
        $workerB = $this->makeExtractor();

        // Act - workerA's run commits the assignment before workerB's run inserts the same pair
        $this->runExtract($workerA, [$this->parsedEvent(self::RAW_BUFF_EVENT)], '/tmp/worker-a.log');
        $this->runExtract($workerB, [$this->parsedEvent(self::RAW_BUFF_EVENT)], '/tmp/worker-b.log');

        // Assert - still exactly one row for the pair, no duplicate-key exception surfaced
        $this->assertSame(
            1,
            SpellDungeon::where('spell_id', self::SPELL_ID)->where('dungeon_id', $this->currentDungeon->dungeon->id)->count(),
        );
    }

    #[Test]
    public function afterExtract_givenInterruptEvent_writesObservationAndSetsInterruptProperty(): void
    {
        // Arrange — interrupted spell already exists with no miss_types_mask bits set
        $this->createTestSpell(['miss_types_mask' => 0]);
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_INTERRUPT_EVENT)]);

        // Assert — observation row written to combatlog DB
        $this->assertDatabaseHas('combat_log_spell_property_observations', [
            'spell_id'        => self::SPELL_ID,
            'property'        => SpellProperty::MissInterrupt->value,
            'combat_log_path' => self::COMBAT_LOG_PATH,
        ], 'combatlog');

        // Assert — miss_types_mask bit 1024 set on the spell
        $this->assertDatabaseHas('spells', [
            'id'              => self::SPELL_ID,
            'miss_types_mask' => 1024,
        ]);

        // Assert — PropertyChanged event written
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyChanged->value,
            'property'   => SpellProperty::MissInterrupt->value,
        ], 'combatlog');

        $this->assertSame(1, $this->result->toArray()['updatedSpells']);
    }

    #[Test]
    public function afterExtract_givenInterruptEventForNewSpell_createsSpellThenSetsInterruptProperty(): void
    {
        // Arrange — spell does not exist yet
        $extractor = $this->makeExtractor();

        // Act
        $this->runExtract($extractor, [$this->parsedEvent(self::RAW_INTERRUPT_EVENT)]);

        // Assert — spell was created
        $this->assertDatabaseHas('spells', [
            'id' => self::SPELL_ID,
        ]);

        // Assert — observation row written
        $this->assertDatabaseHas('combat_log_spell_property_observations', [
            'spell_id' => self::SPELL_ID,
            'property' => SpellProperty::MissInterrupt->value,
        ], 'combatlog');

        // Assert — miss_types_mask bit 1024 set
        $this->assertDatabaseHas('spells', [
            'id'              => self::SPELL_ID,
            'miss_types_mask' => 1024,
        ]);

        $this->assertSame(1, $this->result->toArray()['createdSpells']);
        $this->assertSame(1, $this->result->toArray()['updatedSpells']);
    }

    #[Test]
    public function afterExtract_givenMultipleDistinctPropertiesInOneBatch_writesAllObservationRows(): void
    {
        // Arrange — spell not yet known; both rows land in the same afterExtract upsert batch. Regression
        // check for #4086: the batch is now sorted by its unique key before upserting to keep concurrent
        // jobs' lock order deterministic, which must not drop or corrupt any row in the batch
        $extractor = $this->makeExtractor();

        // Act — two distinct properties (Aura, MissInterrupt) for the same spell in one batch
        $this->runExtract($extractor, [
            $this->parsedEvent(self::RAW_INTERRUPT_EVENT),
            $this->parsedEvent(self::RAW_BUFF_EVENT),
        ]);

        // Assert — both rows present
        $this->assertDatabaseHas('combat_log_spell_property_observations', [
            'spell_id' => self::SPELL_ID,
            'property' => SpellProperty::MissInterrupt->value,
        ], 'combatlog');
        $this->assertDatabaseHas('combat_log_spell_property_observations', [
            'spell_id' => self::SPELL_ID,
            'property' => SpellProperty::Aura->value,
        ], 'combatlog');
        $this->assertSame(
            2,
            CombatLogSpellPropertyObservation::where('spell_id', self::SPELL_ID)->count(),
        );
    }

    #[Test]
    public function afterExtract_givenMultipleObservationsForSameProperty_writesOneObservationRow(): void
    {
        // Arrange
        $this->createTestSpell(['aura' => false]);
        $extractor   = $this->makeExtractor();
        $parsedEvent = $this->parsedEvent(self::RAW_BUFF_EVENT);

        // Act — same event seen 5 times in one log
        $this->runExtract($extractor, [$parsedEvent, $parsedEvent, $parsedEvent, $parsedEvent, $parsedEvent]);

        // Assert — only one observation row for today
        $this->assertSame(
            1,
            CombatLogSpellPropertyObservation::where('spell_id', self::SPELL_ID)
                ->where('property', SpellProperty::Aura->value)
                ->count(),
        );
    }
}
