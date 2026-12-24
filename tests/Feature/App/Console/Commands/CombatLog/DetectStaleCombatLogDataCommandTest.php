<?php

namespace Tests\Feature\App\Console\Commands\CombatLog;

use App\Console\Commands\CombatLog\DetectStaleCombatLogDataCommand;
use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\SpellProperty;
use App\Models\GameServerRegion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\KnownSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellCounter;
use App\Models\Spell\SpellDungeon;
use App\Models\Spell\SpellImmunity;
use App\Models\Spell\SpellMissType;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Attributes\SlowTest;
use Tests\Feature\Traits\TravelsToSeasonlessExpansion;
use Tests\TestCases\PublicTestCase;

#[Group('DetectStaleCombatLogDataCommand')]
#[SlowTest]
final class DetectStaleCombatLogDataCommandTest extends PublicTestCase
{
    use TravelsToSeasonlessExpansion;

    private const int NPC_ID        = 9995099;
    private const int SPELL_ID      = 9995098;
    private const int FILLER_NPC_ID = 9995096;
    private const int OTHER_NPC_ID  = 9995095;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        // These cases pin the pipeline itself; the density gate on its events is CombatLogActivityEventServiceTest's
        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        // The staleness/prune cutoffs are now derived from the full, global contents of both
        // observation tables, so a leftover row from real data or a sibling test would silently
        // shift which index a date lands on. Wrap both connections in a transaction for the
        // duration of the test and roll back in tearDown() — this both empties the observation
        // tables for a clean, controlled slate AND undoes any real npc_characteristics/spells
        // rows the command mutates while scanning every current-season fact against that empty
        // slate (those rows are combat-log-derived and not recoverable, so a plain
        // truncate-and-restore of only the observation tables is not safe here).
        // The default connection is 'phpunit' in the test environment (config/database.php), not
        // 'mysql' — use the unqualified DB facade so this targets whichever connection the models
        // actually resolve to.
        DB::beginTransaction();
        DB::connection('combatlog')->beginTransaction();

        CombatLogNpcCharacteristicObservation::query()->toBase()->delete();
        CombatLogSpellPropertyObservation::query()->toBase()->delete();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            DB::rollBack();
            DB::connection('combatlog')->rollBack();
        } finally {
            parent::tearDown();
        }
    }

    private function createTestNpc(): Npc
    {
        return Npc::create([
            'id'                => self::NPC_ID,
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
     * @param array<string, mixed> $overrides
     */
    private function createTestSpell(array $overrides = []): Spell
    {
        return Spell::create(array_merge([
            'id'              => self::SPELL_ID,
            'game_version_id' => 1,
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

    private function createNpcCharacteristicObservation(Carbon $observedOn): void
    {
        CombatLogNpcCharacteristicObservation::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
            'observed_on'       => $observedOn->toDateString(),
            'combat_log_path'   => '/tmp/test.log',
        ]);
    }

    private function createSpellPropertyObservation(SpellProperty $property, Carbon $observedOn): void
    {
        CombatLogSpellPropertyObservation::create([
            'spell_id'        => self::SPELL_ID,
            'property'        => $property,
            'observed_on'     => $observedOn->toDateString(),
            'combat_log_path' => '/tmp/test.log',
        ]);
    }

    /**
     * Seeds $count distinct data-days (unrelated to the NPC/spell under test) so the command has
     * enough observation history to derive a staleness/prune cutoff from. Days run from
     * $startDaysAgo back to $startDaysAgo + $count - 1, relative to $mostRecent (defaults to now).
     */
    private function seedObservationDays(int $count, int $startDaysAgo = 0, ?Carbon $mostRecent = null): void
    {
        $mostRecent ??= now();

        for ($i = 0; $i < $count; $i++) {
            CombatLogNpcCharacteristicObservation::create([
                'npc_id'            => self::FILLER_NPC_ID,
                'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
                'observed_on'       => $mostRecent->copy()->subDays($startDaysAgo + $i)->toDateString(),
                'combat_log_path'   => '/tmp/filler.log',
            ]);
        }
    }

    private function getCurrentSeasonDungeonId(): int
    {
        $currentSeason = app(SeasonServiceInterface::class)->getCurrentSeason(GameServerRegion::getDefaultRegion());
        $this->assertNotNull($currentSeason);

        return $currentSeason
            ->seasonDungeons()
            ->value('dungeon_id');
    }

    private function linkNpcToCurrentSeason(): void
    {
        NpcDungeon::create([
            'npc_id'     => self::NPC_ID,
            'dungeon_id' => $this->getCurrentSeasonDungeonId(),
        ]);
    }

    private function linkSpellToCurrentSeason(): void
    {
        SpellDungeon::create([
            'spell_id'   => self::SPELL_ID,
            'dungeon_id' => $this->getCurrentSeasonDungeonId(),
        ]);
    }

    #[Test]
    public function handle_givenRowsForABlockedSpell_removesThemAndKeepsOtherSpells(): void
    {
        // Arrange - the same rows for a blocked spell and an ordinary one; no observation history, so the stale
        // phases skip and only the blocked spell cleanup can remove anything
        $blockedSpellId = KnownSpell::MeerahsJukebox->value;
        $dungeonId      = $this->getCurrentSeasonDungeonId();
        $this->createTestNpc();
        $this->createTestSpell();
        foreach ([$blockedSpellId, self::SPELL_ID] as $spellId) {
            NpcSpell::create(['npc_id' => self::NPC_ID, 'spell_id' => $spellId]);
            SpellDungeon::query()->insertOrIgnore(['spell_id' => $spellId, 'dungeon_id' => $dungeonId]);
            CombatLogNpcEvent::create([
                'npc_id'          => self::NPC_ID,
                'event_type'      => CombatLogNpcEventType::SpellAssigned,
                'model_class'     => Spell::class,
                'model_id'        => $spellId,
                'combat_log_path' => '/tmp/test.log',
            ]);
            CombatLogSpellEvent::create([
                'spell_id'        => $spellId,
                'event_type'      => CombatLogSpellEventType::PropertyChanged,
                'property'        => SpellProperty::Aura,
                'combat_log_path' => '/tmp/test.log',
            ]);
            CombatLogSpellPropertyObservation::create([
                'spell_id'        => $spellId,
                'property'        => SpellProperty::Aura,
                'observed_on'     => now()->toDateString(),
                'combat_log_path' => '/tmp/test.log',
            ]);
        }

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('npc_spells', ['spell_id' => $blockedSpellId]);
        $this->assertDatabaseMissing('spell_dungeons', ['spell_id' => $blockedSpellId]);
        $this->assertDatabaseMissing('combat_log_npc_events', ['model_class' => Spell::class, 'model_id' => $blockedSpellId], 'combatlog');
        $this->assertDatabaseMissing('combat_log_spell_events', ['spell_id' => $blockedSpellId], 'combatlog');
        $this->assertDatabaseMissing('combat_log_spell_property_observations', ['spell_id' => $blockedSpellId], 'combatlog');

        $this->assertDatabaseHas('npc_spells', ['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        $this->assertDatabaseHas('spell_dungeons', ['spell_id' => self::SPELL_ID, 'dungeon_id' => $dungeonId]);
        $this->assertDatabaseHas('combat_log_npc_events', ['model_class' => Spell::class, 'model_id' => self::SPELL_ID], 'combatlog');
        $this->assertDatabaseHas('combat_log_spell_events', ['spell_id' => self::SPELL_ID], 'combatlog');
        $this->assertDatabaseHas('combat_log_spell_property_observations', ['spell_id' => self::SPELL_ID], 'combatlog');
    }

    #[Test]
    public function handle_givenStaleNpcCharacteristic_removesNpcCharacteristicAndCreatesRemovedEvent(): void
    {
        // Arrange
        $windowDays       = config('keystoneguru.combat_log_staleness.observation_window_days');
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->seedObservationDays($windowDays + 1);
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        // Outside the populated window entirely — genuinely stale, not merely recent-but-old.
        $this->createNpcCharacteristicObservation(now()->subDays($windowDays + 10));

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseHas('combat_log_npc_events', [
            'npc_id'      => self::NPC_ID,
            'event_type'  => CombatLogNpcEventType::CharacteristicRemoved->value,
            'model_class' => Characteristic::class,
            'model_id'    => $characteristicId,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenStaleNpcCharacteristicMovedToAnotherNpcAfterItWasRead_keepsItAndCreatesNoRemovedEvent(): void
    {
        // Arrange
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        $this->seedObservationDays((int)config('keystoneguru.combat_log_staleness.observation_window_days') + 1);
        $characteristic = NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
        ]);

        $moved = 0;
        DB::connection('combatlog')->beforeExecuting(static function (string $query) use ($characteristic, &$moved): void {
            // The read of the observations sits between the read of the characteristics and the delete
            if ($moved === 0 && str_starts_with($query, 'select `npc_id`, `characteristic_id` from `combat_log_npc_characteristic_observations`')) {
                $moved = NpcCharacteristic::query()->whereKey($characteristic->id)->update(['npc_id' => self::OTHER_NPC_ID]);
            }
        });

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertSame(1, $moved);
        $this->assertSame(self::OTHER_NPC_ID, NpcCharacteristic::query()->whereKey($characteristic->id)->value('npc_id'));
        $this->assertFalse(CombatLogNpcEvent::query()->where('npc_id', self::NPC_ID)->exists());
    }

    #[Test]
    public function handle_givenFreshNpcCharacteristic_doesNothing(): void
    {
        // Arrange
        $windowDays       = config('keystoneguru.combat_log_staleness.observation_window_days');
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        // A populated window whose most recent data-day is the fact's own observation.
        $this->seedObservationDays($windowDays, 1);
        $this->createNpcCharacteristicObservation(now());

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseMissing('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicRemoved->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenStaleNpcCharacteristicNotInCurrentSeason_keepsNpcCharacteristic(): void
    {
        // Arrange
        $windowDays       = config('keystoneguru.combat_log_staleness.observation_window_days');
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->seedObservationDays($windowDays + 1);
        $this->createTestNpc();
        // Deliberately do NOT link NPC to any current-season dungeon
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->createNpcCharacteristicObservation(now()->subDays($windowDays + 10));

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert — characteristic must be preserved because the NPC is not in the current season
        $this->assertDatabaseHas('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseMissing('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicRemoved->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenStaleSpellProperty_clearsPropertyAndCreatesRemovedEvent(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays + 1);
        $this->createTestSpell(['aura' => true]);
        $this->linkSpellToCurrentSeason();
        $this->createSpellPropertyObservation(
            SpellProperty::Aura,
            now()->subDays($windowDays + 10),
        );

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'aura' => false]);
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::Aura->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenRarelyObservedStaleSpellPropertyAndGateEnabled_clearsPropertyButCreatesNoEvent(): void
    {
        // Arrange - the spell is seen daily through its debuff, its aura only on 2 of 13 days
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.event_density_gate_enabled' => true,
        ]);
        $this->createTestSpell(['aura' => true]);
        $this->linkSpellToCurrentSeason();
        foreach (range(0, 12) as $daysAgo) {
            $this->createSpellPropertyObservation(SpellProperty::Debuff, now()->subDays($daysAgo));
        }
        $this->createSpellPropertyObservation(SpellProperty::Aura, now()->subDays(11));
        $this->createSpellPropertyObservation(SpellProperty::Aura, now()->subDays(12));

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'aura' => false]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenReliablyObservedStaleSpellPropertyAndGateEnabled_clearsPropertyAndCreatesEventWithEvidence(): void
    {
        // Arrange - the spell is seen daily through its debuff, its aura on 9 of 13 days until 4 days ago
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.event_density_gate_enabled' => true,
        ]);
        $this->createTestSpell(['aura' => true]);
        $this->linkSpellToCurrentSeason();
        foreach (range(0, 12) as $daysAgo) {
            $this->createSpellPropertyObservation(SpellProperty::Debuff, now()->subDays($daysAgo));
        }
        foreach (range(4, 12) as $daysAgo) {
            $this->createSpellPropertyObservation(SpellProperty::Aura, now()->subDays($daysAgo));
        }

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'aura' => false]);
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'     => self::SPELL_ID,
            'event_type'   => CombatLogSpellEventType::PropertyRemoved->value,
            'property'     => SpellProperty::Aura->value,
            'fact_days'    => 9,
            'subject_days' => 13,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenFreshSpellProperty_doesNothing(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->createTestSpell(['aura' => true]);
        $this->linkSpellToCurrentSeason();
        $this->seedObservationDays($windowDays, 1);
        $this->createSpellPropertyObservation(SpellProperty::Aura, now());

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'aura' => true]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenStaleSpellCounter_clearsCounterBitAndCreatesRemovedEvent(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays + 1);
        $this->createTestSpell(['counters_mask' => SpellCounter::Vanish->value]);
        $this->linkSpellToCurrentSeason();
        $this->createSpellPropertyObservation(
            SpellProperty::CounterVanish,
            now()->subDays($windowDays + 10),
        );

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'counters_mask' => 0]);
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::CounterVanish->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenFreshSpellCounter_doesNothing(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->createTestSpell(['counters_mask' => SpellCounter::Vanish->value]);
        $this->linkSpellToCurrentSeason();
        $this->seedObservationDays($windowDays, 1);
        $this->createSpellPropertyObservation(SpellProperty::CounterVanish, now());

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'counters_mask' => SpellCounter::Vanish->value]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::CounterVanish->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenStaleImmunityBypass_clearsImmunityBitAndCreatesRemovedEvent(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays + 1);
        $this->createTestSpell(['bypasses_immunities_mask' => SpellImmunity::DivineShield->value]);
        $this->linkSpellToCurrentSeason();
        $this->createSpellPropertyObservation(
            SpellProperty::BypassDivineShield,
            now()->subDays($windowDays + 10),
        );

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'bypasses_immunities_mask' => 0]);
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::BypassDivineShield->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenFreshImmunityBypass_doesNothing(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->createTestSpell(['bypasses_immunities_mask' => SpellImmunity::DivineShield->value]);
        $this->linkSpellToCurrentSeason();
        $this->seedObservationDays($windowDays, 1);
        $this->createSpellPropertyObservation(SpellProperty::BypassDivineShield, now());

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'bypasses_immunities_mask' => SpellImmunity::DivineShield->value]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::BypassDivineShield->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenStaleSpellPropertyNotInCurrentSeason_keepsSpellProperty(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays + 1);
        $this->createTestSpell(['aura' => true]);
        // Deliberately do NOT link Spell to any current-season dungeon
        $this->createSpellPropertyObservation(
            SpellProperty::Aura,
            now()->subDays($windowDays + 10),
        );

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert — property must be preserved because the spell is not in the current season
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'aura' => true]);
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenNoCurrentSeason_skipsStaleDetectionButPrunesObservations(): void
    {
        // Arrange - the current expansion's first season has not started, so the site shows the previous season
        $this->travelToSeasonlessExpansion();
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.observation_retention_days' => 5,
        ]);

        // A continuous 5-day window (today .. 4 days ago); retaining 5 data-days puts the prune
        // cutoff at the 5th most recent one, 4 days ago, and the staleness cutoff at 3 days ago.
        $this->seedObservationDays(5);

        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->createTestNpc();
        // Linked to a dungeon of the season the site shows and last seen before the staleness cutoff, so only
        // the current expansion having no season keeps the characteristic
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        // Older than the prune cutoff (pruned), and on the prune cutoff itself (kept).
        $this->createNpcCharacteristicObservation(now()->subDays(5));
        $this->createNpcCharacteristicObservation(now()->subDays(4));

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert — characteristic kept (no season → skip stale detection)
        $this->assertDatabaseHas('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseMissing('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicRemoved->value,
        ], 'combatlog');
        // Assert — old observation pruned, recent one kept
        $this->assertSame(1, CombatLogNpcCharacteristicObservation::where('npc_id', self::NPC_ID)->count());
    }

    #[Test]
    public function handle_givenNoObservationsToday_keepsDataAndCreatesNoRemovedEvents(): void
    {
        // Arrange
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $baseline   = now();

        // A populated window ending "today" (the baseline), with the facts under test observed
        // on that same baseline day.
        $this->seedObservationDays($windowDays + 1, 0, $baseline);

        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->createNpcCharacteristicObservation($baseline);

        $this->createTestSpell(['aura' => true]);
        $this->linkSpellToCurrentSeason();
        $this->createSpellPropertyObservation(SpellProperty::Aura, $baseline);

        try {
            // Simulate a drought: several days pass with no new ingest at all, so no new data-day
            // ever enters the observation tables.
            Carbon::setTestNow($baseline->copy()->addDays($windowDays + 3));

            // Act
            $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

            // Assert — the Compendium freezes: nothing decayed because the cutoff never moved.
            $this->assertDatabaseHas('npc_characteristics', [
                'npc_id'            => self::NPC_ID,
                'characteristic_id' => $characteristicId,
            ]);
            $this->assertDatabaseMissing('combat_log_npc_events', [
                'npc_id'     => self::NPC_ID,
                'event_type' => CombatLogNpcEventType::CharacteristicRemoved->value,
            ], 'combatlog');

            $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'aura' => true]);
            $this->assertDatabaseMissing('combat_log_spell_events', [
                'spell_id'   => self::SPELL_ID,
                'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            ], 'combatlog');
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function handle_givenContinuousIngest_removesStaleDataAsBefore(): void
    {
        // Arrange — regression guard on the cutoff index: under continuous ingest, a fact last
        // observed exactly window+1 data-days ago must still be removed.
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays + 2);

        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->createNpcCharacteristicObservation(now()->subDays($windowDays + 1));

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseHas('combat_log_npc_events', [
            'npc_id'      => self::NPC_ID,
            'event_type'  => CombatLogNpcEventType::CharacteristicRemoved->value,
            'model_class' => Characteristic::class,
            'model_id'    => $characteristicId,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenFewerObservationDaysThanWindow_removesNothing(): void
    {
        // Arrange — only window_days distinct data-days exist, one short of the window+1 needed
        // to define a staleness cutoff at all.
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays);

        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert — not enough evidence to call anything stale
        $this->assertDatabaseHas('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseMissing('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicRemoved->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenFewerObservationDaysThanRetention_prunesNothing(): void
    {
        // Arrange — retention_days-1 distinct data-days exist, one short of the retention_days
        // needed to define a prune cutoff at all. Offset them well into the past (not ending
        // "today") so the old calendar-based cutoff would have pruned every one of them —
        // otherwise this test would pass vacuously even with the null-guard removed.
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.observation_retention_days' => 5,
        ]);
        $this->seedObservationDays(4, 10);

        $countBefore = CombatLogNpcCharacteristicObservation::count();

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert — not enough evidence to prune anything, even the oldest of these rows
        $this->assertSame($countBefore, CombatLogNpcCharacteristicObservation::count());
    }

    #[Test]
    public function handle_givenRetentionOfFiveDataDays_prunesObservationsOlderThanFifthDataDay(): void
    {
        // Arrange — pin both cutoffs so the derived dates are predictable
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.observation_retention_days' => 5,
        ]);

        // A continuous 5-day window (today .. 4 days ago) so the staleness cutoff lands at
        // 3 days ago and the prune cutoff at 4 days ago.
        $this->seedObservationDays(5);

        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
        ]);

        // 3 days old → at the staleness cutoff, and within the prune window → kept
        $this->createNpcCharacteristicObservation(now()->subDays(3));
        // 5 days old → older than the prune cutoff (4 days ago) → pruned
        CombatLogNpcCharacteristicObservation::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
            'observed_on'       => now()->subDays(5)->toDateString(),
            'combat_log_path'   => '/tmp/old.log',
        ]);

        $this->createTestSpell(['aura' => true]);
        $this->linkSpellToCurrentSeason();
        // 3 days old → kept
        $this->createSpellPropertyObservation(SpellProperty::Aura, now()->subDays(3));
        // 5 days old → pruned
        CombatLogSpellPropertyObservation::create([
            'spell_id'        => self::SPELL_ID,
            'property'        => SpellProperty::Aura,
            'observed_on'     => now()->subDays(5)->toDateString(),
            'combat_log_path' => '/tmp/old.log',
        ]);

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert NPC observations: 3-day-old kept, 5-day-old pruned
        $this->assertSame(
            1,
            CombatLogNpcCharacteristicObservation::where('npc_id', self::NPC_ID)->count(),
        );
        $this->assertDatabaseHas('combat_log_npc_characteristic_observations', [
            'npc_id'          => self::NPC_ID,
            'combat_log_path' => '/tmp/test.log',
        ], 'combatlog');

        // Assert spell observations: 3-day-old kept, 5-day-old pruned
        $this->assertSame(
            1,
            CombatLogSpellPropertyObservation::where('spell_id', self::SPELL_ID)->count(),
        );
        $this->assertDatabaseHas('combat_log_spell_property_observations', [
            'spell_id'        => self::SPELL_ID,
            'combat_log_path' => '/tmp/test.log',
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenRetentionLongerThanStalenessWindow_keepsObservationsBeyondTheStalenessCutoff(): void
    {
        // Arrange — this is the #4356 change itself: the prune cutoff is no longer derived from the
        // staleness window, so history that the sweep no longer considers "fresh" is still retained
        // for later observation-density analysis. Under the pre-#4356 rule the prune cutoff sat at
        // dataDates[window + 1] = 4 days ago and the 6-day-old row below would have been deleted.
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.observation_retention_days' => 10,
        ]);

        // A continuous 12-day window (today .. 11 days ago) so the prune cutoff lands on the 10th
        // most recent data-day, 9 days ago.
        $this->seedObservationDays(12);

        // 6 days old → past the staleness cutoff (3 days ago) but inside the retained 10 data-days
        $this->createNpcCharacteristicObservation(now()->subDays(6));
        // 11 days old → older than the prune cutoff (9 days ago) → pruned
        CombatLogNpcCharacteristicObservation::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN],
            'observed_on'       => now()->subDays(11)->toDateString(),
            'combat_log_path'   => '/tmp/old.log',
        ]);

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert — only the row beyond the retention window is gone
        $this->assertSame(1, CombatLogNpcCharacteristicObservation::where('npc_id', self::NPC_ID)->count());
        $this->assertDatabaseHas('combat_log_npc_characteristic_observations', [
            'npc_id'          => self::NPC_ID,
            'combat_log_path' => '/tmp/test.log',
        ], 'combatlog');
        $this->assertDatabaseMissing('combat_log_npc_characteristic_observations', [
            'npc_id'          => self::NPC_ID,
            'combat_log_path' => '/tmp/old.log',
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenRetentionShorterThanWindowPlusTwo_clampsPruneCutoffToTheOldBehaviour(): void
    {
        // Arrange — a misconfigured retention shorter than the staleness window would prune the very
        // observations the sweep reads, making every fact look stale. Observation rows cannot be
        // restored from a seeder, so the command clamps to window + 2 instead of obeying it.
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.observation_retention_days' => 1,
        ]);

        // A continuous 8-day window; the clamped retention of 5 puts the prune cutoff 4 days ago.
        $this->seedObservationDays(8);

        // 3 days old → inside the clamped retention → kept (an unclamped retention of 1 would have
        // pruned everything older than today)
        $this->createNpcCharacteristicObservation(now()->subDays(3));
        // 7 days old → older than the clamped prune cutoff → pruned
        CombatLogNpcCharacteristicObservation::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN],
            'observed_on'       => now()->subDays(7)->toDateString(),
            'combat_log_path'   => '/tmp/old.log',
        ]);

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertSame(1, CombatLogNpcCharacteristicObservation::where('npc_id', self::NPC_ID)->count());
        $this->assertDatabaseHas('combat_log_npc_characteristic_observations', [
            'npc_id'          => self::NPC_ID,
            'combat_log_path' => '/tmp/test.log',
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenRetentionChanged_leavesTheStalenessCutoffUntouched(): void
    {
        // Arrange — regression guard: extending retention must not change *when* a fact expires.
        // A fact last observed window + 1 data-days ago is still removed, exactly as before #4356.
        config([
            'keystoneguru.combat_log_staleness.observation_window_days'    => 3,
            'keystoneguru.combat_log_staleness.observation_retention_days' => 30,
        ]);
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->seedObservationDays(6);
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->createNpcCharacteristicObservation(now()->subDays(4));

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert — removed on the staleness cutoff, yet its observation row is retained
        $this->assertDatabaseMissing('npc_characteristics', [
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $characteristicId,
        ]);
        $this->assertDatabaseHas('combat_log_npc_events', [
            'npc_id'      => self::NPC_ID,
            'event_type'  => CombatLogNpcEventType::CharacteristicRemoved->value,
            'model_class' => Characteristic::class,
            'model_id'    => $characteristicId,
        ], 'combatlog');
        $this->assertSame(1, CombatLogNpcCharacteristicObservation::where('npc_id', self::NPC_ID)->count());
    }

    #[Test]
    public function handle_givenStaleSpellMissType_clearsOnlyThatMissTypeBitAndCreatesRemovedEvent(): void
    {
        // Arrange - interrupt stale, immune fresh: only the interrupt bit may go
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays + 1);
        $this->createTestSpell(['miss_types_mask' => SpellMissType::Interrupt->value | SpellMissType::Immune->value]);
        $this->linkSpellToCurrentSeason();
        $this->createSpellPropertyObservation(SpellProperty::MissInterrupt, now()->subDays($windowDays + 10));
        $this->createSpellPropertyObservation(SpellProperty::MissImmune, now());

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'miss_types_mask' => SpellMissType::Immune->value]);
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::MissInterrupt->value,
        ], 'combatlog');
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::MissImmune->value,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenFreshObservationOfAnotherCharacteristic_stillRemovesTheStaleCharacteristic(): void
    {
        // Arrange - one NPC, polymorph last seen long ago, stun seen today
        $windowDays  = config('keystoneguru.combat_log_staleness.observation_window_days');
        $polymorphId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $stunId      = Characteristic::ALL[Characteristic::CHARACTERISTIC_STUN];
        $this->seedObservationDays($windowDays + 1);
        $this->createTestNpc();
        $this->linkNpcToCurrentSeason();
        NpcCharacteristic::create(['npc_id' => self::NPC_ID, 'characteristic_id' => $polymorphId]);
        NpcCharacteristic::create(['npc_id' => self::NPC_ID, 'characteristic_id' => $stunId]);
        $this->createNpcCharacteristicObservation(now()->subDays($windowDays + 10));
        CombatLogNpcCharacteristicObservation::create([
            'npc_id'            => self::NPC_ID,
            'characteristic_id' => $stunId,
            'observed_on'       => now()->toDateString(),
            'combat_log_path'   => '/tmp/test.log',
        ]);

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseMissing('npc_characteristics', ['npc_id' => self::NPC_ID, 'characteristic_id' => $polymorphId]);
        $this->assertDatabaseHas('npc_characteristics', ['npc_id' => self::NPC_ID, 'characteristic_id' => $stunId]);
        $this->assertDatabaseHas('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicRemoved->value,
            'model_id'   => $polymorphId,
        ], 'combatlog');
        $this->assertDatabaseMissing('combat_log_npc_events', [
            'npc_id'     => self::NPC_ID,
            'event_type' => CombatLogNpcEventType::CharacteristicRemoved->value,
            'model_id'   => $stunId,
        ], 'combatlog');
    }

    #[Test]
    public function handle_givenFreshObservationOfAnotherProperty_stillClearsTheStaleProperty(): void
    {
        // Arrange - one spell, aura last seen long ago, debuff seen today
        $windowDays = config('keystoneguru.combat_log_staleness.observation_window_days');
        $this->seedObservationDays($windowDays + 1);
        $this->createTestSpell(['aura' => true, 'debuff' => true]);
        $this->linkSpellToCurrentSeason();
        $this->createSpellPropertyObservation(SpellProperty::Aura, now()->subDays($windowDays + 10));
        $this->createSpellPropertyObservation(SpellProperty::Debuff, now());

        // Act
        $this->artisan(DetectStaleCombatLogDataCommand::class)->assertSuccessful();

        // Assert
        $this->assertDatabaseHas('spells', ['id' => self::SPELL_ID, 'aura' => false, 'debuff' => true]);
        $this->assertDatabaseHas('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::Aura->value,
        ], 'combatlog');
        $this->assertDatabaseMissing('combat_log_spell_events', [
            'spell_id'   => self::SPELL_ID,
            'event_type' => CombatLogSpellEventType::PropertyRemoved->value,
            'property'   => SpellProperty::Debuff->value,
        ], 'combatlog');
    }
}
