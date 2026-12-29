<?php

namespace Tests\Feature\Controller\Ajax;

use App\Models\Arrow;
use App\Models\Brushline;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteChange;
use App\Models\DungeonRoute\DungeonRouteEnemyRaidMarker;
use App\Models\Enemy;
use App\Models\Floor\Floor;
use App\Models\KillZone\KillZone;
use App\Models\Laratrust\Role;
use App\Models\MapIcon;
use App\Models\MapIconType;
use App\Models\Path;
use App\Models\Polyline;
use App\Models\RaidMarker;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Feature\Controller\DungeonRouteTestBase;
use Tests\Feature\Fixtures\PolylineFixtures;

/**
 * The route's own author saves each payload, so authorization passes and only validation can refuse it.
 */
#[Group('Controller')]
#[Group('Validation')]
final class AjaxDungeonRouteWriteValidationTest extends DungeonRouteTestBase
{
    private const int UNKNOWN_ID = 2_000_000_000;

    private User $owner;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = User::factory()->create();
        $this->owner->addRole(Role::ROLE_USER);

        $this->dungeonRoute->author_id = $this->owner->id;
        $this->dungeonRoute->save();

        $this->actingAs($this->owner);
    }

    #[\Override]
    protected function tearDown(): void
    {
        DungeonRouteChange::query()->where('dungeon_route_id', $this->dungeonRoute->id)->delete();
        $this->owner->delete();

        parent::tearDown();
    }

    #[Test]
    public function killZoneStore_givenAValidPayload_createsTheKillZone(): void
    {
        // Arrange
        $countBefore = $this->killZoneCount();

        // Act
        $response = $this->postJson($this->url('killzone'), $this->validKillZonePayload());

        // Assert
        $response->assertSuccessful();
        $this->assertSame($countBefore + 1, $this->killZoneCount());
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('killZoneStore_givenInvalidInput_dataProvider')]
    public function killZoneStore_givenInvalidInput_returnsValidationErrorAndCreatesNothing(array $overrides, string $expectedErrorKey): void
    {
        // Arrange
        $countBefore = $this->killZoneCount();

        // Act
        $response = $this->postJson($this->url('killzone'), array_replace($this->validKillZonePayload(), $overrides));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame($countBefore, $this->killZoneCount());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function killZoneStore_givenInvalidInput_dataProvider(): array
    {
        return [
            'unknown floor'       => [['floor_id' => self::UNKNOWN_ID], 'floor_id'],
            'color is not hex'    => [['color' => 'red'], 'color'],
            'enemies not a list'  => [['enemies' => 'all'], 'enemies'],
            'enemy is not an int' => [['enemies' => ['boss']], 'enemies.0'],
            'unknown spell'       => [['spells' => [self::UNKNOWN_ID]], 'spells.0'],
        ];
    }

    #[Test]
    public function killZoneStoreAll_givenAValidPayload_createsTheKillZone(): void
    {
        // Arrange
        $countBefore = $this->killZoneCount();

        // Act
        $response = $this->putJson($this->url('killzone/mass'), [
            'killzones' => [
                ['color' => '#00ff00', 'index' => 1, 'enemies' => []],
            ],
        ]);

        // Assert
        $response->assertSuccessful();
        $this->assertSame($countBefore + 1, $this->killZoneCount());
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('killZoneStoreAll_givenInvalidInput_dataProvider')]
    public function killZoneStoreAll_givenInvalidInput_returnsValidationErrorAndCreatesNothing(array $payload, string $expectedErrorKey): void
    {
        // Arrange
        $countBefore = $this->killZoneCount();

        // Act
        $response = $this->putJson($this->url('killzone/mass'), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame($countBefore, $this->killZoneCount());
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function killZoneStoreAll_givenInvalidInput_dataProvider(): array
    {
        return [
            'kill zones not a list' => [['killzones' => 'all'], 'killzones'],
            'color is missing'      => [['killzones' => [['index' => 1]]], 'killzones.0.color'],
            'color is not hex'      => [['killzones' => [['color' => 'green', 'index' => 1]]], 'killzones.0.color'],
            'index is not an int'   => [['killzones' => [['color' => '#00ff00', 'index' => 'first']]], 'killzones.0.index'],
            'enemy is not an int'   => [['killzones' => [['color' => '#00ff00', 'index' => 1, 'enemies' => ['boss']]]], 'killzones.0.enemies.0'],
        ];
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     */
    #[Test]
    #[DataProvider('polylineStore_givenAValidPayload_dataProvider')]
    public function polylineStore_givenAValidPayload_createsTheModel(string $endpoint, string $modelClass): void
    {
        // Arrange
        $countBefore = $this->countOnRoute($modelClass);

        // Act
        $response = $this->postJson($this->url($endpoint), $this->validPolylinePayload());

        // Assert
        $response->assertCreated();
        $this->assertSame($countBefore + 1, $this->countOnRoute($modelClass));
    }

    /**
     * @return array<string, array{string, class-string<Path|Brushline|Arrow>}>
     */
    public static function polylineStore_givenAValidPayload_dataProvider(): array
    {
        return [
            'path'      => ['path', Path::class],
            'brushline' => ['brushline', Brushline::class],
            'arrow'     => ['arrow', Arrow::class],
        ];
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     * @param array<string, mixed>               $overrides
     */
    #[Test]
    #[DataProvider('polylineStore_givenInvalidInput_dataProvider')]
    public function polylineStore_givenInvalidInput_returnsValidationErrorAndCreatesNothing(
        string $endpoint,
        string $modelClass,
        array  $overrides,
        string $expectedErrorKey,
    ): void {
        // Arrange
        $countBefore = $this->countOnRoute($modelClass);

        // Act
        $response = $this->postJson($this->url($endpoint), array_replace_recursive($this->validPolylinePayload(), $overrides));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame($countBefore, $this->countOnRoute($modelClass));
    }

    /**
     * @return array<string, array{string, class-string<Path|Brushline|Arrow>, array<string, mixed>, string}>
     */
    public static function polylineStore_givenInvalidInput_dataProvider(): array
    {
        $threeVertices = json_encode(array_fill(0, 3, ['lat' => -100, 'lng' => 100]), JSON_THROW_ON_ERROR);

        $cases = [];
        foreach (self::polylineStore_givenAValidPayload_dataProvider() as $name => [$endpoint, $modelClass]) {
            $cases[sprintf('%s: floor is missing', $name)]          = [$endpoint, $modelClass, ['floor_id' => null], 'floor_id'];
            $cases[sprintf('%s: unknown floor', $name)]             = [$endpoint, $modelClass, ['floor_id' => self::UNKNOWN_ID], 'floor_id'];
            $cases[sprintf('%s: polyline not a map', $name)]        = [$endpoint, $modelClass, ['polyline' => 'line'], 'polyline'];
            $cases[sprintf('%s: animated color is not hex', $name)] = [$endpoint, $modelClass, ['polyline' => ['color_animated' => 'pink']], 'polyline.color_animated'];
            $cases[sprintf('%s: weight is not an int', $name)]      = [$endpoint, $modelClass, ['polyline' => ['weight' => 'heavy']], 'polyline.weight'];
            $cases[sprintf('%s: vertices are not json', $name)]     = [$endpoint, $modelClass, ['polyline' => ['vertices_json' => '[{lat:']], 'polyline.vertices_json'];
            $cases[sprintf('%s: weight below 1', $name)]            = [$endpoint, $modelClass, ['polyline' => ['weight' => -1]], 'polyline.weight'];
            $cases[sprintf('%s: weight above 5', $name)]            = [$endpoint, $modelClass, ['polyline' => ['weight' => 6]], 'polyline.weight'];
            $cases[sprintf('%s: vertices not a string', $name)]     = [$endpoint, $modelClass, ['polyline' => ['vertices_json' => [['lat' => 1, 'lng' => 2]]]], 'polyline.vertices_json'];
            $cases[sprintf('%s: a vertex without lng', $name)]      = [$endpoint, $modelClass, ['polyline' => ['vertices_json' => '[{"lat":1,"lng":1},{"lat":2}]']], 'polyline.vertices_json'];
        }

        $cases['path: obelisk id is not an int'] = ['path', Path::class, ['linked_awakened_obelisk_id' => 'obelisk'], 'linked_awakened_obelisk_id'];
        $cases['arrow: more than two vertices']  = ['arrow', Arrow::class, ['polyline' => ['vertices_json' => $threeVertices]], 'polyline.vertices_json'];

        return $cases;
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     * @param array<string, mixed>               $overrides
     */
    #[Test]
    #[DataProvider('polylineStore_givenInvalidInput_dataProvider')]
    public function polylineUpdate_givenInvalidInput_returnsValidationErrorAndKeepsThePolyline(
        string $endpoint,
        string $modelClass,
        array  $overrides,
        string $expectedErrorKey,
    ): void {
        // Arrange
        $payload = $this->validPolylinePayload();
        $line    = $this->createLine($endpoint, $modelClass, $payload);

        // Act
        $response = $this->putJson($this->url(sprintf('%s/%d', $endpoint, $line->id)), array_replace_recursive($payload, $overrides));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $polyline = Polyline::query()->whereKey($line->polyline_id)->firstOrFail();
        $this->assertSame($payload['polyline']['weight'], $polyline->weight);
        $this->assertSame($payload['polyline']['vertices_json'], $polyline->vertices_json);
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     */
    #[Test]
    #[DataProvider('polylineStore_givenAValidPayload_dataProvider')]
    public function polylineStore_givenAFloorIdThatIsNoWholeNumber_returnsValidationErrorAndCreatesNothing(string $endpoint, string $modelClass): void
    {
        // Arrange
        $countBefore         = $this->countOnRoute($modelClass);
        $payload             = $this->validPolylinePayload();
        $payload['floor_id'] = sprintf('%dabc', $payload['floor_id']);

        // Act
        $response = $this->postJson($this->url($endpoint), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertOnlyJsonValidationErrors(['floor_id']);
        $this->assertSame($countBefore, $this->countOnRoute($modelClass));
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     */
    #[Test]
    #[DataProvider('polylineStore_givenAValidPayload_dataProvider')]
    public function polylineStore_givenNoVertices_returnsValidationErrorAndCreatesNothing(string $endpoint, string $modelClass): void
    {
        // Arrange
        $countBefore = $this->countOnRoute($modelClass);
        $payload     = $this->validPolylinePayload();
        unset($payload['polyline']['vertices_json']);

        // Act
        $response = $this->postJson($this->url($endpoint), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['polyline.vertices_json']);
        $this->assertSame($countBefore, $this->countOnRoute($modelClass));
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     */
    #[Test]
    #[DataProvider('polylineStore_givenAWeight_dataProvider')]
    public function polylineStore_givenAWeight_storesTheExpectedWeight(
        string  $endpoint,
        string  $modelClass,
        ?string $weight,
        int     $expectedWeight,
    ): void {
        // Arrange
        $payload                       = $this->validPolylinePayload();
        $payload['polyline']['weight'] = $weight;

        // Act
        $line = $this->createLine($endpoint, $modelClass, $payload);

        // Assert
        $this->assertSame($expectedWeight, $line->polyline?->weight);
    }

    /**
     * @return array<string, array{string, class-string<Path|Brushline|Arrow>, string|null, int}>
     */
    public static function polylineStore_givenAWeight_dataProvider(): array
    {
        $cases = [];
        foreach (self::polylineStore_givenAValidPayload_dataProvider() as $name => [$endpoint, $modelClass]) {
            $cases[sprintf('%s: 0', $name)]    = [$endpoint, $modelClass, '0', 1];
            $cases[sprintf('%s: 1', $name)]    = [$endpoint, $modelClass, '1', 1];
            $cases[sprintf('%s: 5', $name)]    = [$endpoint, $modelClass, '5', 5];
            $cases[sprintf('%s: none', $name)] = [$endpoint, $modelClass, null, 3];
        }

        return $cases;
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     */
    #[Test]
    #[DataProvider('polylineStore_givenAValidPayload_dataProvider')]
    public function polylineUpdate_givenTheWeightTheLineAlreadyHas_updatesTheLine(string $endpoint, string $modelClass): void
    {
        // Arrange
        $payload = $this->validPolylinePayload();
        $line    = $this->createLine($endpoint, $modelClass, $payload);
        $line->polyline?->update(['weight' => 8]);
        $payload['polyline'] = array_merge($payload['polyline'], ['color' => '#123456', 'weight' => 8]);

        // Act
        $response = $this->putJson($this->url(sprintf('%s/%d', $endpoint, $line->id)), $payload);

        // Assert
        $response->assertSuccessful();
        $this->assertSame('#123456', $line->polyline?->refresh()->color);
        $this->assertSame(8, $line->polyline->weight);
    }

    #[Test]
    public function mapIconStore_givenAValidPayload_createsTheMapIcon(): void
    {
        // Arrange
        $countBefore = $this->countOnRoute(MapIcon::class);

        // Act
        $response = $this->postJson($this->url('mapicon'), $this->validMapIconPayload());

        // Assert
        $response->assertSuccessful();
        $this->assertSame($countBefore + 1, $this->countOnRoute(MapIcon::class));
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('mapIconStore_givenInvalidInput_dataProvider')]
    public function mapIconStore_givenInvalidInput_returnsValidationErrorAndCreatesNothing(array $overrides, string $expectedErrorKey): void
    {
        // Arrange
        $countBefore = $this->countOnRoute(MapIcon::class);

        // Act
        $response = $this->postJson($this->url('mapicon'), array_replace($this->validMapIconPayload(), $overrides));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame($countBefore, $this->countOnRoute(MapIcon::class));
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function mapIconStore_givenInvalidInput_dataProvider(): array
    {
        return [
            'unknown mapping version' => [['mapping_version_id' => self::UNKNOWN_ID], 'mapping_version_id'],
            'floor is missing'        => [['floor_id' => null], 'floor_id'],
            'unknown floor'           => [['floor_id' => self::UNKNOWN_ID], 'floor_id'],
            'unknown route'           => [['dungeon_route_id' => self::UNKNOWN_ID], 'dungeon_route_id'],
            'unknown team'            => [['team_id' => self::UNKNOWN_ID], 'team_id'],
            'unknown map icon type'   => [['map_icon_type_id' => self::UNKNOWN_ID], 'map_icon_type_id'],
        ];
    }

    #[Test]
    public function mapIconStore_givenAnAdminOnlyMapIconType_returnsValidationErrorAndCreatesNothing(): void
    {
        // Arrange
        $countBefore = $this->countOnRoute(MapIcon::class);
        /** @var MapIconType $adminOnlyMapIconType */
        $adminOnlyMapIconType = MapIconType::query()->where('admin_only', true)->firstOrFail();

        // Act
        $response = $this->postJson($this->url('mapicon'), array_replace($this->validMapIconPayload(), [
            'map_icon_type_id' => $adminOnlyMapIconType->id,
        ]));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['map_icon_type_id']);
        $this->assertSame($countBefore, $this->countOnRoute(MapIcon::class));
    }

    #[Test]
    public function dungeonRouteStore_givenAValidTitle_renamesTheRoute(): void
    {
        // Arrange
        $title = 'Renamed by its author';

        // Act
        $response = $this->patchJson($this->url(''), ['dungeon_route_title' => $title]);

        // Assert
        $response->assertSuccessful();
        $this->assertSame($title, $this->dungeonRoute->refresh()->title);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    #[Test]
    #[DataProvider('dungeonRouteStore_givenInvalidInput_dataProvider')]
    public function dungeonRouteStore_givenInvalidInput_returnsValidationErrorAndKeepsTheRoute(array $overrides, string $expectedErrorKey): void
    {
        // Arrange
        $titleBefore = $this->dungeonRoute->title;

        // Act
        $response = $this->patchJson($this->url(''), array_replace(['dungeon_route_title' => 'Renamed by its author'], $overrides));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$expectedErrorKey]);
        $this->assertSame($titleBefore, $this->dungeonRoute->refresh()->title);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function dungeonRouteStore_givenInvalidInput_dataProvider(): array
    {
        return [
            'title too long'                  => [['dungeon_route_title' => str_repeat('a', DungeonRoute::TITLE_MAX_LENGTH + 1)], 'dungeon_route_title'],
            'description too long'            => [['dungeon_route_description' => str_repeat('a', 1001)], 'dungeon_route_description'],
            'vanity key without the benefit'  => [['dungeon_route_vanity_key' => 'my-route'], 'dungeon_route_vanity_key'],
            'sandbox is not an int'           => [['dungeon_route_sandbox' => 'yes'], 'dungeon_route_sandbox'],
            'team the author is not in'       => [['team_id' => self::UNKNOWN_ID], 'team_id'],
            'unknown faction'                 => [['faction_id' => self::UNKNOWN_ID], 'faction_id'],
            'seasonal index not a list'       => [['seasonal_index' => 'first'], 'seasonal_index'],
            'seasonal index is not numeric'   => [['seasonal_index' => ['first']], 'seasonal_index.0'],
            'race is not numeric'             => [['race' => ['orc']], 'race.0'],
            'affixes not a list'              => [['route_select_affixes' => 'tyrannical'], 'route_select_affixes'],
            'attribute is not numeric'        => [['attributes' => ['many']], 'attributes.0'],
            'unlisted is not an int'          => [['unlisted' => 'yes'], 'unlisted'],
            'unknown difficulty'              => [['dungeon_difficulty' => 'impossible'], 'dungeon_difficulty'],
            'dungeon start is not an integer' => [['dungeon_start_id' => 'entrance'], 'dungeon_start_id'],
            'pull gradient too long'          => [['pull_gradient' => str_repeat('a', 2001)], 'pull_gradient'],
        ];
    }

    #[Test]
    public function setRaidMarker_givenAKnownRaidMarker_replacesTheMarker(): void
    {
        // Arrange
        $enemy = $this->enemyWithSkullMarker();

        // Act
        $response = $this->postJson($this->url(sprintf('raidmarker/%d', $enemy->id)), ['raid_marker_key' => RaidMarker::RAID_MARKER_MOON]);

        // Assert
        $response->assertOk();
        $this->assertSame([RaidMarker::ALL[RaidMarker::RAID_MARKER_MOON]], $this->raidMarkerIdsOf($enemy));
    }

    /**
     * @param array<string, mixed> $payload
     */
    #[Test]
    #[DataProvider('setRaidMarker_givenInvalidInput_dataProvider')]
    public function setRaidMarker_givenInvalidInput_returnsValidationErrorAndKeepsTheMarker(array $payload): void
    {
        // Arrange
        $enemy = $this->enemyWithSkullMarker();

        // Act
        $response = $this->postJson($this->url(sprintf('raidmarker/%d', $enemy->id)), $payload);

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['raid_marker_key']);
        $this->assertSame([RaidMarker::ALL[RaidMarker::RAID_MARKER_SKULL]], $this->raidMarkerIdsOf($enemy));
    }

    /**
     * @return array<string, array{array<string, mixed>}>
     */
    public static function setRaidMarker_givenInvalidInput_dataProvider(): array
    {
        return [
            'raid marker is not a string' => [['raid_marker_key' => ['skull']]],
            'unknown raid marker'         => [['raid_marker_key' => 'banana']],
        ];
    }

    private function enemyWithSkullMarker(): Enemy
    {
        /** @var Enemy $enemy */
        $enemy = Enemy::query()->where('mapping_version_id', $this->dungeonRoute->mapping_version_id)->orderBy('id')->firstOrFail();

        DungeonRouteEnemyRaidMarker::create([
            'dungeon_route_id' => $this->dungeonRoute->id,
            'raid_marker_id'   => RaidMarker::ALL[RaidMarker::RAID_MARKER_SKULL],
            'npc_id'           => $enemy->getMdtNpcId(),
            'mdt_id'           => $enemy->mdt_id,
            'enemy_id'         => $enemy->id,
        ]);

        return $enemy;
    }

    /**
     * @return array<int, int>
     */
    private function raidMarkerIdsOf(Enemy $enemy): array
    {
        return DungeonRouteEnemyRaidMarker::query()
            ->where('dungeon_route_id', $this->dungeonRoute->id)
            ->where('enemy_id', $enemy->id)
            ->pluck('raid_marker_id')
            ->all();
    }

    private function url(string $endpoint): string
    {
        return rtrim(sprintf('/ajax/%s/%s', $this->dungeonRoute->public_key, $endpoint), '/');
    }

    private function killZoneCount(): int
    {
        return KillZone::query()->where('dungeon_route_id', $this->dungeonRoute->id)->count();
    }

    /**
     * @param class-string<Path|Brushline|Arrow|MapIcon> $modelClass
     */
    private function countOnRoute(string $modelClass): int
    {
        return $modelClass::query()->where('dungeon_route_id', $this->dungeonRoute->id)->count();
    }

    /**
     * @param class-string<Path|Brushline|Arrow> $modelClass
     * @param array<string, mixed>               $payload
     */
    private function createLine(string $endpoint, string $modelClass, array $payload): Path|Brushline|Arrow
    {
        $response = $this->postJson($this->url($endpoint), $payload)->assertCreated();

        return $modelClass::query()->whereKey($response->json('id'))->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function validKillZonePayload(): array
    {
        return [
            'color'   => '#ff0000',
            'index'   => 1,
            'enemies' => [],
            'spells'  => [],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validPolylinePayload(): array
    {
        $floor = $this->nonFacadeFloor();

        return [
            'floor_id' => $floor->id,
            'polyline' => PolylineFixtures::createPolyline($floor),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validMapIconPayload(): array
    {
        /** @var MapIconType $mapIconType */
        $mapIconType = MapIconType::query()->where('admin_only', false)->firstOrFail();

        return [
            'mapping_version_id'         => null,
            'floor_id'                   => $this->nonFacadeFloor()->id,
            'team_id'                    => null,
            'map_icon_type_id'           => $mapIconType->id,
            'linked_awakened_obelisk_id' => null,
            'lat'                        => -100,
            'lng'                        => 100,
            'comment'                    => 'A comment',
            'permanent_tooltip'          => 0,
            'seasonal_index'             => null,
        ];
    }

    private function nonFacadeFloor(): Floor
    {
        /** @var Floor $floor */
        $floor = $this->dungeonRoute->dungeon->floors()->where('facade', false)->firstOrFail();

        return $floor;
    }
}
