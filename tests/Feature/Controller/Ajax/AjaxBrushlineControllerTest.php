<?php

namespace Tests\Feature\Controller\Ajax;

use App\Events\Models\Brushline\BrushlineChangedEvent;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\Floor\Floor;
use App\Models\Polyline;
use App\Models\PublishedState;
use App\Models\User;
use Exception;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Feature\Controller\DungeonRouteTestBase;
use Tests\Feature\Fixtures\PolylineFixtures;
use Tests\Tier\Tier;

#[Group(Tier::FULL)]
final class AjaxBrushlineControllerTest extends DungeonRouteTestBase
{
    #[Test]
    #[Group('Controller')]
    public function store_givenNewValidBrushline_shouldReturnBrushline(): void
    {
        // Arrange
        /** @var Floor $randomFloor */
        $randomFloor = $this->dungeonRoute->dungeon->floors()
            ->where('facade', false)
            ->orderBy('id')
            ->first();

        $polyline = PolylineFixtures::createPolyline($randomFloor);

        // Act
        $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $randomFloor->id,
            'polyline' => $polyline,
        ]);

        // Assert
        $response->assertCreated();

        $responseArr = json_decode($response->content(), true);
        $this->assertEquals($randomFloor->id, $responseArr['floor_id']);
        $this->assertEquals($polyline['color'], $responseArr['polyline']['color']);
        $this->assertEquals($polyline['color_animated'], $responseArr['polyline']['color_animated']);
        $this->assertEquals($polyline['weight'], $responseArr['polyline']['weight']);
        $this->assertEquals($polyline['vertices_json'], $responseArr['polyline']['vertices_json']);
    }

    #[Test]
    #[Group('Controller')]
    public function store_givenAnEmptyColor_returnsAColorErrorAndCreatesNothing(): void
    {
        // Arrange
        /** @var Floor $randomFloor */
        $randomFloor = $this->dungeonRoute->dungeon->floors()->where('facade', false)->get()->random();
        $polyline    = array_merge(PolylineFixtures::createPolyline($randomFloor), ['color' => '']);

        // Act
        $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $randomFloor->id,
            'polyline' => $polyline,
        ]);

        // Assert
        $response->assertSessionHasErrors(['polyline.color']);
        $this->assertSame(0, Brushline::query()->where('dungeon_route_id', $this->dungeonRoute->id)->count());
    }

    #[Test]
    #[Group('Controller')]
    public function store_givenNewValidBrushline_broadcastsPayloadWithoutVerticesOrCoordinates(): void
    {
        // Arrange
        Event::fake([BrushlineChangedEvent::class]);

        /** @var Floor $randomFloor */
        $randomFloor = $this->dungeonRoute->dungeon->floors()
            ->where('facade', false)
            ->orderBy('id')
            ->first();

        $polyline = PolylineFixtures::createPolyline($randomFloor);

        // Act
        $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $randomFloor->id,
            'polyline' => $polyline,
        ]);
        $response->assertCreated();

        // Assert - neither the raw vertices nor the computed model_data.coordinates are
        // broadcast: a brushline can have enough vertices to exceed Reverb's message size cap
        // (#3909). Collaborating clients fetch them via GET .../brushline/{brushline} instead.
        // The rest of the polyline (used for e.g. color) must still be present.
        Event::assertDispatched(BrushlineChangedEvent::class, function (BrushlineChangedEvent $event) use ($polyline) {
            $broadcastPayload = $event->broadcastWith();

            $this->assertArrayNotHasKey('vertices_json', $broadcastPayload['model']['polyline']);
            $this->assertEquals($polyline['color'], $broadcastPayload['model']['polyline']['color']);
            $this->assertArrayNotHasKey('model_data', $broadcastPayload);

            return true;
        });
    }

    #[Test]
    #[Group('Controller')]
    public function show_givenExistingBrushline_returnsCoordinatesData(): void
    {
        // Arrange
        /** @var Floor $randomFloor */
        $randomFloor = $this->dungeonRoute->dungeon->floors()
            ->where('facade', false)
            ->orderBy('id')
            ->first();

        $polyline = PolylineFixtures::createPolyline($randomFloor);

        $createResponse = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $randomFloor->id,
            'polyline' => $polyline,
        ]);
        $createResponse->assertCreated();
        $brushlineId = json_decode($createResponse->content(), true)['id'];

        // Act
        $response = $this->get(route('ajax.dungeonroute.brushline.show', [
            'dungeonRoute' => $this->dungeonRoute,
            'brushline'    => $brushlineId,
        ]));

        // Assert
        $response->assertOk();
        $responseArr = json_decode($response->content(), true);
        $this->assertArrayHasKey('coordinates', $responseArr['model_data']);
    }

    #[Test]
    #[Group('Controller')]
    public function store_givenNewEmptyBrushline_shouldReturnFormValidationErrors(): void
    {
        // Arrange

        // Act
        $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [

        ]);

        // Assert
        $response->assertStatus(StatusCode::FOUND);
        $response->assertSessionHasErrors(['floor_id', 'polyline']);
    }

    #[Test]
    #[Group('Controller')]
    public function store_givenBrushlineWithValidButNotMatchingFloorId_shouldReturnError(): void
    {
        // Arrange
        $validIds  = $this->dungeonRoute->dungeon->floors->pluck('id');
        $allFloors = Floor::all()->keyBy('id');

        $randomInvalidId    = $allFloors->pluck('id')->diff($validIds)->random();
        $randomInvalidFloor = $allFloors->get($randomInvalidId);
        self::assertNotNull($randomInvalidFloor);
        $polyline = PolylineFixtures::createPolyline($randomInvalidFloor);

        // Act
        $response = $this->withHeader('Accept', 'application/json')
            ->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
                'floor_id' => $randomInvalidFloor->id,
                'polyline' => $polyline,
            ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['floor_id' => __('controller.generic.error.floor_not_found_in_dungeon')]);
        $this->assertEquals(0, $this->dungeonRoute->brushLines()->count());
    }

    #[Test]
    #[Group('Controller')]
    public function store_givenBrushlineEmptyVertexCount_shouldReturnError(): void
    {
        // Arrange
        /** @var Floor $randomFloor */
        $randomFloor = $this->dungeonRoute->dungeon->floors->random();

        $polyline = PolylineFixtures::createPolyline($randomFloor, collect());

        // Act
        $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $randomFloor->id,
            'polyline' => $polyline,
        ]);

        // Assert
        $response->assertStatus(StatusCode::FOUND);
        $response->assertSessionHasErrors(['polyline.vertices_json']);
    }

    /**
     * Guards #4259: the catch used to sit *inside* the DB::transaction() closure, so the closure
     * returned normally and Laravel committed. A failure between the two writes that
     * SavesPolylines::savePolylineToModel() performs - Polyline::updateOrCreate() and then
     * $ownerModel->update(['polyline_id' => ...]) - therefore left a committed brushline row still
     * carrying the polyline_id = -1 sentinel plus an orphan polyline, while responding 404. The
     * client treats that as a failure and retries, so one drawn line became two rows.
     */
    #[Test]
    #[Group('Controller')]
    public function store_givenThePolylineWriteFails_rollsBackTheWholeBrushline(): void
    {
        // Arrange
        /** @var Floor $randomFloor */
        $randomFloor = $this->dungeonRoute->dungeon->floors()
            ->where('facade', false)
            ->get()
            ->random();

        $polyline = PolylineFixtures::createPolyline($randomFloor);

        $polylinesBefore = Polyline::query()->count();

        // Fail the polyline write specifically, which is what a contended `polylines` table does in
        // production (#4239). By that point the brushline row has already been inserted inside the
        // same transaction, which is exactly the state that used to get committed.
        Polyline::creating(static function (): never {
            throw new Exception('Simulated failure writing the polyline');
        });

        try {
            // Act
            $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
                'floor_id' => $randomFloor->id,
                'polyline' => $polyline,
            ]);

            // Assert - the client is told it failed, and nothing was left behind for it to trip over
            $response->assertInternalServerError();
            $this->assertEquals(0, $this->dungeonRoute->brushLines()->count());
            $this->assertEquals($polylinesBefore, Polyline::query()->count());
        } finally {
            // Remove only the listener registered above - Polyline::flushEventListeners() would also
            // wipe Polyline::boot()'s own listeners for the rest of the PHPUnit process
            Event::forget('eloquent.creating: ' . Polyline::class);
        }
    }

    /**
     * Guards #4264: delete() cascaded the brushline's polyline away (Brushline::deleting) and only
     * then wrote the change log row and touched the route, with no transaction around any of it. A
     * failure at the change log left the brushline and its polyline permanently gone while the
     * route's change log - the team's audit trail - had no record that it ever happened.
     */
    #[Test]
    #[Group('Controller')]
    public function delete_givenTheChangeLogWriteFails_rollsBackTheBrushlineDelete(): void
    {
        // Arrange
        /** @var Floor $randomFloor */
        $randomFloor = $this->dungeonRoute->dungeon->floors()
            ->where('facade', false)
            ->get()
            ->random();

        $createResponse = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $randomFloor->id,
            'polyline' => PolylineFixtures::createPolyline($randomFloor),
        ]);
        $createResponse->assertCreated();

        $brushlineId     = json_decode($createResponse->content(), true)['id'];
        $polylinesBefore = Polyline::query()->count();

        // Fail the change log write, which is the write that follows the cascading delete
        DungeonRouteChange::creating(static function (): never {
            throw new Exception('Simulated failure writing the change log');
        });

        try {
            // Act
            $response = $this->delete(route('ajax.dungeonroute.brushline.delete', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $brushlineId,
            ]));

            // Assert - the client is told it failed, and the brushline is still there to delete again
            $response->assertInternalServerError();
            $this->assertEquals(1, $this->dungeonRoute->brushLines()->count());
            $this->assertEquals($polylinesBefore, Polyline::query()->count());
        } finally {
            // Remove only the listener registered above - DungeonRouteChange::flushEventListeners()
            // would also wipe its own boot() listeners for the rest of the PHPUnit process
            Event::forget('eloquent.creating: ' . DungeonRouteChange::class);
        }
    }

    #[Test]
    #[Group('Controller')]
    public function delete_givenExistingBrushline_deletesBrushline(): void
    {
        // Arrange
        $floor          = $this->nonFacadeFloor();
        $createResponse = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $floor->id,
            'polyline' => PolylineFixtures::createPolyline($floor),
        ]);
        $createResponse->assertCreated();

        // Act
        $response = $this->delete(route('ajax.dungeonroute.brushline.delete', [
            'dungeonRoute' => $this->dungeonRoute,
            'brushline'    => $createResponse->json('id'),
        ]));

        // Assert
        $response->assertNoContent();
        $this->assertEquals(0, $this->dungeonRoute->brushLines()->count());
    }

    #[Test]
    #[Group('Controller')]
    public function store_givenAUserWhoMayNotEditTheRoute_returnsForbidden(): void
    {
        // Arrange
        $otherUser = null;

        try {
            $this->makeRouteUnpublishedAndNonSandbox();
            $otherUser = User::factory()->create();
            $floor     = $this->nonFacadeFloor();
            $this->actingAs($otherUser);

            // Act
            $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
                'floor_id' => $floor->id,
                'polyline' => PolylineFixtures::createPolyline($floor),
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertEquals(0, $this->dungeonRoute->brushLines()->count());
        } finally {
            $otherUser?->delete();
        }
    }

    #[Test]
    #[Group('Controller')]
    public function update_givenExistingBrushline_updatesItsPolyline(): void
    {
        // Arrange
        $floor          = $this->nonFacadeFloor();
        $createResponse = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $floor->id,
            'polyline' => PolylineFixtures::createPolyline($floor, color: '#111111'),
        ]);
        $createResponse->assertCreated();

        // Act
        $response = $this->put(route('ajax.dungeonroute.brushline.update', [
            'dungeonRoute' => $this->dungeonRoute,
            'brushline'    => $createResponse->json('id'),
        ]), [
            'floor_id' => $floor->id,
            'polyline' => PolylineFixtures::createPolyline($floor, color: '#222222'),
        ]);

        // Assert
        $response->assertOk();
        $this->assertEquals(1, $this->dungeonRoute->brushLines()->count());
        self::assertNotNull($this->dungeonRoute->brushLines()->firstOrFail()->polyline);
        $this->assertSame('#222222', $this->dungeonRoute->brushLines()->firstOrFail()->polyline->color);
    }

    #[Test]
    #[Group('Controller')]
    public function delete_givenAUserWhoMayNotEditTheRoute_returnsForbidden(): void
    {
        // Arrange
        $otherUser = null;

        try {
            $floor          = $this->nonFacadeFloor();
            $createResponse = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
                'floor_id' => $floor->id,
                'polyline' => PolylineFixtures::createPolyline($floor),
            ]);
            $createResponse->assertCreated();

            $this->makeRouteUnpublishedAndNonSandbox();
            $otherUser = User::factory()->create();
            $this->actingAs($otherUser);

            // Act
            $response = $this->delete(route('ajax.dungeonroute.brushline.delete', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $createResponse->json('id'),
            ]));

            // Assert
            $response->assertForbidden();
            $this->assertEquals(1, $this->dungeonRoute->brushLines()->count());
        } finally {
            $otherUser?->delete();
        }
    }

    #[Test]
    #[Group('Controller')]
    public function show_givenAUserWhoMayNotViewTheRoute_returnsForbidden(): void
    {
        // Arrange
        $otherUser = null;

        try {
            $floor          = $this->nonFacadeFloor();
            $createResponse = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
                'floor_id' => $floor->id,
                'polyline' => PolylineFixtures::createPolyline($floor),
            ]);
            $createResponse->assertCreated();

            $this->makeRouteUnpublishedAndNonSandbox();
            $otherUser = User::factory()->create();
            $this->actingAs($otherUser);

            // Act
            $response = $this->get(route('ajax.dungeonroute.brushline.show', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $createResponse->json('id'),
            ]));

            // Assert
            $response->assertForbidden();
        } finally {
            $otherUser?->delete();
        }
    }

    #[Test]
    public function update_givenBrushlineOfAnotherSandboxRoute_returnsNotFoundAndLeavesItUnchanged(): void
    {
        // Arrange
        $otherRoute = $this->createNonFacadeDungeonRouteWithEnemies();

        try {
            $brushlineId = $this->createBrushlineOnRoute($otherRoute);
            $floor       = $this->nonFacadeFloor($otherRoute);

            // Act
            $response = $this->put(route('ajax.dungeonroute.brushline.update', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $brushlineId,
            ]), [
                'floor_id' => $floor->id,
                'polyline' => PolylineFixtures::createPolyline($floor, color: '#222222'),
            ]);

            // Assert
            $response->assertNotFound();
            $brushline = Brushline::query()->findOrFail($brushlineId);
            $this->assertSame($otherRoute->id, $brushline->dungeon_route_id);
            self::assertNotNull($brushline->polyline);
            $this->assertSame('#111111', $brushline->polyline->color);
        } finally {
            $this->deleteRoute($otherRoute);
        }
    }

    #[Test]
    public function delete_givenBrushlineOfAnotherSandboxRoute_returnsNotFoundAndKeepsIt(): void
    {
        // Arrange
        $otherRoute = $this->createNonFacadeDungeonRouteWithEnemies();

        try {
            $brushlineId = $this->createBrushlineOnRoute($otherRoute);

            // Act
            $response = $this->delete(route('ajax.dungeonroute.brushline.delete', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $brushlineId,
            ]));

            // Assert
            $response->assertNotFound();
            $this->assertDatabaseHas('brushlines', ['id' => $brushlineId, 'dungeon_route_id' => $otherRoute->id]);
        } finally {
            $this->deleteRoute($otherRoute);
        }
    }

    #[Test]
    public function show_givenBrushlineOfAnotherSandboxRoute_returnsNotFound(): void
    {
        // Arrange
        $otherRoute = $this->createNonFacadeDungeonRouteWithEnemies();

        try {
            $brushlineId = $this->createBrushlineOnRoute($otherRoute);

            // Act
            $response = $this->get(route('ajax.dungeonroute.brushline.show', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $brushlineId,
            ]));

            // Assert
            $response->assertNotFound();
        } finally {
            $this->deleteRoute($otherRoute);
        }
    }

    #[Test]
    public function update_givenOwnBrushlineOfASandboxRouteAsGuest_updatesIt(): void
    {
        // Arrange
        $brushlineId = $this->createBrushlineOnRoute($this->dungeonRoute);
        $floor       = $this->nonFacadeFloor();
        Auth::logout();

        // Act
        $response = $this->put(route('ajax.dungeonroute.brushline.update', [
            'dungeonRoute' => $this->dungeonRoute,
            'brushline'    => $brushlineId,
        ]), [
            'floor_id' => $floor->id,
            'polyline' => PolylineFixtures::createPolyline($floor, color: '#222222'),
        ]);

        // Assert
        $response->assertOk();
        $polyline = Brushline::query()->findOrFail($brushlineId)->polyline;
        $this->assertNotNull($polyline);
        $this->assertSame('#222222', $polyline->color);
    }

    #[Test]
    public function delete_givenOwnBrushlineOfASandboxRouteAsGuest_deletesIt(): void
    {
        // Arrange
        $brushlineId = $this->createBrushlineOnRoute($this->dungeonRoute);
        Auth::logout();

        // Act
        $response = $this->delete(route('ajax.dungeonroute.brushline.delete', [
            'dungeonRoute' => $this->dungeonRoute,
            'brushline'    => $brushlineId,
        ]));

        // Assert
        $response->assertNoContent();
        $this->assertDatabaseMissing('brushlines', ['id' => $brushlineId]);
    }

    #[Test]
    public function update_givenTheRouteOwner_updatesTheBrushline(): void
    {
        // Arrange
        $owner = User::factory()->create();

        try {
            $brushlineId = $this->createBrushlineOnRouteOwnedBy($owner);
            $floor       = $this->nonFacadeFloor();
            $this->actingAs($owner);

            // Act
            $response = $this->put(route('ajax.dungeonroute.brushline.update', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $brushlineId,
            ]), [
                'floor_id' => $floor->id,
                'polyline' => PolylineFixtures::createPolyline($floor, color: '#222222'),
            ]);

            // Assert
            $response->assertOk();
            $this->assertSame('#222222', $this->dungeonRoute->brushLines()->firstOrFail()->polyline?->color);
        } finally {
            $this->dungeonRoute->update(['author_id' => 1]);
            $owner->delete();
        }
    }

    #[Test]
    public function update_givenAUserWhoMayNotEditTheRoute_returnsForbiddenAndKeepsTheBrushline(): void
    {
        // Arrange
        $owner    = User::factory()->create();
        $stranger = User::factory()->create();

        try {
            $brushlineId = $this->createBrushlineOnRouteOwnedBy($owner);
            $floor       = $this->nonFacadeFloor();
            $this->actingAs($stranger);

            // Act
            $response = $this->put(route('ajax.dungeonroute.brushline.update', [
                'dungeonRoute' => $this->dungeonRoute,
                'brushline'    => $brushlineId,
            ]), [
                'floor_id' => $floor->id,
                'polyline' => PolylineFixtures::createPolyline($floor, color: '#222222'),
            ]);

            // Assert
            $response->assertForbidden();
            $this->assertSame('#111111', $this->dungeonRoute->brushLines()->firstOrFail()->polyline?->color);
        } finally {
            $this->dungeonRoute->update(['author_id' => 1]);
            $stranger->delete();
            $owner->delete();
        }
    }

    private function createBrushlineOnRoute(DungeonRoute $dungeonRoute): int
    {
        $floor    = $this->nonFacadeFloor($dungeonRoute);
        $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $dungeonRoute]), [
            'floor_id' => $floor->id,
            'polyline' => PolylineFixtures::createPolyline($floor, color: '#111111'),
        ]);
        $response->assertCreated();

        return $response->json('id');
    }

    private function deleteRoute(DungeonRoute $dungeonRoute): void
    {
        DungeonRouteChange::query()->where('dungeon_route_id', $dungeonRoute->id)->delete();
        $dungeonRoute->delete();
    }

    private function nonFacadeFloor(?DungeonRoute $dungeonRoute = null): Floor
    {
        /** @var Floor $floor */
        $floor = ($dungeonRoute ?? $this->dungeonRoute)->dungeon->floors()
            ->where('facade', false)
            ->orderBy('id')
            ->firstOrFail();

        return $floor;
    }

    /**
     * The factory route is a sandbox route, which anyone may edit and view.
     */
    private function makeRouteUnpublishedAndNonSandbox(): void
    {
        $this->dungeonRoute->update([
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);
    }

    /**
     * Creates a brushline through the sandbox route, then hands the route to $owner as an unpublished route.
     */
    private function createBrushlineOnRouteOwnedBy(User $owner): int
    {
        $floor    = $this->nonFacadeFloor();
        $response = $this->post(route('ajax.dungeonroute.brushline.create', ['dungeonRoute' => $this->dungeonRoute]), [
            'floor_id' => $floor->id,
            'polyline' => PolylineFixtures::createPolyline($floor, color: '#111111'),
        ]);
        $response->assertCreated();

        $this->dungeonRoute->update([
            'author_id'          => $owner->id,
            'expires_at'         => null,
            'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
        ]);

        return $response->json('id');
    }
}
