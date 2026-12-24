<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\KillZone\KillZone;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\MapText;
use App\Models\Path;
use App\Models\Polygon;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;

/**
 * Per-route object caps used to be DungeonRoutePolicy::addKillZone/addArrow/..., which answered a
 * quota breach with a 403. They are now 422s: the request is understood and allowed, there is just
 * no room left.
 */
#[Group('Controller')]
#[Group('DungeonRoute')]
final class AjaxDungeonRouteLimitsTest extends DungeonRouteTestBase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['broadcasting.default' => 'null']);
    }

    #[Test]
    public function store_givenKillZoneLimitReached_returnsUnprocessableEntity(): void
    {
        // Arrange - drop the cap to 1 and fill it, rather than creating 50 rows
        config(['keystoneguru.dungeon_route_limits.kill_zones' => 1]);
        $this->dungeonRoute->killZones()->delete();
        KillZone::factory()->create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'floor_id'         => null,
            'lat'              => null,
            'lng'              => null,
            'color'            => '#000000',
            'index'            => 1,
        ]);

        try {
            // Act
            $response = $this->withHeader('Accept', 'application/json')
                ->post(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                    'color'   => '#ff0000',
                    'index'   => 2,
                    'enemies' => [],
                    'spells'  => [],
                ]);

            // Assert - a 422, and specifically not the 404 the surrounding catch would produce
            $response->assertStatus(422);
            // The map editor shows xhr.responseJSON.message verbatim, so the specific limit text
            // must survive the abort - a bare "Unprocessable Content" would be a UX regression
            $response->assertJsonPath('message', __('policy.add_kill_zone_limit_reached', ['limit' => 1]));
            $this->assertSame(1, $this->dungeonRoute->killZones()->count());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenKillZoneLimitNotReached_succeeds(): void
    {
        // Arrange
        config(['keystoneguru.dungeon_route_limits.kill_zones' => 5]);
        $this->dungeonRoute->killZones()->delete();

        try {
            // Act
            $response = $this->post(sprintf('/ajax/%s/killzone', $this->dungeonRoute->public_key), [
                'color'   => '#ff0000',
                'index'   => 1,
                'enemies' => [],
                'spells'  => [],
            ]);

            // Assert
            $response->assertSuccessful();
            $this->assertSame(1, $this->dungeonRoute->killZones()->count());
        } finally {
            $this->dungeonRoute->killZones()->delete();
        }
    }

    #[Test]
    public function store_givenArrowLimitReached_returnsUnprocessableEntity(): void
    {
        // Arrange
        config(['keystoneguru.dungeon_route_limits.arrows' => 0]);

        // Act
        $response = $this->withHeader('Accept', 'application/json')
            ->post(sprintf('/ajax/%s/arrow', $this->dungeonRoute->public_key), [
                'floor_id' => $this->dungeonRoute->dungeon->floors->firstOrFail()->id,
                'polyline' => [
                    'color'          => '#ff0000',
                    'color_animated' => null,
                    'weight'         => 3,
                    'vertices_json'  => '[{"lat":-100,"lng":100},{"lat":-120,"lng":120}]',
                ],
            ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonPath('message', __('policy.add_arrow_limit_reached', ['limit' => 0]));
        $this->assertSame(0, Arrow::where('dungeon_route_id', $this->dungeonRoute->id)->count());
    }

    #[Test]
    #[DataProvider('polylineLimitProvider')]
    public function store_givenPolylineLimitReached_returnsUnprocessableEntityWithTheLimitMessage(
        string $urlSegment,
        string $limitKey,
        string $messageKey,
    ): void {
        // Arrange
        config([sprintf('keystoneguru.dungeon_route_limits.%s', $limitKey) => 0]);

        // Act
        $response = $this->withHeader('Accept', 'application/json')
            ->post(sprintf('/ajax/%s/%s', $this->dungeonRoute->public_key, $urlSegment), [
                'floor_id' => $this->dungeonRoute->dungeon->floors->firstOrFail()->id,
                'polyline' => [
                    'color'          => '#ff0000',
                    'color_animated' => null,
                    'weight'         => 3,
                    'vertices_json'  => '[{"lat":-100,"lng":100},{"lat":-120,"lng":120}]',
                ],
            ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonPath('message', __(sprintf('policy.%s', $messageKey), ['limit' => 0]));
        $this->assertSame(0, Brushline::where('dungeon_route_id', $this->dungeonRoute->id)->count());
        $this->assertSame(0, Path::where('dungeon_route_id', $this->dungeonRoute->id)->count());
    }

    /**
     * @return array<string, array{string, string, string}>
     */
    public static function polylineLimitProvider(): array
    {
        return [
            'brushline' => ['brushline', 'brushlines', 'add_brushline_limit_reached'],
            'path'      => ['path', 'paths', 'add_path_limit_reached'],
        ];
    }

    #[Test]
    public function store_givenMapIconLimitReached_returnsUnprocessableEntityWithTheLimitMessage(): void
    {
        // Arrange
        config(['keystoneguru.dungeon_route_limits.map_icons' => 0]);

        // Act
        $response = $this->withHeader('Accept', 'application/json')
            ->post(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->public_key), [
                'floor_id'          => $this->dungeonRoute->dungeon->floors->firstOrFail()->id,
                'map_icon_type_id'  => MapIconType::query()->where('admin_only', false)->firstOrFail()->id,
                'lat'               => -100,
                'lng'               => 100,
                'comment'           => 'Over the limit',
                'permanent_tooltip' => 0,
            ]);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonPath('message', __('policy.add_map_icon_limit_reached', ['limit' => 0]));
        $this->assertSame(0, MapIcon::where('dungeon_route_id', $this->dungeonRoute->id)->count());
    }

    #[Test]
    #[DataProvider('polylineUpdateAtLimitProvider')]
    public function update_givenPolylineLimitReached_updatesTheExistingOne(string $urlSegment, string $limitKey): void
    {
        // Arrange - the route holds exactly as many as the cap allows
        $payload = [
            'floor_id' => $this->dungeonRoute->dungeon->floors->firstOrFail()->id,
            'polyline' => [
                'color'          => '#ff0000',
                'color_animated' => null,
                'weight'         => 3,
                'vertices_json'  => '[{"lat":-100,"lng":100},{"lat":-120,"lng":120}]',
            ],
        ];
        $createResponse = $this->post(sprintf('/ajax/%s/%s', $this->dungeonRoute->public_key, $urlSegment), $payload);
        $createResponse->assertCreated();
        config([sprintf('keystoneguru.dungeon_route_limits.%s', $limitKey) => 1]);
        $payload['polyline']['color'] = '#00ff00';

        // Act
        $response = $this->withHeader('Accept', 'application/json')
            ->put(sprintf('/ajax/%s/%s/%d', $this->dungeonRoute->public_key, $urlSegment, $createResponse->json('id')), $payload);

        // Assert
        $response->assertOk();
        $this->assertSame('#00ff00', $response->json('polyline.color'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function polylineUpdateAtLimitProvider(): array
    {
        return [
            'arrow'     => ['arrow', 'arrows'],
            'brushline' => ['brushline', 'brushlines'],
            'path'      => ['path', 'paths'],
        ];
    }

    #[Test]
    public function mapTextStore_givenMapTextLimitReached_refusesANewOneButStillUpdatesTheExistingOne(): void
    {
        // Arrange - the route holds exactly as many as the cap allows
        $mapText = MapText::factory()->create(['dungeon_route_id' => $this->dungeonRoute->id]);
        config(['keystoneguru.dungeon_route_limits.map_texts' => 1]);
        $payload = ['text' => 'Changed'] + $mapText->only(['floor_id', 'lat', 'lng', 'color', 'font_size', 'align', 'background']);
        $url     = sprintf('/ajax/%s/maptext', $this->dungeonRoute->public_key);

        // Act
        $createResponse = $this->postJson($url, $payload);
        $updateResponse = $this->putJson(sprintf('%s/%d', $url, $mapText->id), $payload);

        // Assert
        $createResponse->assertUnprocessable();
        $createResponse->assertJsonPath('message', __('policy.add_map_text_limit_reached', ['limit' => 1]));
        $updateResponse->assertOk();
        $this->assertSame('Changed', $this->dungeonRoute->mapTexts()->sole()->text);
    }

    #[Test]
    public function polygonStore_givenPolygonLimitReached_refusesANewOneButStillUpdatesTheExistingOne(): void
    {
        // Arrange - the route holds exactly as many as the cap allows
        $polygon = Polygon::factory()->withPolyline()->create(['dungeon_route_id' => $this->dungeonRoute->id]);
        config(['keystoneguru.dungeon_route_limits.polygons' => 1]);
        $payload = [
            'floor_id'     => $polygon->floor_id,
            'fill_opacity' => 50,
            'polyline'     => [
                'color'          => '#00ff00',
                'color_animated' => null,
                'weight'         => 3,
                'vertices_json'  => '[{"lat":-100,"lng":100},{"lat":-120,"lng":120},{"lat":-120,"lng":100}]',
            ],
        ];
        $url = sprintf('/ajax/%s/polygon', $this->dungeonRoute->public_key);

        // Act
        $createResponse = $this->postJson($url, $payload);
        $updateResponse = $this->putJson(sprintf('%s/%d', $url, $polygon->id), $payload);

        // Assert
        $createResponse->assertUnprocessable();
        $createResponse->assertJsonPath('message', __('policy.add_polygon_limit_reached', ['limit' => 1]));
        $updateResponse->assertOk();
        $this->assertSame(50, $this->dungeonRoute->polygons()->sole()->fill_opacity);
    }

    #[Test]
    public function update_givenMapIconLimitReached_updatesTheExistingOne(): void
    {
        // Arrange - the route holds exactly as many as the cap allows
        $payload = [
            'floor_id'          => $this->dungeonRoute->dungeon->floors->firstOrFail()->id,
            'map_icon_type_id'  => MapIconType::query()->where('admin_only', false)->firstOrFail()->id,
            'lat'               => -100,
            'lng'               => 100,
            'comment'           => 'At the limit',
            'permanent_tooltip' => 0,
        ];
        $createResponse = $this->post(sprintf('/ajax/%s/mapicon', $this->dungeonRoute->public_key), $payload);
        $createResponse->assertCreated();
        config(['keystoneguru.dungeon_route_limits.map_icons' => 1]);
        $payload['comment'] = 'Edited at the limit';

        // Act
        $response = $this->withHeader('Accept', 'application/json')
            ->put(sprintf('/ajax/%s/mapicon/%d', $this->dungeonRoute->public_key, $createResponse->json('id')), $payload);

        // Assert
        $response->assertOk();
        $this->assertSame('Edited at the limit', MapIcon::query()->findOrFail((int)$createResponse->json('id'))->comment);
    }
}
