<?php

namespace Tests\Feature\App\Service\Npc;

use App\Logic\NpcWorth\NpcWorthScoreCalculator;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcWorthMetric;
use App\Repositories\Interfaces\Npc\NpcWorthMetricRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Npc\Dtos\NpcWorthScore;
use App\Service\Npc\NpcWorthScoreService;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;

#[Group('NpcWorth')]
final class NpcWorthScoreServiceTest extends PublicTestCase
{
    use CreatesNpc;

    private const int ENEMY_PACK_ID_BASE = 999_999_900;

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    /** @var list<int> */
    private array $npcIds = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'keystoneguru.combat_log_worth_observations.metrics.min_runs'                       => 5,
            'keystoneguru.combat_log_worth_observations.metrics.score.min_runs_killed'          => 1,
            'keystoneguru.combat_log_worth_observations.metrics.score.min_runs_seen_for_deaths' => 1_000,
        ]);

        $dungeon = Dungeon::query()
            ->where('active', true)
            ->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersionOrDefault(null) !== null);
        $this->assertNotNull($dungeon, 'The seeded test database holds no active dungeon with a mapping version');
        $mappingVersion = $dungeon->getCurrentMappingVersionOrDefault(null);
        $this->assertNotNull($mappingVersion);
        $this->dungeon        = $dungeon;
        $this->mappingVersion = $mappingVersion;
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            NpcWorthMetric::query()->whereIn('npc_id', $this->npcIds)->delete();
            NpcEnemyForces::query()->whereIn('npc_id', $this->npcIds)->delete();
            Enemy::query()->whereIn('npc_id', $this->npcIds)->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function getScoresForDungeon_givenNpcsOfTheCurrentMapping_usesTheirEnemyForcesAndPackSizes(): void
    {
        // Arrange
        // 1M effective health per unit: 50k per force in a pack of three, 100k alone, 200k in a pair
        $packNpc  = $this->createScoredNpc(20, [3]);
        $aloneNpc = $this->createScoredNpc(10, [1]);
        $pairNpc  = $this->createScoredNpc(5, [2]);

        // Act
        $scores = $this->getOwnScores(app(NpcWorthScoreServiceInterface::class)->getScoresForDungeon($this->dungeon));

        // Assert
        $this->assertSame(NpcWorthScoreCalculator::AOE_FACTOR_PACK, $scores[$packNpc->id]->aoeFactor);
        $this->assertSame(NpcWorthScoreCalculator::AOE_FACTOR_ALONE, $scores[$aloneNpc->id]->aoeFactor);
        $this->assertSame(NpcWorthScoreCalculator::AOE_FACTOR_PAIR, $scores[$pairNpc->id]->aoeFactor);
        $this->assertEqualsWithDelta(log(2 * 1.0, 2), $scores[$packNpc->id]->score, 0.0001);
        $this->assertEqualsWithDelta(log(1 * 0.7, 2), $scores[$aloneNpc->id]->score, 0.0001);
        $this->assertEqualsWithDelta(log(0.5 * 0.85, 2), $scores[$pairNpc->id]->score, 0.0001);
    }

    #[Test]
    public function getScoresForDungeon_givenAnNpcPlacedAloneAndThreeTimesInAPack_averagesTheAoeFactorOfItsPlacements(): void
    {
        // Arrange
        $npc = $this->createScoredNpc(10, [1, 3]);

        // Act
        $scores = $this->getOwnScores(app(NpcWorthScoreServiceInterface::class)->getScoresForDungeon($this->dungeon));

        // Assert
        $this->assertEqualsWithDelta((0.7 + 3 * 1.0) / 4, $scores[$npc->id]->aoeFactor, 0.0001);
    }

    #[Test]
    public function getScoresForDungeon_givenABracketBelowTheMinimumRuns_leavesItOut(): void
    {
        // Arrange
        $npc = $this->createScoredNpc(10, [3], ['run_count' => 4]);

        // Act
        $scores = $this->getOwnScores(app(NpcWorthScoreServiceInterface::class)->getScoresForDungeon($this->dungeon));

        // Assert
        $this->assertArrayNotHasKey($npc->id, $scores);
    }

    #[Test]
    public function getScoresForNpc_givenMetricsOfTwoNpcs_returnsOnlyTheNpcsOwnScores(): void
    {
        // Arrange
        $npc = $this->createScoredNpc(20, [3]);
        $this->createScoredNpc(10, [3]);

        // Act
        $scores = app(NpcWorthScoreServiceInterface::class)->getScoresForNpc($npc);

        // Assert
        $this->assertCount(1, $scores);
        /** @var NpcWorthScore $score */
        $score = $scores->first();
        $this->assertSame($npc->id, $score->metric->npc_id);
        $this->assertSame($this->dungeon->id, $score->metric->dungeon->id);
        $this->assertNotNull($score->score);
    }

    #[Test]
    public function getMapContextScores_givenScores_returnsTheCompactFormKeyedByNpcId(): void
    {
        // Arrange
        $npc = $this->createScoredNpc(20, [3], ['run_count' => 10, 'runs_killed' => 8]);
        $this->createScoredNpc(10, [3]);
        $cacheService = $this->createMock(CacheServiceInterface::class);
        $cacheService->method('remember')->willReturnCallback(static fn(string $key, \Closure $value) => $value());
        $service = new NpcWorthScoreService(app(NpcWorthMetricRepositoryInterface::class), $cacheService);

        // Act
        $mapContextScores = $service->getMapContextScores($this->dungeon);

        // Assert
        $this->assertSame([
            [
                'key_level_min' => 7,
                'key_level_max' => 11,
                'run_count'     => 10,
                'score'         => 0.6,
                'kill_rate'     => 0.8,
                'wipe_rate'     => null,
            ],
        ], $mapContextScores[$npc->id]);
    }

    /**
     * Creates an NPC with enemy forces in the current mapping, one placement per pack size, and one metric killing 10
     * units for 1M damage each in the +7 to +11 bracket.
     *
     * @param list<int>            $packSizes
     * @param array<string, mixed> $metricAttributes
     */
    private function createScoredNpc(int $enemyForces, array $packSizes, array $metricAttributes = []): Npc
    {
        $npc            = $this->createNpcInDatabase(['name' => 'Test Worth Score Npc']);
        $this->npcIds[] = $npc->id;

        NpcEnemyForces::query()->create([
            'mapping_version_id' => $this->mappingVersion->id,
            'npc_id'             => $npc->id,
            'enemy_forces'       => $enemyForces,
        ]);

        foreach ($packSizes as $index => $packSize) {
            $enemyPackId = $packSize === 1 ? null : self::ENEMY_PACK_ID_BASE - count($this->npcIds) * 10 - $index;
            for ($i = 0; $i < ($packSize === 1 ? 1 : $packSize); $i++) {
                Enemy::factory()->create([
                    'mapping_version_id' => $this->mappingVersion->id,
                    'npc_id'             => $npc->id,
                    'enemy_pack_id'      => $enemyPackId,
                ]);
            }
        }

        NpcWorthMetric::factory()->create(array_merge([
            'dungeon_id'          => $this->dungeon->id,
            'npc_id'              => $npc->id,
            'key_level_min'       => 7,
            'key_level_max'       => 11,
            'run_count'           => 10,
            'runs_seen'           => 10,
            'runs_killed'         => 10,
            'units_engaged'       => 10,
            'units_killed'        => 10,
            'killed_damage_taken' => 10_000_000,
            'damage_done'         => 0,
            'casts_interrupted'   => 0,
            'dispelled'           => 0,
            'purged'              => 0,
            'player_deaths'       => 0,
        ], $metricAttributes));

        return $npc;
    }

    /**
     * @param  Collection<int, NpcWorthScore> $scores
     * @return array<int, NpcWorthScore>
     */
    private function getOwnScores(Collection $scores): array
    {
        return $scores
            ->filter(fn(NpcWorthScore $score) => in_array($score->metric->npc_id, $this->npcIds, true))
            ->keyBy(static fn(NpcWorthScore $score) => $score->metric->npc_id)
            ->all();
    }
}
