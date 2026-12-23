<?php

namespace Tests\Feature\App\Service\BattleNet;

use App\Service\BattleNet\BattleNetApplicationTokenService;
use App\Service\BattleNet\BattleNetApplicationTokenServiceInterface;
use App\Service\BattleNet\Logging\BattleNetApplicationTokenServiceLoggingInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Override;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\Fixtures\LoggedEvents;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('BattleNet')]
final class BattleNetApplicationTokenServiceTest extends PublicTestCase
{
    private const string TOKEN_URL = 'https://oauth.battle.net/token';

    private const string TOKEN = 'UStestApplicationTokenThatMustStaySecret';

    private const string CLIENT_SECRET = 'test-client-secret';

    private LoggedEvents $loggedEvents;

    #[Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
        config(['services.battlenet.client_id' => 'test-client-id', 'services.battlenet.client_secret' => self::CLIENT_SECRET]);
    }

    #[Test]
    public function getToken_givenCredentials_asksOnceWithTheClientCredentials(): void
    {
        // Arrange
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => self::TOKEN, 'token_type' => 'bearer', 'expires_in' => 86399])]);
        $service = $this->createService();

        // Act
        $tokens = [$service->getToken(), $service->getToken()];

        // Assert
        $this->assertSame([self::TOKEN, self::TOKEN], $tokens);
        Http::assertSentCount(1);
        Http::assertSent(static fn(Request $request): bool => $request->method() === 'POST'
            && $request->data() === ['grant_type' => 'client_credentials']
            && $request->hasHeader('Authorization', sprintf('Basic %s', base64_encode(sprintf('test-client-id:%s', self::CLIENT_SECRET)))));
    }

    #[Test]
    public function getToken_givenATokenThatIsAboutToExpire_asksForANewOne(): void
    {
        // Arrange
        Http::fake([self::TOKEN_URL => Http::sequence()
            ->push(['access_token' => 'first', 'expires_in' => 3600])
            ->push(['access_token' => 'second', 'expires_in' => 3600]),
        ]);
        $service = $this->createService();
        $service->getToken();

        // Act
        $this->travel(3500)->seconds();
        $token = $service->getToken();

        // Assert
        $this->assertSame('second', $token);
    }

    #[Test]
    public function forgetToken_givenACachedToken_asksForANewOneNextTime(): void
    {
        // Arrange
        Http::fake([self::TOKEN_URL => Http::sequence()
            ->push(['access_token' => 'first', 'expires_in' => 3600])
            ->push(['access_token' => 'second', 'expires_in' => 3600]),
        ]);
        $service = $this->createService();
        $service->getToken();

        // Act
        $service->forgetToken();

        // Assert
        $this->assertSame('second', $service->getToken());
    }

    #[Test]
    public function getToken_givenAToken_keepsItOutOfTheLogAndUnreadableInTheCache(): void
    {
        // Arrange
        Http::fake([self::TOKEN_URL => Http::response(['access_token' => self::TOKEN, 'expires_in' => 86399])]);

        // Act
        $this->createService()->getToken();

        // Assert
        $cached = Cache::get(BattleNetApplicationTokenService::CACHE_KEY);
        $this->assertIsString($cached);
        $this->assertStringNotContainsString(self::TOKEN, $cached);
        $this->assertSame(['cacheSeconds' => 86099], $this->loggedEvents->context('requestTokenReceived'));
    }

    /**
     * @param array<string, mixed> $context
     */
    #[Test]
    #[DataProvider('getToken_givenNoUsableAnswer_dataProvider')]
    public function getToken_givenNoUsableAnswer_returnsNullAndLogsOnlyTheReason(int $status, mixed $body, string $event, array $context): void
    {
        // Arrange
        Http::fake([self::TOKEN_URL => $status === 0
            ? static fn() => throw new ConnectionException(self::CLIENT_SECRET)
            : Http::response($body, $status),
        ]);

        // Act
        $token = $this->createService()->getToken();

        // Assert
        $this->assertNull($token);
        $this->assertSame([$event], $this->loggedEvents->names());
        $this->assertSame($context, $this->loggedEvents->context($event));
    }

    /**
     * @return array<string, array{int, mixed, string, array<string, mixed>}>
     */
    public static function getToken_givenNoUsableAnswer_dataProvider(): array
    {
        return [
            'wrong credentials' => [401, ['error' => 'invalid_client'], 'requestTokenRefused', ['status' => 401]],
            'outage'            => [503, 'Service Unavailable', 'requestTokenRefused', ['status' => 503]],
            'no token'          => [200, ['expires_in' => 86399], 'requestTokenRefused', ['status' => 200]],
            'no connection'     => [0, null, 'requestTokenFailed', ['exceptionClass' => ConnectionException::class]],
        ];
    }

    #[Test]
    public function getToken_givenNoCredentials_asksNothing(): void
    {
        // Arrange
        Http::fake();
        config(['services.battlenet.client_secret' => null]);

        // Act
        $token = $this->createService()->getToken();

        // Assert
        $this->assertNull($token);
        Http::assertNothingSent();
        $this->assertSame(['requestTokenNoCredentials'], $this->loggedEvents->names());
    }

    private function createService(): BattleNetApplicationTokenServiceInterface
    {
        $log                = $this->createStub(BattleNetApplicationTokenServiceLoggingInterface::class);
        $this->loggedEvents = LoggingFixtures::recordEvents($log);
        app()->instance(BattleNetApplicationTokenServiceLoggingInterface::class, $log);

        return app(BattleNetApplicationTokenServiceInterface::class);
    }
}
