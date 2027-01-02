<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use App\Service\Patreon\PatreonApiService;
use App\Service\Patreon\PatreonClient;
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

    /**
     * @param array<int, mixed>|null $expectedErrors Null when any error will do.
     */
    #[Test]
    #[DataProvider('failedResponseProvider')]
    public function getIdentity_givenAFailedResponse_returnsErrors(mixed $response, ?array $expectedErrors): void
    {
        // Arrange
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturn($response);

        // Act
        $result = $this->createPatreonApiService($patreonClient)->getIdentity('access-token');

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
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('getTokensFromCode')->willReturn($response);
        $patreonClient->method('getTokensFromRefreshToken')->willReturn($response);
        $patreonApiService = $this->createPatreonApiService($patreonClient);

        // Act
        $fromCode         = $patreonApiService->getAccessTokenFromCode('code', 'https://keystone.guru/patreon-link');
        $fromRefreshToken = $patreonApiService->getAccessTokenFromRefreshToken('refresh-token');

        // Assert
        $this->assertNotEmpty($fromCode['errors'] ?? null);
        $this->assertSame($expectedErrors ?? $fromCode['errors'], $fromCode['errors']);
        $this->assertSame($fromCode, $fromRefreshToken);
    }

    /**
     * The client returns the raw body for an error status, and false when the request got no answer.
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
            'no answer'               => [false, null],
            'an undecodable body'     => [null, null],
            'a json string'           => ['Service unavailable', null],
            'a json body with errors' => [['errors' => [['detail' => 'Unavailable']]], [['detail' => 'Unavailable']]],
        ];
    }

    #[Test]
    public function getIdentity_givenAMembership_returnsItWithTheEmailAddressAndLogsItsIdInstead(): void
    {
        // Arrange
        $events        = LoggingFixtures::recordEvents($this->log);
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturn([
            'data'     => ['id' => 'user-1', 'type' => 'user', 'attributes' => ['email' => self::PATRON_EMAIL]],
            'included' => [['id' => 'member-1', 'type' => 'member', 'attributes' => []]],
        ]);

        // Act
        $result = $this->createPatreonApiService($patreonClient)->getIdentity('access-token');

        // Assert
        $this->assertSame(self::PATRON_EMAIL, $result['included'][0]['attributes']['email'] ?? null);
        $this->assertSame(['memberId' => 'member-1'], $events->context('getIdentityUpdatedEmailAddress'));
        $this->assertSame(['hasErrors' => false, 'includedCount' => 1], $events->context('getIdentityEnd'));
    }

    #[Test]
    public function getCampaignMembers_givenAnUndecodableBody_logsItsSizeOnly(): void
    {
        // Arrange
        $events        = LoggingFixtures::recordEvents($this->log);
        $body          = sprintf('{"data":[{"attributes":{"email":"%s"', self::PATRON_EMAIL);
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturn($body);

        // Act
        $result = $this->createPatreonApiService($patreonClient)->getCampaignMembers('access-token');

        // Assert
        $this->assertTrue($result->truncated);
        $this->assertSame(
            ['responseType' => 'string', 'responseLength' => strlen($body)],
            $events->context('getAllPagesUnknownResponse'),
        );
    }

    private function createPatreonApiService(PatreonClient $patreonClient): PatreonApiService
    {
        return new PatreonApiService($patreonClient, $this->log);
    }
}
