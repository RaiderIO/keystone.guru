<?php

namespace Tests\Feature\App\Service\Npc;

use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcWorthMetric;
use App\Service\Npc\NpcWorthMetricServiceInterface;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\Traits\CreatesNpc;
use Tests\TestCases\PublicTestCase;

#[Group('CombatLog')]
#[Group('NpcWorth')]
final class NpcWorthMetricServiceTest extends PublicTestCase
{
    use CreatesNpc;

    private const int DUNGEON_ID = 999_999_501;

    private const int NPC_ID = 999_999_601;

    private const int OTHER_NPC_ID = 999_999_602;

    private const int EMPTY_DUNGEON_ID = 999_999_502;

    private int $runId = 0;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_worth_observations.metrics.key_level_brackets' => [2, 7, 12, 16, 20]]);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            CombatLogNpcWorthObservation::query()->where('dungeon_id', self::DUNGEON_ID)->delete();
            CombatLogPullObservation::query()->where('dungeon_id', self::DUNGEON_ID)->delete();
            NpcWorthMetric::query()->whereIn('dungeon_id', [self::DUNGEON_ID, self::EMPTY_DUNGEON_ID])->delete();
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function buildDungeon_givenRunsAtSeveralKeyLevels_writesOneRowPerKeyLevelBracket(): void
    {
        // Arrange
        foreach ([3, 6, 13, 25, 1, null] as $keyLevel) {
            $this->observeRun($keyLevel, [self::NPC_ID => []]);
        }

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(4, $result->runCount);
        $this->assertSame(3, $result->rowCount);
        $rows = $this->getRows();
        $this->assertSame(
            [[2, 6, 2], [12, 15, 1], [20, null, 1]],
            $rows->map(static fn(NpcWorthMetric $row) => [$row->key_level_min, $row->key_level_max, $row->run_count])->all(),
        );
    }

    #[Test]
    public function buildDungeon_givenAnNpcKilledInSomeRuns_returnsItsKillRatePerRunOfTheBracket(): void
    {
        // Arrange
        $this->observeRun(10, [self::NPC_ID => ['units_killed' => 2]]);
        $this->observeRun(10, [self::NPC_ID => ['units_killed' => 1]]);
        $this->observeRun(10, [self::NPC_ID => ['units_engaged' => 0, 'units_killed' => 0, 'killed_max_hp' => 0, 'killed_damage_taken' => 0]]);
        $this->observeRun(10, [self::OTHER_NPC_ID => []]);

        // Act
        $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $row = $this->getRow(self::NPC_ID);
        $this->assertSame(4, $row->run_count);
        $this->assertSame(3, $row->runs_seen);
        $this->assertSame(2, $row->runs_killed);
        $this->assertSame(0.5, $row->getKillRate());
    }

    #[Test]
    public function buildDungeon_givenObservationsWithSpells_sumsEveryComponentAcrossRuns(): void
    {
        // Arrange
        $spells = [
            123 => ['casts_started' => 10, 'casts_interrupted' => 6, 'casts_completed' => 4, 'debuffs_applied' => 3, 'dispelled' => 2, 'purged' => 1, 'healing' => 500],
            456 => ['casts_started' => 5, 'casts_interrupted' => 1, 'casts_completed' => 4, 'debuffs_applied' => 0, 'dispelled' => 0, 'purged' => 0, 'healing' => 0],
        ];
        $attributes = [
            'killed_max_hp'       => 1_000_000,
            'killed_damage_taken' => 1_500_000,
            'engaged_ms'          => 30_000,
            'damage_done'         => 600_000,
            'player_deaths'       => 1,
            'spells'              => $spells,
        ];
        $this->observeRun(10, [self::NPC_ID => $attributes]);
        $this->observeRun(11, [self::NPC_ID => $attributes]);

        // Act
        $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $row = $this->getRow(self::NPC_ID);
        $this->assertSame(2_000_000, $row->killed_max_hp);
        $this->assertSame(3_000_000, $row->killed_damage_taken);
        $this->assertSame(60_000, $row->engaged_ms);
        $this->assertSame(1_200_000, $row->damage_done);
        $this->assertSame(2, $row->player_deaths);
        $this->assertSame(30, $row->casts_started);
        $this->assertSame(14, $row->casts_interrupted);
        $this->assertSame(16, $row->casts_completed);
        $this->assertSame(6, $row->debuffs_applied);
        $this->assertSame(4, $row->dispelled);
        $this->assertSame(2, $row->purged);
        $this->assertSame(1_000, $row->healing);
        $this->assertSame(1.5, $row->getEffectiveHealthMultiplier());
        $this->assertSame(14.0, $row->getInterruptsPerUnitMinute());
        $this->assertNull($row->boss_attempts);
    }

    #[Test]
    public function buildDungeon_givenTwoSegmentsOfOneRun_addsThemUpAsOneRun(): void
    {
        // Arrange
        $boss   = $this->createNpcInDatabase(['classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS]]);
        $runKey = 'run:test_segments';
        // Only the first segment holds the CHALLENGE_MODE_START that carries the key level
        $this->observeFile($runKey, 'run_test_segments_segment_1.txt', 10, [self::NPC_ID => ['player_deaths' => 1], $boss->id => ['units_killed' => 0]]);
        $this->observeFile($runKey, 'run_test_segments_segment_2.txt', null, [self::NPC_ID => ['player_deaths' => 1], self::OTHER_NPC_ID => [], $boss->id => []]);
        $this->observePull($runKey, 0, [$boss->id => ['engaged' => 1, 'killed' => 0]], 'run_test_segments_segment_1.txt');
        $this->observePull($runKey, 0, [$boss->id => ['engaged' => 1, 'killed' => 1]], 'run_test_segments_segment_2.txt');

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $row = $this->getRow(self::NPC_ID);
        $this->assertSame(1, $row->run_count);
        $this->assertSame(1, $row->runs_killed);
        $this->assertSame(2, $row->player_deaths);
        $this->assertSame(1, $this->getRow(self::OTHER_NPC_ID)->runs_killed);
        $bossRow = $this->getRow($boss->id);
        $this->assertSame(2, $bossRow->boss_attempts);
        $this->assertSame(1, $bossRow->boss_kills);
    }

    #[Test]
    public function buildDungeon_givenAFullRunNextToItsSegments_countsOnlyTheFullRun(): void
    {
        // Arrange
        $runKey = 'run:test_full';
        $this->observeFile($runKey, 'run_test_full_segment_1.txt', 10, [self::NPC_ID => ['player_deaths' => 1]]);
        $this->observeFile($runKey, 'run_test_full_segment_2.txt', 10, [self::NPC_ID => ['player_deaths' => 1]]);
        $this->observeFile($runKey, 'full_run_test_full.txt', 10, [self::NPC_ID => ['player_deaths' => 5]]);

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $row = $this->getRow(self::NPC_ID);
        $this->assertSame(1, $row->run_count);
        $this->assertSame(5, $row->player_deaths);
    }

    #[Test]
    public function buildDungeon_givenTheSameSegmentIngestedFromTwoDirectories_countsItOnce(): void
    {
        // Arrange
        $runKey = 'run:test_twice';
        $this->observeFile($runKey, 'first/run_test_twice_segment_1.txt', 10, [self::NPC_ID => ['player_deaths' => 1]]);
        $this->observeFile($runKey, 'second/run_test_twice_segment_1.txt', 10, [self::NPC_ID => ['player_deaths' => 1]]);

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $row = $this->getRow(self::NPC_ID);
        $this->assertSame(1, $row->run_count);
        $this->assertSame(1, $row->player_deaths);
    }

    #[Test]
    public function buildDungeon_givenABossWipedOnOnce_returnsItsWipeRatePerPull(): void
    {
        // Arrange
        $boss       = $this->createNpcInDatabase(['classification_id' => NpcClassification::ALL[NpcClassification::NPC_CLASSIFICATION_BOSS]]);
        $wipeRunKey = $this->observeRun(14, [$boss->id => [], self::NPC_ID => []]);
        $this->observePull($wipeRunKey, 0, [$boss->id => ['engaged' => 1, 'killed' => 0], self::NPC_ID => ['engaged' => 2, 'killed' => 0]]);
        $this->observePull($wipeRunKey, 1, [$boss->id => ['engaged' => 1, 'killed' => 1], self::NPC_ID => ['engaged' => 2, 'killed' => 2]]);
        $cleanRunKey = $this->observeRun(15, [$boss->id => []]);
        $this->observePull($cleanRunKey, 0, [$boss->id => ['engaged' => 1, 'killed' => 1]]);
        // A pull that never engaged the boss is no attempt
        $this->observePull($cleanRunKey, 1, [$boss->id => ['engaged' => 0, 'killed' => 0]]);

        // Act
        $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $bossRow = $this->getRow($boss->id);
        $this->assertSame(3, $bossRow->boss_attempts);
        $this->assertSame(2, $bossRow->boss_kills);
        $this->assertEqualsWithDelta(1 / 3, $bossRow->getWipeRate(), 0.0001);
        $trashRow = $this->getRow(self::NPC_ID);
        $this->assertNull($trashRow->boss_attempts);
        $this->assertNull($trashRow->getWipeRate());
    }

    #[Test]
    public function buildDungeon_givenNoObservationsInAnyBracket_deletesTheDungeonsRows(): void
    {
        // Arrange
        NpcWorthMetric::factory()->create(['dungeon_id' => self::DUNGEON_ID, 'npc_id' => self::NPC_ID]);
        $this->observeRun(null, [self::NPC_ID => []]);

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(0, $result->runCount);
        $this->assertSame(0, $result->rowCount);
        $this->assertCount(0, $this->getRows());
    }

    #[Test]
    public function buildAll_givenRowsOfADungeonWithoutObservations_deletesThem(): void
    {
        // Arrange
        NpcWorthMetric::factory()->create(['dungeon_id' => self::EMPTY_DUNGEON_ID, 'npc_id' => self::NPC_ID]);
        $this->observeRun(10, [self::NPC_ID => []]);

        // Act
        $this->getService()->buildAll();

        // Assert
        $this->assertSame(0, NpcWorthMetric::query()->where('dungeon_id', self::EMPTY_DUNGEON_ID)->count());
        $this->assertCount(1, $this->getRows());
    }

    #[Test]
    public function buildDungeon_givenOneFileHoldingTwoRuns_countsBothRuns(): void
    {
        // Arrange
        $runKey = 'file:test_two_runs';
        $path   = 'raw_upload_two_runs.txt';
        $this->observeFile($runKey, $path, 10, [self::NPC_ID => ['player_deaths' => 1]], 0);
        $this->observeFile($runKey, $path, 11, [self::NPC_ID => ['player_deaths' => 1]], 1);
        $this->observeFile($runKey, $path, 13, [self::NPC_ID => ['player_deaths' => 1]], 2);

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(3, $result->runCount);
        $rows = $this->getRows();
        $this->assertSame(
            [[7, 2, 2, 2], [12, 1, 1, 1]],
            $rows->map(static fn(NpcWorthMetric $row) => [$row->key_level_min, $row->run_count, $row->runs_killed, $row->player_deaths])->all(),
        );
    }

    #[Test]
    public function buildDungeon_givenANewBuild_replacesTheDungeonsPreviousRows(): void
    {
        // Arrange
        NpcWorthMetric::factory()->create(['dungeon_id' => self::DUNGEON_ID, 'npc_id' => self::OTHER_NPC_ID]);
        $this->observeRun(10, [self::NPC_ID => []]);

        // Act
        $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame([self::NPC_ID], $this->getRows()->pluck('npc_id')->all());
    }

    #[Test]
    #[DataProvider('dungeonWithAndWithoutRunsProvider')]
    public function buildDungeon_givenADungeon_dropsItsCachedMapContextScores(bool $withRun): void
    {
        // Arrange
        if ($withRun) {
            $this->observeRun(10, [self::NPC_ID => []]);
        }
        $npcWorthScoreService = $this->createMock(NpcWorthScoreServiceInterface::class);
        $npcWorthScoreService->expects($this->once())->method('forgetMapContextScores')->with(self::DUNGEON_ID);
        $this->app->instance(NpcWorthScoreServiceInterface::class, $npcWorthScoreService);

        // Act
        $this->getService()->buildDungeon(self::DUNGEON_ID);
    }

    /**
     * @return array<string, array{bool}>
     */
    public static function dungeonWithAndWithoutRunsProvider(): array
    {
        return [
            'with runs'    => [true],
            'without runs' => [false],
        ];
    }

    private function getRow(int $npcId): NpcWorthMetric
    {
        return NpcWorthMetric::query()
            ->where('dungeon_id', self::DUNGEON_ID)
            ->where('npc_id', $npcId)
            ->firstOrFail();
    }

    private function getService(): NpcWorthMetricServiceInterface
    {
        return app(NpcWorthMetricServiceInterface::class);
    }

    /**
     * @return Collection<int, NpcWorthMetric>
     */
    private function getRows(): Collection
    {
        return NpcWorthMetric::query()
            ->where('dungeon_id', self::DUNGEON_ID)
            ->orderBy('key_level_min')
            ->orderBy('npc_id')
            ->get();
    }

    /**
     * @param  array<int, array<string, mixed>> $attributesByNpcId
     * @return string                           the run key
     */
    private function observeRun(?int $keyLevel, array $attributesByNpcId): string
    {
        $runKey = sprintf('run:test%d', ++$this->runId);
        foreach ($attributesByNpcId as $npcId => $attributes) {
            CombatLogNpcWorthObservation::factory()->create(array_merge([
                'dungeon_id'      => self::DUNGEON_ID,
                'npc_id'          => $npcId,
                'run_key'         => $runKey,
                'combat_log_path' => sprintf('/tmp/%s_segment_1.txt', $runKey),
                'key_level'       => $keyLevel,
            ], $attributes));
        }

        return $runKey;
    }

    /**
     * @param array<int, array<string, mixed>> $attributesByNpcId
     */
    private function observeFile(string $runKey, string $fileName, ?int $keyLevel, array $attributesByNpcId, int $runIndex = 0): void
    {
        foreach ($attributesByNpcId as $npcId => $attributes) {
            CombatLogNpcWorthObservation::factory()->create(array_merge([
                'dungeon_id'      => self::DUNGEON_ID,
                'npc_id'          => $npcId,
                'run_key'         => $runKey,
                'combat_log_path' => sprintf('/tmp/%s', $fileName),
                'run_index'       => $runIndex,
                'key_level'       => $keyLevel,
            ], $attributes));
        }
    }

    /**
     * @param array<int, array{engaged: int, killed: int}> $npcs
     */
    private function observePull(string $runKey, int $pullIndex, array $npcs, ?string $fileName = null): void
    {
        $keyLevel = CombatLogNpcWorthObservation::query()->where('run_key', $runKey)->value('key_level');

        CombatLogPullObservation::factory()->create([
            'dungeon_id'      => self::DUNGEON_ID,
            'run_key'         => $runKey,
            'combat_log_path' => $fileName === null ? sprintf('/tmp/%s_segment_1.txt', $runKey) : sprintf('/tmp/%s', $fileName),
            'run_index'       => 0,
            'pull_index'      => $pullIndex,
            'key_level'       => $keyLevel,
            'npcs'            => $npcs,
        ]);
    }
}
