<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use App\Service\Patreon\PatreonClient;
use Closure;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\RequestOptions;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Psr\Http\Message\RequestInterface;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\Traits\StallsHttpConnections;
use Tests\TestCases\PublicTestCase;

#[Group('Patreon')]
final class PatreonClientTest extends PublicTestCase
{
    use StallsHttpConnections;

    /** @var array<int, array{request: RequestInterface, options: array<string, mixed>}> */
    private array $sent = [];

    private PatreonApiServiceLoggingInterface&Stub $log;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->log = $this->createStubPublic(PatreonApiServiceLoggingInterface::class);
    }

    /**
     * @param Closure(PatreonClient): mixed $act
     */
    #[Test]
    #[DataProvider('requestProvider')]
    public function request_givenPatreonDoesNotAnswer_returnsFalseAfterOneTimeout(Closure $act): void
    {
        // Arrange
        $url = $this->openStalledServer();
        config([
            'keystoneguru.patreon.api_url'         => $url,
            'keystoneguru.patreon.oauth.token_url' => $url,
            'keystoneguru.patreon.timeout'         => 0.3,
        ]);
        $events    = LoggingFixtures::recordEvents($this->log);
        $startedAt = microtime(true);

        // Act
        $result = $act(new PatreonClient(new Client(), $this->log));

        // Assert
        $this->assertFalse($result);
        $this->assertLessThan(2, microtime(true) - $startedAt);
        $this->assertSame(1, $this->countStalledConnections(), 'A request that got no answer must not be repeated.');
        $this->assertSame(['sendNoAnswer'], $events->names());
        $context = $events->context('sendNoAnswer');
        $this->assertSame(ConnectException::class, $context['exceptionClass']);
        $this->assertSame(CURLE_OPERATION_TIMEDOUT, $context['errorNumber']);
        $this->assertStringContainsString('timed out', $context['errorText']);
    }

    /**
     * @param Closure(PatreonClient): mixed $act
     */
    #[Test]
    #[DataProvider('requestProvider')]
    public function request_givenARedirect_sendsWithTheConfiguredOptionsAndDoesNotFollowIt(Closure $act): void
    {
        // Arrange - a second answer would be there for a followed redirect
        $patreonClient = $this->createPatreonClient(new Response(302, ['Location' => 'https://patreon.test']), new Response(200, [], '{"data":[]}'));

        // Act
        $result = $act($patreonClient);

        // Assert
        $this->assertNull($result);
        $this->assertCount(1, $this->sent);
        $this->assertSame(3, $this->sent[0]['options'][RequestOptions::CONNECT_TIMEOUT]);
        $this->assertSame(10, $this->sent[0]['options'][RequestOptions::TIMEOUT]);
        $this->assertSame([CURLOPT_HTTP_VERSION => CURL_HTTP_VERSION_NONE], $this->sent[0]['options']['curl']);
        $this->assertSame('*/*', $this->sent[0]['request']->getHeaderLine('Accept'));
        $this->assertStringStartsWith('Patreon-PHP', $this->sent[0]['request']->getHeaderLine('User-Agent'));
    }

    /**
     * @return array<string, array{Closure(PatreonClient): mixed}>
     */
    public static function requestProvider(): array
    {
        return [
            'an api request'              => [static fn(PatreonClient $client): mixed => $client->get('access-token', 'identity')],
            'tokens from a code'          => [static fn(PatreonClient $client): mixed => $client->getTokensFromCode('code', 'https://keystone.guru/patreon-link')],
            'tokens from a refresh token' => [static fn(PatreonClient $client): mixed => $client->getTokensFromRefreshToken('refresh-token')],
        ];
    }

    #[Test]
    public function getTokensFromRefreshToken_givenATimeout_waitsThatLongInsteadOfTheConfiguredTimeout(): void
    {
        // Arrange
        $patreonClient = $this->createPatreonClient(new Response(200, [], '{}'));

        // Act
        $patreonClient->getTokensFromRefreshToken('refresh-token', 60);

        // Assert
        $this->assertSame(60, $this->sent[0]['options'][RequestOptions::TIMEOUT]);
        $this->assertSame(3, $this->sent[0]['options'][RequestOptions::CONNECT_TIMEOUT]);
    }

    #[Test]
    #[DataProvider('answerProvider')]
    public function get_givenAnAnswer_returnsItDecodedUnlessItIsAnErrorStatus(int $status, string $body, mixed $expected): void
    {
        // Arrange
        $patreonClient = $this->createPatreonClient(new Response($status, [], $body));

        // Act
        $result = $patreonClient->get('access-token', 'campaigns/1/members?fields%5Bmember%5D=email&page%5Bcursor%5D=a%2Bb');

        // Assert
        $this->assertSame($expected, $result);
        $request = $this->sent[0]['request'];
        $this->assertSame('GET', $request->getMethod());
        $this->assertSame('https://www.patreon.com/api/oauth2/v2/campaigns/1/members?fields%5Bmember%5D=email&page%5Bcursor%5D=a%2Bb', (string)$request->getUri());
        $this->assertSame('Bearer access-token', $request->getHeaderLine('Authorization'));
    }

    /**
     * @return array<string, array{int, string, mixed}>
     */
    public static function answerProvider(): array
    {
        return [
            'json'                     => [200, '{"data":[]}', ['data' => []]],
            'not json'                 => [200, '<html></html>', null],
            'a client error with json' => [401, '{"errors":[]}', '{"errors":[]}'],
            'a server error with html' => [502, '<html></html>', '<html></html>'],
        ];
    }

    /**
     * @param Closure(PatreonClient): mixed $act
     * @param array<string, string>         $expectedParams
     */
    #[Test]
    #[DataProvider('tokenRequestProvider')]
    public function getTokens_givenAnErrorStatus_returnsItDecoded(Closure $act, array $expectedParams): void
    {
        // Arrange
        config(['keystoneguru.patreon.oauth.client_id' => 'client-id', 'keystoneguru.patreon.oauth.secret' => 'client-secret']);
        $patreonClient = $this->createPatreonClient(new Response(401, [], '{"error":"invalid_grant"}'));

        // Act
        $result = $act($patreonClient);

        // Assert
        $this->assertSame(['error' => 'invalid_grant'], $result);
        $request = $this->sent[0]['request'];
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://api.patreon.com/oauth2/token', (string)$request->getUri());
        parse_str((string)$request->getBody(), $params);
        $this->assertSame([...$expectedParams, 'client_id' => 'client-id', 'client_secret' => 'client-secret'], $params);
    }

    /**
     * @return array<string, array{Closure(PatreonClient): mixed, array<string, string>}>
     */
    public static function tokenRequestProvider(): array
    {
        return [
            'from a code' => [
                static fn(PatreonClient $client): mixed => $client->getTokensFromCode('the-code', 'https://keystone.guru/patreon-link'),
                ['grant_type' => 'authorization_code', 'code' => 'the-code', 'redirect_uri' => 'https://keystone.guru/patreon-link'],
            ],
            'from a refresh token' => [
                static fn(PatreonClient $client): mixed => $client->getTokensFromRefreshToken('the-refresh-token'),
                ['grant_type' => 'refresh_token', 'refresh_token' => 'the-refresh-token'],
            ],
        ];
    }

    private function createPatreonClient(Response ...$responses): PatreonClient
    {
        $answers = array_map(fn(Response $response): Closure => function (RequestInterface $request, array $options) use ($response): Response {
            $this->sent[] = ['request' => $request, 'options' => $options];

            return $response;
        }, array_values($responses));

        return new PatreonClient(new Client(['handler' => HandlerStack::create(new MockHandler($answers))]), $this->log);
    }
}
