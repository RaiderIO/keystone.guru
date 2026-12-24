<?php

namespace Tests\Feature\Jobs\LiveSession;

use App\Events\LiveSession\LiveSessionStateChangedEvent;
use App\Jobs\LiveSession\ProcessLiveSessionCombatLogBuffer;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionCombatLogBatch;
use App\Models\LiveSession\LiveSessionCombatLogBuffer;
use App\Models\LiveSession\LiveSessionEnemyState;
use App\Models\LiveSession\LiveSessionEnemyStateType;
use App\Models\LiveSession\LiveSessionOverpulledEnemy;
use App\Models\LiveSession\LiveSessionPlayerPosition;
use App\Models\Mapping\MappingVersion;
use App\Models\Spell\Spell;
use App\Models\User;
use App\Repositories\Database\LiveSession\LiveSessionCombatLogBatchRepository;
use App\Repositories\Database\LiveSession\LiveSessionCombatLogBufferRepository;
use App\Service\CombatLog\CombatLogServiceInterface;
use App\Service\CombatLog\Exceptions\CombatLogParseException;
use App\Service\LiveSession\Dtos\LiveSessionBufferProcessingResult;
use App\Service\LiveSession\LiveSessionBufferProcessingService;
use App\Service\LiveSession\LiveSessionBufferProcessingServiceInterface;
use App\Service\LiveSession\LiveSessionStateServiceInterface;
use App\Service\LiveSession\Logging\LiveSessionBufferProcessingServiceLoggingInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Queue\Jobs\FakeJob;
use Illuminate\Queue\Worker;
use Illuminate\Queue\WorkerOptions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use RuntimeException;
use Tests\Fixtures\FillingDiskStreamWrapper;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\Traits\FailsBroadcasts;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;
use Wotuu\WowCombatLog\CombatEvents\Advanced\AdvancedDataInterface;
use Wotuu\WowCombatLog\CombatEvents\AdvancedCombatLogEvent;
use Wotuu\WowCombatLog\CombatEvents\GenericData\GenericDataInterface;
use Wotuu\WowCombatLog\Guid\Guid;

#[Group('LiveSession')]
#[Group('ProcessLiveSessionCombatLogBuffer')]
final class ProcessLiveSessionCombatLogBufferTest extends PublicTestCase
{
    use FailsBroadcasts;

    private const string PIT_OF_SARON_EVENTS_FILE = '/CombatLogs/mn_s1/WoWCombatLog-061126_213150_10_pit-of-saron_events.txt';

    private const int PIT_OF_SARON_CHALLENGE_MODE_ID = 556;

    /**
     * NPC IDs that appear in the PIT_OF_SARON_EVENTS_FILE as UNIT_DIED events.
     * Assigning all of their enemy instances to a kill zone ensures at least one
     * kill from the real log is classified as on-route by LiveSessionOverpullDetectionService.
     *
     * @var int[]
     */
    private const array PIT_OF_SARON_KILLED_NPC_IDS = [252558, 252602, 252603, 252559];

    /** The PIT_OF_SARON_EVENTS_FILE lines up to and including the run's first COMBATANT_INFO lines */
    private const int PIT_OF_SARON_HEADER_LINE_COUNT = 9;

    /** A selectable spell cast in the PIT_OF_SARON_EVENTS_FILE, which the checkpoint retains */
    private const int PIT_OF_SARON_RETAINED_CAST_LINE_INDEX = 22;

    private const int PIT_OF_SARON_RETAINED_CAST_SPELL_ID = 10060;

    private const string PIT_OF_SARON_CASTER_GUID = 'Player-1084-06942E90';

    /** Power Word: Shield, which is not selectable and so not retained */
    private const int UNRETAINED_SPELL_ID = 17;

    /** The Dragon Isles zone map, which Floor::UI_MAP_ID_MAPPING aliases to Ruby Life Pools' Ruby Overlook */
    private const int RUBY_LIFE_POOLS_ALIASED_UI_MAP_ID = 1978;

    private const int RUBY_LIFE_POOLS_RUBY_OVERLOOK_UI_MAP_ID = 2095;

    /** Aliased by Floor::UI_MAP_ID_MAPPING to the main floor, though the Headteacher's Enclave is a floor of its own */
    private const int ALGETH_AR_ACADEMY_HEADTEACHERS_ENCLAVE_UI_MAP_ID = 2099;

    // -------------------------------------------------------------------------
    // Job dispatch
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function store_givenValidBuffer_dispatchesJob(): void
    {
        // Arrange
        Queue::fake();

        /** @var User $user */
        $user = User::findOrFail(1);
        $this->actingAs($user);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        try {
            // Act
            $this->postJson(
                route('api.v1.combatlog.livesession.events.store', ['liveSession' => $liveSession->public_key]),
                ['lines' => ['6/11/2026 22:22:55.5142  CHALLENGE_MODE_START,"Pit of Saron",658,556,10,[162,9,10]']],
            )->assertOk();

            // Assert
            Queue::assertPushed(ProcessLiveSessionCombatLogBuffer::class, function (ProcessLiveSessionCombatLogBuffer $job) use ($liveSession) {
                return $job->liveSessionId === $liveSession->id;
            });
        } finally {
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Service: processBuffer
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenOnlyACheckpointAndNoPendingBatch_parsesNothing(): void
    {
        // Arrange
        [$liveSession, $checkpoint] = $this->arrangeCheckpointWithoutPendingBatches();

        $combatLogService = $this->createMockPublic(CombatLogServiceInterface::class);
        $combatLogService->expects($this->never())->method('parseCombatLogStreaming');
        app()->instance(CombatLogServiceInterface::class, $combatLogService);

        try {
            // Act
            app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            $this->assertSame($checkpoint->buffer, self::freshModel($checkpoint)->buffer);
        } finally {
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenACheckpointAndAPendingBatch_parsesThem(): void
    {
        // Arrange - the same setup as above, plus one pending batch
        [$liveSession] = $this->arrangeCheckpointWithoutPendingBatches();
        $this->storeBatch($liveSession, ['6/11/2026 22:22:55.5142  CHALLENGE_MODE_START,"Pit of Saron",658,556,10,[162,9,10]']);

        $combatLogService = $this->createMockPublic(CombatLogServiceInterface::class);
        $combatLogService->expects($this->once())->method('parseCombatLogStreaming');
        app()->instance(CombatLogServiceInterface::class, $combatLogService);

        try {
            // Act
            app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert - expectations above
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenRealPitOfSaronLog_persistsKilledEnemies(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        $killZone = $this->createPitOfSaronKillZone($dungeonRoute);

        $this->storeBatch($liveSession, $this->getPitOfSaronLines(), 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $liveSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);

            // Act
            $service->processBuffer($liveSession);

            // Assert: some enemies should have been killed (on-route)
            $killedCount = LiveSessionEnemyState::query()
                ->where('state', LiveSessionEnemyStateType::Killed)
                ->where('live_session_id', $liveSession->id)
                ->count();

            $this->assertGreaterThan(0, $killedCount, 'Expected at least one killed enemy to be persisted');
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, [$killZone->id]);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            LiveSessionEnemyState::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenRealPitOfSaronLog_persistsPlayerClassAndSpecialization(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        $this->storeBatch($liveSession, $this->getPitOfSaronLines(), 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $liveSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);

            // Act
            $service->processBuffer($liveSession);

            // Assert: at least one player position was resolved with a class & specialization from COMBATANT_INFO
            $withSpec = LiveSessionPlayerPosition::query()
                ->where('live_session_id', $liveSession->id)
                ->whereNotNull('class_id')
                ->whereNotNull('specialization_id')
                ->count();

            $this->assertGreaterThan(0, $withSpec, 'Expected at least one player position to have a resolved class & specialization');
        } finally {
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            LiveSessionEnemyState::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenARunThatCrashedBeforeCommitting_rerunDoesNotDuplicateKills(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        $killZone = $this->createPitOfSaronKillZone($dungeonRoute);

        $this->storeBatch($liveSession, $this->getPitOfSaronLines(), 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $liveSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);

            // Act — the first run writes the state, then dies before its checkpoint commits; the next run redoes it
            $this->processBufferCrashingBeforeTheCheckpointCommits($liveSession);
            $countAfterFirst = LiveSessionEnemyState::query()
                ->where('state', LiveSessionEnemyStateType::Killed)
                ->where('live_session_id', $liveSession->id)
                ->count();
            $pendingAfterCrash = LiveSessionCombatLogBatch::query()
                ->where('live_session_id', $liveSession->id)
                ->whereNull('consumed_at')
                ->count();

            $rerunException = null;

            try {
                $service->processBuffer($liveSession);
            } catch (QueryException $queryException) {
                $rerunException = $queryException;
            }
            $countAfterSecond = LiveSessionEnemyState::query()
                ->where('state', LiveSessionEnemyStateType::Killed)
                ->where('live_session_id', $liveSession->id)
                ->count();

            // Assert: the crashed run consumed nothing, and redoing it does not create duplicates
            $this->assertNull($rerunException, 'Redoing the kills the crashed run already recorded must be a no-op, not a failing insert');
            $this->assertSame(1, $pendingAfterCrash, 'A run that crashed before committing must leave its batch pending');
            $this->assertFalse(LiveSessionCombatLogBatch::query()
                ->where('live_session_id', $liveSession->id)
                ->whereNull('consumed_at')
                ->exists(), 'The rerun must consume the batch');
            $this->assertGreaterThan(0, $countAfterFirst);
            $this->assertSame($countAfterFirst, $countAfterSecond);
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, [$killZone->id]);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            LiveSessionEnemyState::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenLogSplitIntoChunks_accumulatesKillsToMatchFullLog(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        $allLines = explode("\n", $this->getPitOfSaronContents());

        // Full-log run in a separate session
        /** @var DungeonRoute $fullRoute */
        $fullRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
        /** @var LiveSession $fullSession */
        $fullSession  = LiveSession::factory()->create(['dungeon_route_id' => $fullRoute->id]);
        $fullKillZone = $this->createPitOfSaronKillZone($fullRoute);
        $this->storeBatch($fullSession, $allLines, 1);

        // Chunked run in another session — split roughly in half
        /** @var DungeonRoute $chunkedRoute */
        $chunkedRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);
        /** @var LiveSession $chunkedSession */
        $chunkedSession  = LiveSession::factory()->create(['dungeon_route_id' => $chunkedRoute->id]);
        $chunkedKillZone = $this->createPitOfSaronKillZone($chunkedRoute);

        $midpoint   = (int)(count($allLines) / 2);
        $firstHalf  = array_slice($allLines, 0, $midpoint);
        $secondHalf = array_slice($allLines, $midpoint);

        $this->storeBatch($chunkedSession, $firstHalf, 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);

            // Run full log
            $fullSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);
            $service->processBuffer($fullSession);
            $fullKillCount = LiveSessionEnemyState::query()
                ->where('state', LiveSessionEnemyStateType::Killed)
                ->where('live_session_id', $fullSession->id)
                ->count();

            // Run first chunk
            $chunkedSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);
            $service->processBuffer($chunkedSession);

            // Second batch: replayed behind the checkpoint the first run left behind
            $this->storeBatch($chunkedSession, $secondHalf, 2);

            $chunkedSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);
            $service->processBuffer($chunkedSession);

            $chunkedKillCount = LiveSessionEnemyState::query()
                ->where('state', LiveSessionEnemyStateType::Killed)
                ->where('live_session_id', $chunkedSession->id)
                ->count();

            // Assert: chunked processing arrives at the same kill count as one-shot processing
            $this->assertGreaterThan(0, $fullKillCount);
            $this->assertSame($fullKillCount, $chunkedKillCount);
        } finally {
            $sessionIds  = [$fullSession->id, $chunkedSession->id];
            $killZoneIds = [$fullKillZone->id, $chunkedKillZone->id];

            $this->cleanupLiveSessionEnemyState($sessionIds, $killZoneIds);
            LiveSessionPlayerPosition::query()->whereIn('live_session_id', $sessionIds)->delete();
            $this->cleanupCombatLog($sessionIds);
            $fullSession->delete();
            $chunkedSession->delete();
            $fullRoute->delete();
            $chunkedRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenChunksAppendedToReducedBuffer_matchesFullLogKills(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        $allLines = explode("\n", $this->getPitOfSaronContents());

        /** @var DungeonRoute $fullRoute */
        $fullRoute = DungeonRoute::factory()->create(['dungeon_id' => $dungeon->id, 'mapping_version_id' => $mappingVersion->id]);
        /** @var LiveSession $fullSession */
        $fullSession  = LiveSession::factory()->create(['dungeon_route_id' => $fullRoute->id]);
        $fullKillZone = $this->createPitOfSaronKillZone($fullRoute);
        $this->storeBatch($fullSession, $allLines, 1);

        /** @var DungeonRoute $chunkedRoute */
        $chunkedRoute = DungeonRoute::factory()->create(['dungeon_id' => $dungeon->id, 'mapping_version_id' => $mappingVersion->id]);
        /** @var LiveSession $chunkedSession */
        $chunkedSession  = LiveSession::factory()->create(['dungeon_route_id' => $chunkedRoute->id]);
        $chunkedKillZone = $this->createPitOfSaronKillZone($chunkedRoute);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);

            // One-shot run
            $fullSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);
            $service->processBuffer($fullSession);
            $fullKillCount = $fullSession->enemyStates()->where('state', LiveSessionEnemyStateType::Killed)->count();

            // Incremental run: feed the log in chunks, each one stored as a batch the way the live controller
            // stores them and replayed behind the *reduced* checkpoint the previous processBuffer() left behind.
            // This is what proves a kill spanning chunks is not lost by the reduction.
            $chunks = array_chunk($allLines, max(1, (int)ceil(count($allLines) / 5)));
            foreach ($chunks as $index => $chunk) {
                $this->storeBatch($chunkedSession, $chunk, $index + 1);

                $chunkedSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);
                $service->processBuffer($chunkedSession);
            }

            $chunkedKillCount = $chunkedSession->enemyStates()->where('state', LiveSessionEnemyStateType::Killed)->count();

            // Assert
            $this->assertGreaterThan(0, $fullKillCount);
            $this->assertSame($fullKillCount, $chunkedKillCount);

            // Player positions are persisted per chunk from the freshly ingested lines, so they survive
            // even though player movement is never carried forward in the reduced buffer.
            $this->assertGreaterThan(
                0,
                LiveSessionPlayerPosition::query()->where('live_session_id', $chunkedSession->id)->count(),
                'Expected player positions to be persisted across chunked processing',
            );
        } finally {
            $sessionIds  = [$fullSession->id, $chunkedSession->id];
            $killZoneIds = [$fullKillZone->id, $chunkedKillZone->id];

            $this->cleanupLiveSessionEnemyState($sessionIds, $killZoneIds);
            LiveSessionPlayerPosition::query()->whereIn('live_session_id', $sessionIds)->delete();
            $this->cleanupCombatLog($sessionIds);
            $fullSession->delete();
            $chunkedSession->delete();
            $fullRoute->delete();
            $chunkedRoute->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Service: processBuffer — event dispatching
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenRealPitOfSaronLog_broadcastsOneStateWithTheKilledEnemiesAndPlayers(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        $killZone = $this->createPitOfSaronKillZone($dungeonRoute);

        $this->storeBatch($liveSession, $this->getPitOfSaronLines(), 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $liveSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);

            // Act
            $service->processBuffer($liveSession);

            // Assert
            Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
            Event::assertDispatched(
                LiveSessionStateChangedEvent::class,
                static fn(LiveSessionStateChangedEvent $event): bool => count($event->broadcastWith()['state']['killed']) > 0
                    && count($event->broadcastWith()['state']['players']) > 0,
            );
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, [$killZone->id]);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            LiveSessionEnemyState::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenAPassThatChangesNothing_broadcastsNoNewState(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        [$dungeonRoute, $liveSession, $killZone] = $this->arrangePitOfSaronSessionWithTheFullLog();

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $service->processBuffer($liveSession);
            $this->storeBatch($liveSession, $this->getPitOfSaronLines(-1), 2);

            // Act
            $service->processBuffer($liveSession);

            // Assert
            Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
            $this->assertSame(0, LiveSessionCombatLogBatch::query()->where('live_session_id', $liveSession->id)->whereNull('consumed_at')->count());
        } finally {
            $this->cleanupPitOfSaronSession($dungeonRoute, $liveSession, $killZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenTheRememberedStateWasLost_broadcastsTheUnchangedStateOnceMore(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        [$dungeonRoute, $liveSession, $killZone] = $this->arrangePitOfSaronSessionWithTheFullLog();

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $service->processBuffer($liveSession);
            Cache::flush();
            $this->storeBatch($liveSession, $this->getPitOfSaronLines(-1), 2);

            // Act
            $service->processBuffer($liveSession);

            // Assert
            Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 2);
        } finally {
            $this->cleanupPitOfSaronSession($dungeonRoute, $liveSession, $killZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenAPassThatKillsMoreEnemies_broadcastsTheNewState(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        [$dungeonRoute, $liveSession, $killZone] = $this->arrangePitOfSaronSession();
        $lines                                   = $this->getPitOfSaronLines();
        $this->storeBatch($liveSession, array_slice($lines, 0, intdiv(count($lines), 2)), 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $service->processBuffer($liveSession);
            $this->storeBatch($liveSession, array_slice($lines, intdiv(count($lines), 2)), 2);

            // Act
            $service->processBuffer($liveSession);

            // Assert
            $killedCounts = Event::dispatched(LiveSessionStateChangedEvent::class)
                ->map(static fn(array $arguments): int => count($arguments[0]->broadcastWith()['state']['killed']))
                ->values()
                ->all();
            $this->assertCount(2, $killedCounts);
            $this->assertGreaterThan($killedCounts[0], $killedCounts[1]);
        } finally {
            $this->cleanupPitOfSaronSession($dungeonRoute, $liveSession, $killZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenARunThatCrashedBeforeCommitting_rerunBroadcastsNoNewState(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange — fake all live-session broadcasts so the first run does not need a live Reverb/Pusher connection
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        $killZone = $this->createPitOfSaronKillZone($dungeonRoute);

        $this->storeBatch($liveSession, $this->getPitOfSaronLines(), 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $liveSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);

            // First run populates the DB, then dies before its checkpoint commits
            $this->processBufferCrashingBeforeTheCheckpointCommits($liveSession);
            $countAfterFirst = LiveSessionEnemyState::query()
                ->where('state', LiveSessionEnemyStateType::Killed)
                ->where('live_session_id', $liveSession->id)
                ->count();

            // Act
            $service->processBuffer($liveSession);

            // Assert — the crashed run already broadcast this state; the rerun replayed the batch (and consumed it)
            // without producing a different one
            Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
            $this->assertGreaterThan(0, $countAfterFirst);
            $this->assertSame($countAfterFirst, LiveSessionEnemyState::query()
                ->where('state', LiveSessionEnemyStateType::Killed)
                ->where('live_session_id', $liveSession->id)
                ->count());
            $this->assertNotNull(LiveSessionCombatLogBatch::query()->where('live_session_id', $liveSession->id)->value('consumed_at'));
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, [$killZone->id]);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            LiveSessionEnemyState::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenNoPendingBatchesAndAStateNeverDelivered_broadcastsIt(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);
        [$liveSession] = $this->arrangeCheckpointWithoutPendingBatches();

        try {
            // Act
            $result = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            $this->assertFalse($result->isBroadcastFailed);
            Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
        } finally {
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenNoPendingBatchesAndTheStateAlreadyDelivered_broadcastsNothing(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);
        [$liveSession] = $this->arrangeCheckpointWithoutPendingBatches();
        app(LiveSessionStateServiceInterface::class)->broadcastStateIfChanged($liveSession, $liveSession->user);

        try {
            // Act
            $result = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            $this->assertFalse($result->isBroadcastFailed);
            Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
        } finally {
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenAFailedBroadcast_reportsItAndOnlyTheNextPassDeliversTheState(): void
    {
        // Arrange
        $broadcaster   = $this->failBroadcasts(1);
        [$liveSession] = $this->arrangeCheckpointWithoutPendingBatches();

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);

            // Act
            $failedPass    = $service->processBuffer($liveSession);
            $retryPass     = $service->processBuffer($liveSession);
            $unchangedPass = $service->processBuffer($liveSession);

            // Assert
            $this->assertTrue($failedPass->isBroadcastFailed);
            $this->assertFalse($retryPass->isBroadcastFailed);
            $this->assertFalse($unchangedPass->isBroadcastFailed);
            $this->assertSame(2, $broadcaster->publishCount, 'The retry must remember the state it delivered');
        } finally {
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenPendingBatchesAndAFailedBroadcast_consumesThemAndReportsTheFailure(): void
    {
        // Arrange
        $this->failBroadcasts();

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $batch       = $this->storeBatch($liveSession, $this->getPitOfSaronLines(0, 100), 1);

        try {
            // Act
            $result = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            $this->assertTrue($result->isBroadcastFailed);
            $this->assertNotNull(self::freshModel($batch)->consumed_at);
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Job handle
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenExpiredLiveSession_doesNotCallService(): void
    {
        // Arrange
        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->expired()->create();

        $service = $this->createMockPublic(LiveSessionBufferProcessingServiceInterface::class);
        $service->expects($this->never())->method('processBuffer');
        app()->instance(LiveSessionBufferProcessingServiceInterface::class, $service);

        try {
            // Act
            $job = new ProcessLiveSessionCombatLogBuffer($liveSession->id);
            app()->call([$job, 'handle']);

            // Assert — expectations above
        } finally {
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenNonExistentLiveSession_doesNotCallService(): void
    {
        // Arrange
        $service = $this->createMockPublic(LiveSessionBufferProcessingServiceInterface::class);
        $service->expects($this->never())->method('processBuffer');
        app()->instance(LiveSessionBufferProcessingServiceInterface::class, $service);

        // Act
        $job = new ProcessLiveSessionCombatLogBuffer(PHP_INT_MAX);
        app()->call([$job, 'handle']);

        // Assert — expectations above
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenBatchesHeldBackBehindAGap_releasesTheJobUntilOneSecondAfterTheGracePeriodLapses(): void
    {
        // Arrange
        $this->travelTo(Carbon::parse('2026-06-11 22:00:00'));

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        $service = $this->createMockPublic(LiveSessionBufferProcessingServiceInterface::class);
        $service->expects($this->once())->method('processBuffer')->willReturn(new LiveSessionBufferProcessingResult(Carbon::now()->addSeconds(20), false));
        app()->instance(LiveSessionBufferProcessingServiceInterface::class, $service);

        $job = new ProcessLiveSessionCombatLogBuffer($liveSession->id)->withFakeQueueInteractions();

        try {
            // Act
            app()->call([$job, 'handle']);

            // Assert
            $job->assertReleased(21);
        } finally {
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenNothingHeldBackAndTheStateDeliveredOrUnchanged_doesNotReleaseTheJob(): void
    {
        // Arrange
        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        $service = $this->createMockPublic(LiveSessionBufferProcessingServiceInterface::class);
        $service->expects($this->once())->method('processBuffer')->willReturn(new LiveSessionBufferProcessingResult(null, false));
        app()->instance(LiveSessionBufferProcessingServiceInterface::class, $service);

        $job = new ProcessLiveSessionCombatLogBuffer($liveSession->id)->withFakeQueueInteractions();

        try {
            // Act
            app()->call([$job, 'handle']);

            // Assert
            $job->assertNotReleased();
        } finally {
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenAFailedBroadcast_releasesTheJobForTheBroadcastRetryDelay(): void
    {
        // Arrange
        $this->travelTo(Carbon::parse('2026-06-11 22:00:00'));

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        $service = $this->createMockPublic(LiveSessionBufferProcessingServiceInterface::class);
        $service->expects($this->once())->method('processBuffer')->willReturn(new LiveSessionBufferProcessingResult(null, true));
        app()->instance(LiveSessionBufferProcessingServiceInterface::class, $service);

        $job = new ProcessLiveSessionCombatLogBuffer($liveSession->id)->withFakeQueueInteractions();

        try {
            // Act
            app()->call([$job, 'handle']);

            // Assert
            $job->assertReleased(ProcessLiveSessionCombatLogBuffer::BROADCAST_RETRY_SECONDS);
        } finally {
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('heldBatchesAndFailedBroadcastProvider')]
    public function handle_givenHeldBatchesAndAFailedBroadcast_releasesTheJobUntilTheSoonerOfTheTwo(int $heldForSeconds, int $expectedReleaseSeconds): void
    {
        // Arrange
        $this->travelTo(Carbon::parse('2026-06-11 22:00:00'));

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        $service = $this->createMockPublic(LiveSessionBufferProcessingServiceInterface::class);
        $service->expects($this->once())->method('processBuffer')
            ->willReturn(new LiveSessionBufferProcessingResult(Carbon::now()->addSeconds($heldForSeconds), true));
        app()->instance(LiveSessionBufferProcessingServiceInterface::class, $service);

        $job = new ProcessLiveSessionCombatLogBuffer($liveSession->id)->withFakeQueueInteractions();

        try {
            // Act
            app()->call([$job, 'handle']);

            // Assert
            $job->assertReleased($expectedReleaseSeconds);
        } finally {
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{int, int}>
     */
    public static function heldBatchesAndFailedBroadcastProvider(): array
    {
        return [
            'gap skipped after the broadcast retry'  => [20, ProcessLiveSessionCombatLogBuffer::BROADCAST_RETRY_SECONDS],
            'gap skipped before the broadcast retry' => [3, 4],
        ];
    }

    #[Test]
    public function middleware_givenAJob_expiresTheOverlapLockAfterTheJobTimeout(): void
    {
        // Arrange
        $job = new ProcessLiveSessionCombatLogBuffer(1);

        // Act
        $middleware = $job->middleware()[0];

        // Assert - a worker killed mid-job must not hold the lock forever
        $this->assertGreaterThan($job->timeout, $middleware->expiresAfter);
    }

    #[Test]
    public function middleware_givenAnOverlappingJob_releasesItInsteadOfDroppingIt(): void
    {
        // Arrange
        $job = new ProcessLiveSessionCombatLogBuffer(1);

        // Act
        $middleware = $job->middleware()[0];

        // Assert
        $this->assertSame(ProcessLiveSessionCombatLogBuffer::RELEASE_AFTER_SECONDS, $middleware->releaseAfter);
    }

    #[Test]
    public function retryUntil_givenAJob_outlastsTheOverlapLockExpiry(): void
    {
        // Arrange
        $job = new ProcessLiveSessionCombatLogBuffer(1);

        // Act
        $retryUntil = $job->retryUntil();
        $lockExpiry = $job->middleware()[0]->expiresAfter;

        // Assert - a job released behind a dead worker's lock must still be retried once that lock expires
        $this->assertGreaterThan(Carbon::now()->addSeconds($lockExpiry)->getTimestamp(), $retryUntil->getTimestamp());
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenAWorkerRunWhoseFirstPassThrows_retriesItAfterTheBackoffAndSucceeds(): void
    {
        // Arrange
        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $service     = $this->bindBufferProcessingServiceThrowing(1);
        $rawBody     = $this->createQueuePayload(new ProcessLiveSessionCombatLogBuffer($liveSession->id));

        try {
            // Act
            $firstRun  = $this->runOnQueueWorker($rawBody, 1);
            $secondRun = $this->runOnQueueWorker($rawBody, 2);

            // Assert
            $this->assertFalse($firstRun->hasFailed(), 'A first exception must not fail the job');
            $this->assertTrue($firstRun->isReleased());
            $this->assertSame(5, $firstRun->releaseDelay);
            $this->assertFalse($secondRun->hasFailed());
            $this->assertFalse($secondRun->isReleased());
            $this->assertSame(2, $service->passCount);
        } finally {
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function handle_givenAWorkerRunWhosePassesKeepThrowing_failsTheJobOnTheThirdException(): void
    {
        // Arrange
        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $this->bindBufferProcessingServiceThrowing(PHP_INT_MAX);
        $rawBody = $this->createQueuePayload(new ProcessLiveSessionCombatLogBuffer($liveSession->id));

        try {
            // Act
            $runs = [
                $this->runOnQueueWorker($rawBody, 1),
                $this->runOnQueueWorker($rawBody, 2),
                $this->runOnQueueWorker($rawBody, 3),
            ];

            // Assert
            $this->assertSame([false, false, true], array_map(static fn(FakeJob $run): bool => $run->hasFailed(), $runs));
            $this->assertSame([5, 15], [$runs[0]->releaseDelay, $runs[1]->releaseDelay]);
            $this->assertFalse($runs[2]->isReleased(), 'A failed job is not released again');
        } finally {
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Service: pending batches and the checkpoint
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenPendingBatches_consumesThemAndStoresTheCheckpoint(): void
    {
        // Arrange
        $lines = $this->getPitOfSaronLines(0, 500);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $first       = $this->storeBatch($liveSession, array_slice($lines, 0, 250), 1);
        $second      = $this->storeBatch($liveSession, array_slice($lines, 250), 2);

        try {
            // Act
            app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            foreach ([$first, $second] as $batch) {
                $batch->refresh();
                $this->assertNotNull($batch->consumed_at, 'A replayed batch must be consumed');
                $this->assertNull($batch->lines, 'A consumed batch must release its lines');
            }

            $checkpoint = LiveSessionCombatLogBuffer::query()->where('live_session_id', $liveSession->id)->first();
            $this->assertNotNull($checkpoint, 'The run must store a checkpoint');
            $this->assertNotEmpty($this->decodeGzip($checkpoint->buffer));
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    /**
     * The disk fills up partway through the batch, so the file written for the pass holds the checkpoint and only the
     * start of the batch.
     */
    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenADiskThatFillsUpWhileWritingTheCombatLog_throwsAndLeavesTheBatchAndTheCheckpointUntouched(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $checkpointLines = $this->getPitOfSaronLines(0, 100);
        $batchLines      = $this->getPitOfSaronLines(100, 100);
        $checkpointText  = implode("\n", $checkpointLines);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        LiveSessionCombatLogBuffer::factory()->create([
            'live_session_id' => $liveSession->id,
            'buffer'          => gzencode($checkpointText, 6),
        ]);
        $batch = $this->storeBatch($liveSession, $batchLines, 1);

        FillingDiskStreamWrapper::register(strlen($checkpointText) + 100);
        config(['keystoneguru.live_sessions.combat_log.tmp_directory' => sprintf('%s://shm', FillingDiskStreamWrapper::PROTOCOL)]);
        $tmpFile = sprintf('%s://shm/live_session_%d.txt', FillingDiskStreamWrapper::PROTOCOL, $liveSession->id);

        try {
            // Act
            $writeException = null;

            try {
                app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);
            } catch (RuntimeException $exception) {
                $writeException = $exception;
            }

            // Assert
            $this->assertNotNull($writeException, 'A combat log that could not be written in full must fail the pass');
            $this->assertStringContainsString($tmpFile, $writeException->getMessage());

            $batch->refresh();
            $this->assertNull($batch->consumed_at, 'The batch must stay pending');
            $this->assertSame(implode("\n", $batchLines), $this->decodeGzip($batch->lines), 'The batch must keep its lines');

            $checkpoint = LiveSessionCombatLogBuffer::query()->where('live_session_id', $liveSession->id)->firstOrFail();
            $this->assertSame($checkpointText, $this->decodeGzip($checkpoint->buffer), 'The checkpoint must not be rewritten');

            $this->assertSame([$tmpFile], FillingDiskStreamWrapper::getUnlinkedPaths(), 'The partly written file must be removed');
        } finally {
            FillingDiskStreamWrapper::unregister();
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenABatchStoredWhileRunning_leavesItPendingForTheNextRun(): void
    {
        // Arrange - a batch arrives right after the run read the pending batches
        $lines = $this->getPitOfSaronLines(0, 500);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $readBatch   = $this->storeBatch($liveSession, array_slice($lines, 0, 250), 1);
        $lateLines   = array_slice($lines, 250);

        $batchRepository = new class($this, $lateLines) extends LiveSessionCombatLogBatchRepository {
            public ?LiveSessionCombatLogBatch $lateBatch = null;

            /**
             * @param array<int, string> $lateLines
             */
            public function __construct(private readonly ProcessLiveSessionCombatLogBufferTest $test, private readonly array $lateLines)
            {
                parent::__construct();
            }

            public function getPendingBatches(LiveSession $liveSession): Collection
            {
                $pendingBatches  = parent::getPendingBatches($liveSession);
                $this->lateBatch = $this->test->storeBatch($liveSession, $this->lateLines, 2);

                return $pendingBatches;
            }
        };

        try {
            // Act
            app()->make(LiveSessionBufferProcessingService::class, ['liveSessionCombatLogBatchRepository' => $batchRepository])
                ->processBuffer($liveSession);
            $lateBatchAfterFirstRun = self::freshModel($batchRepository->lateBatch);

            app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            $this->assertNotNull(self::freshModel($readBatch)->consumed_at, 'The batch the run read must be consumed');
            $this->assertNull($lateBatchAfterFirstRun->consumed_at, 'A batch stored after the read must stay pending');
            $this->assertNotNull($lateBatchAfterFirstRun->lines, 'A batch stored after the read must keep its lines');
            $this->assertNotNull(self::freshModel($batchRepository->lateBatch)->consumed_at, 'The next run must consume the late batch');
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenBatchesStoredOutOfOrder_replaysThemBySequence(): void
    {
        // Arrange - two COMBATANT_INFO lines, both kept in the checkpoint, stored with the later sequence first
        $combatantInfoLines = array_values(array_filter(
            $this->getPitOfSaronLines(0, 100),
            static fn(string $line): bool => str_contains($line, 'COMBATANT_INFO'),
        ));
        $this->assertGreaterThanOrEqual(2, count($combatantInfoLines));
        [$firstLine, $secondLine] = $combatantInfoLines;

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $this->storeBatch($liveSession, [$secondLine], 2);
        $this->storeBatch($liveSession, [$firstLine], 1);

        try {
            // Act
            app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            $checkpoint = LiveSessionCombatLogBuffer::query()->where('live_session_id', $liveSession->id)->first();
            $this->assertNotNull($checkpoint, 'The run must store a checkpoint');
            $this->assertSame([$firstLine, $secondLine], explode("\n", $this->decodeGzip($checkpoint->buffer)));
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Service: sequence gaps
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenTheBatchWithTheKillsProcessedBeforeTheBatchWithTheSightings_recordsTheKills(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $lines    = $this->getPitOfSaronLines();
        $midpoint = intdiv(count($lines), 2);

        [$fullRoute, $fullSession, $fullKillZone]       = $this->arrangePitOfSaronSession();
        [$gappedRoute, $gappedSession, $gappedKillZone] = $this->arrangePitOfSaronSession();
        $this->storeBatch($fullSession, $lines, 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $service->processBuffer($fullSession);

            // Act - the second half arrives and is processed before the first half exists
            $this->storeBatch($gappedSession, array_slice($lines, $midpoint), 2);
            $service->processBuffer($gappedSession);
            $this->storeBatch($gappedSession, array_slice($lines, 0, $midpoint), 1);
            $service->processBuffer($gappedSession);

            // Assert
            $fullKillCount = $fullSession->enemyStates()->where('state', LiveSessionEnemyStateType::Killed)->count();
            $this->assertGreaterThan(0, $fullKillCount);
            $this->assertSame(
                $fullKillCount,
                $gappedSession->enemyStates()->where('state', LiveSessionEnemyStateType::Killed)->count(),
                'A kill whose sighting arrives in a later batch must still be recorded',
            );
        } finally {
            $this->cleanupPitOfSaronSession($fullRoute, $fullSession, $fullKillZone);
            $this->cleanupPitOfSaronSession($gappedRoute, $gappedSession, $gappedKillZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenABatchBehindAGap_consumesTheBatchesBeforeTheGapAndHoldsItBack(): void
    {
        // Arrange
        $this->travelTo(Carbon::parse('2026-06-11 22:00:00'));
        [$firstLine, $secondLine, $heldLine] = $this->getPitOfSaronCombatantInfoLines(3);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $first       = $this->storeBatch($liveSession, [$firstLine], 1);
        $second      = $this->storeBatch($liveSession, [$secondLine], 2);
        $held        = $this->storeBatch($liveSession, [$heldLine], 4);

        try {
            // Act
            $heldUntil = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession)->heldUntil;

            // Assert
            $this->assertNotNull(self::freshModel($first)->consumed_at, 'The batches before the gap must be consumed');
            $this->assertNotNull(self::freshModel($second)->consumed_at, 'The batches before the gap must be consumed');
            $held->refresh();
            $this->assertNull($held->consumed_at, 'The batch behind the gap must stay pending');
            $this->assertSame([$heldLine], explode("\n", $this->decodeGzip($held->lines)), 'The batch behind the gap must keep its lines');
            $this->assertEquals(Carbon::now()->addSeconds(30), $heldUntil, 'The pass must say when the gap is skipped');

            $checkpoint = LiveSessionCombatLogBuffer::query()->where('live_session_id', $liveSession->id)->firstOrFail();
            $this->assertSame([$firstLine, $secondLine], explode("\n", $this->decodeGzip($checkpoint->buffer)));
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenAGapOlderThanTheGracePeriod_skipsItAndConsumesTheHeldBatch(): void
    {
        // Arrange
        $this->travelTo(Carbon::parse('2026-06-11 22:00:00'));
        [$firstLine, $heldLine] = $this->getPitOfSaronCombatantInfoLines(2);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $this->storeBatch($liveSession, [$firstLine], 1);
        $held = $this->storeBatch($liveSession, [$heldLine], 3);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);

            // Act
            $this->travel(29)->seconds();
            $heldUntilWithinGrace = $service->processBuffer($liveSession)->heldUntil;
            $consumedWithinGrace  = self::freshModel($held)->consumed_at;
            $this->travel(2)->seconds();
            $heldUntilAfterGrace = $service->processBuffer($liveSession)->heldUntil;

            // Assert
            $this->assertNotNull($heldUntilWithinGrace);
            $this->assertNull($consumedWithinGrace, 'The gap must hold the batch within the grace period');
            $this->assertNotNull(self::freshModel($held)->consumed_at, 'The gap must be skipped once the grace period lapsed');
            $this->assertNull($heldUntilAfterGrace);

            $checkpoint = LiveSessionCombatLogBuffer::query()->where('live_session_id', $liveSession->id)->firstOrFail();
            $this->assertSame([$firstLine, $heldLine], explode("\n", $this->decodeGzip($checkpoint->buffer)));
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    #[DataProvider('firstSequenceProvider')]
    public function processBuffer_givenNothingConsumedYetAndTheLowestPendingSequenceZeroOrOne_consumesFromThere(int $firstSequence): void
    {
        // Arrange
        [$firstLine, $secondLine] = $this->getPitOfSaronCombatantInfoLines(2);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $first       = $this->storeBatch($liveSession, [$firstLine], $firstSequence);
        $second      = $this->storeBatch($liveSession, [$secondLine], $firstSequence + 1);

        try {
            // Act
            $heldUntil = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession)->heldUntil;

            // Assert
            $this->assertNotNull(self::freshModel($first)->consumed_at);
            $this->assertNotNull(self::freshModel($second)->consumed_at);
            $this->assertNull($heldUntil);
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{int}>
     */
    public static function firstSequenceProvider(): array
    {
        return [
            'from zero' => [0],
            'from one'  => [1],
        ];
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenNothingConsumedYetAndTheLowestPendingSequenceAboveOne_holdsItBack(): void
    {
        // Arrange
        [$firstLine] = $this->getPitOfSaronCombatantInfoLines(1);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $held        = $this->storeBatch($liveSession, [$firstLine], 5);

        try {
            // Act
            $heldUntil = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession)->heldUntil;

            // Assert
            $this->assertNull(self::freshModel($held)->consumed_at, 'Sequence 5 as the lowest pending one leaves 1 to 4 missing');
            $this->assertNotNull($heldUntil);
        } finally {
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenOnlyBatchesHeldBack_parsesNothingLeavesTheCheckpointAloneAndDeliversTheState(): void
    {
        // Arrange - the checkpoint covers sequence 1; sequence 3 waits for 2
        Event::fake([LiveSessionStateChangedEvent::class]);
        [$liveSession, $checkpoint] = $this->arrangeCheckpointWithoutPendingBatches();
        $held                       = $this->storeBatch($liveSession, ['6/11/2026 22:22:55.5142  CHALLENGE_MODE_START,"Pit of Saron",658,556,10,[162,9,10]'], 3);

        $combatLogService = $this->createMockPublic(CombatLogServiceInterface::class);
        $combatLogService->expects($this->never())->method('parseCombatLogStreaming');
        app()->instance(CombatLogServiceInterface::class, $combatLogService);

        try {
            // Act
            $heldUntil = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession)->heldUntil;

            // Assert
            $this->assertNotNull($heldUntil);
            $this->assertNull(self::freshModel($held)->consumed_at);
            $this->assertSame($checkpoint->buffer, self::freshModel($checkpoint)->buffer);
            Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
        } finally {
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenUnsequencedBatchesBesideABatchHeldBack_consumesTheUnsequencedOnes(): void
    {
        // Arrange
        [$firstLine, $secondLine, $heldLine] = $this->getPitOfSaronCombatantInfoLines(3);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $held        = $this->storeBatch($liveSession, [$heldLine], 5);
        $first       = $this->storeBatch($liveSession, [$firstLine]);
        $second      = $this->storeBatch($liveSession, [$secondLine]);

        try {
            // Act
            app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert
            $this->assertNotNull(self::freshModel($first)->consumed_at, 'An unsequenced batch has no gap to wait for');
            $this->assertNotNull(self::freshModel($second)->consumed_at, 'An unsequenced batch has no gap to wait for');
            $this->assertNull(self::freshModel($held)->consumed_at);

            $checkpoint = LiveSessionCombatLogBuffer::query()->where('live_session_id', $liveSession->id)->firstOrFail();
            $this->assertSame([$firstLine, $secondLine], explode("\n", $this->decodeGzip($checkpoint->buffer)), 'Unsequenced batches replay by arrival');
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenABatchBelowTheHighestConsumedSequence_consumesIt(): void
    {
        // Arrange - sequence 2 arrives after its gap was skipped and 3 consumed
        [$lateLine] = $this->getPitOfSaronCombatantInfoLines(1);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $this->storeBatch($liveSession, ['6/11/2026 22:21:11.5382  ZONE_CHANGE,658,"Pit of Saron",23'], 3)
            ->update(['lines' => null, 'consumed_at' => Carbon::now()]);
        $late = $this->storeBatch($liveSession, [$lateLine], 2);

        try {
            // Act
            $heldUntil = app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession)->heldUntil;

            // Assert
            $this->assertNotNull(self::freshModel($late)->consumed_at);
            $this->assertNull($heldUntil);
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenSpamHeavyBatch_keepsOnlyTheRelevantLinesInTheCheckpoint(): void
    {
        $this->assertFileExists(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, 'Pit of Saron events file not found');

        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $dungeon        = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);

        $this->assertNotNull($mappingVersion, 'No current mapping version for Pit of Saron');

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        // The fixture is already a curated "relevant events" log; inject realistic spam (repeated damage
        // to an already-sighted enemy) so there is something for the reduction to actually drop.
        $relevantLines = $this->getPitOfSaronLines();
        $spamTemplate  = collect($relevantLines)->first(static fn(string $line): bool => str_contains($line, 'SPELL_DAMAGE'));
        $this->assertNotNull($spamTemplate);

        $spamLog = array_merge($relevantLines, array_fill(0, 5000, $spamTemplate));
        $this->storeBatch($liveSession, $spamLog, 1);

        try {
            $liveSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);

            // Act
            app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);

            // Assert: the 5000 spam lines are gone, leaving roughly the original relevant set
            $checkpoint = LiveSessionCombatLogBuffer::query()->where('live_session_id', $liveSession->id)->first();
            $this->assertNotNull($checkpoint, 'The run must store a checkpoint');
            $keptLines = explode("\n", $this->decodeGzip($checkpoint->buffer));

            $this->assertGreaterThan(0, count($keptLines));
            $this->assertLessThan(count($spamLog) / 2, count($keptLines), 'Expected the reduction to drop the injected spam');
            $this->assertLessThan(count($relevantLines) + 100, count($keptLines), 'Expected the checkpoint to be close to the relevant set');
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $dungeonRoute->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Service: unparsable lines
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenAnUnparsableBatchFollowedByAValidBatch_consumesBothAndRecordsTheValidBatchsKills(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        [$dungeonRoute, $liveSession, $killZone] = $this->arrangePitOfSaronSession();
        $unparsableBatch                         = $this->storeBatch($liveSession, ['this is not a combat log line'], 1);
        $validBatch                              = $this->storeBatch($liveSession, $this->getPitOfSaronLines(), 2);

        try {
            // Act
            $parseException = null;

            try {
                app()->make(LiveSessionBufferProcessingServiceInterface::class)->processBuffer($liveSession);
            } catch (CombatLogParseException $exception) {
                $parseException = $exception;
            }

            // Assert
            $this->assertNull($parseException, 'An unparsable line must not fail the pass');
            $this->assertNotNull(self::freshModel($unparsableBatch)->consumed_at, 'The batch with the unparsable line must be consumed');
            $this->assertNotNull(self::freshModel($validBatch)->consumed_at, 'The batch after it must be consumed');
            $this->assertGreaterThan(
                0,
                $liveSession->enemyStates()->where('state', LiveSessionEnemyStateType::Killed)->count(),
                'The kills of the batch after the unparsable one must be recorded',
            );
        } finally {
            $this->cleanupPitOfSaronSession($dungeonRoute, $liveSession, $killZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenUnparsableLinesInsideABatch_dropsThemAndProcessesTheLinesAroundThem(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        $lines            = $this->getPitOfSaronLines();
        $linesWithInvalid = $lines;
        $unparsableLines  = [
            450 => '      ',
            300 => substr($lines[300], 0, intdiv(strlen($lines[300]), 2)),
            150 => 'this is not a combat log line',
        ];
        foreach ($unparsableLines as $index => $unparsableLine) {
            array_splice($linesWithInvalid, $index, 0, [$unparsableLine]);
        }

        [$cleanRoute, $cleanSession, $cleanKillZone]       = $this->arrangePitOfSaronSession();
        [$invalidRoute, $invalidSession, $invalidKillZone] = $this->arrangePitOfSaronSession();
        $this->storeBatch($cleanSession, $lines, 1);
        $invalidBatch = $this->storeBatch($invalidSession, $linesWithInvalid, 1);

        try {
            /** @var LiveSessionBufferProcessingServiceInterface $service */
            $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);
            $service->processBuffer($cleanSession);

            $log    = $this->createStubPublic(LiveSessionBufferProcessingServiceLoggingInterface::class);
            $events = LoggingFixtures::recordEvents($log);

            // Act
            $parseException = null;

            try {
                app()->make(LiveSessionBufferProcessingService::class, ['log' => $log])->processBuffer($invalidSession);
            } catch (CombatLogParseException $exception) {
                $parseException = $exception;
            }

            // Assert
            $this->assertNull($parseException, 'An unparsable line must not fail the pass');
            $this->assertSame(1, $events->count('processBufferSkippedUnparsableLines'));
            $this->assertSame(
                [3, 'this is not a combat log line'],
                [
                    $events->context('processBufferSkippedUnparsableLines')['count'],
                    $events->context('processBufferSkippedUnparsableLines')['firstLine'],
                ],
                'Every unparsable line must be reported as skipped',
            );
            $this->assertNotNull(self::freshModel($invalidBatch)->consumed_at, 'The batch must be consumed');

            $cleanKillCount = $cleanSession->enemyStates()->where('state', LiveSessionEnemyStateType::Killed)->count();
            $this->assertGreaterThan(0, $cleanKillCount);
            $this->assertSame(
                $cleanKillCount,
                $invalidSession->enemyStates()->where('state', LiveSessionEnemyStateType::Killed)->count(),
                'The kills before and after an unparsable line must be recorded',
            );

            $cleanCheckpoint   = explode("\n", $this->decodeGzip(LiveSessionCombatLogBuffer::query()->where('live_session_id', $cleanSession->id)->firstOrFail()->buffer));
            $invalidCheckpoint = explode("\n", $this->decodeGzip(LiveSessionCombatLogBuffer::query()->where('live_session_id', $invalidSession->id)->firstOrFail()->buffer));
            $this->assertSame($cleanCheckpoint, $invalidCheckpoint, 'An unparsable line must not be kept in the checkpoint');
        } finally {
            $this->cleanupPitOfSaronSession($cleanRoute, $cleanSession, $cleanKillZone);
            $this->cleanupPitOfSaronSession($invalidRoute, $invalidSession, $invalidKillZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenUnparsableLines_logsOneSummaryWithTheCountAndTheFirstLine(): void
    {
        // Arrange
        [$combatantInfoLine] = $this->getPitOfSaronCombatantInfoLines(1);
        $longUnparsableLine  = str_repeat('x', 500);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();
        $this->storeBatch($liveSession, [$combatantInfoLine, $longUnparsableLine, $combatantInfoLine, 'this is not a combat log line'], 1);

        $log    = $this->createStubPublic(LiveSessionBufferProcessingServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        try {
            // Act
            app()->make(LiveSessionBufferProcessingService::class, ['log' => $log])->processBuffer($liveSession);

            // Assert
            $this->assertSame(1, $events->count('processBufferSkippedUnparsableLines'));
            $this->assertSame([
                'count'        => 2,
                'firstLineNr'  => 2,
                'firstLine'    => Str::limit($longUnparsableLine, 200),
                'firstMessage' => Str::limit(sprintf('Unable to parse event %s', $longUnparsableLine), 200),
            ], $events->context('processBufferSkippedUnparsableLines'));
        } finally {
            $this->cleanupLiveSessionEnemyState($liveSession->id, []);
            LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
            $this->cleanupCombatLog($liveSession->id);
            $liveSession->delete();
            $liveSession->dungeonRoute->delete();
        }
    }

    // -------------------------------------------------------------------------
    // Service: player positions
    // -------------------------------------------------------------------------

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenARetainedCastFollowedByMovementAndAPassWithoutThePlayer_keepsTheMovedPosition(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        [$dungeonRoute, $liveSession, $killZone] = $this->arrangePitOfSaronSession();
        $lines                                   = $this->getPitOfSaronLines();
        $retainedCastLine                        = $lines[self::PIT_OF_SARON_RETAINED_CAST_LINE_INDEX];
        $this->assertStringContainsString(sprintf('%s,"Power Infusion"', self::PIT_OF_SARON_RETAINED_CAST_SPELL_ID), $retainedCastLine);

        /** @var LiveSessionBufferProcessingServiceInterface $service */
        $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);

        try {
            $this->storeBatch($liveSession, [...$this->getPitOfSaronHeaderLines(), $retainedCastLine], 1);
            $service->processBuffer($liveSession);
            $positionAtTheCast = $this->findPitOfSaronCasterPosition($liveSession);

            $this->storeBatch($liveSession, [$this->makePitOfSaronCasterMovementLine()], 2);
            $service->processBuffer($liveSession);
            $positionAfterMoving = $this->findPitOfSaronCasterPosition($liveSession);

            $this->assertStringContainsString($retainedCastLine, $this->decodeGzip($liveSession->combatLogBuffer()->firstOrFail()->buffer));
            $this->assertNotEquals([$positionAtTheCast->lat, $positionAtTheCast->lng], [$positionAfterMoving->lat, $positionAfterMoving->lng]);

            $this->storeBatch($liveSession, [str_replace('22:23:09.1422', '22:23:20.0002', $lines[16])], 3);

            // Act
            $service->processBuffer($liveSession);

            // Assert
            $position = $this->findPitOfSaronCasterPosition($liveSession);
            $this->assertSame(
                [$positionAfterMoving->lat, $positionAfterMoving->lng],
                [$position->lat, $position->lng],
                'A position replayed from the checkpoint must not overwrite a newer one',
            );
        } finally {
            $this->cleanupPitOfSaronSession($dungeonRoute, $liveSession, $killZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processBuffer_givenAPositionInALaterBatchThanTheCombatantInfo_storesTheClassAndSpecialization(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);

        [$dungeonRoute, $liveSession, $killZone] = $this->arrangePitOfSaronSession();

        /** @var LiveSessionBufferProcessingServiceInterface $service */
        $service = app()->make(LiveSessionBufferProcessingServiceInterface::class);

        try {
            $this->storeBatch($liveSession, $this->getPitOfSaronHeaderLines(), 1);
            $service->processBuffer($liveSession);
            $this->assertSame(0, LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->count());

            $this->storeBatch($liveSession, [$this->makePitOfSaronCasterMovementLine()], 2);

            // Act
            $service->processBuffer($liveSession);

            // Assert
            $position = $this->findPitOfSaronCasterPosition($liveSession);
            $this->assertNotNull($position->class_id, 'The class of a COMBATANT_INFO in the checkpoint must be applied');
            $this->assertNotNull($position->specialization_id, 'The specialization of a COMBATANT_INFO in the checkpoint must be applied');
        } finally {
            $this->cleanupPitOfSaronSession($dungeonRoute, $liveSession, $killZone);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processPlayerPositions_givenAnAliasedUiMapId_storesThePositionOnTheAliasTargetFloor(): void
    {
        // Arrange
        [$dungeonRoute, $liveSession, $mappingVersion] = $this->arrangeSessionInDungeon(DungeonKey::RUBY_LIFE_POOLS);
        $this->assertSame(self::RUBY_LIFE_POOLS_RUBY_OVERLOOK_UI_MAP_ID, Floor::UI_MAP_ID_MAPPING[self::RUBY_LIFE_POOLS_ALIASED_UI_MAP_ID]);
        $rubyOverlook = $this->findFloorByUiMapId($mappingVersion, self::RUBY_LIFE_POOLS_RUBY_OVERLOOK_UI_MAP_ID);
        $this->assertNotSame($mappingVersion->dungeon->floors->firstWhere('default', 1)?->id, $rubyOverlook->id);

        try {
            // Act
            $this->invokeProcessPlayerPositions($liveSession, $mappingVersion, [
                'Player-1403-0A000001' => self::RUBY_LIFE_POOLS_ALIASED_UI_MAP_ID,
            ]);

            // Assert
            $this->assertSame(
                $rubyOverlook->id,
                LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->sole()->floor_id,
            );
        } finally {
            $this->cleanupPlayerPositionSession($dungeonRoute, $liveSession);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processPlayerPositions_givenAnAliasedUiMapIdWithAFloorOfItsOwn_storesThePositionOnItsOwnFloor(): void
    {
        // Arrange
        [$dungeonRoute, $liveSession, $mappingVersion] = $this->arrangeSessionInDungeon(DungeonKey::ALGETH_AR_ACADEMY_MIDNIGHT);
        $this->assertArrayHasKey(self::ALGETH_AR_ACADEMY_HEADTEACHERS_ENCLAVE_UI_MAP_ID, Floor::UI_MAP_ID_MAPPING);
        $headteachersEnclave = $this->findFloorByUiMapId($mappingVersion, self::ALGETH_AR_ACADEMY_HEADTEACHERS_ENCLAVE_UI_MAP_ID);

        try {
            // Act
            $this->invokeProcessPlayerPositions($liveSession, $mappingVersion, [
                'Player-1403-0A000001' => self::ALGETH_AR_ACADEMY_HEADTEACHERS_ENCLAVE_UI_MAP_ID,
            ]);

            // Assert
            $this->assertSame(
                $headteachersEnclave->id,
                LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->sole()->floor_id,
            );
        } finally {
            $this->cleanupPlayerPositionSession($dungeonRoute, $liveSession);
        }
    }

    #[Test]
    #[Group(Tier::FULL)]
    public function processPlayerPositions_givenPlayersOnTheSameAliasedUiMapId_queriesItsFloorOnce(): void
    {
        // Arrange
        [$dungeonRoute, $liveSession, $mappingVersion] = $this->arrangeSessionInDungeon(DungeonKey::RUBY_LIFE_POOLS);
        $uiMapIdQueryCount                             = 0;
        DB::listen(static function (QueryExecuted $query) use (&$uiMapIdQueryCount): void {
            if (str_contains($query->sql, 'ui_map_id')) {
                $uiMapIdQueryCount++;
            }
        });

        try {
            // Act
            $this->invokeProcessPlayerPositions($liveSession, $mappingVersion, [
                'Player-1403-0A000001' => self::RUBY_LIFE_POOLS_ALIASED_UI_MAP_ID,
                'Player-1403-0A000002' => self::RUBY_LIFE_POOLS_ALIASED_UI_MAP_ID,
                'Player-1403-0A000003' => self::RUBY_LIFE_POOLS_ALIASED_UI_MAP_ID,
            ]);

            // Assert
            $this->assertSame(3, LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->count());
            $this->assertSame(1, $uiMapIdQueryCount);
        } finally {
            $this->cleanupPlayerPositionSession($dungeonRoute, $liveSession);
        }
    }

    // -------------------------------------------------------------------------
    // Service: player position owner
    // -------------------------------------------------------------------------

    #[Test]
    public function resolvePlayerPositionOwner_givenInfoGuidIsTheDest_attributesThePositionToTheDest(): void
    {
        // Arrange
        $event = $this->makeAdvancedEvent(
            sourceGuid: 'Player-1403-0A000001',
            sourceName: 'Healzor',
            destGuid: 'Player-1403-0A000002',
            destName: 'Tankadin',
            infoGuid: 'Player-1403-0A000002',
        );

        // Act
        $result = $this->invokeResolvePlayerPositionOwner($event);

        // Assert
        $this->assertSame(['guid' => 'Player-1403-0A000002', 'characterName' => 'Tankadin'], $result);
    }

    #[Test]
    public function resolvePlayerPositionOwner_givenInfoGuidIsTheSource_attributesThePositionToTheSource(): void
    {
        // Arrange
        $event = $this->makeAdvancedEvent(
            sourceGuid: 'Player-1403-0A000001',
            sourceName: 'Healzor',
            destGuid: 'Creature-0-3767-658-26019-252558-00006B5B0F',
            destName: 'Enemy',
            infoGuid: 'Player-1403-0A000001',
        );

        // Act
        $result = $this->invokeResolvePlayerPositionOwner($event);

        // Assert
        $this->assertSame(['guid' => 'Player-1403-0A000001', 'characterName' => 'Healzor'], $result);
    }

    #[Test]
    public function resolvePlayerPositionOwner_givenInfoGuidIsACreature_returnsNull(): void
    {
        // Arrange - a player hitting an enemy whose own position is in the advanced data
        $event = $this->makeAdvancedEvent(
            sourceGuid: 'Player-1403-0A000001',
            sourceName: 'Healzor',
            destGuid: 'Creature-0-3767-658-26019-252558-00006B5B0F',
            destName: 'Enemy',
            infoGuid: 'Creature-0-3767-658-26019-252558-00006B5B0F',
        );

        // Act
        $result = $this->invokeResolvePlayerPositionOwner($event);

        // Assert
        $this->assertNull($result);
    }

    // -------------------------------------------------------------------------
    // Helpers
    // -------------------------------------------------------------------------

    /**
     * Bind a buffer processing service whose first $failingPasses passes throw, as a transient database failure would.
     *
     * @return LiveSessionBufferProcessingServiceInterface&object{passCount: int}
     */
    private function bindBufferProcessingServiceThrowing(int $failingPasses): LiveSessionBufferProcessingServiceInterface
    {
        $service = new class($failingPasses) implements LiveSessionBufferProcessingServiceInterface {
            public int $passCount = 0;

            public function __construct(private readonly int $failingPasses)
            {
            }

            public function processBuffer(LiveSession $liveSession): LiveSessionBufferProcessingResult
            {
                if (++$this->passCount <= $this->failingPasses) {
                    throw new RuntimeException('Database went away');
                }

                return new LiveSessionBufferProcessingResult(null, false);
            }
        };
        app()->instance(LiveSessionBufferProcessingServiceInterface::class, $service);

        return $service;
    }

    /**
     * The payload a queue stores for $job, carrying its maxExceptions, backoff and retryUntil.
     */
    private function createQueuePayload(ProcessLiveSessionCombatLogBuffer $job): string
    {
        $queue = app('queue')->connection('sync');

        return new ReflectionMethod($queue, 'createPayload')->invoke($queue, $job, $job->queue);
    }

    /**
     * Run one attempt of a queued job through the real queue worker, which decides on retries, backoff and failure.
     * Every attempt shares the payload's uuid, under which the worker counts the job's exceptions.
     */
    private function runOnQueueWorker(string $rawBody, int $attempt): FakeJob
    {
        $queueJob = new class($rawBody, $attempt) extends FakeJob {
            public function __construct(private readonly string $rawBody, int $attempt)
            {
                $this->container = app();
                $this->attempts  = $attempt;
            }

            public function getRawBody(): string
            {
                return $this->rawBody;
            }
        };

        /** @var Worker $worker */
        $worker = app('queue.worker');
        $worker->setCache(Cache::store());

        try {
            $worker->process('redis', $queueJob, new WorkerOptions());
        } catch (RuntimeException) {
            // The worker rethrows the job's exception once it has released or failed the job
        }

        return $queueJob;
    }

    /**
     * Create a KillZone for $dungeonRoute containing all enemies for the NPC IDs
     * that appear as kills in the Pit of Saron events file. Caller must clean up via
     * cleanupLiveSessionEnemyState().
     */
    private function createPitOfSaronKillZone(DungeonRoute $dungeonRoute): KillZone
    {
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
            'index'            => 1,
        ]);

        $enemies = Enemy::whereIn('npc_id', self::PIT_OF_SARON_KILLED_NPC_IDS)
            ->where('mapping_version_id', $dungeonRoute->mapping_version_id)
            ->get();

        foreach ($enemies as $enemy) {
            KillZoneEnemy::query()->create([
                'kill_zone_id' => $killZone->id,
                'npc_id'       => $enemy->npc_id,
                'mdt_id'       => $enemy->mdt_id,
                'enemy_id'     => $enemy->id,
            ]);
        }

        return $killZone;
    }

    /**
     * @return array{DungeonRoute, LiveSession, KillZone}
     */
    private function arrangePitOfSaronSession(): array
    {
        $dungeon = Dungeon::where('challenge_mode_id', self::PIT_OF_SARON_CHALLENGE_MODE_ID)->firstOrFail();

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => self::currentMappingVersion($dungeon)->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);
        $liveSession->load(['dungeonRoute.mappingVersion.dungeon.floors']);

        return [$dungeonRoute, $liveSession, $this->createPitOfSaronKillZone($dungeonRoute)];
    }

    /**
     * @return array{DungeonRoute, LiveSession, KillZone}
     */
    private function arrangePitOfSaronSessionWithTheFullLog(): array
    {
        [$dungeonRoute, $liveSession, $killZone] = $this->arrangePitOfSaronSession();
        $this->storeBatch($liveSession, $this->getPitOfSaronLines(), 1);

        return [$dungeonRoute, $liveSession, $killZone];
    }

    private function cleanupPitOfSaronSession(DungeonRoute $dungeonRoute, LiveSession $liveSession, KillZone $killZone): void
    {
        $this->cleanupLiveSessionEnemyState($liveSession->id, [$killZone->id]);
        LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
        $this->cleanupCombatLog($liveSession->id);
        $liveSession->delete();
        $dungeonRoute->delete();
    }

    /**
     * @param int|int[] $liveSessionIds
     * @param int[]     $killZoneIds
     */
    private function cleanupLiveSessionEnemyState(int|array $liveSessionIds, array $killZoneIds): void
    {
        $liveSessionIds = (array)$liveSessionIds;

        LiveSessionEnemyState::query()->whereIn('live_session_id', $liveSessionIds)->delete();
        LiveSessionOverpulledEnemy::query()->whereIn('live_session_id', $liveSessionIds)->delete();
        KillZoneEnemy::query()->whereIn('kill_zone_id', $killZoneIds)->delete();

        foreach ($killZoneIds as $killZoneId) {
            KillZone::query()->where('id', $killZoneId)->delete();
        }
    }

    /**
     * Public so the repository double in {@see self::processBuffer_givenABatchStoredWhileRunning_leavesItPendingForTheNextRun()}
     * can store a batch mid-run.
     *
     * @param array<int, string> $lines
     */
    public function storeBatch(LiveSession $liveSession, array $lines, ?int $sequence = null): LiveSessionCombatLogBatch
    {
        return LiveSessionCombatLogBatch::factory()->withLines($lines)->create([
            'live_session_id' => $liveSession->id,
            'sequence'        => $sequence,
        ]);
    }

    /**
     * @param int|int[] $liveSessionIds
     */
    private function cleanupCombatLog(int|array $liveSessionIds): void
    {
        $liveSessionIds = (array)$liveSessionIds;

        LiveSessionCombatLogBatch::query()->whereIn('live_session_id', $liveSessionIds)->delete();
        LiveSessionCombatLogBuffer::query()->whereIn('live_session_id', $liveSessionIds)->delete();
    }

    /**
     * @return array<int, string>
     */
    private function getPitOfSaronLines(int $offset = 0, ?int $length = null): array
    {
        $lines = file(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($lines);

        return array_slice($lines, $offset, $length);
    }

    private function getPitOfSaronContents(): string
    {
        $contents = file_get_contents(base_path('tests') . self::PIT_OF_SARON_EVENTS_FILE);
        $this->assertIsString($contents);

        return $contents;
    }

    private function decodeGzip(?string $data): string
    {
        $this->assertNotNull($data);
        $decoded = gzdecode($data);
        $this->assertIsString($decoded);

        return $decoded;
    }

    /**
     * COMBATANT_INFO lines are each kept in the checkpoint, so its content shows which batches a pass consumed.
     *
     * @return array<int, string>
     */
    private function getPitOfSaronCombatantInfoLines(int $count): array
    {
        $combatantInfoLines = array_values(array_filter(
            $this->getPitOfSaronLines(0, 100),
            static fn(string $line): bool => str_contains($line, 'COMBATANT_INFO'),
        ));
        $this->assertGreaterThanOrEqual($count, count($combatantInfoLines));

        return array_slice($combatantInfoLines, 0, $count);
    }

    /**
     * @return array<int, string>
     */
    private function getPitOfSaronHeaderLines(): array
    {
        return $this->getPitOfSaronLines(0, self::PIT_OF_SARON_HEADER_LINE_COUNT);
    }

    /**
     * The retained cast's caster casting an unretained spell later on, somewhere else.
     */
    private function makePitOfSaronCasterMovementLine(): string
    {
        $this->assertFalse(Spell::query()->whereKey(self::UNRETAINED_SPELL_ID)->where('selectable', true)->exists());

        return str_replace(
            ['22:23:11.9932', sprintf('%d,"Power Infusion"', self::PIT_OF_SARON_RETAINED_CAST_SPELL_ID), '508.91,225.33'],
            ['22:23:15.0002', sprintf('%d,"Power Word: Shield"', self::UNRETAINED_SPELL_ID), '530.00,240.00'],
            $this->getPitOfSaronLines()[self::PIT_OF_SARON_RETAINED_CAST_LINE_INDEX],
        );
    }

    private function findPitOfSaronCasterPosition(LiveSession $liveSession): LiveSessionPlayerPosition
    {
        return LiveSessionPlayerPosition::query()
            ->where('live_session_id', $liveSession->id)
            ->where('player_guid', self::PIT_OF_SARON_CASTER_GUID)
            ->firstOrFail();
    }

    /**
     * Run a pass whose checkpoint write throws, as a worker dying between the state writes and the commit would.
     */
    private function processBufferCrashingBeforeTheCheckpointCommits(LiveSession $liveSession): void
    {
        $crashingBufferRepository = new class extends LiveSessionCombatLogBufferRepository {
            public function saveCheckpoint(LiveSession $liveSession, string $compressedBuffer): void
            {
                throw new RuntimeException('Worker died before the checkpoint committed');
            }
        };

        try {
            app()->make(LiveSessionBufferProcessingService::class, ['liveSessionCombatLogBufferRepository' => $crashingBufferRepository])
                ->processBuffer($liveSession);
        } catch (RuntimeException) {
            return;
        }

        $this->fail('The pass was expected to crash before its checkpoint committed');
    }

    /**
     * @return array{LiveSession, LiveSessionCombatLogBuffer}
     */
    private function arrangeCheckpointWithoutPendingBatches(): array
    {
        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        $checkpoint = LiveSessionCombatLogBuffer::factory()->create([
            'live_session_id' => $liveSession->id,
            'buffer'          => gzencode(implode("\n", $this->getPitOfSaronLines(0, 100)), 6),
        ]);

        $this->storeBatch($liveSession, ['6/11/2026 22:21:11.5382  ZONE_CHANGE,658,"Pit of Saron",23'], 1)
            ->update(['lines' => null, 'consumed_at' => Carbon::now()]);

        return [$liveSession, $checkpoint];
    }

    /**
     * @return array{guid: string, characterName: string}|null
     */
    private function invokeResolvePlayerPositionOwner(AdvancedCombatLogEvent $event): ?array
    {
        return new ReflectionMethod(LiveSessionBufferProcessingService::class, 'resolvePlayerPositionOwner')->invoke(null, $event);
    }

    /**
     * @return array{DungeonRoute, LiveSession, MappingVersion}
     */
    private function arrangeSessionInDungeon(DungeonKey $dungeonKey): array
    {
        $dungeon        = Dungeon::where('key', $dungeonKey->value)->firstOrFail();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertInstanceOf(MappingVersion::class, $mappingVersion);
        $mappingVersion->load('dungeon.floors');

        /** @var DungeonRoute $dungeonRoute */
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create([
            'dungeon_route_id' => $dungeonRoute->id,
        ]);

        return [$dungeonRoute, $liveSession, $mappingVersion];
    }

    private function cleanupPlayerPositionSession(DungeonRoute $dungeonRoute, LiveSession $liveSession): void
    {
        LiveSessionPlayerPosition::query()->where('live_session_id', $liveSession->id)->delete();
        $liveSession->delete();
        $dungeonRoute->delete();
    }

    private function findFloorByUiMapId(MappingVersion $mappingVersion, int $uiMapId): Floor
    {
        $floor = $mappingVersion->dungeon->floors->firstWhere('ui_map_id', $uiMapId);
        $this->assertInstanceOf(Floor::class, $floor);

        return $floor;
    }

    /**
     * @param array<string, int> $uiMapIdByPlayerGuid
     */
    private function invokeProcessPlayerPositions(LiveSession $liveSession, MappingVersion $mappingVersion, array $uiMapIdByPlayerGuid): void
    {
        $lastKnownPlayerPositions = collect();
        foreach ($uiMapIdByPlayerGuid as $playerGuid => $uiMapId) {
            $advancedData = $this->createStub(AdvancedDataInterface::class);
            $advancedData->method('getUiMapId')->willReturn($uiMapId);
            $advancedData->method('getPositionX')->willReturn(100.0);
            $advancedData->method('getPositionY')->willReturn(200.0);

            $event = $this->createStub(AdvancedCombatLogEvent::class);
            $event->method('getAdvancedData')->willReturn($advancedData);

            $lastKnownPlayerPositions->put($playerGuid, ['event' => $event, 'characterName' => 'Healzor']);
        }

        new ReflectionMethod(LiveSessionBufferProcessingService::class, 'processPlayerPositions')->invoke(
            app()->make(LiveSessionBufferProcessingService::class),
            $liveSession,
            $mappingVersion,
            $lastKnownPlayerPositions,
            collect(),
        );
    }

    private function makeAdvancedEvent(
        string $sourceGuid,
        string $sourceName,
        string $destGuid,
        string $destName,
        string $infoGuid,
    ): AdvancedCombatLogEvent {
        $genericData = $this->createStub(GenericDataInterface::class);
        $genericData->method('getSourceGuid')->willReturn(Guid::createFromGuidString($sourceGuid));
        $genericData->method('getSourceName')->willReturn($sourceName);
        $genericData->method('getDestGuid')->willReturn(Guid::createFromGuidString($destGuid));
        $genericData->method('getDestName')->willReturn($destName);

        $advancedData = $this->createStub(AdvancedDataInterface::class);
        $advancedData->method('getInfoGuid')->willReturn(Guid::createFromGuidString($infoGuid));

        $event = $this->createStub(AdvancedCombatLogEvent::class);
        $event->method('getGenericData')->willReturn($genericData);
        $event->method('getAdvancedData')->willReturn($advancedData);

        return $event;
    }
}
