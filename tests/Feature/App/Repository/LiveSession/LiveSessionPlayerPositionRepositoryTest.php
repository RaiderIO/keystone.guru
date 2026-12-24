<?php

namespace Tests\Feature\App\Repository\LiveSession;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionPlayerPosition;
use App\Repositories\Interfaces\LiveSession\LiveSessionPlayerPositionRepositoryInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('LiveSession')]
#[Group('LiveSessionPlayerPositionRepository')]
#[Group(Tier::FULL)]
final class LiveSessionPlayerPositionRepositoryTest extends PublicTestCase
{
    private const string PLAYER_GUID = 'Player-1234-0A0B0C0D';

    private LiveSessionPlayerPositionRepositoryInterface $repository;

    /** @var array<int, LiveSession> */
    private array $liveSessions = [];

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->repository = app(LiveSessionPlayerPositionRepositoryInterface::class);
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
    public function updateOrCreateByPlayerGuid_givenTheFirstPosition_createsTheRow(): void
    {
        // Arrange
        $liveSession = $this->createLiveSession();

        // Act
        $result = $this->repository->updateOrCreateByPlayerGuid($liveSession, self::PLAYER_GUID, $this->positionAttributes(2));

        // Assert
        $this->assertTrue($result->exists);
        $this->assertSame(
            [self::PLAYER_GUID => 2],
            $this->floorIdsPerPlayerGuid($liveSession),
        );
    }

    #[Test]
    public function updateOrCreateByPlayerGuid_givenTheSameGuidInAnotherSession_updatesOnlyTheGivenSessionsRow(): void
    {
        // Arrange
        $liveSession      = $this->createLiveSession();
        $otherLiveSession = $this->createLiveSession();
        $this->repository->updateOrCreateByPlayerGuid($otherLiveSession, self::PLAYER_GUID, $this->positionAttributes(1));
        $this->repository->updateOrCreateByPlayerGuid($liveSession, self::PLAYER_GUID, $this->positionAttributes(1));

        // Act
        $this->repository->updateOrCreateByPlayerGuid($liveSession, self::PLAYER_GUID, $this->positionAttributes(3));

        // Assert
        $this->assertSame([self::PLAYER_GUID => 3], $this->floorIdsPerPlayerGuid($liveSession));
        $this->assertSame([self::PLAYER_GUID => 1], $this->floorIdsPerPlayerGuid($otherLiveSession));
    }

    #[Test]
    public function getByLiveSessionWithFloor_givenPositionsInSeveralSessions_returnsOnlyTheSessionsPositionsWithTheirFloor(): void
    {
        // Arrange
        $liveSession      = $this->createLiveSession();
        $otherLiveSession = $this->createLiveSession();
        LiveSessionPlayerPosition::factory()->create(['live_session_id' => $liveSession->id, 'player_guid' => 'Player-1-B']);
        LiveSessionPlayerPosition::factory()->create(['live_session_id' => $liveSession->id, 'player_guid' => 'Player-1-A']);
        LiveSessionPlayerPosition::factory()->create(['live_session_id' => $otherLiveSession->id, 'player_guid' => 'Player-1-C']);

        // Act
        $result = $this->repository->getByLiveSessionWithFloor($liveSession);

        // Assert
        $this->assertEqualsCanonicalizing(['Player-1-A', 'Player-1-B'], $result->pluck('player_guid')->all());
        $this->assertTrue($result->every(static fn(LiveSessionPlayerPosition $position): bool => $position->relationLoaded('floor')));
    }

    private function createLiveSession(): LiveSession
    {
        /** @var LiveSession $liveSession */
        $liveSession = LiveSession::factory()->create();

        return $this->liveSessions[] = $liveSession;
    }

    /**
     * @return array<string, mixed>
     */
    private function positionAttributes(int $floorId): array
    {
        return [
            'character_name' => 'Testchar',
            'lat'            => -100.0,
            'lng'            => 20.0,
            'floor_id'       => $floorId,
        ];
    }

    /**
     * @return array<string, int>
     */
    private function floorIdsPerPlayerGuid(LiveSession $liveSession): array
    {
        return LiveSessionPlayerPosition::query()
            ->where('live_session_id', $liveSession->id)
            ->pluck('floor_id', 'player_guid')
            ->all();
    }
}
