<?php

namespace Tests\Feature\Controller\Ajax;

use App;
use App\Models\CombatLog\CombatLogEventDataType;
use App\Models\CombatLog\CombatLogEventEventType;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\GameServerRegion;
use App\Models\GameVersion\GameVersion;
use App\Models\Mapping\MappingVersion;
use App\Models\User;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\CombatLogEvent\CombatLogEventServiceInterface;
use App\Service\CombatLogEvent\Dtos\CombatLogEventFilter;
use App\Service\CombatLogEvent\Dtos\CombatLogEventGridAggregationResult;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\RaiderIOApiService;
use App\Service\RaiderIO\RaiderIOApiServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use ArrayObject;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use Teapot\StatusCode;
use Tests\Feature\Controller\DungeonRouteTestBase;
use Tests\Fixtures\ServiceFixtures;
use Tests\Fixtures\Traits\CreatesCombatLogEvent;
use Tests\Fixtures\Traits\CreatesDungeon;

#[Group('Controller')]
#[Group('HeatmapController')]
final class AjaxHeatmapControllerTest extends DungeonRouteTestBase
{
    use CreatesCombatLogEvent;
    use CreatesDungeon;

    const EVENT_TYPE = CombatLogEventEventType::NpcDeath;
    const DATA_TYPE  = CombatLogEventDataType::PlayerPosition;

    /**
     * @throws Exception
     */
    #[Test]
    public function getData_givenSimpleFilter_shouldReturnData(): void
    {
        // Arrange
        $rowCountPerFloor = 10;
        $runCount         = 20;
        $dungeon          = Dungeon::firstWhere('key', DungeonKey::THE_STONEVAULT->value);
        self::assertNotNull($dungeon);
        $this->setUpTestForDungeon($dungeon, $rowCountPerFloor, $runCount);

        // Act
        $response = $this->get(route('ajax.heatmap.data', [
            'type'      => self::EVENT_TYPE->value,
            'dataType'  => self::DATA_TYPE->value,
            'dungeonId' => $dungeon->id,
        ]));

        // Assert
        $response->assertOk();

        $responseArr = json_decode($response->content(), true);

        $this->assertCount($dungeon->floors()->where('facade', false)->count(), $responseArr['data']);
        foreach ($responseArr['data'] as $floorRow) {
            $this->assertCount($rowCountPerFloor, $floorRow['lat_lngs']);
        }
        $this->assertEquals($runCount, $responseArr['run_count']);
        $this->assertEquals(self::DATA_TYPE, CombatLogEventDataType::from($responseArr['data_type']));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getData_givenDungeonWithFacade_shouldReturnData(): void
    {
        // Arrange
        $rowCountPerFloor = 10;
        $runCount         = 20;
        $dungeon          = Dungeon::firstWhere('key', DungeonKey::THE_NECROTIC_WAKE->value);
        self::assertNotNull($dungeon);
        $this->setUpTestForDungeon($dungeon, $rowCountPerFloor, $runCount, true);

        // Act
        $response = $this->get(route('ajax.heatmap.data', [
            'type'      => self::EVENT_TYPE->value,
            'dataType'  => self::DATA_TYPE->value,
            'dungeonId' => $dungeon->id,
        ]));

        // Assert
        $response->assertOk();

        $responseArr = json_decode($response->content(), true);

        // Just one floor!
        $this->assertCount(1, $responseArr['data']);
        $this->assertCount(
            $rowCountPerFloor * $dungeon->floors()->where('facade', false)->count(),
            $responseArr['data'][0]['lat_lngs'],
        );
        $this->assertEquals($runCount, $responseArr['run_count']);
        $this->assertEquals(self::DATA_TYPE, CombatLogEventDataType::from($responseArr['data_type']));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getData_givenTimerFractionFilterAndDungeonWithoutTimer_returnsBadRequest(): void
    {
        // Arrange
        $dungeon = $this->createDungeon(mappingVersionAttributes: ['timer_max_seconds' => 0]);

        $this->setUpTestForDungeon($dungeon, 10, 20);

        // Act
        $response = $this->get(route('ajax.heatmap.data', [
            'type'             => self::EVENT_TYPE->value,
            'dataType'         => self::DATA_TYPE->value,
            'dungeonId'        => $dungeon->id,
            'minTimerFraction' => 0.0,
            'maxTimerFraction' => 1.0,
        ]));

        // Assert
        $response->assertStatus(StatusCode::BAD_REQUEST);
        $this->assertSame(
            'Mapping version does not have a timer max seconds value',
            json_decode($response->content(), true)['message'],
        );
    }

    #[Test]
    public function getData_givenMissingDungeonId_returnsUnprocessableEntity(): void
    {
        // Arrange
        $combatLogEventService = $this->createMock(CombatLogEventServiceInterface::class);
        $combatLogEventService->expects($this->never())->method('getGridAggregation');
        app()->instance(CombatLogEventServiceInterface::class, $combatLogEventService);

        // Act
        $response = $this->getJson(route('ajax.heatmap.data', [
            'type'     => self::EVENT_TYPE->value,
            'dataType' => self::DATA_TYPE->value,
        ]));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors(['dungeonId']);
    }

    #[Test]
    #[DataProvider('getData_givenFilterValueWithQuerySeparators_returnsUnprocessableEntity_dataProvider')]
    public function getData_givenFilterValueWithQuerySeparators_returnsUnprocessableEntity(string $field, string $value): void
    {
        // Arrange
        $dungeon = Dungeon::firstWhere('key', DungeonKey::THE_STONEVAULT->value);
        self::assertNotNull($dungeon);
        $raiderIOApiService = $this->createMock(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->never())->method('getHeatmapData');
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        // Act
        $response = $this->getJson(route('ajax.heatmap.data', [
            'type'      => self::EVENT_TYPE->value,
            'dataType'  => self::DATA_TYPE->value,
            'dungeonId' => $dungeon->id,
            $field      => $value,
        ]));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([$field]);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function getData_givenFilterValueWithQuerySeparators_returnsUnprocessableEntity_dataProvider(): array
    {
        return [
            'excludeAffixIds'            => ['excludeAffixIds', '3&challengeModeId=1'],
            'excludeClassIds'            => ['excludeClassIds', '2&season=season-tww-1'],
            'excludeSpecIds'             => ['excludeSpecIds', '5=6'],
            'excludePlayerDeathSpecIds'  => ['excludePlayerDeathSpecIds', '7,8&type=player_death'],
            'excludePlayerDeathClassIds' => ['excludePlayerDeathClassIds', '1#'],
            'token'                      => ['token', 'abc&season=season-tww-1'],
        ];
    }

    #[Test]
    public function getData_givenWellFormedPassThroughFilters_passesThemToTheService(): void
    {
        // Arrange
        $dungeon = Dungeon::firstWhere('key', DungeonKey::THE_STONEVAULT->value);
        self::assertNotNull($dungeon);
        $token              = 'eyJtYXhUaW1lckZyYWN0aW9uIjo5OTl9+/_-==';
        $raiderIOApiService = $this->createMock(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getHeatmapData')
            ->with($this->callback(fn(HeatmapDataFilter $filter): bool => $filter->getExcludeAffixIds() === '3,4' &&
                $filter->getExcludeClassIds() === '2' &&
                $filter->getExcludeSpecIds() === '5,6' &&
                $filter->getExcludePlayerDeathSpecIds() === '7' &&
                $filter->getExcludePlayerDeathClassIds() === '8,9' &&
                $filter->getToken() === $token))
            ->willThrowException(new InvalidApiResponseException('Invalid response from Raider.IO API'));
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        // Act
        $response = $this->getJson(route('ajax.heatmap.data', [
            'type'                       => self::EVENT_TYPE->value,
            'dataType'                   => self::DATA_TYPE->value,
            'dungeonId'                  => $dungeon->id,
            'excludeAffixIds'            => '3,4',
            'excludeClassIds'            => '2',
            'excludeSpecIds'             => '5,6',
            'excludePlayerDeathSpecIds'  => '7',
            'excludePlayerDeathClassIds' => '8,9',
            'token'                      => $token,
        ]));

        // Assert
        $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
    }

    #[Test]
    public function getData_givenUserOnAnotherGameVersionForDungeonMappedInSeveral_passesThatGameVersionsMappingVersion(): void
    {
        // Arrange
        $dungeon               = $this->createDungeon();
        $classicMappingVersion = $this->createClassicMappingVersion($dungeon);
        $user                  = User::factory()->create(['game_version_id' => $classicMappingVersion->game_version_id]);
        $captured              = $this->captureHeatmapDataFilter();

        try {
            // Act
            $response = $this->actingAs($user)->getJson(route('ajax.heatmap.data', [
                'type'      => self::EVENT_TYPE->value,
                'dataType'  => self::DATA_TYPE->value,
                'dungeonId' => $dungeon->id,
            ]));

            // Assert
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $filter = $captured['filter'] ?? null;
            $this->assertNotNull($filter);
            $this->assertSame($classicMappingVersion->id, $filter->getMappingVersion()?->id);
        } finally {
            $user->delete();
        }
    }

    #[Test]
    public function getData_givenGuestCookieOnAnotherGameVersionForDungeonMappedInSeveral_passesThatGameVersionsMappingVersion(): void
    {
        // Arrange
        $dungeon               = $this->createDungeon();
        $classicMappingVersion = $this->createClassicMappingVersion($dungeon);
        $captured              = $this->captureHeatmapDataFilter();
        // A JSON request only carries cookies with credentials
        $this->withCredentials()->withUnencryptedCookie('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);
        $this->app['request']->cookies->set('game_version', GameVersion::GAME_VERSION_CLASSIC_ERA);
        Auth::logout();

        try {
            // Act
            $response = $this->getJson(route('ajax.heatmap.data', [
                'type'      => self::EVENT_TYPE->value,
                'dataType'  => self::DATA_TYPE->value,
                'dungeonId' => $dungeon->id,
            ]));

            // Assert
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            $filter = $captured['filter'] ?? null;
            $this->assertNotNull($filter);
            $this->assertSame($classicMappingVersion->id, $filter->getMappingVersion()?->id);
        } finally {
            unset($_COOKIE['game_version']);
        }
    }

    #[Test]
    public function getData_givenDungeonWithFacade_returnsEveryCellOnTheResponseGrid(): void
    {
        // Arrange
        $rowCountPerFloor = 10;
        $dungeon          = Dungeon::firstWhere('key', DungeonKey::THE_NECROTIC_WAKE->value);
        self::assertNotNull($dungeon);
        $this->setUpTestForDungeon($dungeon, $rowCountPerFloor, 20, true);

        // Act
        $response = $this->get(route('ajax.heatmap.data', [
            'type'      => self::EVENT_TYPE->value,
            'dataType'  => self::DATA_TYPE->value,
            'dungeonId' => $dungeon->id,
        ]));

        // Assert
        $response->assertOk();
        $this->assertSame(config('keystoneguru.heatmap.service.data.player.size_x'), $response->json('grid_size_x'));
        $this->assertSame(config('keystoneguru.heatmap.service.data.player.size_y'), $response->json('grid_size_y'));
        $floorData = $response->json('data.0');
        $this->assertSame(['floor_id', 'lat_lngs'], array_keys($floorData));
        $this->assertCount($rowCountPerFloor * $dungeon->floors()->where('facade', false)->count(), $floorData['lat_lngs']);
    }

    #[Test]
    public function getData_givenAnswerCachedForAnInternalUser_returnsNoUrlToAGuest(): void
    {
        // Arrange
        $dungeon = Dungeon::where('key', DungeonKey::THE_STONEVAULT->value)->firstOrFail();
        $this->useRaiderIOApi();
        Http::fake(['*' => Http::response(['gridsByFloor' => [], 'numRuns' => 7, 'maxSamplesInGrid' => 0])]);
        $url = route('ajax.heatmap.data', [
            'type'      => self::EVENT_TYPE->value,
            'dataType'  => self::DATA_TYPE->value,
            'dungeonId' => $dungeon->id,
        ]);

        // Act
        $adminResponse = $this->getJson($url);
        Auth::logout();
        $guestResponse = $this->getJson($url);

        // Assert
        Http::assertSentCount(1);
        $adminResponse->assertOk()->assertJsonPath('run_count', 7);
        $this->assertStringContainsString('challengeModeId=', (string)$adminResponse->json('url'));
        $guestResponse->assertOk()->assertJsonPath('run_count', 7)->assertJsonPath('url', null);
    }

    #[Test]
    public function getData_givenStalledRaiderIO_returnsAnErrorMessageWithinTheTimeout(): void
    {
        // Arrange
        $dungeon = Dungeon::where('key', DungeonKey::THE_STONEVAULT->value)->firstOrFail();
        $this->useRaiderIOApi();
        // The kernel completes the connection, and nothing ever answers the request
        $server = stream_socket_server('tcp://127.0.0.1:0');
        $this->assertNotFalse($server);
        config([
            'keystoneguru.heatmap.api.grid_url'        => sprintf('http://%s/grid', stream_socket_get_name($server, false)),
            'keystoneguru.heatmap.api.timeout_seconds' => 0.2,
        ]);

        try {
            // Act
            $start    = microtime(true);
            $response = $this->getJson(route('ajax.heatmap.data', [
                'type'      => self::EVENT_TYPE->value,
                'dataType'  => self::DATA_TYPE->value,
                'dungeonId' => $dungeon->id,
            ]));
            $durationSeconds = microtime(true) - $start;

            // Assert
            $response->assertStatus(StatusCode::INTERNAL_SERVER_ERROR);
            // The page parses the error as JSON and shows its own text for a message it does not know
            $this->assertSame('Unable to get a response from the Raider.IO API', $response->json('message'));
            $this->assertGreaterThanOrEqual(0.2, $durationSeconds);
            $this->assertLessThan(3.0, $durationSeconds);
        } finally {
            fclose($server);
        }
    }

    #[Test]
    #[DataProvider('arrayFilterParameterProvider')]
    public function getData_givenDungeonWithUnknownIdsInAFilter_returnsUnprocessableEntity(string $parameter): void
    {
        // Arrange
        $combatLogEventService = $this->createMock(CombatLogEventServiceInterface::class);
        $combatLogEventService->expects($this->never())->method('getGridAggregation');
        app()->instance(CombatLogEventServiceInterface::class, $combatLogEventService);
        $dungeon = Dungeon::where('key', DungeonKey::THE_STONEVAULT->value)->firstOrFail();

        // Act
        $response = $this->getJson(route('ajax.heatmap.data', [
            'type'      => CombatLogEventEventType::PlayerDeath->value,
            'dataType'  => self::DATA_TYPE->value,
            'dungeonId' => $dungeon->id,
            $parameter  => [99999999],
        ]));

        // Assert
        $response->assertUnprocessable();
        $response->assertJsonValidationErrors([sprintf('%s.0', $parameter)]);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function arrayFilterParameterProvider(): array
    {
        return [
            'includeAffixIds'            => ['includeAffixIds'],
            'includeClassIds'            => ['includeClassIds'],
            'includeSpecIds'             => ['includeSpecIds'],
            'includePlayerDeathClassIds' => ['includePlayerDeathClassIds'],
            'includePlayerDeathSpecIds'  => ['includePlayerDeathSpecIds'],
            'includePlayerSpellIds'      => ['includePlayerSpellIds'],
        ];
    }

    /**
     * @throws Exception
     */
    private function setUpTestForDungeon(Dungeon $dungeon, int $rowCountPerFloor, int $runCount, bool $useFacade = false): void
    {
        $combatLogEventFilter = new CombatLogEventFilter(
            App::make(SeasonServiceInterface::class),
            $dungeon,
            self::EVENT_TYPE,
            self::DATA_TYPE,
            GameServerRegion::getDefaultRegion(),
        );

        $coordinatesService = ServiceFixtures::getCoordinatesServiceMock($this);

        $combatLogEventService = ServiceFixtures::getCombatLogEventServiceMock(
            $this,
            ['getGridAggregation'],
            $coordinatesService,
        );

        $combatLogEventService->method('getGridAggregation')
            ->willReturn(
                new CombatLogEventGridAggregationResult(
                    $coordinatesService,
                    $combatLogEventFilter,
                    User::DEFAULT_MAP_FACADE_STYLE,
                    $this->createGridAggregationResult($dungeon, $rowCountPerFloor),
                    $runCount,
                )->setUseFacade($useFacade),
            );
        app()->bind(CombatLogEventServiceInterface::class, fn() => $combatLogEventService);
    }

    /**
     * The tests bind the OpenSearch stand-in and a cache that never stores anything.
     */
    private function useRaiderIOApi(): void
    {
        app()->bind(RaiderIOApiServiceInterface::class, RaiderIOApiService::class);
        app()->bind(CacheServiceInterface::class, CacheService::class);
    }

    private function createClassicMappingVersion(Dungeon $dungeon): MappingVersion
    {
        $mappingVersion = MappingVersion::create([
            'game_version_id'       => GameVersion::ALL[GameVersion::GAME_VERSION_CLASSIC_ERA],
            'dungeon_id'            => $dungeon->id,
            'version'               => 2,
            'enemy_forces_required' => 100,
            'timer_max_seconds'     => 1800,
            'facade_enabled'        => false,
            'mdt_changes_pending'   => false,
        ]);

        $dungeon->unsetRelation('mappingVersions');

        return $mappingVersion;
    }

    /**
     * @return ArrayObject<string, HeatmapDataFilter> Holds the filter the service received under 'filter'
     */
    private function captureHeatmapDataFilter(): ArrayObject
    {
        /** @var ArrayObject<string, HeatmapDataFilter> $captured */
        $captured           = new ArrayObject();
        $raiderIOApiService = $this->createMock(RaiderIOApiServiceInterface::class);
        $raiderIOApiService->expects($this->once())
            ->method('getHeatmapData')
            ->willReturnCallback(static function (HeatmapDataFilter $filter) use ($captured): never {
                $captured['filter'] = $filter;

                throw new InvalidApiResponseException('Invalid response from Raider.IO API');
            });
        app()->instance(RaiderIOApiServiceInterface::class, $raiderIOApiService);

        return $captured;
    }
}
