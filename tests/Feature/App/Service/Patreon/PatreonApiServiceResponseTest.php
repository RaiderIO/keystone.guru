<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use App\Service\Patreon\PatreonApiService;
use Closure;
use Patreon\API;
use Patreon\OAuth;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Stub;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

#[Group('Patreon')]
#[Group('PatreonApiService')]
final class PatreonApiServiceResponseTest extends PublicTestCase
{
    private const string PATRON_EMAIL = 'patreonapiserviceresponsetest@keystone.guru';

    private PatreonApiServiceLoggingInterface&Stub $log;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->log = $this->createStubPublic(PatreonApiServiceLoggingInterface::class);
    }

    #[\Override]
    protected function tearDown(): void
    {
        API::$request_cache = [];

        parent::tearDown();
    }

    /**
     * @param array<int, mixed>|null $expectedErrors Null when any error will do.
     */
    #[Test]
    #[DataProvider('failedResponseProvider')]
    public function getIdentity_givenAFailedResponse_returnsErrors(mixed $response, ?array $expectedErrors): void
    {
        // Arrange
        $apiClient = $this->createStubPublic(API::class);
        $apiClient->method('get_data')->willReturn($response);

        // Act
        $result = $this->createPatreonApiService(apiClient: $apiClient)->getIdentity('access-token');

        // Assert
        $this->assertNotEmpty($result['errors'] ?? null);
        $this->assertSame($expectedErrors ?? $result['errors'], $result['errors']);
    }

    /**
     * @param array<int, mixed>|null $expectedErrors
     */
    #[Test]
    #[DataProvider('failedTokenResponseProvider')]
    public function getAccessToken_givenAFailedResponse_returnsErrors(mixed $response, ?array $expectedErrors): void
    {
        // Arrange
        $oAuthClient = $this->createStubPublic(OAuth::class);
        $oAuthClient->method('get_tokens')->willReturn($response);
        $oAuthClient->method('refresh_token')->willReturn($response);
        $patreonApiService = $this->createPatreonApiService(oAuthClient: $oAuthClient);

        // Act
        $fromCode         = $patreonApiService->getAccessTokenFromCode('code', 'https://keystone.guru/patreon-link');
        $fromRefreshToken = $patreonApiService->getAccessTokenFromRefreshToken('refresh-token');

        // Assert
        $this->assertNotEmpty($fromCode['errors'] ?? null);
        $this->assertSame($expectedErrors ?? $fromCode['errors'], $fromCode['errors']);
        $this->assertSame($fromCode, $fromRefreshToken);
    }

    /**
     * The library returns the raw body for an error status, and false when the request got no answer.
     *
     * @return array<string, array{mixed, array<int, mixed>|null}>
     */
    public static function failedResponseProvider(): array
    {
        return [
            'an html error page'        => ['<html><body>502 Bad Gateway</body></html>', null],
            'a json body with errors'   => ['{"errors":[{"detail":"Unauthorized"}]}', [['detail' => 'Unauthorized']]],
            'a json body of other keys' => ['{"message":"Service unavailable"}', null],
            'a json string'             => ['"Service unavailable"', null],
            'an empty body'             => ['', null],
            'no answer'                 => [false, null],
            'an undecodable body'       => [null, null],
        ];
    }

    /**
     * @return array<string, array{mixed, array<int, mixed>|null}>
     */
    public static function failedTokenResponseProvider(): array
    {
        return [
            'an undecodable body'     => [null, null],
            'a json string'           => ['Service unavailable', null],
            'a json body with errors' => [['errors' => [['detail' => 'Unavailable']]], [['detail' => 'Unavailable']]],
        ];
    }

    #[Test]
    public function getIdentity_givenAMembership_returnsItWithTheEmailAddressAndLogsItsIdInstead(): void
    {
        // Arrange
        $events    = LoggingFixtures::recordEvents($this->log);
        $apiClient = $this->createStubPublic(API::class);
        $apiClient->method('get_data')->willReturn([
            'data'     => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['email' => self::PATRON_EMAIL]],
            'included' => [['id' => 'member-1', 'type' => 'member', 'attributes' => []]],
        ]);

        // Act
        $result = $this->createPatreonApiService(apiClient: $apiClient)->getIdentity('access-token');

        // Assert
        $this->assertSame(self::PATRON_EMAIL, $result['included'][0]['attributes']['email'] ?? null);
        $this->assertSame(['memberId' => 'member-1'], $events->context('getIdentityUpdatedEmailAddress'));
        $this->assertSame(['hasErrors' => false, 'includedCount' => 1], $events->context('getIdentityEnd'));
    }

    #[Test]
    public function getCampaignMembers_givenAnUndecodableBody_logsItsSizeOnly(): void
    {
        // Arrange
        $events    = LoggingFixtures::recordEvents($this->log);
        $body      = sprintf('{"data":[{"attributes":{"email":"%s"', self::PATRON_EMAIL);
        $apiClient = $this->createStubPublic(API::class);
        $apiClient->method('get_data')->willReturn($body);

        // Act
        $result = $this->createPatreonApiService(apiClient: $apiClient)->getCampaignMembers('access-token');

        // Assert
        $this->assertTrue($result->truncated);
        $this->assertSame(
            ['responseType' => 'string', 'responseLength' => strlen($body)],
            $events->context('getAllPagesUnknownResponse'),
        );
    }

    /**
     * @param Closure(PatreonApiService): mixed $act
     */
    #[Test]
    #[DataProvider('requestProvider')]
    public function request_givenAnEarlierAnswerToTheSameRequest_sendsTheRequestToPatreonAgain(Closure $act): void
    {
        // Arrange - the library itself, with an endpoint that refuses the connection
        $apiClient = new class('access-token') extends API {
            public string $lastSuffix = '';

            /** @param string $suffix */
            public function get_data($suffix): mixed
            {
                $this->lastSuffix = $suffix;

                return parent::get_data($suffix);
            }
        };
        $apiClient->api_endpoint = 'http://127.0.0.1:1/';
        $patreonApiService       = $this->createPatreonApiService(apiClient: $apiClient);
        $act($patreonApiService);

        $earlierAnswer      = ['data' => ['attributes' => ['email' => self::PATRON_EMAIL]]];
        API::$request_cache = [md5($apiClient->api_endpoint . $apiClient->lastSuffix) => $earlierAnswer];
        $this->assertSame($earlierAnswer, $apiClient->get_data($apiClient->lastSuffix));

        // Act
        $result = $act($patreonApiService);

        // Assert
        $this->assertArrayHasKey('errors', $result);
        $this->assertArrayNotHasKey('data', $result);
        $this->assertSame([], API::$request_cache);
    }

    /**
     * @return array<string, array{Closure(PatreonApiService): mixed}>
     */
    public static function requestProvider(): array
    {
        return [
            'identity'           => [static fn(PatreonApiService $service) => $service->getIdentity('access-token')],
            'campaign members'   => [static fn(PatreonApiService $service) => $service->getCampaignMembers('access-token')->response],
            'tiers and benefits' => [static fn(PatreonApiService $service) => $service->getCampaignTiersAndBenefits('access-token')->response],
        ];
    }

    private function createPatreonApiService(?API $apiClient = null, ?OAuth $oAuthClient = null): PatreonApiService
    {
        return new class($this->log, $apiClient ?? $this->createStubPublic(API::class), $oAuthClient ?? $this->createStubPublic(OAuth::class)) extends PatreonApiService {
            public function __construct(
                PatreonApiServiceLoggingInterface $log,
                private readonly API              $apiClient,
                private readonly OAuth            $oAuthClient,
            ) {
                parent::__construct($log);
            }

            protected function getApiClient(string $accessToken): API
            {
                return $this->apiClient;
            }

            protected function getOAuthClient(): OAuth
            {
                return $this->oAuthClient;
            }
        };
    }
}
