<?php

namespace Tests\Feature\App\Models\LiveSession;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\LiveSession\LiveSession;
use App\Models\LiveSession\LiveSessionOverpulledEnemy;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Override;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Nothing may query the legacy `overpulled_enemies` table.
 */
#[Group('LiveSession')]
#[Group(Tier::FULL)]
final class LiveSessionOverpulledEnemyTest extends PublicTestCase
{
    private ?LiveSession $liveSession = null;

    /** @var array<int, string> */
    private array $legacyTableQueries = [];

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->liveSession = LiveSession::factory()->create();

        DB::listen(function (QueryExecuted $query): void {
            if (preg_match('/(^|[^a-z_])overpulled_enemies/', $query->sql) === 1) {
                $this->legacyTableQueries[] = $query->sql;
            }
        });
    }

    #[Override]
    protected function tearDown(): void
    {
        try {
            if ($this->liveSession !== null) {
                LiveSessionOverpulledEnemy::query()->where('live_session_id', $this->liveSession->id)->delete();
                LiveSession::query()->whereKey($this->liveSession->id)->delete();
                DungeonRoute::query()->whereKey($this->liveSession->dungeon_route_id)->first()?->delete();
            }
        } finally {
            parent::tearDown();
        }
    }

    #[Test]
    public function save_givenNewOverpulledEnemy_queriesNoLegacyTable(): void
    {
        // Arrange
        $overpulledEnemy = $this->newOverpulledEnemy();

        // Act
        $overpulledEnemy->save();

        // Assert
        $this->assertDatabaseHas('live_session_overpulled_enemies', ['id' => $overpulledEnemy->id]);
        $this->assertSame([], $this->legacyTableQueries);
    }

    #[Test]
    public function delete_givenOverpulledEnemy_queriesNoLegacyTable(): void
    {
        // Arrange
        $overpulledEnemy = $this->newOverpulledEnemy();
        $overpulledEnemy->save();
        $this->legacyTableQueries = [];

        // Act
        $overpulledEnemy->delete();

        // Assert
        $this->assertDatabaseMissing('live_session_overpulled_enemies', ['id' => $overpulledEnemy->id]);
        $this->assertSame([], $this->legacyTableQueries);
    }

    #[Test]
    public function delete_givenLiveSession_queriesNoLegacyTable(): void
    {
        // Arrange
        $overpulledEnemy = $this->newOverpulledEnemy();
        $overpulledEnemy->save();
        $this->legacyTableQueries = [];

        // Act
        $this->liveSession()->delete();

        // Assert
        $this->assertDatabaseMissing('live_session_overpulled_enemies', ['id' => $overpulledEnemy->id]);
        $this->assertSame([], $this->legacyTableQueries);
    }

    private function newOverpulledEnemy(): LiveSessionOverpulledEnemy
    {
        return new LiveSessionOverpulledEnemy([
            'live_session_id' => $this->liveSession()->id,
            'kill_zone_id'    => 111,
            'npc_id'          => 987654,
            'mdt_id'          => 1,
        ]);
    }

    private function liveSession(): LiveSession
    {
        $this->assertNotNull($this->liveSession);

        return $this->liveSession;
    }
}
