<?php

namespace Tests\Feature\App\Service\Cache;

use App\Service\Cache\CacheService;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\Cache\Redis\RedisServiceInterface;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use RedisException;
use Tests\Fixtures\LoggingFixtures;
use Tests\TestCases\PublicTestCase;

/**
 * Covers #3914: a dropped Redis connection must degrade CacheService to a cache miss rather than
 * propagate out as a 500.
 */
#[Group('Cache')]
#[Group('CacheServiceRedisResilience')]
final class CacheServiceRedisResilienceTest extends PublicTestCase
{
    private function makeCacheService(CacheServiceLoggingInterface $log): CacheService
    {
        /** @var MockObject&RedisServiceInterface $redisService */
        $redisService = $this->createStubPublic(RedisServiceInterface::class);

        return new CacheService($redisService, $log);
    }

    #[Test]
    public function get_givenRedisConnectionFails_returnsNullInsteadOfThrowing(): void
    {
        // Arrange
        Cache::shouldReceive('get')->once()->andThrow(new RedisException('Connection timed out'));

        /** @var MockObject&CacheServiceLoggingInterface $log */
        $log          = $this->createStubPublic(CacheServiceLoggingInterface::class);
        $loggedEvents = LoggingFixtures::recordEvents($log);

        $cacheService = $this->makeCacheService($log);

        // Act
        $result = $cacheService->get('some:key');

        // Assert
        $this->assertNull($result, 'A dropped Redis connection must degrade to a cache miss, not propagate');
        $this->assertSame(['getFailedRedisConnection'], $loggedEvents->names());
        $this->assertSame('some:key', $loggedEvents->context('getFailedRedisConnection')['key']);
        $this->assertInstanceOf(RedisException::class, $loggedEvents->context('getFailedRedisConnection')['e']);
    }

    #[Test]
    public function remember_givenRedisConnectionFailsOnRead_stillReturnsFreshlyComputedValue(): void
    {
        // Arrange
        Cache::shouldReceive('get')->once()->andThrow(new RedisException('Connection timed out'));
        Cache::shouldReceive('set')->once()->andReturn(true);

        /** @var MockObject&CacheServiceLoggingInterface $log */
        $log          = $this->createStubPublic(CacheServiceLoggingInterface::class);
        $loggedEvents = LoggingFixtures::recordEvents($log);

        $cacheService = $this->makeCacheService($log);
        $closureCalls = 0;

        // Act
        $result = $cacheService->remember('some:key', function () use (&$closureCalls) {
            $closureCalls++;

            return 'fresh value';
        });

        // Assert
        $this->assertSame('fresh value', $result);
        $this->assertSame(1, $closureCalls, 'A degraded read must still recompute the value once');
        $this->assertSame(['getFailedRedisConnection'], $loggedEvents->names());
    }

    #[Test]
    public function remember_givenRedisConnectionFailsOnWrite_stillReturnsFreshlyComputedValue(): void
    {
        // Arrange
        Cache::shouldReceive('get')->once()->andReturn(null);
        Cache::shouldReceive('set')->once()->andThrow(new RedisException('Connection timed out'));

        /** @var MockObject&CacheServiceLoggingInterface $log */
        $log          = $this->createStubPublic(CacheServiceLoggingInterface::class);
        $loggedEvents = LoggingFixtures::recordEvents($log);

        $cacheService = $this->makeCacheService($log);
        $closureCalls = 0;

        // Act
        $result = $cacheService->remember('some:key', function () use (&$closureCalls) {
            $closureCalls++;

            return 'fresh value';
        });

        // Assert - an uncacheable value must still reach the caller
        $this->assertSame('fresh value', $result);
        $this->assertSame(1, $closureCalls);
        $this->assertSame(['rememberFailedToSetCache'], $loggedEvents->names());
        $this->assertSame('some:key', $loggedEvents->context('rememberFailedToSetCache')['key']);
        $this->assertInstanceOf(RedisException::class, $loggedEvents->context('rememberFailedToSetCache')['e']);
    }

    #[Test]
    public function remember_givenCacheRefusesTheWrite_stillReturnsFreshlyComputedValue(): void
    {
        // Arrange
        Cache::shouldReceive('get')->once()->andReturn(null);
        Cache::shouldReceive('set')->once()->andReturn(false);

        /** @var MockObject&CacheServiceLoggingInterface $log */
        $log          = $this->createStubPublic(CacheServiceLoggingInterface::class);
        $cacheService = $this->makeCacheService($log);

        // Act
        $result = $cacheService->remember('some:key', fn() => 'fresh value');

        // Assert
        $this->assertSame('fresh value', $result);
    }
}
