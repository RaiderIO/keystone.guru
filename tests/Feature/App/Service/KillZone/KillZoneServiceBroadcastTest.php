<?php

namespace Tests\Feature\App\Service\KillZone;

use App\Events\Models\KillZone\KillZoneChangedEvent;
use App\Events\Models\KillZone\KillZoneDeletedEvent;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\KillZone\KillZone;
use App\Models\User;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\KillZone\Exceptions\KillZoneNotFoundException;
use App\Service\KillZone\KillZoneServiceInterface;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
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
    public function saveKillZone_givenTwoSavesOfAPull_numbersTheLaterOneHigherForTheUserAndForTheOthers(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user     = User::factory()->create();
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);
        $save     = fn(int $index): ?int => DB::transaction(fn(): ?int => app(KillZoneServiceInterface::class)->saveKillZone(
            $this->dungeonRoute,
            ['id' => $killZone->id, 'index' => $index],
            $user,
            false,
        )->order_revision);

        try {
            // Act
            $revisions = [$save(2), $save(3)];

            // Assert
            $broadcastRevisions = Event::dispatched(KillZoneChangedEvent::class)
                ->map(static fn(array $arguments): ?int => $arguments[0]->broadcastWith()['order_revision'])
                ->all();
            $this->assertGreaterThan($revisions[0], $revisions[1]);
            $this->assertSame($revisions, $broadcastRevisions);
        } finally {
            $this->dungeonRoute->killZones()->delete();
            $user->delete();
        }
    }

    #[Test]
    public function saveKillZone_givenASaveThatChangesNothing_numbersItButBroadcastsOnlyTheChange(): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user     = User::factory()->create();
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 2, 'color' => '#ff0000']);
        // Strings, like the fields of a submitted form
        $save = fn(string $index): ?int => app(KillZoneServiceInterface::class)->saveKillZone(
            $this->dungeonRoute,
            ['id' => (string)$killZone->id, 'index' => $index, 'color' => '#ff0000'],
            $user,
            false,
        )->order_revision;

        try {
            // Act
            $unchangedRevision = $save('2');
            $changedRevision   = $save('3');

            // Assert
            $broadcastRevisions = Event::dispatched(KillZoneChangedEvent::class)
                ->map(static fn(array $arguments): ?int => $arguments[0]->broadcastWith()['order_revision'])
                ->all();
            $this->assertSame([$changedRevision], $broadcastRevisions);
            $this->assertIsInt($unchangedRevision);
            $this->assertGreaterThan($unchangedRevision, $changedRevision);
        } finally {
            $this->dungeonRoute->killZones()->delete();
            $user->delete();
        }
    }

    /**
     * @param array<string, list<int>> $data
     */
    #[Test]
    #[DataProvider('saveKillZone_givenEnemiesOrSpellsWithAnUnchangedPull_broadcasts_dataProvider')]
    public function saveKillZone_givenEnemiesOrSpellsWithAnUnchangedPull_broadcasts(array $data, bool $enemiesSavedByCaller): void
    {
        // Arrange
        Event::fake([KillZoneChangedEvent::class]);
        $user     = User::factory()->create();
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 2]);

        try {
            // Act
            app(KillZoneServiceInterface::class)->saveKillZone(
                $this->dungeonRoute,
                ['id' => $killZone->id, 'index' => 2, ...$data],
                $user,
                false,
                $enemiesSavedByCaller,
            );

            // Assert
            Event::assertDispatchedTimes(KillZoneChangedEvent::class, 1);
        } finally {
            $this->dungeonRoute->killZones()->delete();
            $user->delete();
        }
    }

    /**
     * @return array<string, array{array<string, list<int>>, bool}>
     */
    public static function saveKillZone_givenEnemiesOrSpellsWithAnUnchangedPull_broadcasts_dataProvider(): array
    {
        return [
            'enemies'                     => [['enemies' => []], false],
            'spells'                      => [['spells' => []], false],
            'enemies saved by the caller' => [[], true],
        ];
    }

    #[Test]
    public function saveKillZone_givenExistingPull_numbersTheSaveWhileItHoldsTheLock(): void
    {
        // Arrange - numbered before the wait for the lock, a save would get a lower number than the one it waited for
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);
        $steps    = [];
        DB::listen(static function (QueryExecuted $query) use (&$steps): void {
            foreach (['lock' => 'for update', 'number' => 'utc_timestamp(6)'] as $step => $sql) {
                if (str_contains(strtolower($query->sql), $sql)) {
                    $steps[] = $step;
                }
            }
        });

        try {
            // Act
            app(KillZoneServiceInterface::class)->saveKillZone($this->dungeonRoute, ['id' => $killZone->id, 'index' => 2], null, false);

            // Assert
            $this->assertSame(['lock', 'number'], $steps);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function saveKillZone_givenNewPull_returnsAModelWithoutUnsavedAttributes(): void
    {
        try {
            // Act
            $killZone = app(KillZoneServiceInterface::class)->saveKillZone($this->dungeonRoute, $this->killZoneData(), null, false);

            // Assert - the number has no column, so an update that includes it fails
            $this->assertIsInt($killZone->order_revision);
            $this->assertSame([], $killZone->getDirty());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function broadcastWith_givenPullMovedAgainBeforeTheWorkerRuns_sendsTheNewPlaceWithTheNumberOfItsOwnSave(): void
    {
        // Arrange
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);
        $event    = new KillZoneChangedEvent(app(CoordinatesServiceInterface::class), $this->dungeonRoute, User::factory()->make(['id' => 1]), $killZone, 1234);

        try {
            $job = serialize($event);
            KillZone::query()->whereKey($killZone->id)->update(['index' => 7]);

            // Act
            /** @var KillZoneChangedEvent $queuedEvent */
            $queuedEvent = unserialize($job);
            $payload     = $queuedEvent->broadcastWith();

            // Assert
            $this->assertSame([7, 1234], [$payload['model']->index, $payload['order_revision']]);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function broadcastWith_givenJobQueuedBeforeSavesWereNumbered_sendsNoNumber(): void
    {
        // Arrange
        $killZone = KillZone::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id, 'index' => 1]);
        $event    = new KillZoneChangedEvent(app(CoordinatesServiceInterface::class), $this->dungeonRoute, User::factory()->make(['id' => 1]), $killZone, 1234);

        try {
            $oldJob = array_filter($event->__serialize(), static fn(string $property): bool => !str_contains($property, 'orderRevision'), ARRAY_FILTER_USE_KEY);

            // Act
            $queuedEvent = new ReflectionClass(KillZoneChangedEvent::class)->newInstanceWithoutConstructor();
            $queuedEvent->__unserialize($oldJob);
            $payload = $queuedEvent->broadcastWith();

            // Assert
            $this->assertCount(count($event->__serialize()) - 1, $oldJob);
            $this->assertSame([1, null], [$payload['model']->index, $payload['order_revision']]);
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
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
