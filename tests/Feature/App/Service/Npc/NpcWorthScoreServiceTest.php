<?php

namespace Tests\Feature\App\Service\Npc;

use App\Logic\NpcWorth\NpcWorthScoreCalculator;
use App\Models\Dungeon;
use App\Models\Enemy;
use App\Models\Mapping\MappingVersion;
use App\Models\Npc\Npc;
use App\Models\Npc\NpcEnemyForces;
use App\Models\Npc\NpcWorthMetric;
use App\Models\Season;
use App\Repositories\Interfaces\Npc\NpcWorthMetricRepositoryInterface;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Npc\Dtos\NpcWorthScore;
use App\Service\Npc\Logging\NpcWorthScoreServiceLoggingInterface;
use App\Service\Npc\NpcWorthScoreService;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use App\Service\Season\SeasonService;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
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

    /** A bracket no real npc_worth_metrics row uses, so the tests own its median */
    private const int KEY_LEVEL_MIN = 97;

    private const int KEY_LEVEL_MAX = 98;

    private Dungeon $dungeon;

    private MappingVersion $mappingVersion;

    private MappingVersion $olderMappingVersion;

    private Season $season;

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
            ->has('mappingVersions', '>', 1)
            ->get()
            ->first(static fn(Dungeon $dungeon) => $dungeon->getCurrentMappingVersionOrDefault(null) !== null
                && app(NpcWorthScoreServiceInterface::class)->getSeasonForDungeon($dungeon) !== null);
        $this->assertNotNull($dungeon, 'The seeded test database holds no active dungeon of a season with two mapping versions');
        $mappingVersion = $dungeon->getCurrentMappingVersionOrDefault(null);
        $this->assertNotNull($mappingVersion);
        $olderMappingVersion = $dungeon->mappingVersions()->whereKeyNot($mappingVersion->id)->first();
        $this->assertNotNull($olderMappingVersion);
        $this->dungeon             = $dungeon;
        $this->mappingVersion      = $mappingVersion;
        $this->olderMappingVersion = $olderMappingVersion;
        $season                    = app(NpcWorthScoreServiceInterface::class)->getSeasonForDungeon($dungeon);
        $this->assertNotNull($season);
        $this->season = $season;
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
    public function getScoresForDungeon_givenMetricsOfAnotherSeason_returnsOnlyThoseOfTheDungeonsSeason(): void
    {
        // Arrange
        $npc      = $this->createScoredNpc(20, [3]);
        $otherNpc = $this->createScoredNpc(10, [3], ['season_id' => $this->getOtherSeasonId()]);

        // Act
        $scores = $this->getOwnScores(app(NpcWorthScoreServiceInterface::class)->getScoresForDungeon($this->dungeon));

        // Assert
        $this->assertSame([$npc->id], array_keys($scores));
        $this->assertSame($this->season->id, $scores[$npc->id]->metric->season?->id);
        $this->assertArrayNotHasKey($otherNpc->id, $scores);
    }

    #[Test]
    public function getScoresForDungeon_givenTheDungeonInAnUpcomingSeason_keepsReadingTheStartedSeason(): void
    {
        // Arrange
        $npc            = $this->createScoredNpc(20, [3]);
        $upcomingSeason = Season::create([
            'expansion_id'            => $this->season->expansion_id,
            'index'                   => 997,
            'start'                   => Carbon::now()->addMonths(2)->toDateTimeString(),
            'active'                  => false,
            'presets'                 => 0,
            'affix_group_count'       => 4,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);

        try {
            $upcomingSeason->seasonDungeons()->create(['dungeon_id' => $this->dungeon->id]);
            // setUp() resolved the season through the shared SeasonService, which remembers it per dungeon
            $service = $this->createService(app(CacheServiceInterface::class), $this->app->build(SeasonService::class));

            // Act
            $scores = $this->getOwnScores($service->getScoresForDungeon($this->dungeon));

            // Assert
            $this->assertSame([$npc->id], array_keys($scores));
            $this->assertSame($this->season->id, $scores[$npc->id]->metric->season?->id);
        } finally {
            $upcomingSeason->seasonDungeons()->delete();
            $upcomingSeason->delete();
        }
    }

    #[Test]
    public function getScoresForNpc_givenOnlyMetricsOfAnotherSeason_scoresNoDungeon(): void
    {
        // Arrange
        $metric = NpcWorthMetric::factory()->make(['season_id' => $this->getOtherSeasonId(), 'dungeon_id' => $this->dungeon->id]);
        $metric->setRelation('dungeon', $this->dungeon);
        $repository = $this->createMock(NpcWorthMetricRepositoryInterface::class);
        $repository->method('getForNpc')->willReturn(collect([$metric]));
        $repository->expects($this->never())->method('getForDungeon');
        $service = new NpcWorthScoreService($repository, app(CacheServiceInterface::class), app(SeasonServiceInterface::class), app(NpcWorthScoreServiceLoggingInterface::class));

        // Act
        $scores = $service->getScoresForNpc(new Npc(['id' => $metric->npc_id]));

        // Assert
        $this->assertCount(0, $scores);
    }

    #[Test]
    public function getScoresForDungeon_givenAnOlderMappingVersion_usesItsEnemyForces(): void
    {
        // Arrange
        $npc = $this->createScoredNpc(20, [3], [], $this->olderMappingVersion);

        // Act
        $currentScores = $this->getOwnScores(app(NpcWorthScoreServiceInterface::class)->getScoresForDungeon($this->dungeon));
        $olderScores   = $this->getOwnScores(app(NpcWorthScoreServiceInterface::class)->getScoresForDungeon($this->dungeon, $this->olderMappingVersion));

        // Assert
        $this->assertNull($currentScores[$npc->id]->score);
        $this->assertNotNull($olderScores[$npc->id]->score);
        $this->assertEqualsWithDelta(50_000, $olderScores[$npc->id]->effectiveHealthPerForce, 0.0001);
    }

    #[Test]
    public function getMapContextScores_givenAMappingVersion_cachesItsScoresPerDungeonSeasonAndMappingVersion(): void
    {
        // Arrange
        $npc          = $this->createScoredNpc(20, [3], [], $this->olderMappingVersion);
        $cacheService = $this->createMock(CacheServiceInterface::class);
        $cacheService->expects($this->once())
            ->method('rememberInHash')
            ->with(sprintf('npc_worth_scores_%d', $this->dungeon->id), sprintf('%d-%d', $this->season->id, $this->olderMappingVersion->id))
            ->willReturnCallback(static fn(string $hashKey, string $field, \Closure $value) => $value());
        $service = $this->createService($cacheService);

        // Act
        $mapContextScores = $service->getMapContextScores($this->dungeon, $this->olderMappingVersion);

        // Assert
        $this->assertNotNull($mapContextScores[$npc->id][0]['score'] ?? null);
    }

    #[Test]
    public function getMapContextScores_givenTheNextSeasonStartedSinceTheyWereCached_returnsTheNewSeasonsScores(): void
    {
        // Arrange
        $npc          = $this->createScoredNpc(20, [3]);
        $otherSeason  = Season::query()->findOrFail($this->getOtherSeasonId());
        $cached       = [];
        $cacheService = $this->createStub(CacheServiceInterface::class);
        $cacheService->method('rememberInHash')
            ->willReturnCallback(static function (string $hashKey, string $field, \Closure $value) use (&$cached) {
                return $cached[$hashKey][$field] ??= $value();
            });
        $seasonService = $this->createStub(SeasonServiceInterface::class);
        $seasonService->method('getLatestStartedSeasonForDungeon')->willReturnOnConsecutiveCalls($this->season, $otherSeason);
        $service = $this->createService($cacheService, $seasonService);

        // Act
        $scoresBefore = $service->getMapContextScores($this->dungeon, $this->mappingVersion);
        $scoresAfter  = $service->getMapContextScores($this->dungeon, $this->mappingVersion);

        // Assert
        $this->assertArrayHasKey($npc->id, $scoresBefore);
        $this->assertArrayNotHasKey($npc->id, $scoresAfter);
    }

    #[Test]
    public function getMapContextScores_givenTheScoresFailToBuild_logsAndReturnsNoScores(): void
    {
        // Arrange
        $repository = $this->createStub(NpcWorthMetricRepositoryInterface::class);
        $repository->method('getForDungeon')->willThrowException(new \RuntimeException('no such table'));
        $cacheService = $this->createStub(CacheServiceInterface::class);
        $cacheService->method('rememberInHash')
            ->willReturnCallback(static fn(string $hashKey, string $field, \Closure $value) => $value());
        $log = $this->createMock(NpcWorthScoreServiceLoggingInterface::class);
        $log->expects($this->once())->method('getMapContextScoresFailed');
        $service = new NpcWorthScoreService($repository, $cacheService, app(SeasonServiceInterface::class), $log);

        // Act
        $mapContextScores = $service->getMapContextScores($this->dungeon, $this->mappingVersion);

        // Assert
        $this->assertSame([], $mapContextScores);
    }

    #[Test]
    public function forgetMapContextScores_givenADungeon_dropsItsHash(): void
    {
        // Arrange
        $cacheService = $this->createMock(CacheServiceInterface::class);
        $cacheService->expects($this->once())
            ->method('dropHashCache')
            ->with(sprintf('npc_worth_scores_%d', $this->dungeon->id));
        $service = $this->createService($cacheService);

        // Act
        $service->forgetMapContextScores($this->dungeon->id);
    }

    #[Test]
    public function getMapContextScores_givenScores_returnsTheCompactFormKeyedByNpcId(): void
    {
        // Arrange
        $npc = $this->createScoredNpc(20, [3], ['run_count' => 10, 'runs_killed' => 8]);
        $this->createScoredNpc(10, [3]);
        $cacheService = $this->createStub(CacheServiceInterface::class);
        $cacheService->method('rememberInHash')
            ->willReturnCallback(static fn(string $hashKey, string $field, \Closure $value) => $value());
        $service = $this->createService($cacheService);

        // Act
        $mapContextScores = $service->getMapContextScores($this->dungeon, $this->mappingVersion);

        // Assert
        $this->assertSame([
            [
                'key_level_min' => self::KEY_LEVEL_MIN,
                'key_level_max' => self::KEY_LEVEL_MAX,
                'run_count'     => 10,
                'score'         => 0.6,
                'kill_rate'     => 0.8,
                'wipe_rate'     => null,
            ],
        ], $mapContextScores[$npc->id]);
    }

    /**
     * Creates an NPC with enemy forces in the current mapping, one placement per pack size, and one metric killing 10
     * units for 1M damage each in a bracket of the test's own.
     *
     * @param list<int>            $packSizes
     * @param array<string, mixed> $metricAttributes
     * @param MappingVersion|null  $mappingVersion   The current one when null
     */
    private function createScoredNpc(
        int             $enemyForces,
        array           $packSizes,
        array           $metricAttributes = [],
        ?MappingVersion $mappingVersion = null,
    ): Npc {
        $mappingVersion ??= $this->mappingVersion;
        $npc            = $this->createNpcInDatabase(['name' => 'Test Worth Score Npc']);
        $this->npcIds[] = $npc->id;

        NpcEnemyForces::query()->create([
            'mapping_version_id' => $mappingVersion->id,
            'npc_id'             => $npc->id,
            'enemy_forces'       => $enemyForces,
        ]);

        foreach ($packSizes as $index => $packSize) {
            $enemyPackId = $packSize === 1 ? null : self::ENEMY_PACK_ID_BASE - count($this->npcIds) * 10 - $index;
            for ($i = 0; $i < ($packSize === 1 ? 1 : $packSize); $i++) {
                Enemy::factory()->create([
                    'mapping_version_id' => $mappingVersion->id,
                    'npc_id'             => $npc->id,
                    'enemy_pack_id'      => $enemyPackId,
                ]);
            }
        }

        NpcWorthMetric::factory()->create(array_merge([
            'season_id'           => $this->season->id,
            'dungeon_id'          => $this->dungeon->id,
            'npc_id'              => $npc->id,
            'key_level_min'       => self::KEY_LEVEL_MIN,
            'key_level_max'       => self::KEY_LEVEL_MAX,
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

    private function getOtherSeasonId(): int
    {
        return $this->season->id === Season::SEASON_TWW_S3 ? Season::SEASON_TWW_S2 : Season::SEASON_TWW_S3;
    }

    private function createService(CacheServiceInterface $cacheService, ?SeasonServiceInterface $seasonService = null): NpcWorthScoreService
    {
        return new NpcWorthScoreService(
            app(NpcWorthMetricRepositoryInterface::class),
            $cacheService,
            $seasonService ?? app(SeasonServiceInterface::class),
            app(NpcWorthScoreServiceLoggingInterface::class),
        );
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
