<?php

namespace Tests\Feature\App\Repository\LiveSession;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\KillZone\KillZone;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionOverpulledEnemy;
use App\Repositories\Interfaces\LiveSession\LiveSessionOverpulledEnemyRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('LiveSession')]
#[Group('LiveSessionOverpulledEnemyRepository')]
#[Group(Tier::FULL)]
final class LiveSessionOverpulledEnemyRepositoryTest extends PublicTestCase
{
    private const int NPC_ID       = 999_100_001;
    private const int MDT_ID       = 7;
    private const int KILL_ZONE_ID = 999_100_101;

    private LiveSessionOverpulledEnemyRepositoryInterface $repository;

    /** @var array<int, LiveSession> */
    private array $liveSessions = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(LiveSessionOverpulledEnemyRepositoryInterface::class);
    }

    #[\Override]
    protected function tearDown(): void
    {
        try {
            $dungeonRouteIds = [];
            foreach ($this->liveSessions as $liveSession) {
                $dungeonRouteIds[] = $liveSession->dungeon_route_id;
                $liveSession->delete();
            }

            DungeonRoute::query()->whereIn('id', $dungeonRouteIds)->get()
                ->each(static fn(DungeonRoute $dungeonRoute) => $dungeonRoute->delete());
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function findByEnemy_givenRowsForTheEnemyInSeveralSessions_returnsTheRowOfTheGivenSession(): void
    {
        // Arrange
        $liveSession      = $this->createLiveSession();
        $otherLiveSession = $this->createLiveSession();
        $this->createOverpulledEnemy($otherLiveSession, self::MDT_ID);
        $overpulledEnemy = $this->createOverpulledEnemy($liveSession, self::MDT_ID);

        // Act
        $result = $this->repository->findByEnemy($liveSession, $this->createEnemy(self::MDT_ID));

        // Assert
        $this->assertNotNull($result);
        $this->assertSame($overpulledEnemy->id, $result->id);
    }

    #[Test]
    public function findByEnemy_givenOnlyARowForAnotherMdtId_returnsNull(): void
    {
        // Arrange
        $liveSession = $this->createLiveSession();
        $this->createOverpulledEnemy($liveSession, self::MDT_ID + 1);

        // Act
        $result = $this->repository->findByEnemy($liveSession, $this->createEnemy(self::MDT_ID));

        // Assert
        $this->assertNull($result);
    }

    #[Test]
    public function firstOrNewByEnemy_givenRowInTheSameKillZone_returnsTheStoredRow(): void
    {
        // Arrange
        $liveSession     = $this->createLiveSession();
        $overpulledEnemy = $this->createOverpulledEnemy($liveSession, self::MDT_ID);

        // Act
        $result = $this->repository->firstOrNewByEnemy($liveSession, $this->createEnemy(self::MDT_ID), self::KILL_ZONE_ID);

        // Assert
        $this->assertTrue($result->exists);
        $this->assertSame($overpulledEnemy->id, $result->id);
    }

    #[Test]
    public function firstOrNewByEnemy_givenRowInAnotherKillZone_returnsAnUnsavedRowForTheGivenKillZone(): void
    {
        // Arrange
        $liveSession = $this->createLiveSession();
        $this->createOverpulledEnemy($liveSession, self::MDT_ID);

        // Act
        $result = $this->repository->firstOrNewByEnemy($liveSession, $this->createEnemy(self::MDT_ID), self::KILL_ZONE_ID + 1);

        // Assert
        $this->assertFalse($result->exists);
        $this->assertSame([
            'live_session_id' => $liveSession->id,
            'kill_zone_id'    => self::KILL_ZONE_ID + 1,
            'npc_id'          => self::NPC_ID,
            'mdt_id'          => self::MDT_ID,
        ], $result->only(['live_session_id', 'kill_zone_id', 'npc_id', 'mdt_id']));
    }

    #[Test]
    public function createMissing_givenRecordedAndRepeatedEnemies_keepsTheKillZoneEachWasFirstAttributedTo(): void
    {
        // Arrange - the other session's row for the new enemy must not count as recorded
        $liveSession = $this->createLiveSession();
        $this->createOverpulledEnemy($liveSession, self::MDT_ID);
        $this->createOverpulledEnemy($this->createLiveSession(), self::MDT_ID + 1);

        // Act
        $this->repository->createMissing($liveSession, [
            ['enemy' => $this->createEnemy(self::MDT_ID), 'killZone' => $this->createKillZone(self::KILL_ZONE_ID + 1)],
            ['enemy' => $this->createEnemy(self::MDT_ID + 1), 'killZone' => $this->createKillZone(self::KILL_ZONE_ID + 2)],
            ['enemy' => $this->createEnemy(self::MDT_ID + 1), 'killZone' => $this->createKillZone(self::KILL_ZONE_ID + 3)],
            ['enemy' => $this->createEnemy(null), 'killZone' => $this->createKillZone(self::KILL_ZONE_ID + 4)],
            ['enemy' => $this->createEnemy(null), 'killZone' => $this->createKillZone(self::KILL_ZONE_ID + 5)],
        ]);

        // Assert
        $this->assertSame(
            [
                [self::MDT_ID, self::KILL_ZONE_ID],
                [self::MDT_ID + 1, self::KILL_ZONE_ID + 2],
                [null, self::KILL_ZONE_ID + 4],
            ],
            LiveSessionOverpulledEnemy::query()
                ->where('live_session_id', $liveSession->id)
                ->where('npc_id', self::NPC_ID)
                ->orderBy('id')
                ->get()
                ->map(static fn(LiveSessionOverpulledEnemy $overpulledEnemy): array => [$overpulledEnemy->mdt_id, $overpulledEnemy->kill_zone_id])
                ->all(),
        );
    }

    private function createLiveSession(): LiveSession
    {
        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        return $this->liveSessions[] = $liveSession;
    }

    private function createOverpulledEnemy(LiveSession $liveSession, int $mdtId): LiveSessionOverpulledEnemy
    {
        return LiveSessionOverpulledEnemy::factory()->create([
            'live_session_id' => $liveSession->id,
            'kill_zone_id'    => self::KILL_ZONE_ID,
            'npc_id'          => self::NPC_ID,
            'mdt_id'          => $mdtId,
        ]);
    }

    private function createEnemy(?int $mdtId): Enemy
    {
        $enemy         = new Enemy();
        $enemy->npc_id = self::NPC_ID;
        $enemy->mdt_id = $mdtId;

        return $enemy;
    }

    private function createKillZone(int $id): KillZone
    {
        $killZone     = new KillZone();
        $killZone->id = $id;

        return $killZone;
    }
}
