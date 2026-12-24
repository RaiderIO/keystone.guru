<?php

namespace Tests\Feature\App\Service\CombatLog\FactSet;

use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\SpellProperty;
use App\Models\Dungeon;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcAggressiveness;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellDungeon;
use App\Service\CombatLog\DataExtractors\Logging\ImmunityBypassDataExtractorLoggingInterface;
use App\Service\CombatLog\DataExtractors\Logging\SpellCounterDataExtractorLoggingInterface;
use App\Service\CombatLog\Dtos\DataExtraction\ExtractedDataResult;
use App\Service\CombatLog\FactSet\ImmunityBypassFactsPersister;
use App\Service\CombatLog\FactSet\SpellCounterFactsPersister;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Another worker inserts the (NPC, spell) pair after this one loaded the NPC's spells: the persister must not
 * report or audit a row it did not write.
 */
#[Group('CombatLog')]
#[Group('FactsPersisterNpcSpellRace')]
#[Group(Tier::FULL)]
final class FactsPersisterNpcSpellRaceTest extends PublicTestCase
{
    private const int    NPC_ID          = 999661;
    private const int    SPELL_ID        = 999662;
    private const string COMBAT_LOG_PATH = '/tmp/test-6341-race.log';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_staleness.event_density_gate_enabled' => false]);

        $this->app->bind(
            ImmunityBypassDataExtractorLoggingInterface::class,
            fn() => Mockery::mock(ImmunityBypassDataExtractorLoggingInterface::class)->shouldIgnoreMissing(),
        );
        $this->app->bind(
            SpellCounterDataExtractorLoggingInterface::class,
            fn() => Mockery::mock(SpellCounterDataExtractorLoggingInterface::class)->shouldIgnoreMissing(),
        );

        $this->deleteTestRows();
        $this->createTestNpc();
        $this->createTestSpell();
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $this->deleteTestRows();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function applyBypassObservations_givenThePairInsertedAfterTheNpcSpellsWereLoaded_writesNoSpellAssignedEvent(): void
    {
        // Arrange
        $persister = app(ImmunityBypassFactsPersister::class);
        $result    = new ExtractedDataResult();
        $this->insertThePairOnceTheNpcSpellsAreLoaded();

        // Act
        $this->invokePrivate($persister, 'applyBypassObservations', [
            $result,
            [$this->observation(SpellProperty::BypassDivineShield)],
            self::COMBAT_LOG_PATH,
            Carbon::now(),
        ]);

        // Assert
        $this->assertSame(1, NpcSpell::query()->where('npc_id', self::NPC_ID)->where('spell_id', self::SPELL_ID)->count());
        $this->assertSame(0, $this->spellAssignedEventCount());
        $this->assertSame(0, $result->toArray()['createdNpcSpells']);
    }

    #[Test]
    public function applyCounterObservations_givenThePairInsertedAfterTheNpcSpellsWereLoaded_writesNoSpellAssignedEvent(): void
    {
        // Arrange
        $persister = app(SpellCounterFactsPersister::class);
        $result    = new ExtractedDataResult();
        $this->insertThePairOnceTheNpcSpellsAreLoaded();

        // Act
        $this->invokePrivate($persister, 'applyCounterObservations', [
            $result,
            [$this->observation(SpellProperty::CounterVanish)],
            self::COMBAT_LOG_PATH,
            Carbon::now(),
        ]);

        // Assert
        $this->assertSame(1, NpcSpell::query()->where('npc_id', self::NPC_ID)->where('spell_id', self::SPELL_ID)->count());
        $this->assertSame(0, $this->spellAssignedEventCount());
        $this->assertSame(0, $result->toArray()['createdNpcSpells']);
    }

    private function insertThePairOnceTheNpcSpellsAreLoaded(): void
    {
        $inserted = false;
        DB::listen(static function (QueryExecuted $query) use (&$inserted): void {
            if ($inserted || !str_starts_with($query->sql, 'select * from `npc_spells`')) {
                return;
            }

            $inserted = true;
            NpcSpell::query()->insert(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        });
    }

    /**
     * @return array{spell_id: int, property: SpellProperty, npc_id: int, dungeon_id: int}
     */
    private function observation(SpellProperty $property): array
    {
        return [
            'spell_id'   => self::SPELL_ID,
            'property'   => $property,
            'npc_id'     => self::NPC_ID,
            'dungeon_id' => Dungeon::query()->firstOrFail()->id,
        ];
    }

    /**
     * @param list<mixed> $arguments
     */
    private function invokePrivate(object $persister, string $method, array $arguments): void
    {
        new ReflectionMethod($persister, $method)->invokeArgs($persister, $arguments);
    }

    private function spellAssignedEventCount(): int
    {
        return CombatLogNpcEvent::query()
            ->where('npc_id', self::NPC_ID)
            ->where('event_type', CombatLogNpcEventType::SpellAssigned->value)
            ->where('model_id', self::SPELL_ID)
            ->count();
    }

    private function createTestNpc(): void
    {
        Npc::query()->create([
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

    private function createTestSpell(): void
    {
        Spell::query()->create([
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
        ]);
    }

    private function deleteTestRows(): void
    {
        NpcSpell::query()->where('npc_id', self::NPC_ID)->delete();
        SpellDungeon::query()->where('spell_id', self::SPELL_ID)->delete();
        CombatLogNpcEvent::query()->where('npc_id', self::NPC_ID)->delete();
        CombatLogSpellEvent::query()->where('spell_id', self::SPELL_ID)->delete();
        Npc::query()->whereKey(self::NPC_ID)->delete();
        Spell::query()->whereKey(self::SPELL_ID)->delete();
    }
}
