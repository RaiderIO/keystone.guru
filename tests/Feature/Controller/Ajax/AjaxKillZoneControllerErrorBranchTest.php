<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\KillZone\KillZone;
use App\Models\KillZone\KillZoneEnemy;
use App\Models\Laratrust\Role;
use App\Models\User;
use App\Service\KillZone\Exceptions\KillZoneDeleteRefusedException;
use App\Service\KillZone\KillZoneServiceInterface;
use Exception;
use Illuminate\Support\Facades\Exceptions;
use Mockery;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Traits\GeneratesDungeonRoutes;
use Tests\TestCases\AjaxPublicTestCase;
use Tests\Tier\Tier;

#[Group('Controller')]
#[Group('KillZone')]
#[Group(Tier::FULL)]
final class AjaxKillZoneControllerErrorBranchTest extends AjaxPublicTestCase
{
    use GeneratesDungeonRoutes;

    private User $owner;

    private DungeonRoute $dungeonRoute;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);

        $this->owner = User::factory()->create();
        $this->owner->addRole(Role::ROLE_USER);

        $this->dungeonRoute = $this->createNonFacadeDungeonRouteWithEnemies();
        // Not a sandbox route: those are editable by anyone, so ownership would not be what lets the request in
        $this->dungeonRoute->update([
            'author_id'  => $this->owner->id,
            'expires_at' => null,
        ]);
        $this->dungeonRoute->killZones()->delete();

        $this->actingAs($this->owner);
    }

    #[\Override]
    protected function tearDown(): void
    {
        $killZoneIds = KillZone::query()->where('dungeon_route_id', $this->dungeonRoute->id)->pluck('id');
        KillZoneEnemy::query()->whereIn('kill_zone_id', $killZoneIds)->delete();
        KillZone::query()->whereIn('id', $killZoneIds)->delete();
        DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();

        $this->dungeonRoute->delete();
        $this->owner->delete();

        parent::tearDown();
    }

    #[Test]
    public function delete_givenTheServiceRefusesTheDelete_returnsInternalServerErrorAndKeepsThePull(): void
    {
        // Arrange
        Exceptions::fake();
        $killZone = $this->createKillZone();
        $this->mockKillZoneServiceDeleteThrowing(new KillZoneDeleteRefusedException('refused'));

        // Act
        $response = $this->delete(sprintf('/ajax/%s/killzone/%d', $this->dungeonRoute->public_key, $killZone->id));

        // Assert
        $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
        $this->assertSame(__('controller.killzone.error.unable_to_delete_pull'), $response->getContent());
        $this->assertDatabaseHas('kill_zones', ['id' => $killZone->id]);
        Exceptions::assertReported(KillZoneDeleteRefusedException::class);
    }

    #[Test]
    public function delete_givenTheServiceFailsOtherwise_returnsServerErrorAndReportsIt(): void
    {
        // Arrange
        Exceptions::fake();
        $killZone = $this->createKillZone();
        $this->mockKillZoneServiceDeleteThrowing(new Exception('gone'));

        // Act
        $response = $this->delete(sprintf('/ajax/%s/killzone/%d', $this->dungeonRoute->public_key, $killZone->id));

        // Assert
        $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
        $this->assertDatabaseHas('kill_zones', ['id' => $killZone->id]);
        Exceptions::assertReported(static fn(Exception $exception): bool => $exception->getMessage() === 'gone');
    }

    #[Test]
    public function delete_givenOwnPull_deletesIt(): void
    {
        // Arrange
        $killZone = $this->createKillZone();

        // Act
        $response = $this->delete(sprintf('/ajax/%s/killzone/%d', $this->dungeonRoute->public_key, $killZone->id));

        // Assert
        $response->assertOk();
        $this->assertSame(0, $response->json('killzone_count'));
        $this->assertDatabaseMissing('kill_zones', ['id' => $killZone->id]);
    }

    private function createKillZone(): KillZone
    {
        /** @var KillZone $killZone */
        $killZone = KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        return $killZone;
    }

    private function mockKillZoneServiceDeleteThrowing(Exception $exception): void
    {
        $killZoneService = Mockery::mock(KillZoneServiceInterface::class);
        $killZoneService->shouldReceive('deleteKillZone')->once()->andThrow($exception);
        $this->app->instance(KillZoneServiceInterface::class, $killZoneService);
    }
}
