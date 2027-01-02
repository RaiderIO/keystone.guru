<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\CombatLogNpcEvent;
use App\Models\CombatLog\CombatLogNpcEventType;
use App\Models\CombatLog\CombatLogSpellEvent;
use App\Models\CombatLog\CombatLogSpellEventType;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\CombatLog\SpellProperty;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellDungeon;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcCharacteristicObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcEventRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellEventRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellPropertyObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\Spell\SpellDungeonRepositoryInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The deletes of rows that no seeder can bring back: what goes, and above all what stays.
 */
#[Group('Repository')]
#[Group('CombatLog')]
#[Group(Tier::FULL)]
final class CombatLogDerivedRowDeletesTest extends PublicTestCase
{
    use RollsBackBothDatabases;

    private const int NPC_ID           = 9996001;
    private const int OTHER_NPC_ID     = 9996002;
    private const int SPELL_ID         = 9996011;
    private const int SECOND_SPELL_ID  = 9996012;
    private const int KEPT_SPELL_ID    = 9996013;
    private const int DUNGEON_ID       = 9996021;
    private const int OTHER_DUNGEON_ID = 9996022;
    private const int RUN_ID           = 1999600101;
    private const int OTHER_RUN_ID     = 1999600102;

    /** Nothing was observed or parsed this long ago, so a cutoff around it reaches only the rows of the test. */
    private const string CUTOFF_DATE = '1990-01-03';

    /**
     * @param class-string $repositoryInterface
     */
    #[Test]
    #[DataProvider('deleteBySpellIdsProvider')]
    public function deleteBySpellIds_givenSpellIds_deletesTheirRowsAndKeepsOtherSpells(string $repositoryInterface, string $row): void
    {
        // Arrange
        $gone = [
            $this->createRow($row, self::SPELL_ID, false),
            $this->createRow($row, self::SPELL_ID, true),
            $this->createRow($row, self::SECOND_SPELL_ID, false),
        ];
        $kept = [
            $this->createRow($row, self::KEPT_SPELL_ID, false),
            $this->createRow($row, self::KEPT_SPELL_ID, true),
        ];

        // Act
        $deleted = app($repositoryInterface)->deleteBySpellIds([self::SPELL_ID, self::SECOND_SPELL_ID]);

        // Assert
        $this->assertSurvivors($kept, $gone);
        $this->assertSame(3, $deleted);
    }

    /**
     * @param class-string $repositoryInterface
     */
    #[Test]
    #[DataProvider('deleteBySpellIdsProvider')]
    public function deleteBySpellIds_givenNoSpellIds_deletesNothing(string $repositoryInterface, string $row): void
    {
        // Arrange
        $kept = [$this->createRow($row, self::SPELL_ID, false)];

        // Act
        $deleted = app($repositoryInterface)->deleteBySpellIds([]);

        // Assert
        $this->assertSurvivors($kept, []);
        $this->assertSame(0, $deleted);
    }

    /**
     * @return array<string, array{class-string, string}>
     */
    public static function deleteBySpellIdsProvider(): array
    {
        return [
            'npc_spells'         => [NpcSpellRepositoryInterface::class, NpcSpell::class],
            'spell_dungeons'     => [SpellDungeonRepositoryInterface::class, SpellDungeon::class],
            'spell events'       => [CombatLogSpellEventRepositoryInterface::class, CombatLogSpellEvent::class],
            'spell observations' => [CombatLogSpellPropertyObservationRepositoryInterface::class, CombatLogSpellPropertyObservation::class],
        ];
    }

    #[Test]
    public function deleteSpellAssignedBySpellIds_givenSpellIds_deletesOnlySpellAssignedEventsOfThoseSpells(): void
    {
        // Arrange
        $gone = [
            $this->createNpcEvent(self::NPC_ID, CombatLogNpcEventType::SpellAssigned, Spell::class, self::SPELL_ID),
            $this->createNpcEvent(self::OTHER_NPC_ID, CombatLogNpcEventType::SpellAssigned, Spell::class, self::SPELL_ID),
            $this->createNpcEvent(self::NPC_ID, CombatLogNpcEventType::SpellAssigned, Spell::class, self::SECOND_SPELL_ID),
        ];
        $kept = [
            'another spell'       => $this->createNpcEvent(self::NPC_ID, CombatLogNpcEventType::SpellAssigned, Spell::class, self::KEPT_SPELL_ID),
            'another event type'  => $this->createNpcEvent(self::NPC_ID, CombatLogNpcEventType::CharacteristicRemoved, Spell::class, self::SPELL_ID),
            'another model class' => $this->createNpcEvent(self::NPC_ID, CombatLogNpcEventType::SpellAssigned, Characteristic::class, self::SPELL_ID),
        ];

        // Act
        $deleted = app(CombatLogNpcEventRepositoryInterface::class)->deleteSpellAssignedBySpellIds([self::SPELL_ID, self::SECOND_SPELL_ID]);

        // Assert
        $this->assertSurvivors($kept, $gone);
        $this->assertSame(3, $deleted);
    }

    #[Test]
    public function deleteSpellAssignedBySpellIds_givenNoSpellIds_deletesNothing(): void
    {
        // Arrange
        $kept = [$this->createNpcEvent(self::NPC_ID, CombatLogNpcEventType::SpellAssigned, Spell::class, self::SPELL_ID)];

        // Act
        $deleted = app(CombatLogNpcEventRepositoryInterface::class)->deleteSpellAssignedBySpellIds([]);

        // Assert
        $this->assertSurvivors($kept, []);
        $this->assertSame(0, $deleted);
    }

    #[Test]
    public function deleteByIdAndNpcId_givenARowOfTheNpc_deletesOnlyThatRow(): void
    {
        // Arrange
        $gone = $this->createNpcCharacteristic(self::NPC_ID, Characteristic::CHARACTERISTIC_POLYMORPH);
        $kept = [
            'another characteristic of the NPC' => $this->createNpcCharacteristic(self::NPC_ID, Characteristic::CHARACTERISTIC_STUN),
            'another NPC'                       => $this->createNpcCharacteristic(self::OTHER_NPC_ID, Characteristic::CHARACTERISTIC_POLYMORPH),
        ];

        // Act
        $deleted = app(NpcCharacteristicRepositoryInterface::class)->deleteByIdAndNpcId($gone->id, self::NPC_ID);

        // Assert
        $this->assertSurvivors($kept, [$gone]);
        $this->assertSame(1, $deleted);
    }

    #[Test]
    public function deleteByIdAndNpcId_givenARowThatMovedToAnotherNpc_keepsIt(): void
    {
        // Arrange
        $moved = $this->createNpcCharacteristic(self::OTHER_NPC_ID, Characteristic::CHARACTERISTIC_POLYMORPH);

        // Act
        $deleted = app(NpcCharacteristicRepositoryInterface::class)->deleteByIdAndNpcId($moved->id, self::NPC_ID);

        // Assert
        $this->assertSurvivors([$moved], []);
        $this->assertSame(0, $deleted);
    }

    #[Test]
    public function deleteObservedBefore_givenNpcCharacteristicObservations_keepsTheDayItselfAndLater(): void
    {
        // Arrange
        $gone = [
            $this->createNpcObservation(self::NPC_ID, '1990-01-02'),
            $this->createNpcObservation(self::OTHER_NPC_ID, '1990-01-01'),
        ];
        $kept = [
            'on the cutoff' => $this->createNpcObservation(self::NPC_ID, self::CUTOFF_DATE),
            'a day later'   => $this->createNpcObservation(self::NPC_ID, '1990-01-04'),
        ];

        // Act
        $deleted = app(CombatLogNpcCharacteristicObservationRepositoryInterface::class)->deleteObservedBefore(self::CUTOFF_DATE);

        // Assert
        $this->assertSurvivors($kept, $gone);
        $this->assertSame(2, $deleted);
    }

    #[Test]
    public function deleteObservedBefore_givenSpellPropertyObservations_keepsTheDayItselfAndLater(): void
    {
        // Arrange
        $gone = [
            $this->createSpellObservation(self::SPELL_ID, SpellProperty::Aura, '1990-01-02'),
            $this->createSpellObservation(self::KEPT_SPELL_ID, SpellProperty::Debuff, '1990-01-01'),
        ];
        $kept = [
            'on the cutoff' => $this->createSpellObservation(self::SPELL_ID, SpellProperty::Aura, self::CUTOFF_DATE),
            'a day later'   => $this->createSpellObservation(self::SPELL_ID, SpellProperty::Aura, '1990-01-04'),
        ];

        // Act
        $deleted = app(CombatLogSpellPropertyObservationRepositoryInterface::class)->deleteObservedBefore(self::CUTOFF_DATE);

        // Assert
        $this->assertSurvivors($kept, $gone);
        $this->assertSame(2, $deleted);
    }

    #[Test]
    public function deleteByRunId_givenARun_deletesOnlyItsRow(): void
    {
        // Arrange
        $gone = $this->createParsedCombatLog(self::RUN_ID, Carbon::now());
        $kept = [
            'another run' => $this->createParsedCombatLog(self::OTHER_RUN_ID, Carbon::now()),
            'no run'      => $this->createParsedCombatLog(null, Carbon::now()),
        ];

        // Act
        $deleted = app(ParsedCombatLogRepositoryInterface::class)->deleteByRunId(self::RUN_ID);

        // Assert
        $this->assertSurvivors($kept, [$gone]);
        $this->assertSame(1, $deleted);
    }

    #[Test]
    public function deleteCreatedBefore_givenRowsAroundTheCutoff_keepsTheCutoffItselfAndLater(): void
    {
        // Arrange
        $cutoff = Carbon::parse(self::CUTOFF_DATE)->setTime(12, 0);
        $gone   = [
            $this->createParsedCombatLog(self::RUN_ID, $cutoff->copy()->subSecond()),
            $this->createParsedCombatLog(null, $cutoff->copy()->subDay()),
        ];
        $kept = [
            'on the cutoff'  => $this->createParsedCombatLog(self::OTHER_RUN_ID, $cutoff),
            'a second later' => $this->createParsedCombatLog(null, $cutoff->copy()->addSecond()),
        ];

        // Act
        $deleted = app(ParsedCombatLogRepositoryInterface::class)->deleteCreatedBefore($cutoff, 10);

        // Assert
        $this->assertSurvivors($kept, $gone);
        $this->assertSame(2, $deleted);
    }

    #[Test]
    public function deleteCreatedBefore_givenMoreRowsThanTheLimit_deletesNoMoreThanTheLimit(): void
    {
        // Arrange
        $cutoff = Carbon::parse(self::CUTOFF_DATE);
        foreach ([1, 2, 3] as $days) {
            $this->createParsedCombatLog(null, $cutoff->copy()->subDays($days));
        }

        // Act
        $deleted = app(ParsedCombatLogRepositoryInterface::class)->deleteCreatedBefore($cutoff, 2);

        // Assert
        $this->assertSame(1, ParsedCombatLog::query()->where('created_at', '<', $cutoff)->count());
        $this->assertSame(2, $deleted);
    }

    /**
     * @param array<int|string, Model> $kept
     * @param array<int, Model>        $gone
     */
    private function assertSurvivors(array $kept, array $gone): void
    {
        foreach ($kept as $description => $model) {
            $this->assertTrue($model->newQuery()->whereKey($model->getKey())->exists(), sprintf('This row must survive: %s', $description));
        }
        foreach ($gone as $index => $model) {
            $this->assertFalse($model->newQuery()->whereKey($model->getKey())->exists(), sprintf('This row must be gone: %s', $index));
        }
    }

    /**
     * A row of the given model for the spell; $other makes it differ in everything but the spell.
     */
    private function createRow(string $modelClass, int $spellId, bool $other): Model
    {
        return match ($modelClass) {
            NpcSpell::class            => NpcSpell::create(['npc_id' => $other ? self::OTHER_NPC_ID : self::NPC_ID, 'spell_id' => $spellId]),
            SpellDungeon::class        => SpellDungeon::create(['spell_id' => $spellId, 'dungeon_id' => $other ? self::OTHER_DUNGEON_ID : self::DUNGEON_ID]),
            CombatLogSpellEvent::class => CombatLogSpellEvent::create([
                'spell_id'        => $spellId,
                'event_type'      => $other ? CombatLogSpellEventType::PropertyRemoved : CombatLogSpellEventType::PropertyChanged,
                'property'        => $other ? SpellProperty::Debuff : SpellProperty::Aura,
                'combat_log_path' => '/tmp/test.log',
            ]),
            default => $this->createSpellObservation($spellId, $other ? SpellProperty::Debuff : SpellProperty::Aura, $other ? '1990-01-01' : '1990-01-02'),
        };
    }

    private function createNpcEvent(int $npcId, CombatLogNpcEventType $eventType, string $modelClass, int $modelId): CombatLogNpcEvent
    {
        return CombatLogNpcEvent::create([
            'npc_id'          => $npcId,
            'event_type'      => $eventType,
            'model_class'     => $modelClass,
            'model_id'        => $modelId,
            'combat_log_path' => '/tmp/test.log',
        ]);
    }

    private function createNpcCharacteristic(int $npcId, string $characteristic): NpcCharacteristic
    {
        return NpcCharacteristic::create(['npc_id' => $npcId, 'characteristic_id' => Characteristic::ALL[$characteristic]]);
    }

    private function createNpcObservation(int $npcId, string $observedOn): CombatLogNpcCharacteristicObservation
    {
        return CombatLogNpcCharacteristicObservation::create([
            'npc_id'            => $npcId,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
            'observed_on'       => $observedOn,
            'combat_log_path'   => '/tmp/test.log',
        ]);
    }

    private function createSpellObservation(int $spellId, SpellProperty $property, string $observedOn): CombatLogSpellPropertyObservation
    {
        return CombatLogSpellPropertyObservation::create([
            'spell_id'        => $spellId,
            'property'        => $property,
            'observed_on'     => $observedOn,
            'combat_log_path' => '/tmp/test.log',
        ]);
    }

    private function createParsedCombatLog(?int $runId, Carbon $createdAt): ParsedCombatLog
    {
        return ParsedCombatLog::create(['run_id' => $runId, 'created_at' => $createdAt, 'updated_at' => $createdAt]);
    }
}
