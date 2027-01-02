<?php

namespace Tests\Feature\App\Service\Patreon;

use App\Service\Patreon\Dtos\PatreonPagedResponse;
use App\Service\Patreon\Logging\PatreonApiServiceLoggingInterface;
use App\Service\Patreon\PatreonApiService;
use App\Service\Patreon\PatreonClient;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Tests\TestCases\PublicTestCase;

/**
 * The pagination walk behind every campaign request.
 *
 * The behaviour under test is #4373's core defect: a page that failed after the first one used to
 * produce a clean-looking partial response, which the sync then treated as the complete campaign.
 */
#[Group('Patreon')]
#[Group('PatreonApiService')]
final class PatreonApiServiceGetAllPagesTest extends PublicTestCase
{
    #[Test]
    public function getAllPages_givenMultipleCleanPages_mergesDataAndIncludedFromEveryPage(): void
    {
        // Arrange
        $requestedSuffixes = [];
        $pages             = [
            [
                'data'     => [['id' => '1', 'type' => 'member']],
                'included' => [['id' => 't1', 'type' => 'tier']],
                'links'    => ['next' => 'https://patreon.test/next'],
                'meta'     => ['pagination' => ['cursors' => ['next' => 'cursor-2']]],
            ],
            [
                'data'     => [['id' => '2', 'type' => 'member']],
                'included' => [['id' => 't2', 'type' => 'tier']],
            ],
        ];
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturnCallback(
            static function (string $accessToken, string $suffix) use (&$requestedSuffixes, $pages): array {
                $requestedSuffixes[] = $suffix;

                return $pages[count($requestedSuffixes) - 1];
            },
        );

        // Act
        $result = $this->getAllPages($patreonClient);

        // Assert
        $this->assertFalse($result->truncated);
        $this->assertFalse($result->hasErrors());
        $this->assertSame(2, $result->pageCount);
        $this->assertSame(2, $result->rowCount);
        $this->assertSame(['1', '2'], array_column($result->response['data'], 'id'));
        // A campaign's tiers live in `included` - keeping only the last page's makes a tier unresolvable
        $this->assertSame(['t1', 't2'], array_column($result->response['included'], 'id'));
        // The second page is only reachable through the cursor the first page handed out
        $this->assertSame([
            'campaigns/1/members?include=currently_entitled_tiers',
            'campaigns/1/members?include=currently_entitled_tiers&page%5Bcursor%5D=cursor-2',
        ], $requestedSuffixes);
    }

    #[Test]
    public function getAllPages_givenAnUndecodablePageAfterTheFirst_reportsErrorsInsteadOfACleanPartial(): void
    {
        // Arrange - Patreon serving an HTML error page rather than JSON, mid-pagination
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturnOnConsecutiveCalls(
            [
                'data'  => [['id' => '1', 'type' => 'member']],
                'links' => ['next' => 'https://patreon.test/next'],
                'meta'  => ['pagination' => ['cursors' => ['next' => 'cursor-2']]],
            ],
            '<html><body>502 Bad Gateway</body></html>',
        );

        // Act
        $result = $this->getAllPages($patreonClient);

        // Assert
        $this->assertTrue($result->truncated);
        $this->assertTrue($result->hasErrors());
        $this->assertSame(1, $result->rowCount);
    }

    #[Test]
    public function getAllPages_givenAPageCarryingErrors_stopsAndKeepsTheErrors(): void
    {
        // Arrange
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturnOnConsecutiveCalls(
            [
                'data'  => [['id' => '1', 'type' => 'member']],
                'links' => ['next' => 'https://patreon.test/next'],
                'meta'  => ['pagination' => ['cursors' => ['next' => 'cursor-2']]],
            ],
            ['errors' => [['detail' => 'Rate limited']]],
        );

        // Act
        $result = $this->getAllPages($patreonClient);

        // Assert
        $this->assertTrue($result->truncated);
        $this->assertTrue($result->hasErrors());
        $this->assertSame([['detail' => 'Rate limited']], $result->response['errors']);
        $this->assertSame(2, $result->pageCount);
        $this->assertSame(['1'], array_column($result->response['data'], 'id'));
    }

    #[Test]
    public function getAllPages_givenAnErrorStatusThatNamesNoErrors_stopsAndReportsErrors(): void
    {
        // Arrange - the client hands over the raw body for an error status
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturnOnConsecutiveCalls(
            [
                'data'  => [['id' => '1', 'type' => 'member']],
                'links' => ['next' => 'https://patreon.test/next'],
                'meta'  => ['pagination' => ['cursors' => ['next' => 'cursor-2']]],
            ],
            '{"message":"Too many requests"}',
        );

        // Act
        $result = $this->getAllPages($patreonClient);

        // Assert
        $this->assertTrue($result->truncated);
        $this->assertTrue($result->hasErrors());
        $this->assertSame(1, $result->rowCount);
    }

    #[Test]
    public function getAllPages_givenNoAnswerAfterTheFirstPage_reportsAFailedRequest(): void
    {
        // Arrange
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturnOnConsecutiveCalls(
            [
                'data'  => [['id' => '1', 'type' => 'member']],
                'links' => ['next' => 'https://patreon.test/next'],
                'meta'  => ['pagination' => ['cursors' => ['next' => 'cursor-2']]],
            ],
            false,
        );

        // Act
        $result = $this->getAllPages($patreonClient);

        // Assert
        $this->assertTrue($result->truncated);
        $this->assertTrue($result->requestFailed);
        $this->assertSame(
            [['detail' => 'Page 2 of "campaigns/1/members?include=currently_entitled_tiers" got no answer']],
            $result->response['errors'],
        );
    }

    #[Test]
    public function getAllPages_givenANextLinkWithoutACursor_treatsItAsTruncated(): void
    {
        // Arrange - a next page we are told about but cannot ask for
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturn([
            'data'  => [['id' => '1', 'type' => 'member']],
            'links' => ['next' => 'https://patreon.test/next'],
            'meta'  => ['pagination' => ['cursors' => []]],
        ]);

        // Act
        $result = $this->getAllPages($patreonClient);

        // Assert
        $this->assertTrue($result->truncated);
        $this->assertTrue($result->hasErrors());
    }

    #[Test]
    public function getAllPages_givenASinglePageOfResults_reportsNoTruncation(): void
    {
        // Arrange
        $patreonClient = $this->createStubPublic(PatreonClient::class);
        $patreonClient->method('get')->willReturn(['data' => [['id' => '1', 'type' => 'member']]]);

        // Act
        $result = $this->getAllPages($patreonClient);

        // Assert
        $this->assertFalse($result->truncated);
        $this->assertFalse($result->hasErrors());
        $this->assertSame(1, $result->pageCount);
    }

    private function getAllPages(PatreonClient $patreonClient): PatreonPagedResponse
    {
        $patreonApiService = new PatreonApiService($patreonClient, $this->createStubPublic(PatreonApiServiceLoggingInterface::class));

        $method = new ReflectionMethod($patreonApiService, 'getAllPages');

        /** @var PatreonPagedResponse $result */
        $result = $method->invoke($patreonApiService, 'access-token', 'campaigns/1/members?include=currently_entitled_tiers');

        return $result;
    }
}
