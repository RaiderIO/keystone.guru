<?php

namespace Tests\Feature\App\Service\CombatLog\DataExtractors;

use App\Logic\CombatLog\BaseEvent;
use App\Logic\CombatLog\CombatLogEntry;
use App\Logic\CombatLog\CombatLogVersion;
use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcClassification;
use App\Models\Spell\Spell;
use App\Repositories\Swoole\SpellRepositorySwoole;
use App\Service\CombatLog\DataExtractors\Logging\NpcCharacteristicDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\NpcCharacteristicDataExtractor;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('NpcCharacteristicDataExtractor')]
final class NpcCharacteristicDataExtractorTest extends PublicTestCase
{
    private const int    NPC_ID   = 9995011;
    private const int    SPELL_ID = 118; // Polymorph → CHARACTERISTIC_POLYMORPH

    /**
     * Infected Wounds: curated as a slow, but its aura effects are the snare *and* Rake's damage
     * amplifier, so the amplifier alone applies the aura on a snare-immune boss.
     */
    private const int RIDER_AURA_SPELL_ID = 58180;

    /** Thunderstorm: curated as a knock, its daze is the only aura it logs. */
    private const int KNOCK_SPELL_ID     = 51490;
    private const string RAW_EVENT       = '8/2/2024 16:24:18.477-4  SPELL_AURA_APPLIED,Player-4184-005B8B04,"TestPlayer",0x512,0x0,Creature-0-2085-2290-22744-9995011-00012D4051,"TestNpc",0xa48,0x0,118,"Polymorph",0x40,DEBUFF';
    private const string COMBAT_LOG_PATH = '/tmp/test.log';

    private NpcCharacteristicDataExtractor $extractor;

    private ExtractedDataResult $result;

    private DataExtractionCurrentDungeon $currentDungeon;

    private ?int $originalSpellCharacteristicId = null;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // These cases pin the pipeline itself; the density gate on its events is CombatLogActivityEventServiceTest's
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $this->app->bind(
            NpcCharacteristicDataExtractorLoggingInterface::class,
            fn() => Mockery::mock(NpcCharacteristicDataExtractorLoggingInterface::class)->shouldIgnoreMissing(),
        );

        // Ensure spell 118 has characteristic_id set before the extractor loads its cache
        $this->originalSpellCharacteristicId = Spell::query()->whereKey(self::SPELL_ID)->value('characteristic_id');
        Spell::where('id', self::SPELL_ID)->update(['characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH]]);

        // A fresh (non-app-bound) repository per test - the process-persistent app instance would serve a
        // catalog memoized before the characteristic update above
        $this->extractor = new NpcCharacteristicDataExtractor(new SpellRepositorySwoole());
        $this->result    = new ExtractedDataResult();

        $dungeon              = Dungeon::firstOrFail();
        $this->currentDungeon = new DataExtractionCurrentDungeon($dungeon);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            NpcCharacteristic::where('npc_id', self::NPC_ID)->delete();
            Npc::where('id', self::NPC_ID)->delete();
            Spell::where('id', self::SPELL_ID)->update(['characteristic_id' => $this->originalSpellCharacteristicId]);
            CombatLogNpcCharacteristicObservation::where('npc_id', self::NPC_ID)->delete();
            CombatLogNpcEvent::where('npc_id', self::NPC_ID)->delete();
        } finally {
            parent::tearDown();
        }
    }

    private function createTestNpc(
        string $classificationKey = NpcClassification::NPC_CLASSIFICATION_NORMAL,
        int    $npcId = self::NPC_ID,
    ): Npc {
        return Npc::create([
            'id'                => $npcId,
            'classification_id' => NpcClassification::ALL[$classificationKey],
            'npc_type_id'       => 1,
            'npc_class_id'      => 1,
            'display_id'        => null,
            'name'              => 'Test NPC',
            'aggressiveness'    => NpcAggressiveness::Aggressive,
            'dangerous'         => 0,
            'truesight'         => 0,
        ]);
    }

    private function parsedEvent(): BaseEvent
    {
        $baseEvent = new CombatLogEntry(self::RAW_EVENT)->parseEvent([], CombatLogVersion::RETAIL_11_0_5);
        self::assertNotNull($baseEvent);

        return $baseEvent;
    }

    private function parsedEventForSpell(int $spellId, string $spellName): BaseEvent
    {
        $rawEvent = str_replace(
            sprintf(',%d,"Polymorph",', self::SPELL_ID),
            sprintf(',%d,"%s",', $spellId, $spellName),
            self::RAW_EVENT,
        );

        $baseEvent = new CombatLogEntry($rawEvent)->parseEvent([], CombatLogVersion::RETAIL_11_0_5);
        self::assertNotNull($baseEvent);

        return $baseEvent;
    }

    /**
     * Runs the full extract lifecycle: beforeExtract → extractData (one or more events) → afterExtract.
     *
     * @param BaseEvent[] $events
     */
    private function runExtract(array $events, string $combatLogPath = self::COMBAT_LOG_PATH): void
    {
        $this->extractor->beforeExtract($this->result, $combatLogPath);
        foreach ($events as $event) {
            $this->extractor->extractData($this->result, $this->currentDungeon, $event);
        }
        $this->extractor->afterExtract($this->result, $combatLogPath);
    }

    #[Test]
    public function extractData_givenMappedSpellAuraAppliedToCreature_createsNpcCharacteristic(): void
    {
        // Arrange
        $this->createTestNpc();

        // Act
        $this->runExtract([$this->parsedEvent()]);

        // Assert
        $this->assertSame(1, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertDatabaseHas('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
        ]);
    }

    #[Test]
    public function extractData_givenMappedSpellAppliedTwice_createsOnlyOneNpcCharacteristic(): void
    {
        // Arrange - the database's unique pair hides a second queued insert, so count the assignments themselves
        $this->createTestNpc();
        $parsedEvent = $this->parsedEvent();

        $assignedCount = 0;
        $log           = Mockery::mock(NpcCharacteristicDataExtractorLoggingInterface::class)->shouldIgnoreMissing();
        /** @var Mockery\Expectation $expectation */
        $expectation = $log->shouldReceive('extractDataAssignedCharacteristicToNpc');
        $expectation->andReturnUsing(static function () use (&$assignedCount): void {
            $assignedCount++;
        });
        $this->app->bind(NpcCharacteristicDataExtractorLoggingInterface::class, fn() => $log);
        $this->extractor = new NpcCharacteristicDataExtractor(new SpellRepositorySwoole());

        // Act
        $this->runExtract([$parsedEvent, $parsedEvent]);

        // Assert
        $this->assertSame(1, $assignedCount);
        $this->assertSame(1, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertSame(
            1,
            NpcCharacteristic::where('npc_id', self::NPC_ID)
                ->where('characteristic_id', Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH])
                ->count(),
        );
    }

    #[Test]
    public function extractData_givenNpcAlreadyHasCharacteristic_doesNotCreateDuplicate(): void
    {
        // Arrange
        $this->createTestNpc();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
        ]);

        // Act
        $this->runExtract([$this->parsedEvent()]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertSame(
            1,
            NpcCharacteristic::where('npc_id', self::NPC_ID)
                ->where('characteristic_id', Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH])
                ->count(),
        );
    }

    #[Test]
    public function extractData_givenARiderAuraSpellAppliedToCreature_doesNotCreateNpcCharacteristic(): void
    {
        // Arrange
        $this->createTestNpc();
        $parsedEvent = $this->parsedEventForSpell(self::RIDER_AURA_SPELL_ID, 'Infected Wounds');

        // Act
        $this->runExtract([$parsedEvent]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertDatabaseMissing('npc_characteristics', ['npc_id' => self::NPC_ID]);
        $this->assertDatabaseMissing('combat_log_npc_characteristic_observations', [
            'npc_id' => self::NPC_ID,
        ], 'combatlog');
    }

    #[Test]
    public function extractData_givenAKnockSpellAppliedToTrash_createsNpcCharacteristic(): void
    {
        // Arrange
        $this->createTestNpc(NpcClassification::NPC_CLASSIFICATION_ELITE);
        $parsedEvent = $this->parsedEventForSpell(self::KNOCK_SPELL_ID, 'Thunderstorm');

        // Act
        $this->runExtract([$parsedEvent]);

        // Assert
        $this->assertSame(1, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertDatabaseHas('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_KNOCK],
        ]);
    }

    #[Test]
    public function extractData_givenAKnockSpellAppliedToABoss_doesNotCreateNpcCharacteristic(): void
    {
        // Arrange
        $this->createTestNpc(NpcClassification::NPC_CLASSIFICATION_BOSS);
        $parsedEvent = $this->parsedEventForSpell(self::KNOCK_SPELL_ID, 'Thunderstorm');

        // Act
        $this->runExtract([$parsedEvent]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertDatabaseMissing('npc_characteristics', ['npc_id' => self::NPC_ID]);
        $this->assertDatabaseMissing('combat_log_npc_characteristic_observations', [
            'npc_id' => self::NPC_ID,
        ], 'combatlog');
    }

    #[Test]
    public function extractData_givenAPvpTalentSpellAppliedToCreature_doesNotCreateNpcCharacteristic(): void
    {
        // Arrange
        $this->createTestNpc();
        Spell::where('id', self::SPELL_ID)->update(['is_pvp_talent' => true]);

        try {
            // The catalog is read in the constructor, so the extractor has to be built after the flag
            $this->extractor = new NpcCharacteristicDataExtractor(new SpellRepositorySwoole());

            // Act
            $this->runExtract([$this->parsedEvent()]);

            // Assert
            $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
            $this->assertDatabaseMissing('npc_characteristics', ['npc_id' => self::NPC_ID]);
        } finally {
            Spell::where('id', self::SPELL_ID)->update(['is_pvp_talent' => false]);
        }
    }

    #[Test]
    public function extractData_givenUnmappedSpell_doesNotCreateNpcCharacteristic(): void
    {
        // Arrange
        $this->createTestNpc();
        $rawEvent    = '8/2/2024 16:24:18.477-4  SPELL_AURA_APPLIED,Player-4184-005B8B04,"TestPlayer",0x512,0x0,Creature-0-2085-2290-22744-9995011-00012D4051,"TestNpc",0xa48,0x0,9999999,"Unknown",0x1,DEBUFF';
        $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], CombatLogVersion::RETAIL_11_0_5);
        $this->assertNotNull($parsedEvent);

        // Act
        $this->runExtract([$parsedEvent]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertDatabaseMissing('npc_characteristics', ['npc_id' => self::NPC_ID]);
    }

    #[Test]
    public function extractData_givenMappedSpellButNpcNotInDb_doesNotCreateNpcCharacteristic(): void
    {
        // Arrange — NPC 9995011 does not exist in DB

        // Act
        $this->runExtract([$this->parsedEvent()]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertDatabaseMissing('npc_characteristics', ['npc_id' => self::NPC_ID]);
    }

    #[Test]
    public function extractData_givenNonCreatureDestination_doesNotCreateNpcCharacteristic(): void
    {
        // Arrange
        $this->createTestNpc();
        // Destination is a Player GUID, not a Creature
        $rawEvent    = '8/2/2024 16:24:18.477-4  SPELL_AURA_APPLIED,Player-4184-005B8B04,"Caster",0x512,0x0,Player-4184-00AABBCC,"Target",0x512,0x0,118,"Polymorph",0x40,DEBUFF';
        $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], CombatLogVersion::RETAIL_11_0_5);
        $this->assertNotNull($parsedEvent);

        // Act
        $this->runExtract([$parsedEvent]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
    }

    #[Test]
    public function extractData_givenAVehicleDestination_doesNotCreateNpcCharacteristic(): void
    {
        // Arrange - the same npc id, but logged as a Vehicle rather than a plain creature
        $this->createTestNpc();
        $rawEvent    = str_replace('Creature-0-2085-2290-22744-9995011-00012D4051', 'Vehicle-0-2085-2290-22744-9995011-00012D4051', self::RAW_EVENT);
        $parsedEvent = new CombatLogEntry($rawEvent)->parseEvent([], CombatLogVersion::RETAIL_11_0_5);
        $this->assertNotNull($parsedEvent);

        // Act
        $this->runExtract([$parsedEvent]);

        // Assert
        $this->assertSame(0, $this->result->toArray()['createdNpcCharacteristics']);
        $this->assertDatabaseMissing('npc_characteristics', ['npc_id' => self::NPC_ID]);
        $this->assertDatabaseMissing('combat_log_npc_characteristic_observations', [
            'npc_id' => self::NPC_ID,
        ], 'combatlog');
    }

    #[Test]
    public function extractData_givenNewCharacteristic_writesObservationAndCreatesEvent(): void
    {
        // Arrange
        $this->createTestNpc();
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];

        // Act
        $this->runExtract([$this->parsedEvent()]);

        // Assert — observation row written to combatlog DB
        $this->assertDatabaseHas('combat_log_npc_characteristic_observations', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
            'combat_log_path'   => self::COMBAT_LOG_PATH,
        ], 'combatlog');

        // Assert — event row written for the new discovery
        $this->assertDatabaseHas('combat_log_npc_events', [
            'npc_id'      => self::NPC_ID,
            'event_type'  => CombatLogNpcEventType::CharacteristicAdded->value,
            'model_class' => Characteristic::class,
            'model_id'    => $characteristicId,
        ], 'combatlog');
    }

    #[Test]
    public function extractData_givenNewCharacteristicOnNpcWithoutHistoryAndGateEnabled_createsCharacteristicButNoEvent(): void
    {
        // Arrange
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => true]);
        $this->createTestNpc();
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];

        // Act
        $this->runExtract([$this->parsedEvent()]);

        // Assert
        $this->assertDatabaseHas('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseMissing('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicAdded->value,
        ], 'combatlog');
    }

    #[Test]
    public function extractData_givenNewCharacteristicOnNpcWithHistoryAndGateEnabled_createsEventWithEvidence(): void
    {
        // Arrange - seen with another characteristic on the 7 days before today
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => true]);
        $this->createTestNpc();
        foreach (range(1, 7) as $daysAgo) {
            CombatLogNpcCharacteristicObservation::create([
                'npc_id'            => self::NPC_ID,
                'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN],
                'observed_on'       => Carbon::today()->subDays($daysAgo)->toDateString(),
                'combat_log_path'   => self::COMBAT_LOG_PATH,
            ]);
        }

        // Act
        $this->runExtract([$this->parsedEvent()]);

        // Assert
        $this->assertDatabaseHas('combat_log_npc_events', [
            'npc_id'       => self::NPC_ID,
            'event_type'   => CombatLogNpcEventType::CharacteristicAdded->value,
            'model_id'     => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
            'fact_days'    => 0,
            'subject_days' => 7,
        ], 'combatlog');
    }

    #[Test]
    public function extractData_givenAlreadyKnownCharacteristic_writesObservationButNoEvent(): void
    {
        // Arrange
        $this->createTestNpc();
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);

        // Act
        $this->runExtract([$this->parsedEvent()]);

        // Assert — observation still written (keeps rolling window alive)
        $this->assertDatabaseHas('combat_log_npc_characteristic_observations', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ], 'combatlog');

        // Assert — no event because characteristic already existed
        $this->assertDatabaseMissing('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicAdded->value,
        ], 'combatlog');
    }

    #[Test]
    public function npcCharacteristicsTable_givenDuplicatePair_rejectsSecondInsertWithUniqueConstraintViolation(): void
    {
        // Arrange
        $this->createTestNpc();
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);

        // Act & Assert
        $this->expectException(UniqueConstraintViolationException::class);
        NpcCharacteristic::query()->insert([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
    }

    #[Test]
    public function firstOrCreate_givenExistingPairRaceLost_returnsExistingRowWithoutThrowing(): void
    {
        // Arrange
        $this->createTestNpc();
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $existing         = NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);

        // Act — mirrors NpcCharacteristicDataExtractor::afterExtract(), simulating the race loser
        $npcCharacteristic = NpcCharacteristic::firstOrCreate([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);

        // Assert
        $this->assertFalse($npcCharacteristic->wasRecentlyCreated);
        $this->assertSame($existing->id, $npcCharacteristic->id);
        $this->assertSame(
            1,
            NpcCharacteristic::where('npc_id', self::NPC_ID)
                ->where('characteristic_id', $characteristicId)
                ->count(),
        );
    }

    #[Test]
    public function afterExtract_givenSameCharacteristicSeenMultipleTimes_writesOneObservationRow(): void
    {
        // Arrange
        $this->createTestNpc();
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $parsedEvent      = $this->parsedEvent();

        // Act — same event seen 5 times in one log
        $this->runExtract([$parsedEvent, $parsedEvent, $parsedEvent, $parsedEvent, $parsedEvent]);

        // Assert — only one observation row for today
        $this->assertSame(
            1,
            CombatLogNpcCharacteristicObservation::where('npc_id', self::NPC_ID)
                ->where('characteristic_id', $characteristicId)
                ->count(),
        );
    }

    #[Test]
    public function afterExtract_givenSeveralNpcs_loadsThemWithTheirCharacteristicsInOneQueryEach(): void
    {
        // Arrange
        $npcIds = [self::NPC_ID, self::NPC_ID + 1, self::NPC_ID + 2];
        foreach ($npcIds as $npcId) {
            $this->createTestNpc(npcId: $npcId);
        }

        $events = array_map(
            static function (int $npcId): BaseEvent {
                $parsedEvent = new CombatLogEntry(
                    str_replace(sprintf('-%d-', self::NPC_ID), sprintf('-%d-', $npcId), self::RAW_EVENT),
                )->parseEvent([], CombatLogVersion::RETAIL_11_0_5);
                self::assertNotNull($parsedEvent);

                return $parsedEvent;
            },
            $npcIds,
        );

        $npcSelectCount                = 0;
        $npcCharacteristicsSelectCount = 0;
        DB::listen(function (QueryExecuted $query) use (&$npcSelectCount, &$npcCharacteristicsSelectCount): void {
            if (str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from `npcs`')) {
                $npcSelectCount++;
            }

            if (str_contains($query->sql, 'where `npc_characteristics`.`npc_id` in')) {
                $npcCharacteristicsSelectCount++;
            }
        });

        try {
            // Act
            $this->runExtract($events);

            // Assert
            $this->assertSame(1, $npcSelectCount);
            $this->assertSame(1, $npcCharacteristicsSelectCount);
            $this->assertSame(3, $this->result->toArray()['createdNpcCharacteristics']);
            $this->assertSame(
                3,
                NpcCharacteristic::query()
                    ->whereIn('npc_id', $npcIds)
                    ->where('characteristic_id', Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH])
                    ->count(),
            );
        } finally {
            $extraNpcIds = [self::NPC_ID + 1, self::NPC_ID + 2];
            NpcCharacteristic::query()->whereIn('npc_id', $extraNpcIds)->delete();
            CombatLogNpcCharacteristicObservation::query()->whereIn('npc_id', $extraNpcIds)->delete();
            CombatLogNpcEvent::query()->whereIn('npc_id', $extraNpcIds)->delete();
            Npc::query()->whereIn('id', $extraNpcIds)->delete();
        }
    }
}
