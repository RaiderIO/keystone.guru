<?php

namespace Tests\Unit\App\Logic\EncounterMechanics;

use App\Logic\EncounterMechanics\EncounterMechanicAggregator;
use App\Models\Npc\NpcEncounterMechanicType;
use App\Service\CombatLog\DataExtractors\EncounterMechanics\EncounterObservation;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('CombatLog')]
#[Group('EncounterMechanics')]
final class EncounterMechanicAggregatorTest extends TestCase
{
    private const int BOSS_NPC_ID = 1;

    private const int ADD_NPC_ID = 2;

    #[Test]
    public function aggregate_givenAddsThatVanishWithoutDying_givesThemTheTimeTheyWereSeen(): void
    {
        // Arrange
        $runs = [
            ['vanished_after_ms' => [3_000, 2_000]],
            ['vanished_after_ms' => [4_000]],
            ['vanished_after_ms' => [2_500, 3_500]],
        ];

        // Act
        $row = $this->aggregateAdds($runs);

        // Assert
        $this->assertSame(3_000, $row['duration_ms']);
    }

    #[Test]
    public function aggregate_givenAddsThatDieAndAddsThatVanish_takesTheMedianOfBoth(): void
    {
        // Arrange
        $runs = [
            ['lifetimes_ms' => [30_000], 'vanished_after_ms' => [9_000, 10_000]],
            ['vanished_after_ms' => [11_000]],
            ['vanished_after_ms' => [12_000]],
        ];

        // Act
        $row = $this->aggregateAdds($runs);

        // Assert
        $this->assertSame(11_000, $row['duration_ms']);
    }

    #[Test]
    public function aggregate_givenObservationsFromBeforeVanishedUnitsWereRecorded_usesTheDeathsAlone(): void
    {
        // Arrange
        $runs = [['lifetimes_ms' => [8_000]], ['lifetimes_ms' => [10_000]], ['lifetimes_ms' => []]];

        // Act
        $row              = $this->aggregateAdds($runs);
        $rowWithoutADeath = $this->aggregateAdds([[], [], []]);

        // Assert
        $this->assertSame(9_000, $row['duration_ms']);
        $this->assertNull($rowWithoutADeath['duration_ms']);
    }

    #[Test]
    #[DataProvider('attackableProvider')]
    public function aggregate_givenTheHealthPlayersTakeOffTheAdds_setsAttackable(
        ?float $minHpPct,
        int    $playerDamageEvents,
        bool   $expected,
    ): void {
        // Arrange
        config()->set('keystoneguru.combat_log_encounter_observations.mechanics.adds_min_health_lost_pct', 25);
        $run = ['min_hp_pct' => $minHpPct, 'player_damage_events' => $playerDamageEvents];

        // Act
        $row = $this->aggregateAdds([$run, $run, $run]);

        // Assert
        $this->assertSame($expected, $row['data']['attackable'] ?? null);
    }

    /**
     * @return array<string, array{float|null, int, bool}>
     */
    public static function attackableProvider(): array
    {
        return [
            'killed'                           => [0.0, 300, true],
            'exactly the share of health lost' => [75.0, 300, true],
            'hit in passing'                   => [94.5, 62, false],
            'never hit by a player'            => [0.0, 0, false],
            'no health seen'                   => [null, 5, false],
        ];
    }

    #[Test]
    public function aggregate_givenWavesThatAppearDamaged_takesTheMedianStartHealthOverAllWaves(): void
    {
        // Arrange - the wave whose health never showed does not count
        $runs = [
            ['waves' => [$this->wave(14.6), $this->wave(5.5)]],
            ['waves' => [$this->wave(14.4), $this->wave(null)]],
            ['waves' => [$this->wave(12.3), $this->wave(0.9)]],
        ];

        // Act
        $row = $this->aggregateAdds($runs);

        // Assert
        $this->assertSame(12.3, $row['data']['start_health_pct']);
    }

    #[Test]
    public function aggregate_givenObservationsFromBeforeStartHealthWasRecorded_usesTheOthersOrLeavesItUnknown(): void
    {
        // Arrange
        $withStartHealth = ['waves' => [$this->wave(50.0)]];

        // Act
        $mixedRow = $this->aggregateAdds([[], [], $withStartHealth]);
        $oldRow   = $this->aggregateAdds([[], [], []]);

        // Assert
        $this->assertSame(50.0, $mixedRow['data']['start_health_pct']);
        $this->assertNull($oldRow['data']['start_health_pct']);
    }

    /**
     * @return array{t: int, count: int, boss_hp_pct: float, start_hp_pct: float|null}
     */
    private function wave(?float $startHpPct): array
    {
        return ['t' => 30_000, 'count' => 1, 'boss_hp_pct' => 70.0, 'start_hp_pct' => $startHpPct];
    }

    /**
     * @param  list<array<string, mixed>> $adds one run each, over the defaults of an add players kill
     * @return array<string, mixed>
     */
    private function aggregateAdds(array $adds): array
    {
        $npc = [
            'reaction'             => EncounterObservation::REACTION_HOSTILE,
            'max_hp'               => 1_000_000,
            'count'                => 1,
            'player_damage_events' => 100,
            'deaths'               => 0,
            'summoned_by_npc_id'   => null,
            'min_hp_pct'           => 0.0,
            'waves'                => [['t' => 0, 'count' => 1, 'boss_hp_pct' => 100.0]],
            'lifetimes_ms'         => [],
        ];

        $rows = EncounterMechanicAggregator::fromConfig()->aggregate(
            array_map(static fn(array $add) => [
                'key_level' => 16,
                'data'      => ['npcs' => [
                    self::BOSS_NPC_ID => $npc,
                    self::ADD_NPC_ID  => [
                        ...$npc,
                        'waves' => [['t' => 30_000, 'count' => 1, 'boss_hp_pct' => 70.0]],
                        ...$add,
                    ],
                ]],
            ], $adds),
            [self::BOSS_NPC_ID => true],
            [],
        );

        $addsRows = array_values(array_filter($rows, static fn(array $row) => $row['type'] === NpcEncounterMechanicType::Adds->value));
        $this->assertCount(1, $addsRows);

        return $addsRows[0];
    }
}
