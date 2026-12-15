<?php

namespace Tests\Unit\App\Logic\NpcWorth;

use App\Logic\NpcWorth\NpcWorthScoreCalculator;
use App\Models\Npc\NpcWorthMetric;
use App\Service\Npc\Dtos\NpcWorthScore;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

#[Group('NpcWorth')]
final class NpcWorthScoreCalculatorTest extends TestCase
{
    private const int CHEAP_NPC_ID = 1;

    private const int MEDIAN_NPC_ID = 2;

    private const int EXPENSIVE_NPC_ID = 3;

    private const int BOSS_NPC_ID = 4;

    /**
     * Every metric kills 10 units for 1M damage each, so the effective health per force is 1M / forces: 50k for the
     * cheap NPC, 100k for the median one and 200k for the expensive one.
     */
    private const array ENEMY_FORCES = [
        self::CHEAP_NPC_ID     => 20,
        self::MEDIAN_NPC_ID    => 10,
        self::EXPENSIVE_NPC_ID => 5,
    ];

    #[Test]
    public function calculate_givenThreeNpcs_scoresTheValueOfEachAgainstTheDungeonsMedian(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        $metrics    = $this->createDungeonMetrics();

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertScores([
            self::CHEAP_NPC_ID     => 1.0,
            self::MEDIAN_NPC_ID    => 0.0,
            self::EXPENSIVE_NPC_ID => -1.0,
        ], $scores);
        $cheapScore = $this->findScore($scores, self::CHEAP_NPC_ID);
        $this->assertEqualsWithDelta(2.0, $cheapScore->value, 0.0001);
        $this->assertEqualsWithDelta(50_000, $cheapScore->effectiveHealthPerForce, 0.0001);
    }

    #[Test]
    public function calculate_givenAnNpcStandingAlone_lowersItsScoreByTheAoeFactor(): void
    {
        // Arrange
        $calculator = $this->createCalculator(aoeFactorByNpcId: [self::MEDIAN_NPC_ID => NpcWorthScoreCalculator::AOE_FACTOR_ALONE]);
        $metrics    = $this->createDungeonMetrics();

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertScores([self::MEDIAN_NPC_ID => log(0.7, 2)], $scores);
        $this->assertSame(0.7, $this->findScore($scores, self::MEDIAN_NPC_ID)->aoeFactor);
    }

    #[Test]
    public function calculate_givenAnNpcDealingFourTimesTheMedianDamagePerForce_lowersItsScoreByOne(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        // damage_done = damage per force * 10 engaged units * forces: 100 for the other two, 400 for the cheap NPC
        $metrics = $this->createDungeonMetrics([
            self::CHEAP_NPC_ID     => ['damage_done' => 400 * 10 * 20],
            self::MEDIAN_NPC_ID    => ['damage_done' => 100 * 10 * 10],
            self::EXPENSIVE_NPC_ID => ['damage_done' => 100 * 10 * 5],
        ]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertScores([
            self::CHEAP_NPC_ID  => 1.0 - 0.5 * 2,
            self::MEDIAN_NPC_ID => 0.0,
        ], $scores);
        $this->assertEqualsWithDelta(4.0, $this->findScore($scores, self::CHEAP_NPC_ID)->danger, 0.0001);
    }

    #[Test]
    public function calculate_givenAnNpcDealingSixteenTimesTheMedianDamagePerForce_capsTheDangerPenaltyAtOne(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        $metrics    = $this->createDungeonMetrics([
            self::CHEAP_NPC_ID     => ['damage_done' => 1_600 * 10 * 20],
            self::MEDIAN_NPC_ID    => ['damage_done' => 100 * 10 * 10],
            self::EXPENSIVE_NPC_ID => ['damage_done' => 100 * 10 * 5],
        ]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertScores([self::CHEAP_NPC_ID => 0.0], $scores);
    }

    #[Test]
    public function calculate_givenAnNpcWithoutEngagedUnits_leavesItsDangerOut(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        $metrics    = $this->createDungeonMetrics([
            self::CHEAP_NPC_ID     => ['damage_done' => 0, 'units_engaged' => 0],
            self::MEDIAN_NPC_ID    => ['damage_done' => 100 * 10 * 10],
            self::EXPENSIVE_NPC_ID => ['damage_done' => 100 * 10 * 5],
        ]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertNull($this->findScore($scores, self::CHEAP_NPC_ID)->danger);
        $this->assertScores([self::CHEAP_NPC_ID => 1.0], $scores);
    }

    #[Test]
    public function calculate_givenInterruptsDispelsAndPurges_subtractsTheirRatePerUnitMinute(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        // 10 unit-minutes: 30 kicks, dispels and purges is 3 per unit-minute
        $metrics = $this->createDungeonMetrics([
            self::MEDIAN_NPC_ID => ['casts_interrupted' => 15, 'dispelled' => 10, 'purged' => 5],
        ]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertScores([self::MEDIAN_NPC_ID => -0.05 * 3], $scores);
        $this->assertEqualsWithDelta(3.0, $this->findScore($scores, self::MEDIAN_NPC_ID)->annoyance, 0.0001);
    }

    #[Test]
    public function calculate_givenLessThanAUnitMinuteInCombat_leavesTheAnnoyanceOut(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        // 10 kicks in 30 unit-seconds would read as 20 per unit-minute
        $metrics = $this->createDungeonMetrics([
            self::MEDIAN_NPC_ID => ['engaged_ms' => 30_000, 'casts_interrupted' => 10],
        ]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertNull($this->findScore($scores, self::MEDIAN_NPC_ID)->annoyance);
        $this->assertScores([self::MEDIAN_NPC_ID => 0.0], $scores);
    }

    #[Test]
    public function calculate_givenPlayerDeathsWithEnoughRuns_subtractsTheDeathsPerRun(): void
    {
        // Arrange
        $calculator = $this->createCalculator(minRunsSeenForDeaths: 10);
        $metrics    = $this->createDungeonMetrics([self::MEDIAN_NPC_ID => ['player_deaths' => 5]]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertScores([self::MEDIAN_NPC_ID => -0.5], $scores);
    }

    #[Test]
    public function calculate_givenPlayerDeathsWithTooFewRuns_leavesThemOut(): void
    {
        // Arrange
        $calculator = $this->createCalculator(minRunsSeenForDeaths: 11);
        $metrics    = $this->createDungeonMetrics([self::MEDIAN_NPC_ID => ['player_deaths' => 5]]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertNull($this->findScore($scores, self::MEDIAN_NPC_ID)->deathsPerRun);
        $this->assertScores([self::MEDIAN_NPC_ID => 0.0], $scores);
    }

    #[Test]
    public function calculate_givenAnNpcNoRunKilled_returnsNoScore(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        $metrics    = $this->createDungeonMetrics([
            self::CHEAP_NPC_ID => ['runs_killed' => 0, 'units_killed' => 0, 'killed_max_hp' => 0, 'killed_damage_taken' => 0],
        ]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $cheapScore = $this->findScore($scores, self::CHEAP_NPC_ID);
        $this->assertNull($cheapScore->score);
        $this->assertNull($cheapScore->value);
        // The median is now taken over the two NPCs that were killed: 150k per force
        $this->assertScores([self::MEDIAN_NPC_ID => log(1.5, 2)], $scores);
    }

    #[Test]
    public function calculate_givenFewerRunsKilledThanTheMinimum_returnsNoScore(): void
    {
        // Arrange
        $calculator = $this->createCalculator(minRunsKilled: 3);
        $metrics    = $this->createDungeonMetrics([self::CHEAP_NPC_ID => ['runs_killed' => 2]]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $cheapScore = $this->findScore($scores, self::CHEAP_NPC_ID);
        $this->assertNull($cheapScore->score);
        $this->assertEqualsWithDelta(2.0, $cheapScore->value, 0.0001);
        $this->assertScores([self::MEDIAN_NPC_ID => 0.0], $scores);
    }

    #[Test]
    public function calculate_givenAnNpcWithoutEnemyForces_returnsNoScore(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        $metrics    = $this->createDungeonMetrics()->push($this->createMetric(self::BOSS_NPC_ID));

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertNull($this->findScore($scores, self::BOSS_NPC_ID)->score);
        $this->assertScores([self::MEDIAN_NPC_ID => 0.0], $scores);
    }

    #[Test]
    public function calculate_givenTwoBrackets_scoresEachAgainstItsOwnBracketsMedian(): void
    {
        // Arrange
        $calculator = $this->createCalculator();
        // Alone in their bracket, each NPC is its own bracket's median. Pooled, the cheap NPC would score above 0.
        $metrics = collect([
            $this->createMetric(self::CHEAP_NPC_ID, ['key_level_min' => 2, 'key_level_max' => 6]),
            $this->createMetric(self::EXPENSIVE_NPC_ID, ['key_level_min' => 7, 'key_level_max' => 11]),
        ]);

        // Act
        $scores = $calculator->calculate($metrics);

        // Assert
        $this->assertScores([
            self::CHEAP_NPC_ID     => 0.0,
            self::EXPENSIVE_NPC_ID => 0.0,
        ], $scores);
    }

    #[Test]
    #[DataProvider('aoeFactorProvider')]
    public function getAoeFactor_givenAPackSize_returnsItsFactor(int $packSize, float $expectedAoeFactor): void
    {
        // Act
        $aoeFactor = NpcWorthScoreCalculator::getAoeFactor($packSize);

        // Assert
        $this->assertSame($expectedAoeFactor, $aoeFactor);
    }

    /**
     * @return array<string, array{int, float}>
     */
    public static function aoeFactorProvider(): array
    {
        return [
            'alone'  => [1, 0.7],
            'pair'   => [2, 0.85],
            'three'  => [3, 1.0],
            'twelve' => [12, 1.0],
        ];
    }

    /**
     * @param array<int, float> $aoeFactorByNpcId
     */
    private function createCalculator(
        array $aoeFactorByNpcId = [],
        int   $minRunsKilled = 1,
        int   $minRunsSeenForDeaths = 1_000,
    ): NpcWorthScoreCalculator {
        return new NpcWorthScoreCalculator(
            self::ENEMY_FORCES,
            $aoeFactorByNpcId + [
                self::CHEAP_NPC_ID     => 1.0,
                self::MEDIAN_NPC_ID    => 1.0,
                self::EXPENSIVE_NPC_ID => 1.0,
            ],
            $minRunsKilled,
            $minRunsSeenForDeaths,
        );
    }

    /**
     * @param  array<int, array<string, int|null>> $attributesByNpcId
     * @return Collection<int, NpcWorthMetric>
     */
    private function createDungeonMetrics(array $attributesByNpcId = []): Collection
    {
        return collect([self::CHEAP_NPC_ID, self::MEDIAN_NPC_ID, self::EXPENSIVE_NPC_ID])
            ->map(fn(int $npcId) => $this->createMetric($npcId, $attributesByNpcId[$npcId] ?? []));
    }

    /**
     * @param array<string, int|null> $attributes
     */
    private function createMetric(int $npcId, array $attributes = []): NpcWorthMetric
    {
        return new NpcWorthMetric(array_merge([
            'dungeon_id'          => 1,
            'npc_id'              => $npcId,
            'key_level_min'       => 7,
            'key_level_max'       => 11,
            'run_count'           => 10,
            'runs_seen'           => 10,
            'runs_killed'         => 10,
            'units_seen'          => 10,
            'units_summoned'      => 0,
            'units_engaged'       => 10,
            'units_killed'        => 10,
            'killed_max_hp'       => 10_000_000,
            'killed_damage_taken' => 10_000_000,
            'engaged_ms'          => 600_000,
            'damage_done'         => 0,
            'player_deaths'       => 0,
            'casts_started'       => 0,
            'casts_interrupted'   => 0,
            'casts_completed'     => 0,
            'debuffs_applied'     => 0,
            'dispelled'           => 0,
            'purged'              => 0,
            'healing'             => 0,
            'boss_attempts'       => null,
            'boss_kills'          => null,
        ], $attributes));
    }

    /**
     * @param array<int, float>              $expectedScoresByNpcId
     * @param Collection<int, NpcWorthScore> $scores
     */
    private function assertScores(array $expectedScoresByNpcId, Collection $scores): void
    {
        foreach ($expectedScoresByNpcId as $npcId => $expectedScore) {
            $score = $this->findScore($scores, $npcId)->score;
            $this->assertNotNull($score, sprintf('NPC %d has no score', $npcId));
            $this->assertEqualsWithDelta($expectedScore, $score, 0.0001, sprintf('Score of NPC %d', $npcId));
        }
    }

    /**
     * @param Collection<int, NpcWorthScore> $scores
     */
    private function findScore(Collection $scores, int $npcId): NpcWorthScore
    {
        $score = $scores->first(static fn(NpcWorthScore $score) => $score->metric->npc_id === $npcId);
        $this->assertNotNull($score, sprintf('No score for NPC %d', $npcId));

        return $score;
    }
}
