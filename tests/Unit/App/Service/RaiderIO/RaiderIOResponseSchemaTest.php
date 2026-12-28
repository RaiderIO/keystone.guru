<?php

namespace Tests\Unit\App\Service\RaiderIO;

use App\Models\Dungeon;
use App\Models\Expansion;
use App\Models\GameServerRegion;
use App\Models\Season;
use App\Models\UserCharacter;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Coordinates\CoordinatesServiceInterface;
use App\Service\RaiderIO\Dtos\CharacterTimedRun;
use App\Service\RaiderIO\Dtos\SearchAdvancedRunsFilter;
use App\Service\RaiderIO\Enums\CharacterTimedRunsFailure;
use App\Service\RaiderIO\Enums\CombatLogSegmentsUnavailableReason;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\Logging\RaiderIOApiServiceLoggingInterface;
use App\Service\RaiderIO\RaiderIOApiService;
use App\Service\RaiderIO\RaiderIOHeatmapGridService;
use App\Service\RaiderIO\RaiderIOHeatmapGridServiceInterface;
use App\Service\Season\SeasonServiceInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http as HttpClient;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Teapot\StatusCode\Http;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

/**
 * What an answer of Raider.IO that does not match its schema leads to, and what the schemas let through.
 */
#[Group('RaiderIO')]
#[Group('RaiderIOResponseSchema')]
final class RaiderIOResponseSchemaTest extends PublicTestCase
{
    private const string SECRET = 'Secretname';

    private RaiderIOApiServiceLoggingInterface&Stub $log;

    private LoggedEvents $events;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->log    = $this->createStubPublic(RaiderIOApiServiceLoggingInterface::class);
        $this->events = LoggingFixtures::recordEvents($this->log);
    }

    #[Test]
    #[DataProvider('getCharacterTimedRuns_givenMismatch_dataProvider')]
    public function getCharacterTimedRuns_givenMismatch_isUnusableAndLogsWhereItIs(string $body, string $expectedMismatch): void
    {
        // Arrange
        $service = $this->makeService($body);

        // Act
        $result = $service->getCharacterTimedRuns($this->makeUserCharacter(), $this->makeSeason(), collect([$this->makeSeason()]));

        // Assert
        $this->assertSame(CharacterTimedRunsFailure::Unusable, $result->failure);
        $this->assertSame([
            'userCharacterId' => 1,
            'failure'         => 'unusable',
            'httpCode'        => Http::OK,
            'curlErrorNumber' => CURLE_OK,
            'message'         => '',
            'mismatch'        => $expectedMismatch,
        ], $this->events->context('getCharacterTimedRunsFailed'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function getCharacterTimedRuns_givenMismatch_dataProvider(): array
    {
        $scores = '"mythic_plus_scores_by_season":[]';

        return [
            'not JSON'         => ['<html></html>', 'not JSON'],
            'class'            => [sprintf('{"name":"%s","mythic_plus_best_runs":[],%s}', self::SECRET, $scores), 'at / (required): The required properties (class) are missing'],
            'no scores'        => ['{"class":"Mage","mythic_plus_best_runs":[]}', 'at / (required): The required properties (mythic_plus_scores_by_season) are missing'],
            'color of a score' => [
                sprintf('{"class":"Mage","mythic_plus_best_runs":[],"mythic_plus_scores_by_season":[{"season":"season-mn-1","segments":{"all":{"score":1,"color":"%s"}}}]}', self::SECRET),
                'at /mythic_plus_scores_by_season/0/segments/all/color (pattern): The string should match pattern: ^#[0-9a-fA-F]{6}$',
            ],
            'every run' => [
                sprintf('{"class":"Mage","mythic_plus_best_runs":[],"mythic_plus_highest_level_runs":[{"map_challenge_mode_id":249,"mythic_level":"%s","num_keystone_upgrades":1,"completed_at":"2026-09-21T14:13:20.000Z"},{}],%s}', self::SECRET, $scores),
                'at /mythic_plus_highest_level_runs/0/mythic_level (type): The data (string) must match the type: integer',
            ],
            'time of every run' => [
                sprintf('{"class":"Mage","mythic_plus_best_runs":[{"map_challenge_mode_id":249,"mythic_level":12,"num_keystone_upgrades":1,"completed_at":"%s"}],%s}', self::SECRET, $scores),
                'at /mythic_plus_best_runs/0/completed_at: not a time',
            ],
        ];
    }

    #[Test]
    public function getCharacterTimedRuns_givenUnknownAndNullFields_returnsTheRuns(): void
    {
        // Arrange
        $service = $this->makeService(json_encode([
            'class'                          => 'Demon Hunter',
            'name'                           => self::SECRET,
            'mythic_plus_highest_level_runs' => null,
            'mythic_plus_best_runs'          => [[
                'map_challenge_mode_id' => 249,
                'mythic_level'          => 12,
                'num_keystone_upgrades' => 2,
                'completed_at'          => '2026-09-21T14:13:20.000Z',
                'spec'                  => null,
            ]],
            // Not asked for, so not looked at
            'mythic_plus_scores_by_season' => null,
        ], JSON_THROW_ON_ERROR));

        // Act
        $result = $service->getCharacterTimedRuns($this->makeUserCharacter(), $this->makeSeason(), collect());

        // Assert
        $this->assertNull($result->failure);
        $this->assertSame('demon-hunter', $result->classSlug);
        $this->assertSame([249], $result->runs->map(static fn(CharacterTimedRun $run): int => $run->challengeModeId)->all());
        $this->assertSame([], $this->events->names());
    }

    #[Test]
    #[DataProvider('getCharacterTimedRuns_givenHighestRunsOfAnotherType_dataProvider')]
    public function getCharacterTimedRuns_givenHighestRunsOfAnotherType_returnsTheBestRunsAndScores(string $highestRuns): void
    {
        // Arrange
        $service = $this->makeService(sprintf(
            '{"class":"Mage","mythic_plus_highest_level_runs":%s,"mythic_plus_best_runs":[{"map_challenge_mode_id":249,"mythic_level":12,"num_keystone_upgrades":1,"completed_at":"2026-09-21T14:13:20.000Z"}],"mythic_plus_scores_by_season":[{"season":"season-mn-1","segments":{"all":{"score":3012,"color":"#ff8000"}}}]}',
            $highestRuns,
        ));

        // Act
        $result = $service->getCharacterTimedRuns($this->makeUserCharacter(), $this->makeSeason(), collect([$this->makeSeason()]));

        // Assert
        $this->assertNull($result->failure);
        $this->assertSame([249], $result->runs->map(static fn(CharacterTimedRun $run): int => $run->challengeModeId)->all());
        $this->assertSame([17], $result->scores->keys()->all());
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getCharacterTimedRuns_givenHighestRunsOfAnotherType_dataProvider(): array
    {
        return [
            'boolean' => ['false'],
            'string'  => ['"x"'],
            'number'  => ['5'],
            'object'  => ['{}'],
        ];
    }

    #[Test]
    #[DataProvider('getCharacterTimedRuns_givenOddErrorDocument_dataProvider')]
    public function getCharacterTimedRuns_givenOddErrorDocument_usesTheMessageOnlyWhenItIsText(string $body, CharacterTimedRunsFailure $expectedFailure, ?string $expectedLoggedMessage): void
    {
        // Arrange
        $service = $this->makeService($body, Http::BAD_REQUEST);

        // Act
        $result = $service->getCharacterTimedRuns($this->makeUserCharacter(), $this->makeSeason(), collect());

        // Assert
        $this->assertSame($expectedFailure, $result->failure);
        $this->assertSame(
            $expectedLoggedMessage,
            $this->events->count('getCharacterTimedRunsFailed') === 0 ? null : $this->events->context('getCharacterTimedRunsFailed')['message'],
        );
    }

    /**
     * @return array<string, array{string, CharacterTimedRunsFailure, string|null}>
     */
    public static function getCharacterTimedRuns_givenOddErrorDocument_dataProvider(): array
    {
        return [
            'status as text'    => ['{"statusCode":"400","message":"Profile is private"}', CharacterTimedRunsFailure::NotFound, null],
            'message as number' => ['{"statusCode":400,"message":5}', CharacterTimedRunsFailure::Unusable, ''],
        ];
    }

    #[Test]
    #[DataProvider('searchAdvancedRuns_givenMismatch_dataProvider')]
    public function searchAdvancedRuns_givenMismatch_hasNoTotalAndLogsWhereItIs(string $body, ?string $expectedResponse, string $expectedMismatch): void
    {
        // Arrange
        Sleep::fake();
        $service = $this->makeService($body);

        // Act
        $result = $service->searchAdvancedRuns($this->makeSearchFilter());

        // Assert
        $this->assertNull($result->total);
        $this->assertSame([], $result->runs);
        $context = $this->events->context('searchAdvancedRunsInvalidResponse');
        $this->assertSame($expectedResponse, $context['response']);
        $this->assertSame($expectedMismatch, $context['mismatch']);
    }

    /**
     * @return array<string, array{string, string|null, string}>
     */
    public static function searchAdvancedRuns_givenMismatch_dataProvider(): array
    {
        $error = '{"statusCode":400,"error":"Bad Request","message":"Unknown season"}';

        return [
            'run without a level' => [
                sprintf('{"total":{"value":1},"matches":[{"data":{"id":1,"challengeModeId":399,"dungeonZoneId":12916,"name":"%s"}}]}', self::SECRET),
                null,
                'at /matches/0/data (required): The required properties (mythicLevel) are missing',
            ],
            'spec of a run' => [
                sprintf('{"total":{"value":1},"matches":[{"data":{"id":1,"challengeModeId":399,"dungeonZoneId":12916,"mythicLevel":14,"memberSpecIds":[66,"%s"]}}]}', self::SECRET),
                null,
                'at /matches/0/data/memberSpecIds/1 (pattern): The string should match pattern: ^[0-9]+$',
            ],
            'half an answer' => [sprintf('{"matches":[{"data":{"name":"%s"', self::SECRET), null, 'not JSON'],
            'error document' => [$error, $error, 'at / (required): The required properties (matches) are missing'],
            'error page'     => ['<html></html>', '<html></html>', 'not JSON'],
        ];
    }

    #[Test]
    public function searchAdvancedRuns_givenUnknownAndNullFields_returnsTheRuns(): void
    {
        // Arrange
        $service = $this->makeService(json_encode([
            'total'   => ['value' => '3', 'relation' => 'eq'],
            'matches' => [
                ['data' => ['id' => '7', 'challengeModeId' => null, 'dungeonZoneId' => 12916, 'mythicLevel' => 14, 'memberSpecIds' => null, 'members' => [['name' => self::SECRET]]]],
                ['data' => null],
                ['score' => 1],
            ],
            'searchMeta' => [],
        ], JSON_THROW_ON_ERROR));

        // Act
        $result = $service->searchAdvancedRuns($this->makeSearchFilter());

        // Assert
        $this->assertSame(0, $this->events->count('searchAdvancedRunsInvalidResponse'));
        $this->assertSame(3, $result->total);
        $this->assertCount(1, $result->runs);
        $this->assertSame(7, $result->runs[0]->id);
        $this->assertSame(0, $result->runs[0]->challengeModeId);
        $this->assertSame([], $result->runs[0]->memberSpecIds);
    }

    #[Test]
    public function getCombatLogSegmentsForRun_givenMismatch_isAnUpstreamErrorAndLogsWhereItIs(): void
    {
        // Arrange
        $service = $this->makeService(sprintf('{"sourceUserId":1,"segments":[{"id":1,"type":"boss","url":"https://s3/%s"}]}', self::SECRET));

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), 1);

        // Assert
        $this->assertSame(CombatLogSegmentsUnavailableReason::UpstreamError, $result->unavailableReason);
        $context = $this->events->context('getCombatLogSegmentsForRunInvalidResponse');
        $this->assertNull($context['response']);
        $this->assertSame('at /segments/0 (required): The required properties (downloadUrl) are missing', $context['mismatch']);
    }

    #[Test]
    public function getCombatLogSegmentsForRun_givenErrorWithItsStatusAsText_isNotUploadedYet(): void
    {
        // Arrange
        $service = $this->makeService('{"statusCode":"404","message":"No logged run found for this keystone run"}', Http::NOT_FOUND);

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), 1);

        // Assert
        $this->assertSame(CombatLogSegmentsUnavailableReason::NotUploadedYet, $result->unavailableReason);
    }

    #[Test]
    public function getCombatLogSegmentsForRun_givenUnknownAndNullFields_returnsTheSegments(): void
    {
        // Arrange
        $service = $this->makeService('{"sourceUserId":"12","segments":[{"id":3,"type":null,"downloadUrl":"https://s3/3.gz","size":5}],"expiresAt":1}');

        // Act
        $result = $service->getCombatLogSegmentsForRun($this->makeSeason(), 1);

        // Assert
        $this->assertNull($result->unavailableReason);
        $this->assertSame(12, $result->response?->sourceUserId);
        $this->assertSame(['https://s3/3.gz'], array_column($result->getSegments(), 'downloadUrl'));
    }

    #[Test]
    #[DataProvider('getGrid_givenMismatch_dataProvider')]
    public function getGrid_givenMismatch_throwsAndLogsWhereItIs(string $body, string $expectedMismatch): void
    {
        // Arrange
        HttpClient::fake(['*' => HttpClient::response($body)]);
        $exception = null;

        // Act
        try {
            $this->makeHeatmapGridService()->getGrid('https://raider.test/grid', $this->makeDungeon());
        } catch (InvalidApiResponseException $e) {
            $exception = $e;
        }

        // Assert
        $this->assertSame('Invalid response from Raider.IO API', $exception?->getMessage());
        $this->assertNull($exception->getResponse());
        $context = $this->events->context('getHeatmapDataInvalidResponse');
        $this->assertNull($context['response']);
        $this->assertSame($expectedMismatch, $context['mismatch']);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function getGrid_givenMismatch_dataProvider(): array
    {
        return [
            'no weight' => ['{"gridsByFloor":{},"numRuns":0}', 'at / (required): The required properties (maxSamplesInGrid) are missing'],
            'floor'     => ['{"gridsByFloor":{"2093":[1,2,3],"2094":12},"numRuns":5,"maxSamplesInGrid":3}', 'at /gridsByFloor/2094 (type): The data (integer) must match the type: object, array'],
        ];
    }

    #[Test]
    #[DataProvider('getGrid_givenUnknownFields_dataProvider')]
    public function getGrid_givenUnknownFields_returnsTheGrid(string $gridsByFloor): void
    {
        // Arrange
        HttpClient::fake(['*' => HttpClient::response(sprintf('{"gridsByFloor":%s,"numRuns":5,"maxSamplesInGrid":3,"gridSizeX":300,"timers":{}}', $gridsByFloor))]);

        $grid = $mismatch = null;

        // Act
        try {
            $grid = $this->makeHeatmapGridService()->getGrid('https://raider.test/grid', $this->makeDungeon());
        } catch (InvalidApiResponseException $e) {
            $mismatch = $e->getMismatch();
        }

        // Assert
        $this->assertNull($mismatch);
        $this->assertSame(json_decode($gridsByFloor, true), $grid['gridsByFloor'] ?? null);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function getGrid_givenUnknownFields_dataProvider(): array
    {
        return [
            'cells as a list'      => ['{"2093":[1.5,2.5,3],"2094":[]}'],
            'cells by coordinates' => ['{"2093":{"1.5,2.5":3},"2094":{}}'],
            'no floors'            => ['{}'],
            'no floors, as a list' => ['[]'],
        ];
    }

    private function makeService(string $body, int $httpCode = Http::OK): RaiderIOApiService&Stub
    {
        $service = $this->getStubBuilder(RaiderIOApiService::class)
            ->setConstructorArgs([
                $this->createStubPublic(CoordinatesServiceInterface::class),
                $this->createStubPublic(SeasonServiceInterface::class),
                $this->log,
                $this->createStubPublic(RaiderIOHeatmapGridServiceInterface::class),
            ])
            ->onlyMethods(['curlGet', 'curlGetResponse'])
            ->getStub();
        $service->method('curlGet')->willReturn($body);
        $service->method('curlGetResponse')->willReturn([
            'body'            => $body,
            'httpCode'        => $httpCode,
            'errorNumber'     => CURLE_OK,
            'errorMessage'    => '',
            'durationSeconds' => 0.0,
        ]);

        return $service;
    }

    private function makeHeatmapGridService(): RaiderIOHeatmapGridService
    {
        $cacheService = $this->createStubPublic(CacheServiceInterface::class);
        $cacheService->method('remember')->willReturnCallback(static fn(string $key, callable $value): mixed => $value());

        return new RaiderIOHeatmapGridService($cacheService, $this->log);
    }

    private function makeDungeon(): Dungeon
    {
        $dungeon       = new Dungeon();
        $dungeon->name = 'Test dungeon';

        return $dungeon;
    }

    private function makeSearchFilter(): SearchAdvancedRunsFilter
    {
        return new SearchAdvancedRunsFilter(
            dungeon:         null,
            season:          $this->makeSeason(),
            specs:           new Collection(),
            completedAtFrom: Carbon::now()->subDay(),
            completedAtTo:   null,
            mythicLevelMin:  2,
            mythicLevelMax:  null,
            limit:           100,
            offset:          0,
        );
    }

    private function makeUserCharacter(): UserCharacter
    {
        $gameServerRegion      = new GameServerRegion();
        $gameServerRegion->key = GameServerRegion::EUROPE;

        $userCharacter             = new UserCharacter();
        $userCharacter->id         = 1;
        $userCharacter->realm_slug = 'tarren-mill';
        $userCharacter->name       = self::SECRET;
        $userCharacter->setRelation('gameServerRegion', $gameServerRegion);

        return $userCharacter;
    }

    private function makeSeason(): Season
    {
        $expansion      = new Expansion();
        $expansion->key = Expansion::EXPANSION_MIDNIGHT;

        $season        = new Season();
        $season->id    = 17;
        $season->index = 1;
        $season->setRelation('expansion', $expansion);

        return $season;
    }
}
