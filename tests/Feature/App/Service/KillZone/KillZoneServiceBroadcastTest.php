<?php

namespace Tests\Feature\App\Service\KillZone;

use App\Events\Models\KillZone\KillZoneChangedEvent;
use App\Events\Models\KillZone\KillZoneDeletedEvent;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\User;
use App\Service\KillZone\Exceptions\KillZoneNotFoundException;
use App\Service\KillZone\KillZoneServiceInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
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

    /**
     * @param array<string, bool> $chainedData
     */
    #[Test]
    #[DataProvider('saveKillZone_givenChainedData_broadcastsTheFlagToTheOtherUsers_dataProvider')]
    public function saveKillZone_givenChainedData_broadcastsTheFlagToTheOtherUsers(array $chainedData, bool $expected): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user = User::factory()->create();

        try {
            // Act
            app(KillZoneServiceInterface::class)->saveKillZone($this->dungeonRoute, [...$this->killZoneData(), ...$chainedData], $user);

            // Assert
            Event::assertDispatched(
                KillZoneChangedEvent::class,
                static fn(KillZoneChangedEvent $event): bool => ($event->broadcastWith()['model']->toArray()['chained'] ?? null) === $expected,
            );
        } finally {
            $this->dungeonRoute->killZones()->delete();
            $user->delete();
        }
    }

    /**
     * @return array<string, array{array<string, bool>, bool}>
     */
    public static function saveKillZone_givenChainedData_broadcastsTheFlagToTheOtherUsers_dataProvider(): array
    {
        return [
            'chained'                    => [['chained' => true], true],
            'new pull without the field' => [[], false],
        ];
    }

    #[Test]
    public function saveKillZone_givenPullOfAnotherRoute_throwsNotFoundAndLeavesItOnItsRoute(): void
    {
        // Arrange
        $otherRoute = DungeonRoute::factory()->create(['dungeon_id' => $this->dungeonRoute->dungeon_id]);
        $killZone   = KillZone::factory()->create(['dungeon_route_id' => $otherRoute->id, 'index' => 1]);
        $exception  = null;

        try {
            // Act
            try {
                app(KillZoneServiceInterface::class)->saveKillZone($this->dungeonRoute, ['id' => $killZone->id, ...$this->killZoneData()], null);
            } catch (KillZoneNotFoundException $exception) {
            }

            // Assert
            $this->assertSame($otherRoute->id, self::freshModel($killZone)->dungeon_route_id);
            $this->assertInstanceOf(KillZoneNotFoundException::class, $exception);
        } finally {
            KillZone::query()->whereKey($killZone->id)->delete();
            $otherRoute->delete();
        }
    }

    #[Test]
    public function saveKillZone_givenPullDeletedAfterTheTransactionsFirstRead_throwsNotFoundAndBroadcastsNothing(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user     = User::factory()->create();
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);
        config(['database.connections.other_request' => config(sprintf('database.connections.%s', config('database.default')))]);

        $exception = null;

        try {
            // Act
            DB::transaction(function () use ($killZone, $user): void {
                // MySQL answers every later plain read of this transaction from the moment of this one
                $this->assertTrue(KillZone::query()->whereKey($killZone->id)->exists());
                DB::connection('other_request')->table('kill_zones')->where('id', $killZone->id)->delete();

                app(KillZoneServiceInterface::class)->saveKillZone($this->dungeonRoute, ['id' => $killZone->id, ...$this->killZoneData()], $user);
            });
        } catch (KillZoneNotFoundException $exception) {
        } finally {
            DB::purge('other_request');
            $this->dungeonRoute->killZones()->delete();
            $user->delete();
        }

        // Assert
        $this->assertInstanceOf(KillZoneNotFoundException::class, $exception);
        Event::assertNotDispatched(KillZoneChangedEvent::class);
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
