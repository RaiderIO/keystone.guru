<?php

namespace Tests\Feature\App\Service\CombatLog\DataExtractors;

use App\Models\AffixGroup\AffixGroup;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Season;
use App\Models\Spell\KnownSpell;
use App\Repositories\Database\CombatLog\CombatLogNpcWorthObservationRepository;
use App\Repositories\Database\CombatLog\CombatLogPullObservationRepository;
use App\Service\CombatLog\DataExtractors\NpcWorthDataExtractor;
use App\Service\CombatLog\Dtos\DataExtraction\DataExtractionCurrentDungeon;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\NpcWorthFactsPersister;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;
use Wotuu\WowCombatLog\BaseEvent;
use Wotuu\WowCombatLog\CombatLogEntry;

#[Group('CombatLog')]
#[Group('NpcWorth')]
final class NpcWorthDataExtractorTest extends PublicTestCase
{
    private const string COMBAT_LOG_PATH = '/tmp/run_9995840_segment_1.txt';

    private const string OTHER_COMBAT_LOG_PATH = '/tmp/run_9995840_segment_2.txt';

    private const int DUNGEON_ID = 9_995_840;

    private const int OTHER_DUNGEON_ID = 9_995_842;

    private const int AFFIX_GROUP_ID = 9_995_841;

    private const int NPC_A = 995_841;
    private const int NPC_B = 995_842;
    private const int NPC_C = 995_843;
    private const int NPC_D = 995_844;

    /** Siege of Boralus' Viq'Goth, defeated at 1% health */
    private const int NPC_VIQ_GOTH = 128_652;

    /** Waycrest Manor's Lord and Lady Waycrest, the seeded NPCs of encounter 2128 */
    private const int ENCOUNTER_WAYCRESTS = 2_128;
    private const int NPC_LORD_WAYCREST   = 131_527;
    private const int NPC_LADY_WAYCREST   = 131_545;

    private const string PLAYER_GUID       = 'Player-1615-0B7B4553';
    private const string OTHER_PLAYER_GUID = 'Player-1615-0B7B4554';

    private const string FLAGS_PLAYER  = '0x512';
    private const string FLAGS_HOSTILE = '0xa48';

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
    public function afterExtract_givenARunContextSeason_storesItOnEveryRow(): void
    {
        // Arrange
        $extractor      = $this->createExtractor();
        $currentDungeon = $this->currentDungeon(self::DUNGEON_ID);

        // Act
        $this->extract($extractor, [
            new DataExtractionCurrentDungeon($currentDungeon->dungeon, 16, $currentDungeon->affixGroup, null, Season::SEASON_TWW_S2),
            ...$this->twoPullEvents(),
        ]);

        // Assert
        $this->assertSame(
            [Season::SEASON_TWW_S2],
            CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->distinct()->pluck('season_id')->all(),
        );
        $this->assertSame(
            [Season::SEASON_TWW_S2],
            CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->distinct()->pluck('season_id')->all(),
        );
    }

    #[Test]
    public function afterExtract_givenEngagedAndKilledUnits_writesTheNpcUnitsHealthDamageAndEngagedTime(): void
    {
        // Arrange - three units of one NPC: one killed, one engaged and left alive, one that only cast
        $extractor = $this->createExtractor();
        $killed    = $this->creatureGuid(self::NPC_A, 1);
        $survivor  = $this->creatureGuid(self::NPC_A, 2);
        $bystander = $this->creatureGuid(self::NPC_A, 3);

        // Act
        $this->extract($extractor, [
            $this->damage(0, self::PLAYER_GUID, self::FLAGS_PLAYER, $killed, self::FLAGS_HOSTILE, $killed, 5_000, 1_000, -1, 200),
            $this->damage(1_000, self::PLAYER_GUID, self::FLAGS_PLAYER, $survivor, self::FLAGS_HOSTILE, $survivor, 6_000, 3_000, -1, 0),
            $this->damage(2_000, $killed, self::FLAGS_HOSTILE, self::PLAYER_GUID, self::FLAGS_PLAYER, self::PLAYER_GUID, 100_000, 700, -1, 100),
            $this->cast(2_500, $bystander, 1_111),
            $this->damage(3_000, self::PLAYER_GUID, self::FLAGS_PLAYER, $killed, self::FLAGS_HOSTILE, $killed, 5_000, 4_500, 500, 0),
            $this->unitDied(3_000, $killed),
            $this->absorbedMiss(5_000, self::PLAYER_GUID, self::FLAGS_PLAYER, $survivor, self::FLAGS_HOSTILE, 250),
        ]);

        // Assert
        $observation = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(self::DUNGEON_ID, $observation->dungeon_id);
        $this->assertSame(self::NPC_A, $observation->npc_id);
        $this->assertSame('run:9995840', $observation->run_key);
        $this->assertSame(16, $observation->key_level);
        $this->assertSame(self::AFFIX_GROUP_ID, $observation->affix_group_id);
        $this->assertSame(3, $observation->units_seen);
        $this->assertSame(2, $observation->units_engaged);
        $this->assertSame(1, $observation->units_killed);
        $this->assertSame(11_000, $observation->max_hp);
        $this->assertSame(5_000, $observation->killed_max_hp);
        $this->assertSame(1_200 + 3_000 + 4_000 + 250, $observation->damage_taken);
        $this->assertSame(1_200 + 4_000, $observation->killed_damage_taken);
        $this->assertSame(800, $observation->damage_done);
        $this->assertSame(3_000 + 4_000, $observation->engaged_ms);
    }

    #[Test]
    public function afterExtract_givenOverlappingAndSeparateCombat_writesOnePullPerBlock(): void
    {
        // Arrange - B is pulled while A still lives; C after everything died; D after C went untouched for 15 s
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $unitB     = $this->creatureGuid(self::NPC_B, 2);
        $unitC     = $this->creatureGuid(self::NPC_C, 3);
        $unitD     = $this->creatureGuid(self::NPC_D, 4);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->playerDamage(5_000, $unitB, 20_000),
            $this->unitDied(8_000, $unitA),
            $this->unitDied(12_000, $unitB),
            $this->playerDamage(20_000, $unitC, 30_000),
            $this->playerDamage(35_000, $unitD, 40_000),
            $this->unitDied(36_000, $unitD),
        ]);

        // Assert
        $pulls = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->get()->all();
        $this->assertSame([12_000, 0, 1_000], array_map(static fn(CombatLogPullObservation $pull) => $pull->duration_ms, $pulls));
        // MySQL stores JSON object keys in its own order
        $this->assertEquals([
            self::NPC_A => ['engaged' => 1, 'killed' => 1],
            self::NPC_B => ['engaged' => 1, 'killed' => 1],
        ], $pulls[0]->npcs);
        $this->assertEquals([self::NPC_C => ['engaged' => 1, 'killed' => 0]], $pulls[1]->npcs);
        $this->assertEquals([self::NPC_D => ['engaged' => 1, 'killed' => 1]], $pulls[2]->npcs);
        $this->assertSame([30_000, 0, 40_000], array_map(static fn(CombatLogPullObservation $pull) => $pull->killed_max_hp, $pulls));
        $this->assertSame(16, $pulls[0]->key_level);
        $this->assertSame(self::DUNGEON_ID, $pulls[0]->dungeon_id);
    }

    #[Test]
    public function afterExtract_givenPlayerDeaths_attributesOnlyAKillingBlowToTheNpc(): void
    {
        // Arrange - the first player dies to an overkilling hit from A, the second after a hit from A that did not kill
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->damage(1_000, $unitA, self::FLAGS_HOSTILE, self::PLAYER_GUID, self::FLAGS_PLAYER, self::PLAYER_GUID, 100_000, 5_000, 1_000, 0),
            $this->unitDied(1_000, self::PLAYER_GUID, self::FLAGS_PLAYER),
            $this->damage(1_500, $unitA, self::FLAGS_HOSTILE, self::OTHER_PLAYER_GUID, self::FLAGS_PLAYER, self::OTHER_PLAYER_GUID, 100_000, 500, -1, 0),
            $this->unitDied(2_000, self::OTHER_PLAYER_GUID, self::FLAGS_PLAYER),
        ]);

        // Assert
        $observation = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(1, $observation->player_deaths);
        $this->assertSame(4_000 + 500, $observation->damage_done);
        $pull = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(2, $pull->player_deaths);
    }

    #[Test]
    public function afterExtract_givenAnExactlyLethalHit_attributesThePlayerDeathToTheNpc(): void
    {
        // Arrange - an exactly lethal hit logs an overkill of 0, a non-lethal one -1
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->damage(1_000, $unitA, self::FLAGS_HOSTILE, self::PLAYER_GUID, self::FLAGS_PLAYER, self::PLAYER_GUID, 100_000, 5_000, 0, 0),
            $this->unitDied(1_000, self::PLAYER_GUID, self::FLAGS_PLAYER),
        ]);

        // Assert
        $observation = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(1, $observation->player_deaths);
        $this->assertSame(5_000, $observation->damage_done);
    }

    #[Test]
    public function afterExtract_givenSpellActivity_countsCastsInterruptsDebuffsDispelsPurgesAndHealingPerSpell(): void
    {
        // Arrange
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $unitB     = $this->creatureGuid(self::NPC_B, 2);

        // Act
        $this->extract($extractor, [
            $this->cast(0, $unitA, 1_001),
            $this->cast(1_000, $unitA, 1_001),
            $this->parse(1_500, sprintf('SPELL_INTERRUPT,%s,"Player",0x512,0x80000000,%s,"A",0xa48,0x80000000,6552,"Kick",0x1,1001,"Bolt",32', self::PLAYER_GUID, $unitA)),
            $this->cast(2_000, $unitA, 1_002, 'SPELL_CAST_SUCCESS'),
            $this->parse(3_000, sprintf('SPELL_AURA_APPLIED,%s,"A",0xa48,0x80000000,%s,"Player",0x512,0x80000000,1003,"Poison",0x8,DEBUFF', $unitA, self::PLAYER_GUID)),
            $this->parse(4_000, sprintf('SPELL_DISPEL,%s,"Healer",0x512,0x80000000,%s,"Player",0x512,0x80000000,527,"Purify",0x2,1003,"Poison",8,DEBUFF', self::OTHER_PLAYER_GUID, self::PLAYER_GUID)),
            $this->parse(5_000, sprintf('SPELL_DISPEL,%s,"Player",0x512,0x80000000,%s,"B",0xa48,0x80000000,528,"Dispel Magic",0x2,1004,"Barrier",64,BUFF', self::PLAYER_GUID, $unitB)),
            $this->heal(6_000, $unitA, $unitB, 1_005, 1_000, 300),
            $this->heal(7_000, $unitA, $unitA, 1_005, 500, 0),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->get()->keyBy('npc_id')->all();
        $spellsA      = $observations[self::NPC_A]->spells;
        $this->assertSame([1_001, 1_002, 1_003, 1_005], array_keys($spellsA));
        $this->assertSame(2, $spellsA[1_001]['casts_started']);
        $this->assertSame(1, $spellsA[1_001]['casts_interrupted']);
        $this->assertSame(1, $spellsA[1_002]['casts_completed']);
        $this->assertSame(1, $spellsA[1_003]['debuffs_applied']);
        $this->assertSame(1, $spellsA[1_003]['dispelled']);
        $this->assertSame(700, $spellsA[1_005]['healing']);
        $this->assertSame([1_004], array_keys($observations[self::NPC_B]->spells));
        $this->assertSame(1, $observations[self::NPC_B]->spells[1_004]['purged']);
    }

    #[Test]
    public function afterExtract_givenCombatantInfoAndAnEncounter_writesThePartySpecsAndTheEncounterOnThePulls(): void
    {
        // Arrange - the second pull starts inside the encounter, the first and third outside it
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $unitB     = $this->creatureGuid(self::NPC_B, 2);
        $unitC     = $this->creatureGuid(self::NPC_C, 3);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->unitDied(1_000, $unitA),
            $this->parse(2_000, 'ENCOUNTER_START,3208,"Boss",8,5,2825'),
            $this->combatantInfo(2_000),
            $this->playerDamage(3_000, $unitB, 10_000),
            $this->unitDied(4_000, $unitB),
            $this->parse(5_000, 'ENCOUNTER_END,3208,"Boss",8,5,1,3000'),
            $this->playerDamage(6_000, $unitC, 10_000),
        ]);

        // Assert
        $pulls = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->get()->all();
        $this->assertSame([null, 3208, null], array_map(static fn(CombatLogPullObservation $pull) => $pull->encounter_id, $pulls));
        $this->assertSame([[267], [267], [267]], array_map(static fn(CombatLogPullObservation $pull) => $pull->party_spec_ids, $pulls));
    }

    #[Test]
    public function afterExtract_givenSummons_countsNpcSummonsAndTreatsPlayerSummonsAsPlayerSide(): void
    {
        // Arrange - A summons B; the player summons a guardian whose flags look hostile
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $summon    = $this->creatureGuid(self::NPC_B, 2);
        $guardian  = $this->creatureGuid(self::NPC_C, 3);

        // Act
        $this->extract($extractor, [
            $this->summon(0, $unitA, self::FLAGS_HOSTILE, $summon),
            $this->summon(0, self::PLAYER_GUID, self::FLAGS_PLAYER, $guardian),
            $this->damage(1_000, $guardian, self::FLAGS_HOSTILE, $unitA, self::FLAGS_HOSTILE, $unitA, 10_000, 2_000, -1, 0),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('npc_id')->get()->keyBy('npc_id')->all();
        $this->assertSame([self::NPC_A, self::NPC_B], array_keys($observations));
        $this->assertSame(1, $observations[self::NPC_B]->units_summoned);
        $this->assertSame(0, $observations[self::NPC_A]->units_summoned);
        $this->assertSame(2_000, $observations[self::NPC_A]->damage_taken);
    }

    #[Test]
    public function afterExtract_givenTrashStillAliveWhenTheEncounterStarts_writesTheEncounterOnThatPull(): void
    {
        // Arrange - A from the previous pack is still alive when the boss is pulled into the same block
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $boss      = $this->creatureGuid(self::NPC_B, 2);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->parse(2_000, 'ENCOUNTER_START,3208,"Boss",8,5,2825'),
            $this->playerDamage(3_000, $boss, 100_000),
            $this->unitDied(4_000, $unitA),
            $this->unitDied(9_000, $boss),
            $this->parse(9_000, 'ENCOUNTER_END,3208,"Boss",8,5,1,7000'),
        ]);

        // Assert
        $pull = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(3208, $pull->encounter_id);
        $this->assertEquals([
            self::NPC_A => ['engaged' => 1, 'killed' => 1],
            self::NPC_B => ['engaged' => 1, 'killed' => 1],
        ], $pull->npcs);
    }

    #[Test]
    public function afterExtract_givenTwoRunsInOneFile_writesSeparateRowsPerRun(): void
    {
        // Arrange - the first run carries the party's specs and leaves A alive, the second has no COMBATANT_INFO
        $extractor = $this->createExtractor();
        $firstA    = $this->creatureGuid(self::NPC_A, 1);
        $secondA   = $this->creatureGuid(self::NPC_A, 2);

        // Act
        $this->extract($extractor, [
            $this->challengeModeStart(0),
            $this->combatantInfo(0),
            $this->playerDamage(1_000, $firstA, 10_000),
            $this->challengeModeStart(2_000),
            $this->playerDamage(3_000, $secondA, 10_000),
            $this->unitDied(4_000, $secondA),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->get()->all();
        $this->assertSame([0, 1], array_map(static fn(CombatLogNpcWorthObservation $observation) => $observation->units_killed, $observations));
        $this->assertSame([1, 1], array_map(static fn(CombatLogNpcWorthObservation $observation) => $observation->units_engaged, $observations));
        $pulls = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->get()->all();
        $this->assertSame([[267], []], array_map(static fn(CombatLogPullObservation $pull) => $pull->party_spec_ids, $pulls));
    }

    #[Test]
    public function afterExtract_givenADungeonChangeWithoutAChallengeModeStart_writesSeparateRowsPerDungeon(): void
    {
        // Arrange - A is left alive in an open pull when the log zones into another dungeon, where another A dies
        $extractor = $this->createExtractor();
        $firstA    = $this->creatureGuid(self::NPC_A, 1);
        $secondA   = $this->creatureGuid(self::NPC_A, 2);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $firstA, 10_000),
            $this->currentDungeon(self::OTHER_DUNGEON_ID),
            $this->playerDamage(1_000, $secondA, 10_000),
            $this->unitDied(2_000, $secondA),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->get()->all();
        $this->assertSame([self::DUNGEON_ID, self::OTHER_DUNGEON_ID], array_map(static fn(CombatLogNpcWorthObservation $observation) => $observation->dungeon_id, $observations));
        $this->assertSame([1, 1], array_map(static fn(CombatLogNpcWorthObservation $observation) => $observation->units_engaged, $observations));
        $this->assertSame([0, 1], array_map(static fn(CombatLogNpcWorthObservation $observation) => $observation->units_killed, $observations));
        $pulls = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->get()->all();
        $this->assertSame([self::DUNGEON_ID, self::OTHER_DUNGEON_ID], array_map(static fn(CombatLogPullObservation $pull) => $pull->dungeon_id, $pulls));
    }

    #[Test]
    public function afterExtract_givenTwoFilesThroughOneExtractor_doesNotCarryTheFirstFilesStateOver(): void
    {
        // Arrange - the first file leaves A alive in an open pull and records the party's specs
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $unitB     = $this->creatureGuid(self::NPC_B, 2);
        $this->extract($extractor, [
            $this->combatantInfo(0),
            $this->playerDamage(1_000, $unitA, 10_000),
        ], self::OTHER_COMBAT_LOG_PATH);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(2_000, $unitB, 20_000),
            $this->unitDied(3_000, $unitB),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('npc_id')->get()->all();
        $this->assertSame([self::NPC_B], array_map(static fn(CombatLogNpcWorthObservation $observation) => $observation->npc_id, $observations));
        $pulls = CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->orderBy('id')->get()->all();
        $this->assertSame([[]], array_map(static fn(CombatLogPullObservation $pull) => $pull->party_spec_ids, $pulls));
        $this->assertEquals([[self::NPC_B => ['engaged' => 1, 'killed' => 1]]], array_map(static fn(CombatLogPullObservation $pull) => $pull->npcs, $pulls));
    }

    #[Test]
    public function afterExtract_givenAnNpcThatDiesUnconscious_countsItKilled(): void
    {
        // Arrange - A dies unconscious, B dies outright
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $unitB     = $this->creatureGuid(self::NPC_B, 2);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->playerDamage(0, $unitB, 10_000),
            $this->unitDied(2_000, $unitA, self::FLAGS_HOSTILE, true),
            $this->unitDied(2_000, $unitB),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->get()->keyBy('npc_id')->all();
        $this->assertSame(1, $observations[self::NPC_A]->units_killed);
        $this->assertSame(1, $observations[self::NPC_B]->units_killed);
    }

    #[Test]
    public function afterExtract_givenAnNpcDestroyed_countsItKilledAndIgnoresItsLaterEvents(): void
    {
        // Arrange - a totem is destroyed rather than dying
        $extractor = $this->createExtractor();
        $totem     = $this->creatureGuid(self::NPC_A, 1);

        // Act
        $this->extract($extractor, [
            $this->damage(0, self::PLAYER_GUID, self::FLAGS_PLAYER, $totem, self::FLAGS_HOSTILE, $totem, 10_000, 1_000, -1, 0),
            $this->unitDied(1_000, $totem, self::FLAGS_HOSTILE, false, 'UNIT_DESTROYED'),
            $this->damage(2_000, self::PLAYER_GUID, self::FLAGS_PLAYER, $totem, self::FLAGS_HOSTILE, $totem, 10_000, 3_000, -1, 0),
        ]);

        // Assert
        $observation = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(1, $observation->units_killed);
        $this->assertSame(1_000, $observation->damage_taken);
    }

    #[Test]
    public function afterExtract_givenACharmedNpc_countsItKilledAtTheCharmAndIgnoresItsLaterEvents(): void
    {
        // Arrange - A is taken over with Control Undead and fights for the party afterwards; B is merely debuffed
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $unitB     = $this->creatureGuid(self::NPC_B, 2);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->playerDamage(0, $unitB, 10_000),
            $this->auraApplied(1_000, $unitA, KnownSpell::ControlUndead->value),
            $this->auraApplied(1_000, $unitB, 1_111),
            $this->damage(3_000, self::PLAYER_GUID, self::FLAGS_PLAYER, $unitA, self::FLAGS_HOSTILE, $unitA, 10_000, 5_000, -1, 0),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->get()->keyBy('npc_id')->all();
        $this->assertSame(1, $observations[self::NPC_A]->units_killed);
        $this->assertSame(100, $observations[self::NPC_A]->damage_taken);
        $this->assertSame(0, $observations[self::NPC_B]->units_killed);
    }

    #[Test]
    public function afterExtract_givenACharmedNpc_leavesItsLaterSpellActivityOut(): void
    {
        // Arrange - A casts once before it is charmed; afterwards it casts, debuffs, heals, is interrupted and purged
        $extractor = $this->createExtractor();
        $unitA     = $this->creatureGuid(self::NPC_A, 1);
        $unitB     = $this->creatureGuid(self::NPC_B, 2);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $unitA, 10_000),
            $this->cast(500, $unitA, 1_001),
            $this->auraApplied(1_000, $unitA, KnownSpell::ControlUndead->value),
            $this->cast(1_500, $unitA, 1_001),
            $this->cast(2_000, $unitA, 1_002, 'SPELL_CAST_SUCCESS'),
            $this->parse(2_500, sprintf('SPELL_INTERRUPT,%s,"Player",0x512,0x80000000,%s,"A",0xa48,0x80000000,6552,"Kick",0x1,1001,"Bolt",32', self::PLAYER_GUID, $unitA)),
            $this->parse(3_000, sprintf('SPELL_AURA_APPLIED,%s,"A",0xa48,0x80000000,%s,"Player",0x512,0x80000000,1003,"Poison",0x8,DEBUFF', $unitA, self::PLAYER_GUID)),
            $this->parse(3_500, sprintf('SPELL_DISPEL,%s,"Player",0x512,0x80000000,%s,"A",0xa48,0x80000000,528,"Dispel Magic",0x2,1004,"Barrier",64,BUFF', self::PLAYER_GUID, $unitA)),
            $this->heal(4_000, $unitA, $unitB, 1_005, 1_000, 0),
        ]);

        // Assert
        $spellsA = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->where('npc_id', self::NPC_A)->sole()->spells;
        $this->assertSame([1_001], array_keys($spellsA));
        $this->assertSame(1, $spellsA[1_001]['casts_started']);
        $this->assertSame(0, $spellsA[1_001]['casts_interrupted']);
    }

    #[Test]
    public function afterExtract_givenADefeatedEncounter_countsEveryEngagedEncounterNpcKilledAndIgnoresItsLaterEvents(): void
    {
        // Arrange - both Waycrests are engaged and never die; A, not part of the encounter, lives on too
        $extractor = $this->createExtractor();
        $lordGuid  = $this->creatureGuid(self::NPC_LORD_WAYCREST, 1);
        $ladyGuid  = $this->creatureGuid(self::NPC_LADY_WAYCREST, 2);
        $unitA     = $this->creatureGuid(self::NPC_A, 3);
        $this->assertEqualsCanonicalizing(
            [self::NPC_LORD_WAYCREST, self::NPC_LADY_WAYCREST],
            Npc::query()->where('encounter_id', self::ENCOUNTER_WAYCRESTS)->pluck('id')->all(),
        );

        // Act
        $this->extract($extractor, [
            $this->parse(0, sprintf('ENCOUNTER_START,%d,"Lord and Lady Waycrest",8,5,1862', self::ENCOUNTER_WAYCRESTS)),
            $this->playerDamage(1_000, $lordGuid, 100_000),
            $this->playerDamage(1_000, $ladyGuid, 100_000),
            $this->playerDamage(1_000, $unitA, 10_000),
            $this->parse(5_000, sprintf('ENCOUNTER_END,%d,"Lord and Lady Waycrest",8,5,1,4000', self::ENCOUNTER_WAYCRESTS)),
            $this->playerDamage(6_000, $lordGuid, 100_000),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->get()->keyBy('npc_id')->all();
        $this->assertSame(1, $observations[self::NPC_LORD_WAYCREST]->units_killed);
        $this->assertSame(100, $observations[self::NPC_LORD_WAYCREST]->damage_taken);
        $this->assertSame(4_000, $observations[self::NPC_LORD_WAYCREST]->engaged_ms);
        $this->assertSame(1, $observations[self::NPC_LADY_WAYCREST]->units_killed);
        $this->assertSame(0, $observations[self::NPC_A]->units_killed);
    }

    #[Test]
    public function afterExtract_givenAWipedEncounter_doesNotCountItsNpcsKilled(): void
    {
        // Arrange - the party wipes on Lord Waycrest, then kills him on the next attempt
        $extractor = $this->createExtractor();
        $lordGuid  = $this->creatureGuid(self::NPC_LORD_WAYCREST, 1);

        // Act
        $this->extract($extractor, [
            $this->playerDamage(0, $lordGuid, 100_000),
            $this->parse(5_000, sprintf('ENCOUNTER_END,%d,"Lord and Lady Waycrest",8,5,0,5000', self::ENCOUNTER_WAYCRESTS)),
            $this->playerDamage(30_000, $lordGuid, 100_000),
            $this->unitDied(40_000, $lordGuid),
        ]);

        // Assert
        $observation = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->sole();
        $this->assertSame(1, $observation->units_killed);
        $this->assertSame(200, $observation->damage_taken);
    }

    #[Test]
    public function afterExtract_givenAnNpcReachingItsDefeatedHealth_countsItKilledAtThatMoment(): void
    {
        // Arrange - Viq'Goth is defeated at 1% health and never dies; A drops to the same health and lives on
        $extractor = $this->createExtractor();
        $viqGoth   = $this->creatureGuid(self::NPC_VIQ_GOTH, 1);
        $unitA     = $this->creatureGuid(self::NPC_A, 2);

        // Act
        $this->extract($extractor, [
            $this->damage(0, self::PLAYER_GUID, self::FLAGS_PLAYER, $viqGoth, self::FLAGS_HOSTILE, $viqGoth, 100_000, 50_000, -1, 0, 50_000),
            $this->damage(0, self::PLAYER_GUID, self::FLAGS_PLAYER, $unitA, self::FLAGS_HOSTILE, $unitA, 100_000, 99_000, -1, 0, 1_000),
            $this->damage(4_000, self::PLAYER_GUID, self::FLAGS_PLAYER, $viqGoth, self::FLAGS_HOSTILE, $viqGoth, 100_000, 49_000, -1, 0, 1_000),
            $this->damage(5_000, self::PLAYER_GUID, self::FLAGS_PLAYER, $viqGoth, self::FLAGS_HOSTILE, $viqGoth, 100_000, 500, -1, 0, 500),
            $this->unitDied(6_000, $unitA),
        ]);

        // Assert
        $observations = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->get()->keyBy('npc_id')->all();
        $this->assertSame(1, $observations[self::NPC_VIQ_GOTH]->units_killed);
        $this->assertSame(100_000, $observations[self::NPC_VIQ_GOTH]->killed_max_hp);
        $this->assertSame(50_000 + 49_000, $observations[self::NPC_VIQ_GOTH]->damage_taken);
        $this->assertSame(4_000, $observations[self::NPC_VIQ_GOTH]->engaged_ms);
        $this->assertSame(1, $observations[self::NPC_A]->units_killed);
        $this->assertSame(6_000, $observations[self::NPC_A]->engaged_ms);
    }

    #[Test]
    public function afterExtract_givenAFileReprocessedAfterAFailedPullInsert_writesExactlyOneSetOfRows(): void
    {
        // Arrange - the first attempt fails writing the pulls, after the NPC rows went in
        $events       = $this->twoPullEvents();
        $failingPulls = new class () extends CombatLogPullObservationRepository {
            #[\Override]
            public function insertOrIgnore(array $rows): int
            {
                throw new RuntimeException('Simulated failure');
            }
        };
        $failedAttempt  = new NpcWorthDataExtractor(new NpcWorthFactsPersister(new CombatLogNpcWorthObservationRepository(), $failingPulls));
        $failureMessage = null;

        try {
            $this->extract($failedAttempt, $events);
        } catch (RuntimeException $exception) {
            $failureMessage = $exception->getMessage();
        }
        $npcRowsAfterFailure = CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count();

        // Act
        $this->extract($this->createExtractor(), $events);

        // Assert
        $this->assertSame('Simulated failure', $failureMessage);
        $this->assertSame(0, $npcRowsAfterFailure);
        $this->assertSame(2, CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
        $this->assertSame(2, CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
    }

    #[Test]
    public function afterExtract_givenAFileReprocessedAfterItSucceeded_writesExactlyOneSetOfRows(): void
    {
        // Arrange
        $events = $this->twoPullEvents();
        $this->extract($this->createExtractor(), $events);

        // Act
        $this->extract($this->createExtractor(), $events);

        // Assert
        $this->assertSame(2, CombatLogNpcWorthObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
        $this->assertSame(2, CombatLogPullObservation::query()->where('combat_log_path', self::COMBAT_LOG_PATH)->count());
    }

    /**
     * @param list<BaseEvent|DataExtractionCurrentDungeon|null> $events a current dungeon applies to the events after it
     */
    private function extract(NpcWorthDataExtractor $extractor, array $events, string $combatLogFilePath = self::COMBAT_LOG_PATH): void
    {
        $currentDungeon = $this->currentDungeon(self::DUNGEON_ID);

        $result = new ExtractedDataResult();
        $extractor->beforeExtract($result, $combatLogFilePath);
        foreach ($events as $event) {
            $this->assertNotNull($event);
            if ($event instanceof DataExtractionCurrentDungeon) {
                $currentDungeon = $event;

                continue;
            }

            $extractor->extractData($result, $currentDungeon, $event);
        }

        $extractor->afterExtract($result, $combatLogFilePath);
    }

    private function currentDungeon(int $dungeonId): DataExtractionCurrentDungeon
    {
        $dungeon     = new Dungeon();
        $dungeon->id = $dungeonId;

        $affixGroup     = new AffixGroup();
        $affixGroup->id = self::AFFIX_GROUP_ID;

        return new DataExtractionCurrentDungeon($dungeon, 16, $affixGroup);
    }

    /**
     * Two pulls of one unit each, of two different NPCs.
     *
     * @return list<BaseEvent|null>
     */
    private function twoPullEvents(): array
    {
        $unitA = $this->creatureGuid(self::NPC_A, 1);
        $unitB = $this->creatureGuid(self::NPC_B, 2);

        return [
            $this->playerDamage(0, $unitA, 10_000),
            $this->unitDied(1_000, $unitA),
            $this->playerDamage(20_000, $unitB, 20_000),
            $this->unitDied(21_000, $unitB),
        ];
    }

    private function createExtractor(): NpcWorthDataExtractor
    {
        return new NpcWorthDataExtractor(new NpcWorthFactsPersister(new CombatLogNpcWorthObservationRepository(), new CombatLogPullObservationRepository()));
    }

    private function creatureGuid(int $npcId, int $spawn): string
    {
        return sprintf('Creature-0-1467-2825-72653-%d-%010X', $npcId, $spawn);
    }

    private function playerDamage(int $offsetMs, string $destGuid, int $maxHp): ?BaseEvent
    {
        return $this->damage($offsetMs, self::PLAYER_GUID, self::FLAGS_PLAYER, $destGuid, self::FLAGS_HOSTILE, $destGuid, $maxHp, 100, -1, 0);
    }

    /**
     * A SPELL_DAMAGE whose advanced data describes $infoGuid.
     */
    private function damage(
        int    $offsetMs,
        string $sourceGuid,
        string $sourceFlags,
        string $destGuid,
        string $destFlags,
        string $infoGuid,
        int    $maxHp,
        int    $amount,
        int    $overKill,
        int    $absorbed,
        ?int   $currentHp = null,
    ): ?BaseEvent {
        return $this->parse($offsetMs, sprintf(
            'SPELL_DAMAGE,%s,"Source",%s,0x80000000,%s,"Target",%s,0x80000000,1242035,"Worldsoul Aegis",0x8,%s,0000000000000000,%d,%d,0,0,1470,0,0,0,0,9916,9916,0,4593.88,-5211.15,2514,0.1991,90,%d,%d,%d,8,0,0,%d,nil,nil,nil,AOE',
            $sourceGuid,
            $sourceFlags,
            $destGuid,
            $destFlags,
            $infoGuid,
            $currentHp ?? $maxHp,
            $maxHp,
            $amount,
            $amount,
            $overKill,
            $absorbed,
        ));
    }

    private function absorbedMiss(int $offsetMs, string $sourceGuid, string $sourceFlags, string $destGuid, string $destFlags, int $amount): ?BaseEvent
    {
        return $this->parse($offsetMs, sprintf(
            'SPELL_MISSED,%s,"Source",%s,0x80000000,%s,"Target",%s,0x80000000,1242035,"Worldsoul Aegis",0x8,ABSORB,nil,%d,%d,nil,ST',
            $sourceGuid,
            $sourceFlags,
            $destGuid,
            $destFlags,
            $amount,
            $amount,
        ));
    }

    private function heal(int $offsetMs, string $sourceGuid, string $destGuid, int $spellId, int $amount, int $overHealing): ?BaseEvent
    {
        return $this->parse($offsetMs, sprintf(
            'SPELL_HEAL,%s,"Healer",0xa48,0x80000000,%s,"Target",0xa48,0x80000000,%d,"Mend",0x8,%s,0000000000000000,9000,10000,0,0,1470,0,0,0,0,9916,9916,0,4593.88,-5211.15,2514,0.1991,90,%d,%d,%d,0,nil',
            $sourceGuid,
            $destGuid,
            $spellId,
            $destGuid,
            $amount,
            $amount,
            $overHealing,
        ));
    }

    private function cast(int $offsetMs, string $sourceGuid, int $spellId, string $eventName = 'SPELL_CAST_START'): ?BaseEvent
    {
        if ($eventName === 'SPELL_CAST_SUCCESS') {
            return $this->parse($offsetMs, sprintf(
                'SPELL_CAST_SUCCESS,%s,"Caster",0xa48,0x80000000,0000000000000000,nil,0x80000000,0x80000000,%d,"Spell",0x1,%s,0000000000000000,9000,10000,0,0,1470,0,0,0,3,21,100,0,4578.53,-5212.16,2514,4.2080,92',
                $sourceGuid,
                $spellId,
                $sourceGuid,
            ));
        }

        return $this->parse($offsetMs, sprintf(
            '%s,%s,"Caster",0xa48,0x80000000,0000000000000000,nil,0x80000000,0x80000000,%d,"Spell",0x1',
            $eventName,
            $sourceGuid,
            $spellId,
        ));
    }

    private function summon(int $offsetMs, string $sourceGuid, string $sourceFlags, string $destGuid): ?BaseEvent
    {
        return $this->parse($offsetMs, sprintf(
            'SPELL_SUMMON,%s,"Summoner",%s,0x80000000,%s,"Summon",0xa48,0x80000000,1235635,"Summon",0x10',
            $sourceGuid,
            $sourceFlags,
            $destGuid,
        ));
    }

    private function unitDied(
        int    $offsetMs,
        string $destGuid,
        string $destFlags = self::FLAGS_HOSTILE,
        bool   $unconscious = false,
        string $eventName = 'UNIT_DIED',
    ): ?BaseEvent {
        return $this->parse($offsetMs, sprintf('%s,0000000000000000,nil,0x80000000,0x80000000,%s,"Target",%s,0x80000000,%d', $eventName, $destGuid, $destFlags, $unconscious ? 1 : 0));
    }

    /**
     * A SPELL_AURA_APPLIED of a debuff by the player on $destGuid.
     */
    private function auraApplied(int $offsetMs, string $destGuid, int $spellId): ?BaseEvent
    {
        return $this->parse($offsetMs, sprintf(
            'SPELL_AURA_APPLIED,%s,"Source",%s,0x80000000,%s,"Target",%s,0x80000000,%d,"Spell",0x20,DEBUFF',
            self::PLAYER_GUID,
            self::FLAGS_PLAYER,
            $destGuid,
            self::FLAGS_HOSTILE,
            $spellId,
        ));
    }

    private function challengeModeStart(int $offsetMs): ?BaseEvent
    {
        return $this->parse($offsetMs, 'CHALLENGE_MODE_START,"Freehold",1754,245,16,[9,124]');
    }

    /**
     * A real COMBATANT_INFO line of a Destruction warlock (spec 267).
     */
    private function combatantInfo(int $offsetMs): ?BaseEvent
    {
        $lines = file(base_path('tests/CombatLogs/mn_s1/WoWCombatLog-061126_213150_10_pit-of-saron_events.txt'));
        $this->assertIsArray($lines);
        $line = collect($lines)->first(static fn(string $line) => str_contains($line, '  COMBATANT_INFO,'));
        $this->assertIsString($line);

        return $this->parse($offsetMs, trim(explode('  ', $line, 2)[1]));
    }

    private function parse(int $offsetMs, string $eventData): ?BaseEvent
    {
        // Carbon's addMilliseconds() drops the milliseconds when the addition crosses a minute
        $timestamp = Carbon::createFromTimestampMs(Carbon::createStrict(2026, 11, 21, 17, 17, 53)->getTimestampMs() + $offsetMs)->format('m/d/Y H:i:s.v');

        return new CombatLogEntry(sprintf('%s2  %s', $timestamp, $eventData))->parseEvent();
    }

    private function cleanUpTestData(): void
    {
        CombatLogNpcWorthObservation::query()->whereIn('combat_log_path', [self::COMBAT_LOG_PATH, self::OTHER_COMBAT_LOG_PATH])->delete();
        CombatLogPullObservation::query()->whereIn('combat_log_path', [self::COMBAT_LOG_PATH, self::OTHER_COMBAT_LOG_PATH])->delete();
    }
}
