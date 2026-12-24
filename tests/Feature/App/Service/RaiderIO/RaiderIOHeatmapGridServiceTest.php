<?php

namespace Tests\Feature\App\Service\RaiderIO;

use App\Models\Dungeon;
use App\Service\Cache\CacheService;
use App\Service\RaiderIO\Exceptions\InvalidApiResponseException;
use App\Service\RaiderIO\Logging\RaiderIOApiServiceLoggingInterface;
use App\Service\RaiderIO\RaiderIOHeatmapGridService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Teapot\StatusCode;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('RaiderIO')]
#[Group('RaiderIOHeatmapGridService')]
final class RaiderIOHeatmapGridServiceTest extends PublicTestCase
{
    private const string URL = 'https://raider.test/grid?challengeModeId=501&minMythicLevel=10';

    private const string OTHER_URL = 'https://raider.test/grid?challengeModeId=501&minMythicLevel=11';

    private const array GRID = ['gridsByFloor' => [2093 => [1, 2, 3]], 'numRuns' => 5, 'maxSamplesInGrid' => 3];

    #[Test]
    public function getGrid_givenSameUrlWithinTheTtl_asksRaiderIOOnce(): void
    {
        // Arrange
        Http::fake(['*' => Http::response(self::GRID)]);
        $service = $this->makeService();

        // Act
        $first  = $service->getGrid(self::URL, $this->makeDungeon());
        $second = $service->getGrid(self::URL, $this->makeDungeon());

        // Assert
        Http::assertSentCount(1);
        $this->assertSame(self::GRID, $first);
        $this->assertSame(self::GRID, $second);
    }

    #[Test]
    public function getGrid_givenSameUrlAfterTheTtl_asksRaiderIOAgain(): void
    {
        // Arrange
        config(['keystoneguru.cache.raiderio_heatmap_grid.ttl' => '15 minutes']);
        Http::fake(['*' => Http::response(self::GRID)]);
        $service = $this->makeService();

        // Act
        $service->getGrid(self::URL, $this->makeDungeon());
        $this->travel(16)->minutes();
        $service->getGrid(self::URL, $this->makeDungeon());

        // Assert
        Http::assertSentCount(2);
    }

    #[Test]
    public function getGrid_givenAnotherFilter_returnsTheGridOfThatFilter(): void
    {
        // Arrange
        $otherGrid = ['gridsByFloor' => [], 'numRuns' => 9, 'maxSamplesInGrid' => 0];
        Http::fake([
            self::URL       => Http::response(self::GRID),
            self::OTHER_URL => Http::response($otherGrid),
        ]);
        $service = $this->makeService();

        // Act
        $grid  = $service->getGrid(self::URL, $this->makeDungeon());
        $other = $service->getGrid(self::OTHER_URL, $this->makeDungeon());

        // Assert
        $this->assertSame(self::GRID, $grid);
        $this->assertSame($otherGrid, $other);
    }

    #[Test]
    #[DataProvider('getGrid_givenFailure_dataProvider')]
    public function getGrid_givenFailure_throwsAndAsksAgainTheNextTime(string $body, int $status): void
    {
        // Arrange
        Http::fakeSequence()->push($body, $status)->push(self::GRID);
        $service   = $this->makeService();
        $exception = null;

        // Act
        try {
            $service->getGrid(self::URL, $this->makeDungeon());
        } catch (InvalidApiResponseException $e) {
            $exception = $e;
        }
        $grid = $service->getGrid(self::URL, $this->makeDungeon());

        // Assert
        $this->assertSame('Invalid response from Raider.IO API', $exception?->getMessage());
        $this->assertSame(self::GRID, $grid);
    }

    /**
     * @return array<string, array{string, int}>
     */
    public static function getGrid_givenFailure_dataProvider(): array
    {
        return [
            'server error'          => ['{"statusCode":500,"error":"Internal Server Error","message":"An internal server error occurred"}', StatusCode::INTERNAL_SERVER_ERROR],
            'grid of a failure'     => [json_encode(self::GRID, JSON_THROW_ON_ERROR), StatusCode::INTERNAL_SERVER_ERROR],
            'empty body'            => ['', StatusCode::OK],
            'HTML page'             => ['<html></html>', StatusCode::OK],
            'grid without a weight' => ['{"gridsByFloor":[],"numRuns":0}', StatusCode::OK],
        ];
    }

    #[Test]
    public function getGrid_givenNoConnection_throwsLogsAndAsksAgainTheNextTime(): void
    {
        // Arrange
        Http::fakeSequence()->pushFailedConnection('cURL error 28: Operation timed out')->push(self::GRID);
        $log       = $this->createStubPublic(RaiderIOApiServiceLoggingInterface::class);
        $events    = LoggingFixtures::recordEvents($log);
        $service   = $this->makeService($log);
        $exception = null;

        // Act
        try {
            $service->getGrid(self::URL, $this->makeDungeon());
        } catch (InvalidApiResponseException $e) {
            $exception = $e;
        }
        $grid = $service->getGrid(self::URL, $this->makeDungeon());

        // Assert
        $this->assertSame('Unable to get a response from the Raider.IO API', $exception?->getMessage());
        $this->assertSame(1, $events->count('getHeatmapDataRequestFailed'));
        $this->assertSame(self::GRID, $grid);
    }

    #[Test]
    public function getGrid_givenUrl_asksAsABrowser(): void
    {
        // Arrange
        Http::fake(['*' => Http::response(self::GRID)]);

        // Act
        $this->makeService()->getGrid(self::URL, $this->makeDungeon());

        // Assert
        Http::assertSent(fn(Request $request): bool => $request->url() === self::URL
            && str_starts_with($request->header('User-Agent')[0] ?? '', 'Mozilla/5.0 (Windows NT 10.0; Win64; x64)')
            && $request->header('Accept') === ['*/*']);
    }

    private function makeService(?RaiderIOApiServiceLoggingInterface $log = null): RaiderIOHeatmapGridService
    {
        return new RaiderIOHeatmapGridService(
            // The one bound for tests never stores anything
            app(CacheService::class),
            $log ?? $this->createStubPublic(RaiderIOApiServiceLoggingInterface::class),
        );
    }

    private function makeDungeon(): Dungeon
    {
        $dungeon       = new Dungeon();
        $dungeon->name = 'Test dungeon';

        return $dungeon;
    }
}
