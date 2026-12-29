<?php

namespace Tests\Feature\Controller\Ajax;

use App\Events\Models\MapText\MapTextChangedEvent;
use App\Events\Models\MapText\MapTextDeletedEvent;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\Floor\Floor;
use App\Models\MapText;
use App\Models\PublishedState;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;

#[Group('Controller')]
final class AjaxMapTextControllerTest extends DungeonRouteTestBase
{
    #[Test]
    public function store_givenNewValidText_returnsAndStoresTheText(): void
    {
        // Arrange
        $style = ['color' => '#112233', 'font_size' => 24, 'align' => 'center', 'background' => true, 'rotation' => 45];

        // Act
        $response = $this->postJson(
            route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['text' => "Wait here\nfor the patrol"] + $style),
        );

        // Assert
        $response->assertCreated();
        $response->assertJson(['text' => "Wait here\nfor the patrol", 'lat' => -100.5, 'lng' => 120.25] + $style);

        $mapText = $this->dungeonRoute->mapTexts()->sole();
        $this->assertSame("Wait here\nfor the patrol", $mapText->text);
        $this->assertSame([-100.5, 120.25], [$mapText->lat, $mapText->lng]);
        $this->assertEquals($style, array_intersect_key($mapText->toArray(), $style));
    }

    #[Test]
    #[DataProvider('store_givenMarkup_dataProvider')]
    public function store_givenMarkup_storesAndReturnsTheTextAsTyped(string $text): void
    {
        // Arrange, Act
        $response = $this->postJson(
            route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['text' => $text]),
        );

        // Assert
        $response->assertCreated();
        $response->assertJsonPath('text', $text);
        $this->assertSame($text, $this->dungeonRoute->mapTexts()->sole()->text);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function store_givenMarkup_dataProvider(): array
    {
        return [
            'tags'   => ['<script>alert(1)</script>Pull <b>both</b>'],
            'arrows' => ['pull <boss then <-- go left'],
            'spaces' => ["\n  |cffff3030 Wait|r {tank} \n"],
        ];
    }

    #[Test]
    #[DataProvider('store_givenRotation_dataProvider')]
    public function store_givenRotation_storesItWithinOneTurn(?int $rotation, ?int $expectedRotation): void
    {
        // Arrange, Act
        $response = $this->postJson(
            route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['rotation' => $rotation]),
        );

        // Assert
        $response->assertCreated();
        $response->assertJsonPath('rotation', $expectedRotation);
        $this->assertSame($expectedRotation, $this->dungeonRoute->mapTexts()->sole()->rotation);
    }

    /**
     * @return array<string, array{int|null, int|null}>
     */
    public static function store_givenRotation_dataProvider(): array
    {
        return [
            'none'      => [null, null],
            'zero'      => [0, null],
            'full turn' => [360, null],
            'clockwise' => [-15, 345],
        ];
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
        $response = $this->postJson(route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame(0, $this->dungeonRoute->mapTexts()->count());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function store_givenInvalidInput_dataProvider(): array
    {
        return [
            'no text'               => [['text' => null], 'text'],
            'blank text'            => [['text' => " \n "], 'text'],
            '2001 characters'       => [['text' => str_repeat('é', 2001)], 'text'],
            'text not a string'     => [['text' => ['a']], 'text'],
            'colour not a colour'   => [['color' => 'red'], 'color'],
            'colour with css'       => [['color' => '#ffffff;top:0'], 'color'],
            'font size not offered' => [['font_size' => 13], 'font_size'],
            'unknown alignment'     => [['align' => 'justify'], 'align'],
            'background not a bool' => [['background' => 'dark'], 'background'],
            'rotation over a turn'  => [['rotation' => 361], 'rotation'],
            'no latitude'           => [['lat' => null], 'lat'],
            'latitude off the map'  => [['lat' => -1025], 'lat'],
            'infinite latitude'     => [['lat' => '1e999'], 'lat'],
            'longitude not numeric' => [['lng' => 'east'], 'lng'],
            'longitude off the map' => [['lng' => 1025], 'lng'],
            'infinite longitude'    => [['lng' => '-1e999'], 'lng'],
        ];
    }

    #[Test]
    public function store_givenTextThatIsNotValidUtf8_returnsValidationError(): void
    {
        // Act: as form data, since JSON cannot hold these bytes
        $response = $this->post(
            route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['text' => "Wait here \xC0\xA7"]),
            ['Accept' => 'application/json'],
        );

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors(['text' => __('rules.valid_utf8_rule.invalid')]);
        $this->assertSame(0, $this->dungeonRoute->mapTexts()->count());
    }

    #[Test]
    public function store_givenAFloorOfAnotherDungeon_returnsValidationError(): void
    {
        // Arrange
        $otherFloor = Floor::query()->where('dungeon_id', '!=', $this->dungeonRoute->dungeon_id)->orderBy('id')->firstOrFail();

        // Act
        $response = $this->postJson(
            route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['floor_id' => $otherFloor->id]),
        );

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors(['floor_id']);
        $this->assertSame(0, $this->dungeonRoute->mapTexts()->count());
    }

    #[Test]
    public function store_givenAFloorIdFollowedByLetters_returnsValidationError(): void
    {
        // Arrange
        $payload = $this->payload(['floor_id' => sprintf('%dabc', $this->nonFacadeFloor()->id)]);

        // Act
        $response = $this->postJson(route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors(['floor_id']);
    }

    #[Test]
    public function store_givenALongText_broadcastsItsStyleWithoutTheText(): void
    {
        // Arrange
        Event::fake([MapTextChangedEvent::class]);

        // Act
        $this->postJson(
            route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]),
            $this->payload(['text' => str_repeat('文', 2000), 'font_size' => 24]),
        )->assertCreated();

        // Assert
        Event::assertDispatched(MapTextChangedEvent::class, function (MapTextChangedEvent $event): bool {
            $broadcastPayload = $event->broadcastWith();

            $this->assertSame(24, $broadcastPayload['model']['font_size']);
            $this->assertArrayNotHasKey('text', $broadcastPayload['model']);

            return true;
        });
    }

    #[Test]
    public function show_givenExistingText_returnsAllOfItAndItsCoordinates(): void
    {
        // Arrange
        $mapText = $this->createMapText();

        // Act
        $response = $this->getJson($this->mapTextUrl('show', $mapText));

        // Assert
        $response->assertOk();
        $response->assertJsonPath('model', [
            'id'         => $mapText->id,
            'floor_id'   => $mapText->floor_id,
            'lat'        => -100,
            'lng'        => 100,
            'text'       => 'Original',
            'color'      => $mapText->color,
            'font_size'  => $mapText->font_size,
            'align'      => $mapText->align->value,
            'background' => $mapText->background,
            'rotation'   => $mapText->rotation,
        ]);
        $response->assertJsonPath('model_data.coordinates.split_floors.lat', -100);
        $response->assertJsonPath('model_data.coordinates.split_floors.floor_id', $mapText->floor_id);
    }

    #[Test]
    public function update_givenExistingText_updatesItAndTouchesTheRoute(): void
    {
        // Arrange
        $mapText = $this->createMapText();
        DungeonRoute::query()->whereKey($this->dungeonRoute->id)->update(['updated_at' => '2020-01-01 00:00:00']);

        // Act
        $response = $this->putJson($this->mapTextUrl('update', $mapText), $this->payload(['text' => "  Changed\n", 'font_size' => 48]));

        // Assert
        $response->assertOk();
        $updated = $this->dungeonRoute->mapTexts()->sole();
        $this->assertSame($mapText->id, $updated->id);
        $this->assertSame(["  Changed\n", 48, -100.5], [$updated->text, $updated->font_size, $updated->lat]);
        $this->assertGreaterThan(2020, DungeonRoute::query()->findOrFail($this->dungeonRoute->id)->updated_at->year);
    }

    #[Test]
    public function delete_givenExistingText_deletesItAndBroadcasts(): void
    {
        // Arrange
        Event::fake([MapTextDeletedEvent::class]);
        $mapText = $this->createMapText();

        // Act
        $response = $this->deleteJson($this->mapTextUrl('delete', $mapText));

        // Assert
        $response->assertNoContent();
        $this->assertSame(0, $this->dungeonRoute->mapTexts()->count());
        Event::assertDispatched(MapTextDeletedEvent::class);
    }

    #[Test]
    #[DataProvider('actionProvider')]
    public function action_givenAUserWithoutAccessToTheRoute_returnsForbidden(string $method, string $action): void
    {
        // Arrange
        $stranger = null;

        try {
            $mapText = $this->createMapText();
            $this->dungeonRoute->update([
                'expires_at'         => null,
                'published_state_id' => PublishedState::ALL[PublishedState::UNPUBLISHED],
            ]);
            $stranger = User::factory()->create();
            $this->actingAs($stranger);

            // Act
            $response = $this->json($method, $this->mapTextUrl($action, $mapText), $this->payload(['text' => 'Hijacked']));

            // Assert
            $response->assertForbidden();
            $this->assertSame('Original', $this->dungeonRoute->mapTexts()->sole()->text);
        } finally {
            $stranger?->delete();
        }
    }

    #[Test]
    #[DataProvider('actionProvider')]
    public function action_givenATextOfAnotherRoute_returnsNotFound(string $method, string $action): void
    {
        // Arrange
        $otherRoute = null;

        try {
            $otherRoute = DungeonRoute::factory()->create();
            $mapText    = MapText::factory()->create(['dungeon_route_id' => $otherRoute->id, 'text' => 'Original']);

            // Act
            $response = $this->json($method, $this->mapTextUrl($action, $mapText), $this->payload(['text' => 'Hijacked']));

            // Assert
            $response->assertNotFound();
            $this->assertSame('Original', $otherRoute->mapTexts()->sole()->text);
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
            $response = $this->postJson(route('ajax.dungeonroute.maptext.create', ['dungeonRoute' => $this->dungeonRoute]), $this->payload());

            // Assert
            $response->assertForbidden();
            $this->assertSame(0, $this->dungeonRoute->mapTexts()->count());
        } finally {
            $stranger?->delete();
        }
    }

    private function createMapText(): MapText
    {
        return MapText::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => $this->nonFacadeFloor()->id,
            'text'             => 'Original',
        ]);
    }

    private function mapTextUrl(string $action, MapText $mapText): string
    {
        return route(sprintf('ajax.dungeonroute.maptext.%s', $action), [
            'dungeonRoute' => $this->dungeonRoute,
            'mapText'      => $mapText,
        ]);
    }

    /**
     * @param  array<string, mixed> $overrides
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_replace([
            'floor_id'   => $this->nonFacadeFloor()->id,
            'lat'        => -100.5,
            'lng'        => 120.25,
            'text'       => 'Wait here',
            'color'      => '#ffffff',
            'font_size'  => 12,
            'align'      => 'left',
            'background' => false,
            'rotation'   => null,
        ], $overrides);
    }

    private function nonFacadeFloor(): Floor
    {
        return $this->dungeonRoute->dungeon->floors()->where('facade', false)->orderBy('id')->firstOrFail();
    }
}
