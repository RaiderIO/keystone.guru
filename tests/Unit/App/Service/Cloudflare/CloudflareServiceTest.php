<?php

namespace Tests\Unit\App\Service\Cloudflare;

use App\Service\Cache\CacheServiceInterface;
use App\Service\Cloudflare\Logging\CloudflareServiceLoggingInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\Exception;
use PHPUnit\Framework\MockObject\Stub;
use RedisException;
use RuntimeException;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\ServiceFixtures;
use Tests\TestCases\PublicTestCase;
use TypeError;

#[Group('CloudflareService')]
final class CloudflareServiceTest extends PublicTestCase
{
    private CacheServiceInterface&Stub $cacheService;

    /** @var array<string, array{value: mixed, ttl: mixed}> What $cacheService holds */
    private array $cache = [];

    /**
     * @throws Exception
     */
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->cache        = [];
        $this->cacheService = $this->createStubPublic(CacheServiceInterface::class);
        $this->cacheService->method('get')
            ->willReturnCallback(fn(string $key): mixed => $this->cache[$key]['value'] ?? null);
        $this->cacheService->method('set')
            ->willReturnCallback(function (string $key, mixed $value, mixed $ttl = null): bool {
                $this->cache[$key] = ['value' => $value, 'ttl' => $ttl];

                return true;
            });
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('CloudflareService')]
    public function getIpRangesV4_GivenNormalResponse_ShouldReturnIpV4Addresses(): void
    {
        // Arrange
        $response = $this->getResponse('ipsv4');

        $log    = LoggingFixtures::createCloudflareServiceLogging($this);
        $events = LoggingFixtures::recordEvents($log);

        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );

        $cloudflareService->expects($this->once())
            ->method('curlGet')
            ->with($this->stringEndsWith('/ips-v4'))
            ->willReturn($response);

        // Act
        $ipRanges = $cloudflareService->getIpRangesV4(false);

        // Assert
        $this->assertCount(15, $ipRanges);
        $this->assertSame('173.245.48.0/20', $ipRanges[0]);
        $this->assertSame('131.0.72.0/22', $ipRanges[14]);
        $this->assertSame(0, $events->count('getIpRangesInvalidIpAddress'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('CloudflareService')]
    public function getIpRangesV6_GivenNormalResponse_ShouldReturnIpV4Addresses(): void
    {
        // Arrange
        $response = $this->getResponse('ipsv6');

        $log    = LoggingFixtures::createCloudflareServiceLogging($this);
        $events = LoggingFixtures::recordEvents($log);

        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );

        $cloudflareService->expects($this->once())
            ->method('curlGet')
            ->with($this->stringEndsWith('/ips-v6'))
            ->willReturn($response);

        // Act
        $ipRanges = $cloudflareService->getIpRangesV6(false);

        // Assert
        $this->assertCount(7, $ipRanges);
        $this->assertSame('2400:cb00::/32', $ipRanges[0]);
        $this->assertSame('2c0f:f248::/32', $ipRanges[6]);
        $this->assertSame(0, $events->count('getIpRangesInvalidIpAddress'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('CloudflareService')]
    public function getIpRanges_GivenNormalResponse_ShouldReturnAllAddresses(): void
    {
        // Arrange
        $ipRangesV4 = [
            '173.245.48.0/20',
            '103.21.244.0/22',
        ];
        $ipRangesV6 = [
            '2400:cb00::/32',
            '2606:4700::/32',
        ];

        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['getIpRangesV4', 'getIpRangesV6'],
        );
        $cloudflareService->method('getIpRangesV4')
            ->willReturn($ipRangesV4);
        $cloudflareService->method('getIpRangesV6')
            ->willReturn($ipRangesV6);

        // Act
        $ipRanges = $cloudflareService->getIpRanges();

        // Assert
        $this->assertSame([...$ipRangesV4, ...$ipRangesV6], $ipRanges);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('CloudflareService')]
    public function getIpRangesV4_GivenInvalidResponse_ShouldReturnOnlyValidIpV4Addresses(): void
    {
        // Arrange
        $response = $this->getResponse('ipsv4_invalid_ip');

        $log    = LoggingFixtures::createCloudflareServiceLogging($this);
        $events = LoggingFixtures::recordEvents($log);

        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );

        $cloudflareService->method('curlGet')
            ->willReturn($response);

        // Act
        $ipRanges = $cloudflareService->getIpRangesV4(false);

        // Assert
        $this->assertCount(14, $ipRanges);
        $this->assertNotContains('error fetching ip from database', $ipRanges);
        $this->assertSame(1, $events->count('getIpRangesInvalidIpAddress'));
        $this->assertSame(['ipAddress' => 'error fetching ip from database'], $events->context('getIpRangesInvalidIpAddress'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('CloudflareService')]
    public function getIpRangesV4_GivenRequest_BoundsConnectAndResponseTimeouts(): void
    {
        // Arrange
        $log = $this->createStubPublic(CloudflareServiceLoggingInterface::class);

        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );

        $cloudflareService->expects($this->once())
            ->method('curlGet')
            ->with(
                $this->anything(),
                $this->callback(static fn(array $options): bool => ($options[CURLOPT_CONNECTTIMEOUT] ?? null) === 5
                    && ($options[CURLOPT_TIMEOUT] ?? null) === 5),
            )
            ->willReturn($this->getResponse('ipsv4'));

        // Act
        $cloudflareService->getIpRangesV4(false);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV4_givenIpV6Range_rejectsTheIpV6Range(): void
    {
        // Arrange
        $log    = LoggingFixtures::createCloudflareServiceLogging($this);
        $events = LoggingFixtures::recordEvents($log);

        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );

        $cloudflareService->method('curlGet')
            ->willReturn("173.245.48.0/20\n2400:cb00::/32\n");

        // Act
        $ipRanges = $cloudflareService->getIpRangesV4(false);

        // Assert
        $this->assertSame(['173.245.48.0/20'], $ipRanges);
        $this->assertSame(1, $events->count('getIpRangesInvalidIpAddress'));
        $this->assertSame(['ipAddress' => '2400:cb00::/32'], $events->context('getIpRangesInvalidIpAddress'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV6_givenIpV4Range_rejectsTheIpV4Range(): void
    {
        // Arrange
        $log    = LoggingFixtures::createCloudflareServiceLogging($this);
        $events = LoggingFixtures::recordEvents($log);

        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );

        $cloudflareService->method('curlGet')
            ->willReturn("2400:cb00::/32\n173.245.48.0/20\n");

        // Act
        $ipRanges = $cloudflareService->getIpRangesV6(false);

        // Assert
        $this->assertSame(['2400:cb00::/32'], $ipRanges);
        $this->assertSame(1, $events->count('getIpRangesInvalidIpAddress'));
        $this->assertSame(['ipAddress' => '173.245.48.0/20'], $events->context('getIpRangesInvalidIpAddress'));
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV4_givenRequest_requestsTheIpV4ListUrl(): void
    {
        // Arrange
        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );

        // Assert
        $cloudflareService->expects($this->once())
            ->method('curlGet')
            ->with('https://cloudflare.com/ips-v4', $this->anything())
            ->willReturn($this->getResponse('ipsv4'));

        // Act
        $cloudflareService->getIpRangesV4(false);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV6_givenRequest_requestsTheIpV6ListUrl(): void
    {
        // Arrange
        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );

        // Assert
        $cloudflareService->expects($this->once())
            ->method('curlGet')
            ->with('https://cloudflare.com/ips-v6', $this->anything())
            ->willReturn($this->getResponse('ipsv6'));

        // Act
        $cloudflareService->getIpRangesV6(false);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[Group('CloudflareService')]
    public function getIpRanges_givenUseCache_cachesEachAddressFamilyUnderItsOwnKey(): void
    {
        // Arrange - one shared key would serve the IPv4 list as the IPv6 one, and TrustProxies would trust neither
        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );
        $cloudflareService->method('curlGet')
            ->willReturnCallback(fn(string $url): string => str_ends_with($url, 'v4') ? "173.245.48.0/20\n" : "2400:cb00::/32\n");

        // Act
        $cloudflareService->getIpRanges();

        // Assert
        $this->assertSame([
            'cloudflare:ip-ranges:v4' => ['value' => ['173.245.48.0/20'], 'ttl' => 86400],
            'cloudflare:ip-ranges:v6' => ['value' => ['2400:cb00::/32'], 'ttl' => 86400],
        ], $this->cache);
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('addressFamily_DataProvider')]
    public function getIpRanges_givenFetchFails_returnsConfiguredRangesAndKeepsThemBriefly(string $method, string $version): void
    {
        // Arrange
        $fallbackIpRanges = $this->configureFallbackIpRanges($version);
        $log              = LoggingFixtures::createCloudflareServiceLogging($this);
        $events           = LoggingFixtures::recordEvents($log);

        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );

        // Assert - the second call is answered without another fetch
        $cloudflareService->expects($this->once())
            ->method('curlGet')
            ->willThrowException(new RuntimeException('Unable to fetch'));

        // Act
        $first  = $cloudflareService->$method();
        $second = $cloudflareService->$method();

        // Assert
        $this->assertSame($fallbackIpRanges, $first);
        $this->assertSame($fallbackIpRanges, $second);
        $this->assertSame(
            [sprintf('cloudflare:ip-ranges:%s', $version) => ['value' => $fallbackIpRanges, 'ttl' => 300]],
            $this->cache,
        );
        $this->assertSame(['getIpRangesFetchFailed'], $events->names());
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('addressFamily_DataProvider')]
    public function getIpRanges_givenAnswerWithoutRanges_returnsConfiguredRangesAndKeepsThemBriefly(string $method, string $version): void
    {
        // Arrange
        $fallbackIpRanges = $this->configureFallbackIpRanges($version);
        $log              = LoggingFixtures::createCloudflareServiceLogging($this);
        $events           = LoggingFixtures::recordEvents($log);

        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
            log: $log,
        );
        $cloudflareService->method('curlGet')
            ->willReturn("<!DOCTYPE html>\n<html>\n<body>Just a moment...</body>\n</html>\n");

        // Act
        $ipRanges = $cloudflareService->$method();

        // Assert - logged once, not once per line of the page
        $this->assertSame($fallbackIpRanges, $ipRanges);
        $this->assertSame(
            [sprintf('cloudflare:ip-ranges:%s', $version) => ['value' => $fallbackIpRanges, 'ttl' => 300]],
            $this->cache,
        );
        $this->assertSame(['getIpRangesNoValidRanges'], $events->names());
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('addressFamily_DataProvider')]
    public function getIpRanges_givenFetchFailsWithoutCache_returnsConfiguredRangesAndStoresNothing(string $method, string $version): void
    {
        // Arrange
        $fallbackIpRanges  = $this->configureFallbackIpRanges($version);
        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );
        $cloudflareService->method('curlGet')
            ->willThrowException(new RuntimeException('Unable to fetch'));

        // Act
        $ipRanges = $cloudflareService->$method(false);

        // Assert
        $this->assertSame($fallbackIpRanges, $ipRanges);
        $this->assertSame([], $this->cache);
    }

    /**
     * @return array<string, array{string, string}>
     */
    public static function addressFamily_DataProvider(): array
    {
        return [
            'IPv4' => ['getIpRangesV4', 'v4'],
            'IPv6' => ['getIpRangesV6', 'v6'],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    #[DataProvider('unusableCacheEntry_DataProvider')]
    public function getIpRangesV4_givenUnusableCacheEntry_replacesItWithThePublishedRanges(string $cacheKey, mixed $cachedValue): void
    {
        // Arrange
        $this->cache       = [$cacheKey => ['value' => $cachedValue, 'ttl' => null]];
        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );
        $cloudflareService->method('curlGet')
            ->willReturn("173.245.48.0/20\n");

        // Act
        try {
            $ipRanges = $cloudflareService->getIpRangesV4();
        } catch (TypeError $e) {
            $this->fail($e->getMessage());
        }

        // Assert
        $this->assertSame(['173.245.48.0/20'], $ipRanges);
        $this->assertSame(['value' => ['173.245.48.0/20'], 'ttl' => 86400], $this->cache['cloudflare:ip-ranges:v4'] ?? null);
    }

    /**
     * @return array<string, array{string, mixed}>
     */
    public static function unusableCacheEntry_DataProvider(): array
    {
        return [
            'empty list'                        => ['cloudflare:ip-ranges:v4', []],
            'no list'                           => ['cloudflare:ip-ranges:v4', '198.41.128.0/17'],
            'list under the key without expiry' => ['cloudflare:ip-ranges-v4', ['198.41.128.0/17']],
        ];
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV4_givenRangesInCache_returnsThemWithoutFetching(): void
    {
        // Arrange
        $this->cache       = ['cloudflare:ip-ranges:v4' => ['value' => ['198.41.128.0/17'], 'ttl' => 86400]];
        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );

        // Assert
        $cloudflareService->expects($this->never())->method('curlGet');

        // Act
        $ipRanges = $cloudflareService->getIpRangesV4();

        // Assert
        $this->assertSame(['198.41.128.0/17'], $ipRanges);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV4_givenFetchInProgress_servesConfiguredRangesToOtherRequests(): void
    {
        // Arrange - what another request finds in the cache while this one waits for the answer
        $fallbackIpRanges  = $this->configureFallbackIpRanges('v4');
        $duringFetch       = null;
        $cloudflareService = ServiceFixtures::getCloudflareServiceStub(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );
        $cloudflareService->method('curlGet')
            ->willReturnCallback(function () use (&$duringFetch): string {
                $duringFetch = $this->cache;

                return "173.245.48.0/20\n";
            });

        // Act
        $ipRanges = $cloudflareService->getIpRangesV4();

        // Assert
        $this->assertSame(['cloudflare:ip-ranges:v4' => ['value' => $fallbackIpRanges, 'ttl' => 300]], $duringFetch);
        $this->assertSame(['173.245.48.0/20'], $ipRanges);
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV4_givenCacheCannotBeWritten_returnsConfiguredRangesWithoutFetching(): void
    {
        // Arrange
        $fallbackIpRanges = $this->configureFallbackIpRanges('v4');
        $log              = LoggingFixtures::createCloudflareServiceLogging($this);
        $events           = LoggingFixtures::recordEvents($log);
        $cacheService     = $this->createStubPublic(CacheServiceInterface::class);
        $cacheService->method('get')->willReturn(null);
        $cacheService->method('set')->willThrowException(new RedisException('Connection refused'));

        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $cacheService,
            log: $log,
        );

        // Assert
        $cloudflareService->expects($this->never())->method('curlGet');

        // Act
        $ipRanges = $cloudflareService->getIpRangesV4();

        // Assert
        $this->assertSame($fallbackIpRanges, $ipRanges);
        $this->assertSame(['getIpRangesCacheFailed'], $events->names());
    }

    /**
     * @throws Exception
     */
    #[Test]
    public function getIpRangesV4_givenRequest_treatsAnErrorStatusAsAFailedFetch(): void
    {
        // Arrange
        $cloudflareService = ServiceFixtures::getCloudflareServiceMock(
            testCase: $this,
            methodsToMock: ['curlGet'],
            cacheService: $this->cacheService,
        );

        // Assert
        $cloudflareService->expects($this->once())
            ->method('curlGet')
            ->with($this->anything(), $this->callback(
                static fn(array $options): bool => ($options[CURLOPT_FAILONERROR] ?? null) === true,
            ))
            ->willReturn($this->getResponse('ipsv4'));

        // Act
        $cloudflareService->getIpRangesV4(false);
    }

    #[Test]
    public function config_givenFallbackRanges_matchesThePublishedLists(): void
    {
        // Arrange
        $published = [
            'v4' => explode("\n", trim($this->getResponse('ipsv4'))),
            'v6' => explode("\n", trim($this->getResponse('ipsv6'))),
        ];

        // Act
        $fallbackIpRanges = config('keystoneguru.trusted_proxies.cloudflare_fallback_ranges');

        // Assert
        $this->assertSame($published, $fallbackIpRanges);
    }

    /**
     * @return array<int, string>
     */
    private function configureFallbackIpRanges(string $version): array
    {
        $fallbackIpRanges = $version === 'v4' ? ['192.0.2.0/24'] : ['2001:db8::/32'];
        config()->set(sprintf('keystoneguru.trusted_proxies.cloudflare_fallback_ranges.%s', $version), $fallbackIpRanges);

        return $fallbackIpRanges;
    }

    private function getResponse(string $fileName): string
    {
        $response = file_get_contents(sprintf('%s/Fixtures/%s.txt', __DIR__, $fileName));
        $this->assertIsString($response);

        return $response;
    }
}
