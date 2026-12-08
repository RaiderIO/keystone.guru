<?php

namespace Tests\Feature\App\Service\KillZone;

use App\Events\Models\KillZone\KillZoneChangedEvent;
use App\Events\Models\KillZone\KillZoneDeletedEvent;
use App\Models\KillZone\KillZone;
use App\Models\User;
use App\Service\KillZone\KillZoneServiceInterface;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;

#[Group('KillZone')]
final class KillZoneServiceBroadcastTest extends DungeonRouteTestBase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
        $this->dungeonRoute->killZones()->delete();
    }

    #[Test]
    public function saveKillZone_givenUser_returnsKillZoneAndBroadcastsChangeByThatUser(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user = User::factory()->create();

        try {
            // Act
            $killZone = app(KillZoneServiceInterface::class)->saveKillZone($this->dungeonRoute, $this->killZoneData(), $user);

            // Assert
            $this->assertSame($this->dungeonRoute->id, $killZone->dungeon_route_id);
            Event::assertDispatched(
                KillZoneChangedEvent::class,
                static fn(KillZoneChangedEvent $event): bool => $event->broadcastWith()['user']['public_key'] === $user->public_key,
            );
        } finally {
            $this->dungeonRoute->killZones()->delete();
            $user->delete();
        }
    }

    #[Test]
    public function saveKillZone_givenNoUser_returnsKillZoneWithoutBroadcasting(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);

        try {
            // Act
            $killZone = app(KillZoneServiceInterface::class)->saveKillZone($this->dungeonRoute, $this->killZoneData(), null);

            // Assert
            $this->assertTrue($killZone->exists);
            Event::assertNotDispatched(KillZoneChangedEvent::class);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function deleteKillZone_givenUser_returnsEnemyForcesAndBroadcastsDeleteByThatUser(): void
    {
        // Arrange
        Event::fake([KillZoneDeletedEvent::class]);
        $user     = User::factory()->create();
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);

        try {
            // Act
            $enemyForces = app(KillZoneServiceInterface::class)->deleteKillZone($this->dungeonRoute, $killZone, $user);

            // Assert
            $this->assertSame(0, $enemyForces);
            $this->assertNull(KillZone::find($killZone->id));
            Event::assertDispatched(
                KillZoneDeletedEvent::class,
                static fn(KillZoneDeletedEvent $event): bool => $event->broadcastWith()['user']['public_key'] === $user->public_key,
            );
        } finally {
            $this->dungeonRoute->killZones()->delete();
            $user->delete();
        }
    }

    #[Test]
    public function deleteKillZone_givenNoUser_returnsEnemyForcesWithoutBroadcasting(): void
    {
        // Arrange
        Event::fake([KillZoneDeletedEvent::class]);
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);

        try {
            // Act
            app(KillZoneServiceInterface::class)->deleteKillZone($this->dungeonRoute, $killZone, null);

            // Assert
            $this->assertNull(KillZone::find($killZone->id));
            Event::assertNotDispatched(KillZoneDeletedEvent::class);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function killZoneData(): array
    {
        return [
            'color'   => '#ff0000',
            'index'   => 1,
            'enemies' => [],
            'spells'  => [],
        ];
    }
}
