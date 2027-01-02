<?php

namespace Tests\Unit\App\Service\RemoteApi;

use App\Service\RemoteApi\Exceptions\RemoteApiException;
use App\Service\RemoteApi\RemoteApiClient;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Throwable;

#[Group('RemoteApi')]
final class RemoteApiClientTest extends PublicTestCase
{
    private const string BASE_URL = 'https://ksg-test.example';

    private const string AUTHORIZATION = 'Basic YWdlbnQ6c2VjcmV0';

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        Sleep::fake();
    }

    #[Test]
    public function get_givenSuccessfulResponse_returnsDecodedBody(): void
    {
        // Arrange
        $body = ['data' => [['id' => 1]], 'meta' => ['has_more' => false]];
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response($body)]);

        // Act
        $result = $this->client()->get('api/v1/things', ['limit' => 5]);

        // Assert
        $this->assertSame($body, $result);
        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->url() === sprintf('%s/api/v1/things?limit=5', self::BASE_URL) &&
            $request->hasHeader('Authorization', self::AUTHORIZATION) &&
            $request->hasHeader('Accept', 'application/json'));
    }

    #[Test]
    public function get_givenServerErrorThenSuccess_returnsBodyOfTheRetry(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::sequence()
            ->push(['error' => 'Bad gateway'], 502)
            ->push(['data' => [1]])]);

        // Act
        $result = $this->client()->get('api/v1/things');

        // Assert
        $this->assertSame(['data' => [1]], $result);
        Http::assertSentCount(2);
        Sleep::assertSequence([Sleep::for(500)->milliseconds()]);
    }

    #[Test]
    public function get_givenConnectionFailureThenSuccess_returnsBodyOfTheRetry(): void
    {
        // Arrange
        $attempts = 0;
        Http::fake(static function () use (&$attempts) {
            $attempts++;

            return $attempts === 1
                ? throw new ConnectionException('cURL error 28: Timed out')
                : Http::response(['data' => [1]]);
        });

        // Act
        $result = $this->client()->get('api/v1/things');

        // Assert
        $this->assertSame(['data' => [1]], $result);
        $this->assertSame(2, $attempts);
        Sleep::assertSequence([Sleep::for(500)->milliseconds()]);
    }

    #[Test]
    public function get_givenOnlyServerErrors_throwsAfterOneRetry(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response(['error' => 'Bad gateway'], 502)]);

        // Act
        $exception = $this->catchFailure();

        // Assert
        $this->assertSame(502, $exception->status);
        $this->assertSame('HTTP 502 (Bad gateway)', $exception->getMessage());
        Http::assertSentCount(2);
    }

    #[Test]
    public function get_givenUnreachableHost_throwsConnectionFailureAfterOneRetry(): void
    {
        // Arrange
        $attempts = 0;
        Http::fake(static function () use (&$attempts): never {
            $attempts++;

            throw new ConnectionException('cURL error 6: Could not resolve host');
        });

        // Act
        $exception = $this->catchFailure();

        // Assert
        $this->assertTrue($exception->isConnectionFailure());
        $this->assertSame('cURL error 6: Could not resolve host', $exception->getMessage());
        $this->assertSame(sprintf('%s/api/v1/things', self::BASE_URL), $exception->url);
        $this->assertSame(2, $attempts);
    }

    #[Test]
    public function get_givenRepeatedRateLimit_waitsOutEachRetryAfter(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::sequence()
            ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '2'])
            ->push(['message' => 'Too Many Attempts.'], 429, ['Retry-After' => '3600'])
            ->push(['message' => 'Too Many Attempts.'], 429)
            ->push(['data' => [1]])]);

        // Act
        $result = $this->client()->get('api/v1/things');

        // Assert
        $this->assertSame(['data' => [1]], $result);
        Sleep::assertSequence([Sleep::for(2)->seconds(), Sleep::for(60)->seconds(), Sleep::for(1)->seconds()]);
    }

    #[Test]
    #[DataProvider('refusedStatusProvider')]
    public function get_givenBadCredentials_throwsWithoutRetryOrCredentials(int $status): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response(['message' => 'Unauthenticated.'], $status)]);

        // Act
        $exception = $this->catchFailure();

        // Assert
        $this->assertStringNotContainsString('YWdlbnQ6c2VjcmV0', (string)$exception);
        $this->assertSame($status, $exception->status);
        $this->assertSame(sprintf('HTTP %d (Unauthenticated.)', $status), $exception->getMessage());
        Http::assertSentCount(1);
    }

    /**
     * @return array<string, array{int}>
     */
    public static function refusedStatusProvider(): array
    {
        return [
            'unauthenticated' => [401],
            'forbidden'       => [403],
        ];
    }

    #[Test]
    public function get_givenRedirectThatIsNotFollowed_throwsWithTheStatus(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response('', 304)]);

        // Act
        $exception = $this->catchFailure();

        // Assert
        $this->assertSame(304, $exception->status);
        $this->assertSame('HTTP 304', $exception->getMessage());
        Http::assertSentCount(1);
    }

    #[Test]
    public function get_givenSuccessfulResponseWithoutData_throws(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response('<html>Maintenance</html>')]);

        // Act
        $exception = $this->catchFailure();

        // Assert
        $this->assertSame(200, $exception->status);
        $this->assertSame('HTTP 200 without JSON data', $exception->getMessage());
    }

    #[Test]
    public function getRaw_givenSuccessfulResponse_returnsBodyAsSent(): void
    {
        // Arrange
        Http::fake([sprintf('%s/*', self::BASE_URL) => Http::response('{"npcs": []}')]);

        // Act
        $result = $this->client()->getRaw('api/v1/things');

        // Assert
        $this->assertSame('{"npcs": []}', $result);
    }

    private function client(): RemoteApiClient
    {
        return new RemoteApiClient(sprintf('%s/', self::BASE_URL), self::AUTHORIZATION);
    }

    private function catchFailure(): RemoteApiException
    {
        try {
            $this->client()->get('api/v1/things');
        } catch (Throwable $exception) {
            $this->assertInstanceOf(RemoteApiException::class, $exception);

            return $exception;
        }

        $this->fail('The request did not fail');
    }
}
