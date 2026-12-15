<?php

namespace Tests\Feature\App\Service\Npc;

use App\Models\AffixGroup\AffixGroup;
use App\Models\CombatLog\CombatLogNpcWorthObservation;
use App\Models\CombatLog\CombatLogPullObservation;
use App\Models\GameServerRegion;
use App\Models\Npc\NpcClassification;
use App\Models\Npc\NpcWorthMetric;
use App\Models\Season;
use App\Repositories\Interfaces\SeasonNpcWorthSettingRepositoryInterface;
use App\Service\Npc\Logging\NpcWorthMetricServiceLoggingInterface;
use App\Service\Npc\NpcWorthMetricServiceInterface;
use App\Service\Npc\NpcWorthScoreServiceInterface;
use Illuminate\Support\Carbon;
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

    /** A dungeon of both {@see Season::SEASON_TWW_S2} and {@see Season::SEASON_TWW_S3} */
    private const int RECYCLED_DUNGEON_ID = 112;

    /** Ruby Life Pools: a dungeon of {@see Season::SEASON_DF_S1}, {@see Season::SEASON_DF_S4} and {@see Season::SEASON_MIDNIGHT_S2} */
    private const int RUBY_LIFE_POOLS_DUNGEON_ID = 72;

    private const string RECYCLED_RUN_KEY_PREFIX = 'run:test_npc_worth_recycled_';

    /** A dungeon of {@see Season::SEASON_MIDNIGHT_S2}, the season running in the seeded test database */
    private const int CURRENT_DUNGEON_ID = 16;

    private int $runId = 0;

    /** @var list<Season> */
    private array $createdSeasons = [];

    private int $affixGroupId;

    /** @var array<int, list<int>|null> season id => its brackets before the test */
    private array $originalSeasonBrackets = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.combat_log_worth_observations.metrics.key_level_brackets' => [2, 7, 12, 16, 20]]);

        $this->affixGroupId = $this->getFirstAffixGroupId(Season::SEASON_TWW_S3);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            CombatLogNpcWorthObservation::query()->where('dungeon_id', self::DUNGEON_ID)->delete();
            CombatLogPullObservation::query()->where('dungeon_id', self::DUNGEON_ID)->delete();
            NpcWorthMetric::query()->whereIn('dungeon_id', [self::DUNGEON_ID, self::EMPTY_DUNGEON_ID])->delete();
            CombatLogNpcWorthObservation::query()->where('run_key', 'like', sprintf('%s%%', self::RECYCLED_RUN_KEY_PREFIX))->delete();
            NpcWorthMetric::query()->where('dungeon_id', self::RECYCLED_DUNGEON_ID)->whereIn('npc_id', [self::NPC_ID])->delete();
            NpcWorthMetric::query()->where('dungeon_id', self::RUBY_LIFE_POOLS_DUNGEON_ID)->whereIn('npc_id', [self::NPC_ID])->delete();
            foreach ($this->originalSeasonBrackets as $seasonId => $brackets) {
                app(SeasonNpcWorthSettingRepositoryInterface::class)->setKeyLevelBrackets($seasonId, $brackets);
            }

            foreach ($this->createdSeasons as $season) {
                $season->seasonDungeons()->delete();
                $season->affixGroups()->delete();
                $season->delete();
            }

            CombatLogNpcWorthObservation::query()->where('dungeon_id', self::CURRENT_DUNGEON_ID)->where('npc_id', self::NPC_ID)->delete();
            NpcWorthMetric::query()->where('dungeon_id', self::CURRENT_DUNGEON_ID)->where('npc_id', self::NPC_ID)->delete();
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
    public function buildDungeon_givenOneDungeonInTwoSeasonsAtOverlappingKeyLevels_buildsSeparateMetricsPerSeason(): void
    {
        // Arrange
        $this->observeRun(10, [self::NPC_ID => ['player_deaths' => 1]]);
        $this->observeRun(11, [self::NPC_ID => ['player_deaths' => 1]]);
        $this->observeRun(10, [self::NPC_ID => ['player_deaths' => 5, 'season_id' => Season::SEASON_MIDNIGHT_S1]]);

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(3, $result->runCount);
        $this->assertSame(
            [[Season::SEASON_TWW_S3, 7, 2, 2], [Season::SEASON_MIDNIGHT_S1, 7, 1, 5]],
            $this->getRows()
                ->sortBy('season_id')
                ->map(static fn(NpcWorthMetric $row) => [$row->season_id, $row->key_level_min, $row->run_count, $row->player_deaths])
                ->values()
                ->all(),
        );
    }

    #[Test]
    public function buildDungeon_givenASeasonWithItsOwnBrackets_usesThemOverTheDefault(): void
    {
        // Arrange
        $this->setSeasonBrackets(Season::SEASON_TWW_S3, [10, 2]);
        foreach ([9, 10, 25] as $keyLevel) {
            $this->observeRun($keyLevel, [self::NPC_ID => []]);
        }

        // Act
        $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(
            [[2, 9, 1], [10, null, 2]],
            $this->getRows()->map(static fn(NpcWorthMetric $row) => [$row->key_level_min, $row->key_level_max, $row->run_count])->all(),
        );
    }

    #[Test]
    public function buildDungeon_givenABracketChangeBeforeARebuild_replacesTheOldBracketRows(): void
    {
        // Arrange
        $this->observeRun(8, [self::NPC_ID => []]);
        $this->getService()->buildDungeon(self::DUNGEON_ID);
        $this->assertSame([7], $this->getRows()->pluck('key_level_min')->all());
        $this->setSeasonBrackets(Season::SEASON_TWW_S3, [2, 10]);

        // Act
        $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame([2], $this->getRows()->pluck('key_level_min')->all());
    }

    #[Test]
    public function buildDungeon_givenRunsOfARecycledDungeonDatedInEachOfItsSeasons_attributesEachToItsOwnSeason(): void
    {
        // Arrange
        foreach ([Season::SEASON_DF_S1, Season::SEASON_DF_S4, Season::SEASON_MIDNIGHT_S2] as $seasonId) {
            $this->observeRubyLifePoolsRun(sprintf('season_%d', $seasonId), $this->getSeasonStart($seasonId)->addDays(7), Carbon::now());
        }

        // Act
        $result = $this->getService()->buildDungeon(self::RUBY_LIFE_POOLS_DUNGEON_ID);

        // Assert
        $this->assertSame(3, $result->runCount);
        $this->assertSame([Season::SEASON_DF_S1, Season::SEASON_DF_S4, Season::SEASON_MIDNIGHT_S2], $this->getRubyLifePoolsSeasonIds());
    }

    #[Test]
    public function buildDungeon_givenAnOldSeasonRunIngestedInANewerSeasonOfItsDungeon_keepsItInTheOldSeason(): void
    {
        // Arrange
        $this->observeRubyLifePoolsRun(
            'late_ingest',
            $this->getSeasonStart(Season::SEASON_DF_S4)->addDays(7),
            $this->getSeasonStart(Season::SEASON_MIDNIGHT_S2)->addDays(7),
        );

        // Act
        $result = $this->getService()->buildDungeon(self::RUBY_LIFE_POOLS_DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $this->assertSame([Season::SEASON_DF_S4], $this->getRubyLifePoolsSeasonIds());
    }

    #[Test]
    public function buildDungeon_givenARunDatedInASeasonWithoutItsDungeon_leavesItOut(): void
    {
        // Arrange
        $this->observeRubyLifePoolsRun('dated_in_df2', $this->getSeasonStart(Season::SEASON_DF_S2)->addDays(7), $this->getSeasonStart(Season::SEASON_DF_S4)->addDays(7));
        $this->observeRubyLifePoolsRun('dated_in_df1', $this->getSeasonStart(Season::SEASON_DF_S1)->addDays(7), Carbon::now());

        // Act
        $result = $this->getService()->buildDungeon(self::RUBY_LIFE_POOLS_DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $this->assertSame([Season::SEASON_DF_S1], $this->getRubyLifePoolsSeasonIds());
    }

    #[Test]
    public function buildDungeon_givenARunWithNeitherASeasonNorARunDate_logsItAsUnattributed(): void
    {
        // Arrange
        $this->observeRubyLifePoolsRun('undated', null, Carbon::now());
        $this->observeRubyLifePoolsRun('dated', $this->getSeasonStart(Season::SEASON_MIDNIGHT_S2)->addDays(7), Carbon::now());
        $log = $this->createMock(NpcWorthMetricServiceLoggingInterface::class);
        $log->expects($this->once())->method('buildDungeonUnattributedRuns')->with(self::RUBY_LIFE_POOLS_DUNGEON_ID, 1);
        $this->app->instance(NpcWorthMetricServiceLoggingInterface::class, $log);

        // Act
        $result = $this->getService()->buildDungeon(self::RUBY_LIFE_POOLS_DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $this->assertSame([Season::SEASON_MIDNIGHT_S2], $this->getRubyLifePoolsSeasonIds());
    }

    #[Test]
    public function buildDungeon_givenAPreviousSeasonRunIngestedAfterTheNextSeasonStarted_keepsItInItsStoredSeason(): void
    {
        // Arrange
        $tww3Start = Season::query()->findOrFail(Season::SEASON_TWW_S3)->start(GameServerRegion::getDefaultRegion());
        CombatLogNpcWorthObservation::factory()->create([
            'dungeon_id'      => self::RECYCLED_DUNGEON_ID,
            'npc_id'          => self::NPC_ID,
            'run_key'         => sprintf('%slate_ingest', self::RECYCLED_RUN_KEY_PREFIX),
            'combat_log_path' => sprintf('/tmp/%slate_ingest_segment_1.txt', self::RECYCLED_RUN_KEY_PREFIX),
            'key_level'       => 10,
            'affix_group_id'  => null,
            'season_id'       => Season::SEASON_TWW_S2,
            'created_at'      => Carbon::instance($tww3Start)->addDays(7),
        ]);

        // Act
        $result = $this->getService()->buildDungeon(self::RECYCLED_DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $this->assertSame(
            [Season::SEASON_TWW_S2],
            NpcWorthMetric::query()->where('dungeon_id', self::RECYCLED_DUNGEON_ID)->where('npc_id', self::NPC_ID)->pluck('season_id')->all(),
        );
    }

    #[Test]
    public function buildDungeon_givenARunOfNoKnownSeason_leavesItOut(): void
    {
        // Arrange
        $this->observeRun(10, [self::NPC_ID => []]);
        $this->observeRun(10, [self::NPC_ID => ['season_id' => null]]);

        // Act
        $result = $this->getService()->buildDungeon(self::DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $this->assertSame([1], $this->getRows()->pluck('run_count')->all());
    }

    #[Test]
    public function buildDungeon_givenCurrentSeasonRunsCarryingAnUpcomingSeasonsAffixGroup_keepsThemInTheCurrentSeason(): void
    {
        // Arrange
        $currentSeason  = Season::query()->findOrFail(Season::SEASON_MIDNIGHT_S2);
        $upcomingSeason = Season::create([
            'expansion_id'            => $currentSeason->expansion_id,
            'index'                   => 996,
            'start'                   => Carbon::now()->addMonths(2)->toDateTimeString(),
            'active'                  => false,
            'presets'                 => 0,
            'affix_group_count'       => 1,
            'start_affix_group_index' => 0,
            'key_level_min'           => 2,
            'key_level_max'           => 30,
        ]);
        $this->createdSeasons[] = $upcomingSeason;
        $upcomingSeason->seasonDungeons()->create(['dungeon_id' => self::CURRENT_DUNGEON_ID]);
        $upcomingAffixGroup = AffixGroup::create(['season_id' => $upcomingSeason->id, 'expansion_id' => $currentSeason->expansion_id, 'seasonal_index' => null, 'confirmed' => true]);
        CombatLogNpcWorthObservation::factory()->create([
            'dungeon_id'      => self::CURRENT_DUNGEON_ID,
            'npc_id'          => self::NPC_ID,
            'run_key'         => 'run:test_npc_worth_upcoming_affix_group',
            'combat_log_path' => '/tmp/run_test_npc_worth_upcoming_affix_group_segment_1.txt',
            'key_level'       => 10,
            'affix_group_id'  => $upcomingAffixGroup->id,
            'run_at'          => Carbon::now()->subDay(),
        ]);

        // Act
        $result = $this->getService()->buildDungeon(self::CURRENT_DUNGEON_ID);

        // Assert
        $this->assertSame(1, $result->runCount);
        $this->assertSame(
            [Season::SEASON_MIDNIGHT_S2],
            NpcWorthMetric::query()->where('dungeon_id', self::CURRENT_DUNGEON_ID)->where('npc_id', self::NPC_ID)->pluck('season_id')->all(),
        );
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

    private function getSeasonStart(int $seasonId): Carbon
    {
        return Carbon::instance(Season::query()->findOrFail($seasonId)->start(GameServerRegion::getDefaultRegion()));
    }

    private function observeRubyLifePoolsRun(string $name, ?Carbon $runAt, Carbon $createdAt): void
    {
        CombatLogNpcWorthObservation::factory()->create([
            'dungeon_id'      => self::RUBY_LIFE_POOLS_DUNGEON_ID,
            'npc_id'          => self::NPC_ID,
            'run_key'         => sprintf('%s%s', self::RECYCLED_RUN_KEY_PREFIX, $name),
            'combat_log_path' => sprintf('/tmp/%s%s_segment_1.txt', self::RECYCLED_RUN_KEY_PREFIX, $name),
            'key_level'       => 10,
            'season_id'       => null,
            'run_at'          => $runAt,
            'created_at'      => $createdAt,
        ]);
    }

    /**
     * @return array<int, int>
     */
    private function getRubyLifePoolsSeasonIds(): array
    {
        return NpcWorthMetric::query()
            ->where('dungeon_id', self::RUBY_LIFE_POOLS_DUNGEON_ID)
            ->where('npc_id', self::NPC_ID)
            ->orderBy('season_id')
            ->pluck('season_id')
            ->map(intval(...))
            ->all();
    }

    private function getFirstAffixGroupId(int $seasonId): int
    {
        $affixGroupId = AffixGroup::query()->where('season_id', $seasonId)->orderBy('id')->value('id');
        $this->assertNotNull($affixGroupId, sprintf('The seeded test database holds no affix group of season %d', $seasonId));

        return (int)$affixGroupId;
    }

    /**
     * @param list<int> $brackets
     */
    private function setSeasonBrackets(int $seasonId, array $brackets): void
    {
        $repository = app(SeasonNpcWorthSettingRepositoryInterface::class);
        if (!array_key_exists($seasonId, $this->originalSeasonBrackets)) {
            $this->originalSeasonBrackets[$seasonId] = $repository->getKeyLevelBrackets($seasonId);
        }

        $repository->setKeyLevelBrackets($seasonId, $brackets);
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
                'affix_group_id'  => $this->affixGroupId,
                'season_id'       => Season::SEASON_TWW_S3,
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
                'affix_group_id'  => $this->affixGroupId,
                'season_id'       => Season::SEASON_TWW_S3,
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
            'affix_group_id'  => $this->affixGroupId,
            'season_id'       => Season::SEASON_TWW_S3,
            'npcs'            => $npcs,
        ]);
    }
}
