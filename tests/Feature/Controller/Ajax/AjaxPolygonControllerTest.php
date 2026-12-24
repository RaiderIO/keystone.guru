<?php

namespace Tests\Feature\Controller\Ajax;

use App\Events\Models\Polygon\PolygonChangedEvent;
use App\Events\Models\Polygon\PolygonDeletedEvent;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\Polygon;
use App\Models\Polyline;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;

#[Group('Controller')]
final class AjaxPolygonControllerTest extends DungeonRouteTestBase
{
    #[Test]
    public function store_givenNewValidPolygon_returnsAndStoresThePolygon(): void
    {
        // Arrange
        $payload = $this->payload(['fill_opacity' => 60]);

        // Act
        $response = $this->postJson(route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $this->dungeonRoute]), $payload);

        // Assert
        $response->assertCreated();
        $response->assertJsonPath('floor_id', $payload['floor_id']);
        $response->assertJsonPath('fill_opacity', 60);
        $response->assertJsonPath('polyline.color', '#112233');
        $response->assertJsonPath('polyline.weight', 3);
        $response->assertJsonPath('polyline.vertices_json', $payload['polyline']['vertices_json']);

        $polygon = $this->dungeonRoute->polygons()->sole();
        $this->assertSame(60, $polygon->fill_opacity);
        $this->assertSame($payload['polyline']['vertices_json'], $polygon->polyline?->vertices_json);
    }

    #[Test]
    public function store_givenNoFillOpacity_returnsTheDefault(): void
    {
        // Arrange, Act
        $response = $this->postJson(route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $this->dungeonRoute]), $this->payload());

        // Assert
        $response->assertCreated();
        $response->assertJsonPath('fill_opacity', 20);
        $this->assertSame(20, $this->dungeonRoute->polygons()->sole()->fill_opacity);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('store_givenInvalidInput_dataProvider')]
    public function store_givenInvalidInput_returnsValidationErrorAndCreatesNothing(array $overrides, string $expectedErrorKey): void
    {
        // Arrange
        $payload = $this->payload($overrides);

        // Act
        $response = $this->postJson(route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $this->dungeonRoute]), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame(0, $this->dungeonRoute->polygons()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function store_givenInvalidInput_dataProvider(): array
    {
        return [
            'fill opacity below 0'    => [['fill_opacity' => -1], 'fill_opacity'],
            'fill opacity above 100'  => [['fill_opacity' => 101], 'fill_opacity'],
            'fill opacity not an int' => [['fill_opacity' => 'half'], 'fill_opacity'],
            'two vertices'            => [['polyline' => ['vertices_json' => self::verticesJson(2)]], 'polyline.vertices_json'],
            '101 vertices'            => [['polyline' => ['vertices_json' => self::verticesJson(101)]], 'polyline.vertices_json'],
            'vertices not a string'   => [['polyline' => ['vertices_json' => [['lat' => 1, 'lng' => 2]]]], 'polyline.vertices_json'],
            'numbers for vertices'    => [['polyline' => ['vertices_json' => '[1,2,3]']], 'polyline.vertices_json'],
            'vertices in an object'   => [['polyline' => ['vertices_json' => '{"a":{"lat":1,"lng":1},"b":{"lat":2,"lng":2},"c":{"lat":3,"lng":1}}']], 'polyline.vertices_json'],
            'a vertex without lng'    => [['polyline' => ['vertices_json' => '[{"lat":1,"lng":1},{"lat":2,"lng":2},{"lat":3}]']], 'polyline.vertices_json'],
            'color not a hex color'   => [['polyline' => ['color' => 'red']], 'polyline.color'],
            'no color'                => [['polyline' => ['color' => null]], 'polyline.color'],
            'weight below 1'          => [['polyline' => ['weight' => 0]], 'polyline.weight'],
            'weight above 5'          => [['polyline' => ['weight' => 6]], 'polyline.weight'],
            'weight not an int'       => [['polyline' => ['weight' => 'thick']], 'polyline.weight'],
            'no vertices'             => [['polyline' => ['vertices_json' => null]], 'polyline.vertices_json'],
        ];
    }

    #[Test]
    public function store_givenAFloorIdThatIsNoWholeNumber_returnsValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        $payload = $this->payload(['floor_id' => sprintf('%dabc', $this->nonFacadeFloor()->id)]);

        // Act
        $response = $this->postJson(route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $this->dungeonRoute]), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors(['floor_id']);
        $this->assertSame(0, $this->dungeonRoute->polygons()->count());
    }

    #[Test]
    public function store_givenAFloorOfAnotherDungeon_returnsValidationError(): void
    {
        // Arrange
        $otherFloor = Floor::query()->where('dungeon_id', '!=', $this->dungeonRoute->dungeon_id)->orderBy('id')->firstOrFail();

        // Act
        $response = $this->postJson(
            route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['floor_id' => $otherFloor->id]),
        );

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors(['floor_id']);
        $this->assertSame(0, $this->dungeonRoute->polygons()->count());
    }

    #[Test]
    public function store_givenNewValidPolygon_broadcastsItsStyleWithoutVertices(): void
    {
        // Arrange
        Event::fake([PolygonChangedEvent::class]);

        // Act
        $this->postJson(
            route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['fill_opacity' => 60]),
        )->assertCreated();

        // Assert
        Event::assertDispatched(PolygonChangedEvent::class, function (PolygonChangedEvent $event): bool {
            $broadcastPayload = $event->broadcastWith();

            $this->assertSame(60, $broadcastPayload['model']['fill_opacity']);
            $this->assertSame('#112233', $broadcastPayload['model']['polyline']['color']);
            $this->assertArrayNotHasKey('vertices_json', $broadcastPayload['model']['polyline']);

            return true;
        });
    }

    #[Test]
    public function show_givenExistingPolygon_returnsItsCoordinates(): void
    {
        // Arrange
        $polygon = $this->createPolygon();

        // Act
        $response = $this->getJson($this->polygonUrl('show', $polygon));

        // Assert
        $response->assertOk();
        $this->assertNotEmpty($response->json('model_data.coordinates'));
    }

    #[Test]
    public function update_givenExistingPolygon_updatesItAndKeepsItsPolyline(): void
    {
        // Arrange
        $polygon    = $this->createPolygon();
        $polylineId = $polygon->polyline_id;

        // Act
        $response = $this->putJson($this->polygonUrl('update', $polygon), $this->payload([
            'fill_opacity' => 0,
            'polyline'     => ['color' => '#445566', 'vertices_json' => self::verticesJson(5)],
        ]));

        // Assert
        $response->assertOk();
        $updated = $this->dungeonRoute->polygons()->sole();
        $this->assertSame(0, $updated->fill_opacity);
        $this->assertSame($polylineId, $updated->polyline_id);
        $this->assertSame('#445566', $updated->polyline?->color);
        $this->assertSame(self::verticesJson(5), $updated->polyline->vertices_json);
    }

    #[Test]
    public function delete_givenExistingPolygon_deletesItWithItsPolylineAndBroadcastsIt(): void
    {
        // Arrange
        Event::fake([PolygonDeletedEvent::class]);
        $polygon = $this->createPolygon();

        // Act
        $response = $this->deleteJson($this->polygonUrl('delete', $polygon));

        // Assert
        $response->assertNoContent();
        Event::assertDispatched(PolygonDeletedEvent::class, function (PolygonDeletedEvent $event) use ($polygon): bool {
            $this->assertSame($polygon->id, $event->broadcastWith()['model_id']);
            $this->assertSame('polygon-deleted', $event->broadcastAs());

            return true;
        });
        $this->assertSame(0, $this->dungeonRoute->polygons()->count());
        $this->assertNull(Polyline::query()->find($polygon->polyline_id));
    }

    #[Test]
    #[DataProvider('actionProvider')]
    public function action_givenAUserWithoutAccessToTheRoute_returnsForbidden(string $method, string $action): void
    {
        // Arrange
        $stranger = null;

        try {
            $polygon = $this->createPolygon();
            $this->dungeonRoute->update([
                'expires_at'         => null,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $stranger = User::factory()->create();
            $this->actingAs($stranger);

            // Act
            $response = $this->json($method, $this->polygonUrl($action, $polygon), $this->payload(['fill_opacity' => 90]));

            // Assert
            $response->assertForbidden();
            $this->assertSame(20, $this->dungeonRoute->polygons()->sole()->fill_opacity);
        } finally {
            $stranger?->delete();
        }
    }

    #[Test]
    #[DataProvider('actionProvider')]
    public function action_givenAPolygonOfAnotherRoute_returnsNotFound(string $method, string $action): void
    {
        // Arrange
        $otherRoute = null;

        try {
            $otherRoute = DungeonRoute::factory()->create();
            $polygon    = Polygon::factory()->withPolyline()->create(['dungeon_route_id' => $otherRoute->id]);

            // Act
            $response = $this->json($method, $this->polygonUrl($action, $polygon), $this->payload(['fill_opacity' => 90]));

            // Assert
            $response->assertNotFound();
            $this->assertSame(20, $otherRoute->polygons()->sole()->fill_opacity);
        } finally {
            $otherRoute?->delete();
        }
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function actionProvider(): array
    {
        return [
            'show'   => ['GET', 'show'],
            'update' => ['PUT', 'update'],
            'delete' => ['DELETE', 'delete'],
        ];
    }

    #[Test]
    public function store_givenAUserWhoMayNotEditTheRoute_returnsForbidden(): void
    {
        // Arrange
        $stranger = null;

        try {
            $this->dungeonRoute->update(['expires_at' => null]);
            $stranger = User::factory()->create();
            $this->actingAs($stranger);

            // Act
            $response = $this->postJson(route('ajax.dungeonroute.polygon.create', ['dungeonRoute' => $this->dungeonRoute]), $this->payload());

            // Assert
            $response->assertForbidden();
            $this->assertSame(0, $this->dungeonRoute->polygons()->count());
        } finally {
            $stranger?->delete();
        }
    }

    private function createPolygon(): Polygon
    {
        return Polygon::factory()->withPolyline()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $this->nonFacadeFloor()->id,
        ]);
    }

    private function polygonUrl(string $action, Polygon $polygon): string
    {
        return route(sprintf('ajax.dungeonroute.polygon.%s', $action), [
            'dungeonRoute' => $this->dungeonRoute,
            'polygon'      => $polygon,
        ]);
    }

    /**
     * @param  array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace_recursive([
            'floor_id' => $this->nonFacadeFloor()->id,
            'polyline' => [
                'color'          => '#112233',
                'color_animated' => null,
                'weight'         => 3,
                'vertices_json'  => self::verticesJson(4),
            ],
        ], $overrides);
    }

    private function nonFacadeFloor(): Floor
    {
        return $this->dungeonRoute->dungeon->floors()->where('facade', false)->orderBy('id')->firstOrFail();
    }

    private static function verticesJson(int $count): string
    {
        return json_encode(array_map(
            static fn(int $index) => ['lat' => -100 - $index, 'lng' => 100 + $index],
            range(1, $count),
        ), JSON_THROW_ON_ERROR);
    }
}
