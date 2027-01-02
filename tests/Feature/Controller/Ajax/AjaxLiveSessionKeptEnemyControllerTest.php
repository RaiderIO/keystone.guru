<?php

namespace Tests\Feature\Controller\Ajax;

use App\Events\LiveSession\LiveSessionStateChangedEvent;
use App\Jobs\LiveSession\ProcessLiveSessionCombatLogBuffer;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Enemy;
use App\Models\Laratrust\Role;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionEnemyState;
use App\Models\LiveSession\LiveSessionEnemyStateType;
use App\Models\PublishedState;
use App\Models\Team;
use App\Models\Team\TeamUserRole;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;
use Tests\Fixtures\Traits\FailsBroadcasts;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('LiveSession')]
#[Group('AjaxLiveSessionKeptEnemyController')]
#[Group(Tier::FULL)]
final class AjaxLiveSessionKeptEnemyControllerTest extends DungeonRouteTestBase
{
    use FailsBroadcasts;

    private LiveSession $liveSession;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->liveSession = $this->createLiveSession($this->dungeonRoute);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $this->liveSession->delete();

        parent::tearDown();
    }

    #[Test]
    public function store_givenEnemies_keepsThemAllAndBroadcastsTheStateOnce(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);
        $enemies = $this->distinctEnemies(2);
        $kept    = [$enemies[0]->id, $enemies[1]->id - $enemies[0]->id];

        // Act
        $response = $this->sendRequest('POST', $enemies);

        // Assert
        $response->assertOk();
        $response->assertJsonPath('kept', $kept);
        Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
        Event::assertDispatched(
            LiveSessionStateChangedEvent::class,
            static fn(LiveSessionStateChangedEvent $event): bool => $event->broadcastWith()['state']['kept'] === $kept,
        );
    }

    #[Test]
    public function store_givenAnEnemyThatIsAlreadyKept_keepsItOnce(): void
    {
        // Arrange
        $enemies = $this->distinctEnemies(1);
        $this->keep($this->liveSession, $enemies);

        // Act
        $response = $this->sendRequest('POST', $enemies);

        // Assert
        $response->assertOk();
        $this->assertSame(1, $this->countKept());
    }

    #[Test]
    public function delete_givenOneOfTheKeptEnemies_keepsOnlyTheOtherAndBroadcastsTheState(): void
    {
        // Arrange
        Event::fake([LiveSessionStateChangedEvent::class]);
        $enemies = $this->distinctEnemies(2);
        $this->keep($this->liveSession, $enemies);

        // Act
        $response = $this->sendRequest('DELETE', $enemies->take(1));

        // Assert
        $response->assertOk();
        $response->assertJsonPath('kept', [$enemies[1]->id]);
        Event::assertDispatchedTimes(LiveSessionStateChangedEvent::class, 1);
        Event::assertDispatched(
            LiveSessionStateChangedEvent::class,
            static fn(LiveSessionStateChangedEvent $event): bool => $event->broadcastWith()['state']['kept'] === [$enemies[1]->id],
        );
    }

    #[Test]
    public function delete_givenAnEnemyThatIsNotKept_leavesTheKeptOneAlone(): void
    {
        // Arrange
        $enemies = $this->distinctEnemies(2);
        $this->keep($this->liveSession, $enemies->take(1));

        // Act
        $response = $this->sendRequest('DELETE', $enemies->skip(1));

        // Assert
        $response->assertOk();
        $response->assertJsonPath('kept', [$enemies[0]->id]);
    }

    #[Test]
    #[DataProvider('methods')]
    public function keptEnemy_givenAnEnemyOfAnotherMappingVersion_returnsValidationErrorAndChangesNothing(string $method, int $expectedKept): void
    {
        // Arrange
        $enemies = $this->distinctEnemies(1);
        /** @var Enemy $otherEnemy */
        $otherEnemy = Enemy::query()->where('mapping_version_id', '!=', $this->dungeonRoute->mapping_version_id)->firstOrFail();
        $this->arrangeKept($method, $this->liveSession, $enemies);

        // Act
        $response = $this->sendRequest($method, collect([...$enemies, $otherEnemy]));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['enemy_ids' => __('validation.custom.overpulled_enemies.not_in_mapping_version')]);
        $this->assertSame($expectedKept, $this->countKept());
    }

    #[Test]
    #[DataProvider('methods')]
    public function keptEnemy_givenALiveSessionOfAnotherRoute_returnsNotFoundAndChangesNothing(string $method, int $expectedKept): void
    {
        // Arrange
        $enemies      = $this->distinctEnemies(1);
        $otherRoute   = $this->createNonFacadeDungeonRouteWithEnemies();
        $otherSession = $this->createLiveSession($otherRoute);
        $this->arrangeKept($method, $otherSession, $enemies);

        try {
            // Act
            $response = $this->sendRequest($method, $enemies, $otherSession);

            // Assert
            $response->assertNotFound();
            $this->assertSame($expectedKept, $this->countKept($otherSession));
        } finally {
            $otherSession->delete();
            $otherRoute->delete();
        }
    }

    #[Test]
    #[DataProvider('methods')]
    public function keptEnemy_givenAViewerWhoMayNotMarkOverpulls_returnsForbiddenAndChangesNothing(string $method, int $expectedKept): void
    {
        // Arrange
        $enemies = $this->distinctEnemies(1);
        $this->arrangeKept($method, $this->liveSession, $enemies);
        $user = $this->createUserWithUserRole();

        try {
            $this->actingAs($user);

            // Act
            $response = $this->sendRequest($method, $enemies);

            // Assert
            $response->assertForbidden();
            $this->assertSame($expectedKept, $this->countKept());
        } finally {
            $user->delete();
        }
    }

    #[Test]
    #[DataProvider('methods')]
    public function keptEnemy_givenTheSessionCreatorOnARouteTheyMayNotView_returnsForbiddenAndChangesNothing(string $method, int $expectedKept): void
    {
        // Arrange
        $enemies = $this->distinctEnemies(1);
        $this->arrangeKept($method, $this->liveSession, $enemies);
        $user  = $this->createUserWithUserRole();
        $owner = $this->createUserWithUserRole();

        try {
            $this->dungeonRoute->update([
                'author_id'          => $owner->id,
                'expires_at'         => null,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $this->liveSession->update(['user_id' => $user->id]);
            $this->actingAs($user);

            // Act
            $response = $this->sendRequest($method, $enemies);

            // Assert
            $response->assertForbidden();
            $this->assertSame($expectedKept, $this->countKept());
        } finally {
            $user->delete();
            $owner->delete();
        }
    }

    #[Test]
    #[DataProvider('methods')]
    public function keptEnemy_givenAGuest_returnsUnauthorizedAndChangesNothing(string $method, int $expectedKept): void
    {
        // Arrange
        $enemies = $this->distinctEnemies(1);
        $this->arrangeKept($method, $this->liveSession, $enemies);
        Auth::logout();

        // Act
        $response = $this->sendRequest($method, $enemies);

        // Assert
        $response->assertUnauthorized();
        $this->assertSame($expectedKept, $this->countKept());
    }

    /**
     * @return array<string, array{0: string, 1: int}>
     */
    public static function methods(): array
    {
        return [
            'keeping'     => ['POST', 0],
            'not keeping' => ['DELETE', 1],
        ];
    }

    #[Test]
    public function store_givenATeamMemberOfTheLowestRole_keepsTheEnemy(): void
    {
        // Arrange
        $enemies = $this->distinctEnemies(1);
        $user    = $this->createUserWithUserRole();
        $team    = Team::create([
            'public_key'  => Team::generateRandomPublicKey(),
            'name'        => fake()->unique()->company(),
            'description' => '',
            'invite_code' => Team::generateRandomPublicKey(12, 'invite_code'),
        ]);

        try {
            $this->dungeonRoute->update(['team_id' => $team->id]);
            $team->addMember($user, TeamUserRole::Member);
            $this->actingAs($user);

            // Act
            $response = $this->sendRequest('POST', $enemies);

            // Assert
            $response->assertOk();
            $this->assertSame(1, $this->countKept());
        } finally {
            $team->delete();
            $user->delete();
        }
    }

    #[Test]
    public function store_givenTheBroadcastFails_keepsTheEnemyAndDispatchesTheBufferJob(): void
    {
        // Arrange
        Queue::fake([ProcessLiveSessionCombatLogBuffer::class]);
        $this->failBroadcasts();
        $enemies = $this->distinctEnemies(1);

        // Act
        $response = $this->sendRequest('POST', $enemies);

        // Assert
        $response->assertOk();
        $response->assertJsonPath('kept', [$enemies[0]->id]);
        Queue::assertPushed(
            ProcessLiveSessionCombatLogBuffer::class,
            fn(ProcessLiveSessionCombatLogBuffer $job): bool => $job->liveSessionId === $this->liveSession->id,
        );
    }

    /**
     * @param Collection<int, Enemy> $enemies
     *
     * @return TestResponse<\Symfony\Component\HttpFoundation\Response>
     */
    private function sendRequest(string $method, Collection $enemies, ?LiveSession $liveSession = null): TestResponse
    {
        return $this->json(
            $method,
            sprintf('/ajax/%s/live/%s/keptenemy', $this->dungeonRoute->getRouteKey(), ($liveSession ?? $this->liveSession)->getRouteKey()),
            ['enemy_ids' => $enemies->pluck('id')->values()->all()],
        );
    }

    /**
     * @param Collection<int, Enemy> $enemies
     */
    private function arrangeKept(string $method, LiveSession $liveSession, Collection $enemies): void
    {
        if ($method === 'DELETE') {
            $this->keep($liveSession, $enemies);
        }
    }

    /**
     * @param Collection<int, Enemy> $enemies
     */
    private function keep(LiveSession $liveSession, Collection $enemies): void
    {
        foreach ($enemies as $enemy) {
            LiveSessionEnemyState::query()->create([
                'live_session_id' => $liveSession->id,
                'state'           => LiveSessionEnemyStateType::Kept,
                'npc_id'          => $enemy->npc_id,
                'mdt_id'          => $enemy->mdt_id,
            ]);
        }
    }

    private function countKept(?LiveSession $liveSession = null): int
    {
        return LiveSessionEnemyState::query()
            ->where('live_session_id', ($liveSession ?? $this->liveSession)->id)
            ->where('state', LiveSessionEnemyStateType::Kept)
            ->count();
    }

    /**
     * Enemies whose npc_id/mdt_id pair, which is what a kept enemy is stored by, is theirs alone on the map.
     *
     * @return Collection<int, Enemy>
     */
    private function distinctEnemies(int $count): Collection
    {
        self::assertNotNull($this->dungeonRoute->mappingVersion);

        $enemies = $this->dungeonRoute->mappingVersion->enemies()
            ->whereNotNull(['npc_id', 'mdt_id'])
            ->orderBy('id')
            ->get()
            ->groupBy(static fn(Enemy $enemy) => sprintf('%d-%d', $enemy->npc_id, $enemy->mdt_id))
            ->filter(static fn(Collection $enemiesWithPair): bool => $enemiesWithPair->count() === 1)
            ->flatten(1)
            ->take($count)
            ->values();

        self::assertCount($count, $enemies);

        return $enemies;
    }

    private function createLiveSession(DungeonRoute $dungeonRoute): LiveSession
    {
        return LiveSession::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'user_id'          => $dungeonRoute->author_id,
            'public_key'       => LiveSession::generateRandomPublicKey(),
        ]);
    }

    private function createUserWithUserRole(): User
    {
        $user = User::factory()->create();
        $user->addRole(Role::ROLE_USER);

        return $user;
    }
}
