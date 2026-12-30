<?php

namespace Tests\Feature\App\Repository\CombatLog;

use App\Models\Characteristic;
use App\Models\CombatLog\CombatLogNpcCharacteristicObservation;
use App\Models\CombatLog\CombatLogSpellPropertyObservation;
use App\Models\CombatLog\ParsedCombatLog;
use App\Models\CombatLog\SpellProperty;
use App\Models\Npc\NpcCharacteristic;
use App\Models\Npc\NpcDungeon;
use App\Models\Npc\NpcSpell;
use App\Models\Spell\Spell;
use App\Models\Spell\SpellDungeon;
use App\Repositories\Interfaces\CombatLog\CombatLogNpcCharacteristicObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\CombatLogSpellPropertyObservationRepositoryInterface;
use App\Repositories\Interfaces\CombatLog\ParsedCombatLogRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcCharacteristicRepositoryInterface;
use App\Repositories\Interfaces\Npc\NpcSpellRepositoryInterface;
use App\Repositories\Interfaces\SpellRepositoryInterface;
use App\Repositories\Stub\DungeonRoute\DungeonRouteRepository as StubDungeonRouteRepository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Repository')]
#[Group('CombatLog')]
#[Group(Tier::FULL)]
final class CombatLogCommandQueriesTest extends PublicTestCase
{
    use RollsBackBothDatabases;

    private const int NPC_ID           = 9996001;
    private const int OTHER_NPC_ID     = 9996002;
    private const int THIRD_NPC_ID     = 9996003;
    private const int SPELL_ID         = 9996011;
    private const int OTHER_SPELL_ID   = 9996012;
    private const int THIRD_SPELL_ID   = 9996013;
    private const int FOURTH_SPELL_ID  = 9996014;
    private const int DUNGEON_ID       = 9996021;
    private const int SECOND_DUNGEON   = 9996022;
    private const int OTHER_DUNGEON_ID = 9996023;
    private const int RUN_ID           = 1999600101;

    #[Test]
    public function countAll_givenTwoNewRows_countsThem(): void
    {
        // Arrange
        $repository = app(NpcSpellRepositoryInterface::class);
        $before     = $repository->countAll();
        NpcSpell::create(['npc_id' => self::NPC_ID, 'spell_id' => self::SPELL_ID]);
        NpcSpell::create(['npc_id' => self::OTHER_NPC_ID, 'spell_id' => self::SPELL_ID]);

        // Act
        $count = $repository->countAll();

        // Assert
        $this->assertSame($before + 2, $count);
        $this->assertSame(0, new StubDungeonRouteRepository()->countAll(), 'A stub holds no rows');
    }

    /**
     * @param class-string<CombatLogObservationRepositoryInterface<covariant \Illuminate\Database\Eloquent\Model, covariant array-key>> $repositoryInterface
     */
    #[Test]
    #[DataProvider('getObservedOnDatesProvider')]
    public function getObservedOnDates_givenSeveralObservationsOnADay_returnsEachDayOnce(string $repositoryInterface): void
    {
        // Arrange
        foreach (['1990-01-02', '1990-01-03'] as $observedOn) {
            $this->createNpcObservation(self::NPC_ID, $observedOn);
            $this->createNpcObservation(self::OTHER_NPC_ID, $observedOn);
            $this->createSpellObservation(self::SPELL_ID, SpellProperty::Aura, $observedOn);
            $this->createSpellObservation(self::OTHER_SPELL_ID, SpellProperty::Aura, $observedOn);
        }

        // Act
        $dates = app($repositoryInterface)->getObservedOnDates();

        // Assert
        $this->assertSame(
            ['1990-01-02', '1990-01-03'],
            $dates->map(static fn(Carbon $date) => $date->toDateString())
                ->filter(static fn(string $date) => str_starts_with($date, '1990-'))
                ->sort()
                ->values()
                ->all(),
        );
    }

    /**
     * @return array<string, array{class-string}>
     */
    public static function getObservedOnDatesProvider(): array
    {
        return [
            'npc characteristics' => [CombatLogNpcCharacteristicObservationRepositoryInterface::class],
            'spell properties'    => [CombatLogSpellPropertyObservationRepositoryInterface::class],
        ];
    }

    #[Test]
    public function getFactsObservedSince_givenADay_returnsTheFactsOfTheNpcsFromThatDayOn(): void
    {
        // Arrange
        $this->createNpcObservation(self::NPC_ID, '1990-01-03');
        $this->createNpcObservation(self::OTHER_NPC_ID, '1990-01-04');
        $this->createNpcObservation(self::NPC_ID, '1990-01-02');
        $this->createNpcObservation(self::THIRD_NPC_ID, '1990-01-03');

        // Act
        $facts = app(CombatLogNpcCharacteristicObservationRepositoryInterface::class)
            ->getFactsObservedSince(collect([self::NPC_ID, self::OTHER_NPC_ID]), '1990-01-03');

        // Assert
        $characteristicId = Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH];
        $this->assertSame(
            [
                ['npc_id' => self::NPC_ID, 'characteristic_id' => $characteristicId],
                ['npc_id' => self::OTHER_NPC_ID, 'characteristic_id' => $characteristicId],
            ],
            $facts->sortBy('npc_id')
                ->map(static fn(CombatLogNpcCharacteristicObservation $observation) => $observation->getAttributes())
                ->values()
                ->all(),
        );
    }

    #[Test]
    public function getSpellIdsObservedSince_givenAPropertyAndADay_returnsTheSpellsSeenWithItFromThatDayOn(): void
    {
        // Arrange
        $this->createSpellObservation(self::SPELL_ID, SpellProperty::Aura, '1990-01-03');
        $this->createSpellObservation(self::SPELL_ID, SpellProperty::Aura, '1990-01-04');
        $this->createSpellObservation(self::OTHER_SPELL_ID, SpellProperty::Aura, '1990-01-02');
        $this->createSpellObservation(self::THIRD_SPELL_ID, SpellProperty::Debuff, '1990-01-03');
        $this->createSpellObservation(self::FOURTH_SPELL_ID, SpellProperty::Aura, '1990-01-03');

        // Act
        $spellIds = app(CombatLogSpellPropertyObservationRepositoryInterface::class)->getSpellIdsObservedSince(
            collect([self::SPELL_ID, self::OTHER_SPELL_ID, self::THIRD_SPELL_ID]),
            SpellProperty::Aura,
            '1990-01-03',
        );

        // Assert
        $this->assertSame([self::SPELL_ID, self::SPELL_ID], $spellIds->all());
    }

    #[Test]
    public function chunkInDungeons_givenDungeons_walksOnlyTheCharacteristicsOfTheirNpcs(): void
    {
        // Arrange
        $repository = app(NpcCharacteristicRepositoryInterface::class);
        $dungeonIds = collect([self::DUNGEON_ID, self::SECOND_DUNGEON]);
        NpcDungeon::create(['npc_id' => self::NPC_ID, 'dungeon_id' => self::DUNGEON_ID]);
        NpcDungeon::create(['npc_id' => self::NPC_ID, 'dungeon_id' => self::SECOND_DUNGEON]);
        NpcDungeon::create(['npc_id' => self::OTHER_NPC_ID, 'dungeon_id' => self::SECOND_DUNGEON]);
        NpcDungeon::create(['npc_id' => self::THIRD_NPC_ID, 'dungeon_id' => self::OTHER_DUNGEON_ID]);
        $expectedIds = [
            $this->createNpcCharacteristic(self::NPC_ID, Characteristic::CHARACTERISTIC_STUN)->id,
            $this->createNpcCharacteristic(self::OTHER_NPC_ID, Characteristic::CHARACTERISTIC_STUN)->id,
            $this->createNpcCharacteristic(self::NPC_ID, Characteristic::CHARACTERISTIC_POLYMORPH)->id,
        ];
        $this->createNpcCharacteristic(self::THIRD_NPC_ID, Characteristic::CHARACTERISTIC_STUN);

        // Act
        $chunks = [];
        $repository->chunkInDungeons($dungeonIds, 2, static function (Collection $chunk) use (&$chunks): void {
            $chunks[] = $chunk->pluck('id')->all();
        });
        $count = $repository->countInDungeons($dungeonIds);

        // Assert
        $this->assertSame(array_chunk($expectedIds, 2), $chunks);
        $this->assertSame(3, $count);
    }

    /**
     * @param array<string, bool|int> $with
     * @param array<string, bool|int> $without
     */
    #[Test]
    #[DataProvider('chunkWithPropertyInDungeonsProvider')]
    public function chunkWithPropertyInDungeons_givenAProperty_walksOnlyTheSpellsThatHaveItInTheDungeons(SpellProperty $property, array $with, array $without): void
    {
        // Arrange
        $repository = app(SpellRepositoryInterface::class);
        $dungeonIds = collect([self::DUNGEON_ID, self::SECOND_DUNGEON]);
        $this->createSpellInDungeon(self::SPELL_ID, self::DUNGEON_ID, $with);
        $this->createSpellInDungeon(self::OTHER_SPELL_ID, self::SECOND_DUNGEON, $with);
        $this->createSpellInDungeon(self::THIRD_SPELL_ID, self::DUNGEON_ID, $without);
        $this->createSpellInDungeon(self::FOURTH_SPELL_ID, self::OTHER_DUNGEON_ID, $with);

        // Act
        $chunks = [];
        $repository->chunkWithPropertyInDungeons($property, $dungeonIds, 1, static function (Collection $chunk) use (&$chunks): void {
            $chunks[] = $chunk->pluck('id')->all();
        });
        $count = $repository->countWithPropertyInDungeons($property, $dungeonIds);

        // Assert
        $this->assertSame([[self::SPELL_ID], [self::OTHER_SPELL_ID]], $chunks);
        $this->assertSame(2, $count);
    }

    /**
     * Each spell without the property has every other one, so a condition on the wrong column or bit finds it.
     *
     * @return array<string, array{SpellProperty, array<string, bool|int>, array<string, bool|int>}>
     */
    public static function chunkWithPropertyInDungeonsProvider(): array
    {
        $all = ['aura' => true, 'debuff' => true, 'counters_mask' => 0b11111, 'bypasses_immunities_mask' => 0b111111, 'miss_types_mask' => 0b11111111111];

        $case = static function (SpellProperty $property) use ($all): array {
            $column = $property->column();
            $bit    = $property->maskBit();

            return [
                $property,
                [$column => $bit ?? true],
                array_merge($all, [$column => $bit === null ? false : $all[$column] & ~$bit]),
            ];
        };

        return [
            'aura'            => $case(SpellProperty::Aura),
            'debuff'          => $case(SpellProperty::Debuff),
            'counter'         => $case(SpellProperty::CounterShadowmeld),
            'immunity bypass' => $case(SpellProperty::BypassIceBlock),
            'miss type'       => $case(SpellProperty::MissReflect),
        ];
    }

    #[Test]
    public function insertOrIgnore_givenARunThatHasARow_insertsNothingAndKeepsTheRow(): void
    {
        // Arrange
        $repository = app(ParsedCombatLogRepositoryInterface::class);
        $first      = Carbon::parse('1990-01-02 12:00:00');
        $second     = Carbon::parse('1990-01-03 12:00:00');

        // Act
        $insertedFirst  = $repository->insertOrIgnore(['run_id' => self::RUN_ID, 'created_at' => $first, 'updated_at' => $first]);
        $insertedSecond = $repository->insertOrIgnore(['run_id' => self::RUN_ID, 'created_at' => $second, 'updated_at' => $second]);

        // Assert
        $this->assertSame([1, 0], [$insertedFirst, $insertedSecond]);
        $this->assertSame(
            ['1990-01-02 12:00:00'],
            ParsedCombatLog::query()->where('run_id', self::RUN_ID)->get()->map(static fn(ParsedCombatLog $row) => $row->updated_at?->toDateTimeString())->all(),
        );
    }

    private function createNpcCharacteristic(int $npcId, string $characteristic): NpcCharacteristic
    {
        return NpcCharacteristic::create(['npc_id' => $npcId, 'characteristic_id' => Characteristic::ALL[$characteristic]]);
    }

    private function createNpcObservation(int $npcId, string $observedOn): void
    {
        CombatLogNpcCharacteristicObservation::create([
            'npc_id'            => $npcId,
            'characteristic_id' => Characteristic::ALL[Characteristic::CHARACTERISTIC_POLYMORPH],
            'observed_on'       => $observedOn,
            'combat_log_path'   => '/tmp/test.log',
        ]);
    }

    private function createSpellObservation(int $spellId, SpellProperty $property, string $observedOn): void
    {
        CombatLogSpellPropertyObservation::create([
            'spell_id'        => $spellId,
            'property'        => $property,
            'observed_on'     => $observedOn,
            'combat_log_path' => '/tmp/test.log',
        ]);
    }

    /**
     * @param array<string, bool|int> $properties
     */
    private function createSpellInDungeon(int $spellId, int $dungeonId, array $properties): void
    {
        Spell::create(array_merge([
            'id'              => $spellId,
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
        ], $properties));
        SpellDungeon::create(['spell_id' => $spellId, 'dungeon_id' => $dungeonId]);
    }
}
