<?php

namespace Tests\Feature\App\Service\Cache;

use App\Service\Cache\CacheService;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\Cache\Redis\RedisServiceInterface;
use Illuminate\Redis\Connections\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * Covers the Redis-hash card cache: every card variant of a route lives as a field in a single hash keyed
 * dungeonroute_card:{id}, so dropping a route's caches is a single bounded DEL regardless of variant count.
 */
#[Group('Cache')]
#[Group('CacheServiceHash')]
#[Group(Tier::FULL)]
final class CacheServiceHashTest extends PublicTestCase
{
    private function prefix(): string
    {
        return config('database.redis.options.prefix');
    }

    /**
     * Builds a CacheService whose Redis layer is fully mocked. Every rawCommand call is recorded, and the
     * HGET response is configurable so a hit and a miss can both be exercised without touching real Redis.
     *
     * @param  array<int, array{command: string, params: array<int, mixed>}> $recordedCommands
     * @return CacheService
     */
    private function makeCacheService(mixed $hgetResponse, array &$recordedCommands): CacheService
    {
        /** @var MockObject&RedisServiceInterface $redisService */
        $redisService = $this->createStubPublic(RedisServiceInterface::class);
        $redisService->method('rawCommand')->willReturnCallback(
            function (Connection $redis, string $command, ...$params) use ($hgetResponse, &$recordedCommands): mixed {
                $recordedCommands[] = ['command' => $command, 'params' => $params];

                return match ($command) {
                    'HGET'          => $hgetResponse,
                    'HSET'          => 1,
                    'EXPIRE', 'DEL' => 1,
                    default         => null,
                };
            },
        );

        /** @var MockObject&CacheServiceLoggingInterface $log */
        $log = $this->createStubPublic(CacheServiceLoggingInterface::class);

        return new CacheService($redisService, $log);
    }

    /**
     * @param  array<int, array{command: string, params: array<int, mixed>}> $recordedCommands
     * @return array<int, array<int, mixed>>
     */
    private function paramsForCommand(array $recordedCommands, string $command): array
    {
        return array_values(
            array_map(
                static fn(array $recorded): array => $recorded['params'],
                array_filter($recordedCommands, static fn(array $recorded): bool => $recorded['command'] === $command),
            ),
        );
    }

    #[Test]
    public function rememberInHash_givenCacheMiss_setsHashFieldAndReturnsClosureValue(): void
    {
        // Arrange
        $recordedCommands = [];
        // HGET returns false: phpredis reports a missing hash field as false.
        $cacheService = $this->makeCacheService(false, $recordedCommands);
        $closureCalls = 0;

        // Act
        $result = $cacheService->rememberInHash(
            'dungeonroute_card:123',
            'vertical:en_US_0_1_0',
            function () use (&$closureCalls): string {
                $closureCalls++;

                return '<div>card</div>';
            },
            '1 hour',
        );

        // Assert
        $this->assertSame('<div>card</div>', $result, 'The resolved value must be returned on a cache miss');
        $this->assertSame(1, $closureCalls, 'The closure must be called exactly once on a cache miss');

        $hsetCalls = $this->paramsForCommand($recordedCommands, 'HSET');
        $this->assertCount(1, $hsetCalls, 'A cache miss must write the field once via HSET');
        $this->assertSame($this->prefix() . 'dungeonroute_card:123', $hsetCalls[0][0], 'HSET must target the prefixed hash key');
        $this->assertSame('vertical:en_US_0_1_0', $hsetCalls[0][1], 'HSET must target the requested field');
        $this->assertSame('<div>card</div>', unserialize($hsetCalls[0][2]), 'HSET must store the serialized value');

        $expireCalls = $this->paramsForCommand($recordedCommands, 'EXPIRE');
        $this->assertCount(1, $expireCalls, 'A cache miss with a TTL must set the hash TTL via EXPIRE');
        $this->assertSame($this->prefix() . 'dungeonroute_card:123', $expireCalls[0][0], 'EXPIRE must target the prefixed hash key');
        $this->assertSame((string)(60 * 60), $expireCalls[0][1], 'A "1 hour" TTL must expire the hash after 3600 seconds');
        $this->assertSame('NX', $expireCalls[0][2], 'EXPIRE must leave the TTL of an existing hash alone');
    }

    #[Test]
    public function rememberInHash_givenCacheHit_returnsCachedValueWithoutRunningClosure(): void
    {
        // Arrange
        $recordedCommands = [];
        $cacheService     = $this->makeCacheService(serialize('<div>cached</div>'), $recordedCommands);
        $closureCalls     = 0;

        // Act
        $result = $cacheService->rememberInHash(
            'dungeonroute_card:123',
            'vertical:en_US_0_1_0',
            function () use (&$closureCalls): string {
                $closureCalls++;

                return '<div>fresh</div>';
            },
            '1 hour',
        );

        // Assert
        $this->assertSame('<div>cached</div>', $result, 'A cache hit must return the cached value');
        $this->assertSame(0, $closureCalls, 'The closure must not be called on a cache hit');
        $this->assertCount(0, $this->paramsForCommand($recordedCommands, 'HSET'), 'A cache hit must not write anything');
        $this->assertCount(0, $this->paramsForCommand($recordedCommands, 'EXPIRE'), 'A cache hit must not touch the TTL');
    }

    #[Test]
    public function rememberInHash_givenCachedFieldHoldingAnObject_returnsAnIncompleteClassWithoutInstantiatingIt(): void
    {
        // Arrange - every caller of this hash echoes rendered card HTML, so a serialized object can only
        // come from a tampered or foreign Redis value; unserialize() must not build the class for it.
        $recordedCommands = [];
        $cacheService     = $this->makeCacheService(serialize(new CacheServiceHashTestPayload()), $recordedCommands);

        // Act
        $result = $cacheService->rememberInHash(
            'dungeonroute_card:123',
            'vertical:en_US_0_1_0',
            static fn(): string => '<div>fresh</div>',
            '1 hour',
        );

        // Assert
        $this->assertInstanceOf(\__PHP_Incomplete_Class::class, $result, 'A serialized object must not be instantiated');
        $this->assertFalse(CacheServiceHashTestPayload::$wakeUpCalled, '__wakeup() must never run on a cached value');
    }

    #[Test]
    public function rememberInHash_givenAllowedClasses_returnsTheInstantiatedObject(): void
    {
        // Arrange
        $recordedCommands                          = [];
        CacheServiceHashTestPayload::$wakeUpCalled = false;
        $cacheService                              = $this->makeCacheService(serialize(new CacheServiceHashTestPayload()), $recordedCommands);

        try {
            // Act
            $result = $cacheService->rememberInHash(
                'dungeonroute_card:123',
                'vertical:en_US_0_1_0',
                static fn(): string => '<div>fresh</div>',
                '1 hour',
                [CacheServiceHashTestPayload::class],
            );

            // Assert
            $this->assertInstanceOf(CacheServiceHashTestPayload::class, $result, 'A caller-allowed class must be unserialized into that class');
            $this->assertTrue(CacheServiceHashTestPayload::$wakeUpCalled, '__wakeup() must run for a caller-allowed class');
        } finally {
            CacheServiceHashTestPayload::$wakeUpCalled = false;
        }
    }

    #[Test]
    public function dropHashCache_givenRouteKey_issuesSingleDel(): void
    {
        // Arrange
        $recordedCommands = [];
        $cacheService     = $this->makeCacheService(false, $recordedCommands);

        // Act
        $cacheService->dropHashCache('dungeonroute_card:123');

        // Assert - dropping every card variant of a route is exactly one DEL, regardless of variant count.
        $delCalls = $this->paramsForCommand($recordedCommands, 'DEL');
        $this->assertCount(1, $delCalls, 'Dropping a route hash must issue exactly one DEL');
        $this->assertSame($this->prefix() . 'dungeonroute_card:123', $delCalls[0][0], 'DEL must target the prefixed hash key');
    }
}

/**
 * Records whether unserialize() was allowed to build it. Declared here rather than as a fixture because
 * its only purpose is to be rejected by the cache's unserialize() call.
 */
final class CacheServiceHashTestPayload
{
    public static bool $wakeUpCalled = false;

    public function __wakeup(): void
    {
        self::$wakeUpCalled = true;
    }
}
