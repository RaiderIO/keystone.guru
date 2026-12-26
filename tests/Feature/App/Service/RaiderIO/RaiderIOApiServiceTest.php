<?php

namespace Tests\Feature\App\Service\RaiderIO;

use App\Models\CombatLog\CombatLogEventDataType;
use App\Models\CombatLog\CombatLogEventEventType;
use App\Models\Dungeon;
use App\Models\DungeonKey;
use App\Models\Expansion;
use App\Models\Faction;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\User;
use App\Models\UserCharacter;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\RaiderIO\Dtos\CharacterScore;
use App\Service\RaiderIO\Dtos\CharacterTimedRun;
use App\Service\RaiderIO\Dtos\CombatLogSegmentsResponse;
use App\Service\RaiderIO\Dtos\HeatmapDataFilter;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\Logging\RaiderIOApiServiceLoggingInterface;
use App\Service\RaiderIO\RaiderIOApiService;
use App\Service\RaiderIO\RaiderIOHeatmapGridServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http as HttpClient;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\AllowMockObjectsWithoutExpectations;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\MockObject\Stub;
use RuntimeException;
use Teapot\StatusCode\Http;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('RaiderIO')]
#[Group('RaiderIOApiService')]
#[AllowMockObjectsWithoutExpectations]
final class RaiderIOApiServiceTest extends PublicTestCase
{
    private const int RUN_ID            = 37830910;
    private const string ACCESS_KEY     = 'test-access-key';
    private const int CHALLENGE_MODE_ID = 501;
    private const string HEATMAP_TOKEN  = 'eyJtYXhUaW1lckZyYWN0aW9uIjo5OTl9';
    private const string GRID_URL       = 'https://raider.test/heatmaps/grid';

    private Stub&RaiderIOApiServiceLoggingInterface $log;

    /**
     * @throws Exception
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        config(['keystoneguru.raiderio.api_key' => self::ACCESS_KEY]);

        $this->log = $this->createStubPublic(RaiderIOApiServiceLoggingInterface::class);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenValidResponse_buildsQueryUrlAndParsesSegments(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode([
                'sourceUserId' => 1348248,
                'segments'     => [
                    ['id' => 1, 'type' => 'trash', 'downloadUrl' => 'https://s3/01_trash.txt.gz'],
                    ['id' => 2, 'type' => 'boss', 'downloadUrl' => 'https://s3/02_boss.txt.gz'],
                ],
            ], JSON_THROW_ON_ERROR);
        });

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertNotNull($capturedUrl);
        $this->assertStringContainsString('season=season-mn-1', $capturedUrl);
        $this->assertStringContainsString(sprintf('keystone_run_id=%d', self::RUN_ID), $capturedUrl);
        $this->assertStringContainsString(sprintf('access_key=%s', self::ACCESS_KEY), $capturedUrl);

        $this->assertNull($result->unavailableReason);
        $this->assertInstanceOf(CombatLogSegmentsResponse::class, $result->response);
        $this->assertSame(1348248, $result->response->sourceUserId);
        $this->assertCount(2, $result->getSegments());
        $this->assertSame(1, $result->getSegments()[0]->id);
        $this->assertSame('trash', $result->getSegments()[0]->type);
        $this->assertSame('https://s3/01_trash.txt.gz', $result->getSegments()[0]->downloadUrl);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenSeasonSlug_requestsThatSeasonInsteadOfTheSeasonsOwn(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['sourceUserId' => 1, 'segments' => []], JSON_THROW_ON_ERROR);
        });

        // Act
        $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID, 'season-mn-2-ptr');

        // Assert
        parse_str((string)parse_url((string)$capturedUrl, PHP_URL_QUERY), $query);
        $this->assertSame('season-mn-2-ptr', $query['season']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenInvalidResponse_returnsUpstreamError(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): string => 'not json');

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunInvalidResponse'));
        $this->assertSame(0, $events->count('getCombatLogSegmentsForRunNotYetAvailable'));
        $this->assertNull($result->response);
        $this->assertSame(CombatLogSegmentsUnavailableReason::UpstreamError, $result->unavailableReason);
    }

    /**
     * Guards #3918: a run's segments simply not having been uploaded to Raider.IO yet (the API
     * returns a 404 with this specific shape) is an expected, recurring state - it must be logged
     * distinctly from a genuinely malformed response instead of paging Sentry as an error.
     *
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenSegmentsNotYetAvailable_logsDistinctlyFromInvalidResponse(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): string => json_encode([
            'statusCode' => Http::NOT_FOUND,
            'error'      => 'Not Found',
            'message'    => 'No combat log segments found for this run',
        ], JSON_THROW_ON_ERROR));

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunNotYetAvailable'));
        $this->assertSame(0, $events->count('getCombatLogSegmentsForRunInvalidResponse'));
        $this->assertSame(CombatLogSegmentsUnavailableReason::NotUploadedYet, $result->unavailableReason);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenSegmentsNotYetAvailable_logsTheUrlWithoutTheAccessKey(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): string => json_encode([
            'statusCode' => Http::NOT_FOUND,
            'error'      => 'Not Found',
            'message'    => 'No combat log segments found for this run',
        ], JSON_THROW_ON_ERROR));

        // Act
        $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunNotYetAvailable'));
        $loggedUrl = $events->context('getCombatLogSegmentsForRunNotYetAvailable')['url'];
        $this->assertIsString($loggedUrl);
        $this->assertStringNotContainsString(self::ACCESS_KEY, $loggedUrl);
        $this->assertStringContainsString(sprintf('keystone_run_id=%d', self::RUN_ID), $loggedUrl);
        $this->assertStringContainsString('access_key=[Filtered]', $loggedUrl);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenInvalidResponse_logsTheUrlWithoutTheAccessKey(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): string => 'not json');

        // Act
        $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunInvalidResponse'));
        $loggedUrl = $events->context('getCombatLogSegmentsForRunInvalidResponse')['url'];
        $this->assertIsString($loggedUrl);
        $this->assertStringNotContainsString(self::ACCESS_KEY, $loggedUrl);
        $this->assertStringContainsString('access_key=[Filtered]', $loggedUrl);
    }

    /**
     * Guards #3918: the upstream API is hapi-style, so a genuine route-not-found (wrong path,
     * unrecognized season) yields the same status code with a generic message - that is a broken
     * integration and must still be logged at error level rather than swallowed as "not yet
     * uploaded".
     *
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenGenericNotFoundResponse_logsAsInvalidResponse(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): string => json_encode([
            'statusCode' => Http::NOT_FOUND,
            'error'      => 'Not Found',
            'message'    => 'Not Found',
        ], JSON_THROW_ON_ERROR));

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunInvalidResponse'));
        $this->assertSame(0, $events->count('getCombatLogSegmentsForRunNotYetAvailable'));
        $this->assertSame(CombatLogSegmentsUnavailableReason::UpstreamError, $result->unavailableReason);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenNoHttpResponse_throwsRuntimeException(): void
    {
        // Arrange
        $service = $this->makeService(fn(): array => [
            'body'         => false,
            'httpCode'     => 0,
            'errorNumber'  => CURLE_OPERATION_TIMEDOUT,
            'errorMessage' => 'Operation timed out',
        ]);

        // Assert
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessageMatches('/curl error 28/');

        // Act
        $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenNoLoggedRun404_returnsNotUploadedYet(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): array => [
            'body' => json_encode([
                'statusCode' => Http::NOT_FOUND,
                'error'      => 'Not Found',
                'message'    => 'No logged run found for this keystone run',
            ], JSON_THROW_ON_ERROR),
            'httpCode' => Http::NOT_FOUND,
        ]);

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunNotYetAvailable'));
        $this->assertSame(CombatLogSegmentsUnavailableReason::NotUploadedYet, $result->unavailableReason);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenHapiRouteNotFound_returnsUpstreamError(): void
    {
        // Arrange
        $service = $this->makeService(fn(): array => [
            'body' => json_encode([
                'statusCode' => Http::NOT_FOUND,
                'error'      => 'Not Found',
                'message'    => 'Not Found',
            ], JSON_THROW_ON_ERROR),
            'httpCode' => Http::NOT_FOUND,
        ]);

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(CombatLogSegmentsUnavailableReason::UpstreamError, $result->unavailableReason);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_given500HtmlBody_returnsUpstreamError(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): array => [
            'body'     => '<html><body><h1>500 Internal Server Error</h1></body></html>',
            'httpCode' => Http::INTERNAL_SERVER_ERROR,
        ]);

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(CombatLogSegmentsUnavailableReason::UpstreamError, $result->unavailableReason);
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunInvalidResponse'));
        $this->assertSame(Http::INTERNAL_SERVER_ERROR, $events->context('getCombatLogSegmentsForRunInvalidResponse')['httpCode']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_given403_returnsAccessDenied(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): array => [
            'body' => json_encode([
                'statusCode' => Http::FORBIDDEN,
                'error'      => 'Forbidden',
                'message'    => 'Application does not have the combat_log_download feature',
            ], JSON_THROW_ON_ERROR),
            'httpCode' => Http::FORBIDDEN,
        ]);

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunAccessDenied'));
        $this->assertSame(CombatLogSegmentsUnavailableReason::AccessDenied, $result->unavailableReason);
    }

    /**
     * Raider.IO filters out the segments it flagged as errored, so a source whose segments all errored
     * answers 200 with an empty list.
     *
     * @throws Exception
     */
    #[Test]
    public function getCombatLogSegmentsForRun_givenAllErrorSegments_returnsEmptySegments(): void
    {
        // Arrange
        $events  = LoggingFixtures::recordEvents($this->log);
        $service = $this->makeService(fn(): string => json_encode([
            'sourceUserId' => 1348248,
            'segments'     => [],
        ], JSON_THROW_ON_ERROR));

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), self::RUN_ID);

        // Assert
        $this->assertSame(1, $events->count('getCombatLogSegmentsForRunEmptySegments'));
        $this->assertNull($result->response);
        $this->assertSame(CombatLogSegmentsUnavailableReason::EmptySegments, $result->unavailableReason);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenBandedFilter_boundsMythicLevelOnBothSides(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => ['value' => 1231], 'matches' => []], JSON_THROW_ON_ERROR);
        });

        // Act
        $result = $service->searchAdvancedRuns($this->makeSearchFilter(2, 6));

        // Assert
        $decodedUrl = urldecode((string)$capturedUrl);
        $this->assertStringContainsString('mythicLevel[0][gte]=2', $decodedUrl);
        $this->assertStringContainsString('mythicLevel[0][lte]=6', $decodedUrl);
        $this->assertSame(1231, $result->total);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenOpenEndedFilter_omitsUpperBound(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => ['value' => 542], 'matches' => []], JSON_THROW_ON_ERROR);
        });

        // Act
        $service->searchAdvancedRuns($this->makeSearchFilter(22, null));

        // Assert
        $decodedUrl = urldecode((string)$capturedUrl);
        $this->assertStringContainsString('mythicLevel[0][gte]=22', $decodedUrl);
        $this->assertStringNotContainsString('mythicLevel[0][lte]', $decodedUrl);
    }

    /**
     * The upstream API returns `"total": {"value": n}` for a non-empty result set, but a plain
     * scalar `"total": 0` when nothing matches. Reading only the object shape reports "unknown"
     * for an empty band, which is the one answer the top band probe has to be able to trust.
     *
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenEmptyResultSet_readsScalarTotalAsZero(): void
    {
        // Arrange
        $service = $this->makeService(fn(): string => json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR));

        // Act
        $result = $service->searchAdvancedRuns($this->makeSearchFilter(26, 26));

        // Assert
        $this->assertSame(0, $result->total);
        $this->assertEmpty($result->runs);
    }

    /**
     * Sorting on anything stable hands every repeated poll of the same filter the exact same page,
     * by which time every run on it has already been parsed.
     *
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenAnyFilter_sortsByRecency(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR);
        });

        // Act
        $service->searchAdvancedRuns($this->makeSearchFilter(2, 6));

        // Assert
        $this->assertStringContainsString('sort[completedAt]=desc', urldecode((string)$capturedUrl));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenNoSeasonSlug_searchesTheSeasonsOwnSlug(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR);
        });

        // Act
        $service->searchAdvancedRuns($this->makeSearchFilter(2, 6));

        // Assert
        parse_str((string)parse_url((string)$capturedUrl, PHP_URL_QUERY), $query);
        $this->assertSame('season-mn-1', $query['season'][0]['eq']);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenSeasonSlug_searchesThatSeasonInsteadOfTheSeasonsOwn(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR);
        });

        // Act
        $service->searchAdvancedRuns($this->makeSearchFilter(2, 6, null, 'season-mn-2-ptr'));

        // Assert
        parse_str((string)parse_url((string)$capturedUrl, PHP_URL_QUERY), $query);
        $this->assertSame('season-mn-2-ptr', $query['season'][0]['eq']);
    }

    /**
     * Raider.IO numbers the Alliance 0, and array_filter() on the query parameters is the obvious
     * place for a zero to silently disappear.
     *
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenAllianceFaction_filtersOnRaiderIOFactionZero(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR);
        });

        $alliance = Faction::query()->where('key', Faction::FACTION_ALLIANCE)->firstOrFail();

        // Act
        $service->searchAdvancedRuns($this->makeSearchFilter(2, 6, $alliance));

        // Assert
        $this->assertStringContainsString('faction[0][eq]=0', urldecode((string)$capturedUrl));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenHordeFaction_filtersOnRaiderIOFactionOne(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR);
        });

        $horde = Faction::query()->where('key', Faction::FACTION_HORDE)->firstOrFail();

        // Act
        $service->searchAdvancedRuns($this->makeSearchFilter(2, 6, $horde));

        // Assert
        $this->assertStringContainsString('faction[0][eq]=1', urldecode((string)$capturedUrl));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenNoFaction_omitsTheFactionFilter(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR);
        });

        // Act
        $service->searchAdvancedRuns($this->makeSearchFilter(2, 6));

        // Assert
        $this->assertStringNotContainsString('faction[0][eq]', urldecode((string)$capturedUrl));
    }

    /**
     * A cross faction group carries no faction at all, which must survive as null rather than
     * collapse into the Alliance's 0.
     *
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenCrossFactionRun_readsItsFactionAsNull(): void
    {
        // Arrange
        $service = $this->makeService(fn(): string => json_encode([
            'total'   => ['value' => 2],
            'matches' => [
                ['data' => $this->makeRunData(1, faction: 0)],
                ['data' => $this->makeRunData(2, faction: null)],
            ],
        ], JSON_THROW_ON_ERROR));

        // Act
        $result = $service->searchAdvancedRuns($this->makeSearchFilter(2, 6));

        // Assert
        $this->assertSame(0, $result->runs[0]->faction);
        $this->assertNull($result->runs[1]->faction);
    }

    /**
     * Cloudflare occasionally answers with a transient gateway-timeout HTML page instead of JSON -
     * a retry a moment later succeeds, so it must not surface as a failure to the caller.
     *
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenTransientInvalidResponseThenValidResponse_retriesAndSucceeds(): void
    {
        // Arrange
        Sleep::fake();

        $attempt = 0;
        $service = $this->makeService(function () use (&$attempt): string {
            $attempt++;

            if ($attempt === 1) {
                return '<html>504 Gateway Timeout</html>';
            }

            return json_encode(['total' => 0, 'matches' => []], JSON_THROW_ON_ERROR);
        });

        $events = LoggingFixtures::recordEvents($this->log);

        // Act
        $result = $service->searchAdvancedRuns($this->makeSearchFilter(2, 6));

        // Assert
        $this->assertSame(0, $events->count('searchAdvancedRunsInvalidResponse'));
        $this->assertSame(2, $attempt);
        $this->assertSame(0, $result->total);
    }

    /**
     * A gateway timeout that outlasts every retry is a real failure - the null total tells the
     * caller so, and it is only logged once the retries are exhausted.
     *
     * @throws Exception
     */
    #[Test]
    public function searchAdvancedRuns_givenPersistentInvalidResponse_exhaustsRetriesAndLogsOnce(): void
    {
        // Arrange
        Sleep::fake();

        $attempts = 0;
        $service  = $this->makeService(function () use (&$attempts): string {
            $attempts++;

            return '<html>504 Gateway Timeout</html>';
        });

        $events = LoggingFixtures::recordEvents($this->log);

        // Act
        $result = $service->searchAdvancedRuns($this->makeSearchFilter(2, 6));

        // Assert
        $this->assertSame(1, $events->count('searchAdvancedRunsInvalidResponse'));
        $this->assertSame(3, $attempts);
        $this->assertNull($result->total);
        $this->assertEmpty($result->runs);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getHeatmapData_givenDungeonWithoutSeason_resolvesTheSeasonAndRequestsTheDungeonGrid(): void
    {
        // Arrange
        config(['keystoneguru.heatmap.api.grid_url' => self::GRID_URL]);
        $dungeon = Dungeon::where('key', DungeonKey::THE_STONEVAULT->value)->firstOrFail();

        /** @var MockObject&SeasonServiceInterface $seasonService */
        $seasonService = $this->createMockPublic(SeasonServiceInterface::class);
        $seasonService->expects($this->once())
            ->method('getMostRecentSeasonForDungeon')
            ->willReturn($this->makeSeason());

        HttpClient::fake(['*' => HttpClient::response($this->makeEmptyGridResponse())]);
        $service = $this->makeService(fn(): string => '', $seasonService);

        // Act
        $service->getHeatmapData(new HeatmapDataFilter($dungeon, CombatLogEventEventType::PlayerDeath, CombatLogEventDataType::PlayerPosition, GameServerRegion::getDefaultRegion()), User::DEFAULT_MAP_FACADE_STYLE);

        // Assert
        $capturedUrl = $this->getRequestedHeatmapUrl();
        $this->assertStringStartsWith(sprintf('%s?', self::GRID_URL), $capturedUrl);
        $this->assertStringContainsString(sprintf('challengeModeId=%d', $dungeon->challenge_mode_id), $capturedUrl);
        $this->assertStringContainsString('season=season-mn-1', $capturedUrl);
    }

    private function makeEmptyGridResponse(): string
    {
        return json_encode([
            'gridsByFloor'     => [],
            'numRuns'          => 0,
            'maxSamplesInGrid' => 0,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function makeRunData(int $id, ?int $faction): array
    {
        return [
            'id'              => $id,
            'challengeModeId' => 399,
            'dungeonZoneId'   => 12916,
            'memberSpecIds'   => [66, 70],
            'mythicLevel'     => 14,
            'affixes'         => [9, 10],
            'faction'         => $faction,
        ];
    }

    private function makeSearchFilter(int $mythicLevelMin, ?int $mythicLevelMax, ?Faction $faction = null, ?string $seasonSlug = null): SearchAdvancedRunsFilter
    {
        return new SearchAdvancedRunsFilter(
            dungeon:         null,
            season:          $this->makeSeason(),
            specs:           collect(),
            completedAtFrom: Carbon::now()->subDay(),
            completedAtTo:   null,
            mythicLevelMin:  $mythicLevelMin,
            mythicLevelMax:  $mythicLevelMax,
            limit:           100,
            offset:          0,
            faction:         $faction,
            seasonSlug:      $seasonSlug,
        );
    }

    /**
     * @param  callable(string): string $curlCallback
     * @throws Exception
     */
    /**
     * @throws Exception
     */
    #[Test]
    public function getHeatmapData_givenValidFilters_sendsEachFilterAsItsOwnQueryParameter(): void
    {
        // Arrange
        config([
            'keystoneguru.heatmap.api.min_required_sample_factor_default' => 0.0005,
            'keystoneguru.heatmap.api.floors_as_array'                    => false,
        ]);
        HttpClient::fake(['*' => HttpClient::response('not json')]);
        $service           = $this->makeService(fn(): string => '');
        $heatmapDataFilter = $this->makeHeatmapDataFilter()
            ->setKeyLevelMin(10)
            ->setExcludeAffixIds('3,4')
            ->setExcludeClassIds('2')
            ->setExcludeSpecIds('5,6')
            ->setExcludePlayerDeathSpecIds('7')
            ->setExcludePlayerDeathClassIds('8')
            ->setToken(self::HEATMAP_TOKEN);

        // Act
        $this->getHeatmapDataIgnoringInvalidResponse($service, $heatmapDataFilter);

        // Assert
        $capturedUrl = $this->getRequestedHeatmapUrl();
        $this->assertStringStartsWith('https://raider.io/api/v1/live-tracking/heatmaps/grid?', $capturedUrl);
        $this->assertSame([
            'challengeModeId'            => (string)self::CHALLENGE_MODE_ID,
            'type'                       => CombatLogEventEventType::NpcDeath->value,
            'dataType'                   => CombatLogEventDataType::PlayerPosition->value,
            'minMythicLevel'             => '10',
            'excludeAffixIds'            => '3,4',
            'excludeClassIds'            => '2',
            'excludeSpecIds'             => '5,6',
            'excludePlayerDeathSpecIds'  => '7',
            'excludePlayerDeathClassIds' => '8',
            'token'                      => self::HEATMAP_TOKEN,
            'season'                     => 'season-mn-1',
            'minRequiredSamplesFactor'   => '0.0005',
        ], $this->parseQuery($capturedUrl));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getHeatmapData_givenFilterValueWithQuerySeparators_encodesItAsASingleParameter(): void
    {
        // Arrange
        HttpClient::fake(['*' => HttpClient::response('not json')]);
        $service           = $this->makeService(fn(): string => '');
        $heatmapDataFilter = $this->makeHeatmapDataFilter()
            ->setExcludeAffixIds('3&challengeModeId=1&injected=yes')
            ->setToken('abc&season=season-tww-1');

        // Act
        $this->getHeatmapDataIgnoringInvalidResponse($service, $heatmapDataFilter);

        // Assert
        $query = $this->parseQuery($this->getRequestedHeatmapUrl());
        $this->assertSame('3&challengeModeId=1&injected=yes', $query['excludeAffixIds']);
        $this->assertSame('abc&season=season-tww-1', $query['token']);
        $this->assertSame((string)self::CHALLENGE_MODE_ID, $query['challengeModeId']);
        $this->assertSame('season-mn-1', $query['season']);
        $this->assertArrayNotHasKey('injected', $query);
    }

    #[Test]
    public function getCharacterTimedRuns_givenACharacter_asksForItsRunsInTheSeasonWithEveryPartEncoded(): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl): string {
            $capturedUrl = $url;

            return $this->makeCharacterProfile([]);
        });

        // Act
        $service->getCharacterTimedRuns($this->makeUserCharacter('Tëst&er'), $this->makeSeason(), collect());

        // Assert
        $this->assertStringStartsWith('https://raider.io/api/v1/characters/profile?', (string)$capturedUrl);
        $this->assertStringContainsString('name=T%C3%ABst%26er&', (string)$capturedUrl);
        $this->assertSame([
            'region'     => GameServerRegion::EUROPE,
            'realm'      => 'tarren-mill',
            'name'       => 'Tëst&er',
            'fields'     => 'mythic_plus_best_runs:season-mn-1:all,mythic_plus_highest_level_runs',
            'access_key' => self::ACCESS_KEY,
        ], $this->parseQuery((string)$capturedUrl));
    }

    #[Test]
    public function getCharacterTimedRuns_givenTimedAndUntimedRuns_returnsTheTimedOnesOfBothLists(): void
    {
        // Arrange
        $service = $this->makeService(fn(): string => $this->makeCharacterProfile(
            bestRuns: [$this->makeKeystoneRun(249, 12, 2), $this->makeKeystoneRun(250, 14, 0), ['mythic_level' => 30]],
            highestRuns: [$this->makeKeystoneRun(250, 14, 0), $this->makeKeystoneRun(250, 9, 1)],
        ));

        // Act
        $result = $service->getCharacterTimedRuns($this->makeUserCharacter(), $this->makeSeason(), collect());

        // Assert
        $this->assertNull($result->failure);
        $this->assertSame('demon-hunter', $result->classSlug);
        $this->assertSame([
            [249, 12, '2026-09-21T14:13:20+00:00', true],
            [250, 9, '2026-09-21T14:13:20+00:00', false],
        ], $result->runs->map(static fn(CharacterTimedRun $run): array => [
            $run->challengeModeId,
            $run->keyLevel,
            $run->completedAt->toIso8601String(),
            $run->isOfRequestedSeason,
        ])->all());
    }

    #[Test]
    public function getCharacterTimedRuns_givenNoRuns_isNotAFailure(): void
    {
        // Arrange
        $service = $this->makeService(fn(): string => $this->makeCharacterProfile([]));

        // Act
        $result = $service->getCharacterTimedRuns($this->makeUserCharacter(), $this->makeSeason(), collect());

        // Assert
        $this->assertNull($result->failure);
        $this->assertSame('demon-hunter', $result->classSlug);
        $this->assertCount(0, $result->runs);
    }

    /**
     * @param list<array<string, mixed>>       $scoresBySeason
     * @param array<int, array{float, string}> $expectedScores
     */
    #[Test]
    #[DataProvider('getCharacterTimedRuns_givenScores_dataProvider')]
    public function getCharacterTimedRuns_givenScores_returnsTheOverallOneOfEachSeasonAskedFor(array $scoresBySeason, array $expectedScores): void
    {
        // Arrange
        $capturedUrl = null;
        $service     = $this->makeService(function (string $url) use (&$capturedUrl, $scoresBySeason): string {
            $capturedUrl = $url;

            return $this->makeCharacterProfile([], scoresBySeason: $scoresBySeason);
        });

        // Act
        $result = $service->getCharacterTimedRuns(
            $this->makeUserCharacter(),
            $this->makeSeason(),
            collect([$this->makeSeason(18, 2), $this->makeSeason(17)]),
        );

        // Assert
        $this->assertNull($result->failure);
        $this->assertSame(
            'mythic_plus_best_runs:season-mn-1:all,mythic_plus_highest_level_runs,mythic_plus_scores_by_season:season-mn-2:season-mn-1',
            $this->parseQuery((string)$capturedUrl)['fields'],
        );
        $this->assertSame($expectedScores, $result->scores->map(static fn(CharacterScore $score): array => [$score->score, $score->color])->all());
    }

    /**
     * @return array<string, array{list<array<string, mixed>>, array<int, array{float, string}>}>
     */
    public static function getCharacterTimedRuns_givenScores_dataProvider(): array
    {
        $season = static fn(string $slug, int|float $score, string $color): array => [
            'season'   => $slug,
            'scores'   => ['all' => 1, 'dps' => 2],
            'segments' => ['all' => ['score' => $score, 'color' => $color], 'dps' => ['score' => 2, 'color' => '#222222']],
        ];

        return [
            'both seasons'         => [[$season('season-mn-2', 999, '#111111'), $season('season-mn-1', 3012.4, '#FF8000')], [18 => [999.0, '#111111'], 17 => [3012.4, '#ff8000']]],
            'also another season'  => [[$season('season-tww-3', 999, '#111111'), $season('season-mn-1', 3012.4, '#ff8000')], [17 => [3012.4, '#ff8000']]],
            'no score'             => [[$season('season-mn-2', 0, '#ffffff'), $season('season-mn-1', 3012.4, '#ff8000')], [17 => [3012.4, '#ff8000']]],
            'a season not started' => [[], []],
        ];
    }

    /**
     * @param array<string, mixed> $response
     */
    #[Test]
    #[DataProvider('getCharacterTimedRuns_givenAFailure_dataProvider')]
    public function getCharacterTimedRuns_givenAFailure_tellsWhichKindItIs(array $response, CharacterTimedRunsFailure $expectedFailure): void
    {
        // Arrange
        $events        = LoggingFixtures::recordEvents($this->log);
        $service       = $this->makeService(static fn(): array => $response);
        $userCharacter = $this->makeUserCharacter();

        // Act
        $result = $service->getCharacterTimedRuns($userCharacter, $this->makeSeason(), collect([$this->makeSeason()]));

        // Assert
        $this->assertSame($expectedFailure, $result->failure);
        $this->assertCount(0, $result->runs);
        // A character that Raider.IO does not know is normal
        $this->assertSame($expectedFailure === CharacterTimedRunsFailure::NotFound ? [] : ['getCharacterTimedRunsFailed'], $events->names());
    }

    /**
     * @return array<string, array{array<string, mixed>, CharacterTimedRunsFailure}>
     */
    public static function getCharacterTimedRuns_givenAFailure_dataProvider(): array
    {
        return [
            'unknown character' => [['httpCode' => 400, 'body' => '{"statusCode":400,"error":"Bad Request","message":"Could not find requested character"}'], CharacterTimedRunsFailure::NotFound],
            'unknown realm'     => [['httpCode' => 400, 'body' => '{"message":"Failed to find realm nowhere in region eu"}'], CharacterTimedRunsFailure::NotFound],
            'private profile'   => [['httpCode' => 403, 'body' => '{"message":"Profile is private"}'], CharacterTimedRunsFailure::NotFound],
            'timeout'           => [['httpCode' => 0, 'errorNumber' => CURLE_OPERATION_TIMEDOUT, 'body' => false], CharacterTimedRunsFailure::RequestFailed],
            'half an answer'    => [['httpCode' => 200, 'errorNumber' => CURLE_OPERATION_TIMEDOUT, 'body' => false], CharacterTimedRunsFailure::RequestFailed],
            'rate limit'        => [['httpCode' => 429, 'body' => '{"message":"Rate limit exceeded"}'], CharacterTimedRunsFailure::RequestFailed],
            'outage'            => [['httpCode' => 503, 'body' => '<html></html>'], CharacterTimedRunsFailure::RequestFailed],
            'invalid key'       => [['httpCode' => 403, 'body' => '{"message":"Invalid API key"}'], CharacterTimedRunsFailure::Unusable],
            'other request'     => [['httpCode' => 400, 'body' => '{"message":"Invalid request query input"}'], CharacterTimedRunsFailure::Unusable],
            'not JSON'          => [['httpCode' => 200, 'body' => '<html></html>'], CharacterTimedRunsFailure::Unusable],
            'no list of runs'   => [['httpCode' => 200, 'body' => '{"class":"Mage","mythic_plus_scores_by_season":[]}'], CharacterTimedRunsFailure::Unusable],
            'no class'          => [['httpCode' => 200, 'body' => '{"mythic_plus_best_runs":[],"mythic_plus_scores_by_season":[]}'], CharacterTimedRunsFailure::Unusable],
            'other runs'        => [['httpCode' => 200, 'body' => '{"class":"Mage","mythic_plus_best_runs":[{"level":12}],"mythic_plus_scores_by_season":[]}'], CharacterTimedRunsFailure::Unusable],
            'no list of scores' => [['httpCode' => 200, 'body' => '{"class":"Mage","mythic_plus_best_runs":[]}'], CharacterTimedRunsFailure::Unusable],
            'other scores'      => [['httpCode' => 200, 'body' => '{"class":"Mage","mythic_plus_best_runs":[],"mythic_plus_scores_by_season":[{"season":"season-mn-1","all":3012}]}'], CharacterTimedRunsFailure::Unusable],
            'other color'       => [['httpCode' => 200, 'body' => '{"class":"Mage","mythic_plus_best_runs":[],"mythic_plus_scores_by_season":[{"season":"season-mn-1","segments":{"all":{"score":3012,"color":"red;top:0"}}}]}'], CharacterTimedRunsFailure::Unusable],
        ];
    }

    private function makeUserCharacter(string $name = 'Tester'): UserCharacter
    {
        $gameServerRegion      = new GameServerRegion();
        $gameServerRegion->key = GameServerRegion::EUROPE;

        $userCharacter             = new UserCharacter();
        $userCharacter->id         = 1;
        $userCharacter->realm_slug = 'tarren-mill';
        $userCharacter->name       = $name;
        $userCharacter->setRelation('gameServerRegion', $gameServerRegion);

        return $userCharacter;
    }

    /**
     * @param list<array<string, mixed>> $bestRuns
     * @param list<array<string, mixed>> $highestRuns
     * @param list<array<string, mixed>> $scoresBySeason
     */
    private function makeCharacterProfile(array $bestRuns, array $highestRuns = [], array $scoresBySeason = []): string
    {
        return json_encode([
            'class'                          => 'Demon Hunter',
            'mythic_plus_best_runs'          => $bestRuns,
            'mythic_plus_highest_level_runs' => $highestRuns,
            'mythic_plus_scores_by_season'   => $scoresBySeason,
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    private function makeKeystoneRun(int $challengeModeId, int $keyLevel, int $upgrades): array
    {
        return [
            'map_challenge_mode_id' => $challengeModeId,
            'mythic_level'          => $keyLevel,
            'num_keystone_upgrades' => $upgrades,
            'completed_at'          => '2026-09-21T14:13:20.000Z',
        ];
    }

    private function makeHeatmapDataFilter(): HeatmapDataFilter
    {
        $dungeon                    = new Dungeon();
        $dungeon->name              = 'Test dungeon';
        $dungeon->challenge_mode_id = self::CHALLENGE_MODE_ID;

        return new HeatmapDataFilter($dungeon, CombatLogEventEventType::NpcDeath, CombatLogEventDataType::PlayerPosition, GameServerRegion::getDefaultRegion())
            ->setIncludePlayerSpellIds(collect())
            ->setSeason('season-mn-1');
    }

    private function getHeatmapDataIgnoringInvalidResponse(RaiderIOApiService $service, HeatmapDataFilter $heatmapDataFilter): void
    {
        try {
            $service->getHeatmapData($heatmapDataFilter, User::DEFAULT_MAP_FACADE_STYLE);
        } catch (InvalidApiResponseException) {
            // The faked transport answers with garbage; only the outgoing URL matters here
        }
    }

    private function getRequestedHeatmapUrl(): string
    {
        HttpClient::assertSentCount(1);

        return HttpClient::recorded()->firstOrFail()[0]->url();
    }

    /**
     * @return array<int|string, array<mixed>|string>
     */
    private function parseQuery(string $url): array
    {
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);

        return $query;
    }

    private function makeService(
        callable                $curlCallback,
        ?SeasonServiceInterface $seasonService = null,
    ): RaiderIOApiService&Stub {
        /** @var MockObject&CoordinatesServiceInterface $coordinatesService */
        $coordinatesService = $this->createStubPublic(CoordinatesServiceInterface::class);
        $seasonService ??= $this->createStubPublic(SeasonServiceInterface::class);
        $service = $this->getStubBuilder(RaiderIOApiService::class)
            ->setConstructorArgs([$coordinatesService, $seasonService, $this->log, app(RaiderIOHeatmapGridServiceInterface::class)])
            ->onlyMethods(['curlGet', 'curlGetResponse'])
            ->getStub();

        $service->method('curlGet')->willReturnCallback($curlCallback);
        $service->method('curlGetResponse')->willReturnCallback(static function (string $url) use ($curlCallback): array {
            $response = $curlCallback($url);

            return (is_array($response) ? $response : ['body' => $response]) + [
                'httpCode'        => Http::OK,
                'errorNumber'     => 0,
                'errorMessage'    => '',
                'durationSeconds' => 0.0,
            ];
        });

        return $service;
    }

    private function makeSeason(int $id = 17, int $index = 1): Season
    {
        $expansion      = new Expansion();
        $expansion->key = Expansion::EXPANSION_MIDNIGHT;

        $season        = new Season();
        $season->id    = $id;
        $season->index = $index;
        $season->setRelation('expansion', $expansion);

        return $season;
    }
}
