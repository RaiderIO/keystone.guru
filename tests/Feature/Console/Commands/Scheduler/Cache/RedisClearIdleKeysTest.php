<?php

namespace Tests\Feature\Console\Commands\Scheduler\Cache;

use App\Console\Commands\Scheduler\Cache\RedisClearIdleKeys;
use App\Service\Cache\CacheService;
use App\Service\Cache\CacheServiceInterface;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\Cache\Redis\RedisServiceInterface;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Redis\Connections\Connection;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

/**
 * The Redis layer is stubbed: Redis cannot fake a key's idle time, and the sweep must never touch real keys.
 */
#[Group('Console')]
#[Group('Cache')]
#[Group('RedisClearIdleKeys')]
#[Group(Tier::FULL)]
final class RedisClearIdleKeysTest extends PublicTestCase
{
    private const int IDLE_THRESHOLD_SECONDS = 86400;

    /** @var list<string> */
    private array $deletedKeys = [];

    #[Test]
    public function handle_givenPresenceKeyIdlePastTheThreshold_returnsKeyDeleted(): void
    {
        // Arrange
        $idleKey = $this->presenceKey('Idle123');
        $this->bindCacheServiceWithKeys([$idleKey => self::IDLE_THRESHOLD_SECONDS + 1]);

        // Act
        $this->artisan(RedisClearIdleKeys::class)
            ->expectsOutput('Cleared 1 keys')
            ->assertSuccessful();

        // Assert
        $this->assertSame([$idleKey], $this->deletedKeys);
    }

    #[Test]
    public function handle_givenPresenceKeyIdleForExactlyTheThreshold_returnsKeyKept(): void
    {
        // Arrange
        $idleKey     = $this->presenceKey('Idle123');
        $boundaryKey = $this->presenceKey('Bound12');
        $this->bindCacheServiceWithKeys([
            $idleKey     => self::IDLE_THRESHOLD_SECONDS + 1,
            $boundaryKey => self::IDLE_THRESHOLD_SECONDS,
        ]);

        // Act
        $this->artisan(RedisClearIdleKeys::class)->assertSuccessful();

        // Assert
        $this->assertSame([$idleKey], $this->deletedKeys);
    }

    private function presenceKey(string $publicKey): string
    {
        return sprintf(
            '%s%spresence-%s-route-edit.%s',
            config('database.redis.options.prefix'),
            config('cache.prefix'),
            config('app.type'),
            $publicKey,
        );
    }

    /**
     * @param array<string, int> $idleSecondsByKey
     */
    private function bindCacheServiceWithKeys(array $idleSecondsByKey): void
    {
        $redisService = $this->createStubPublic(RedisServiceInterface::class);
        $redisService->method('rawCommand')->willReturnCallback(
            function (Connection $redis, string $command, ...$params) use ($idleSecondsByKey): mixed {
                return match ($command) {
                    'SCAN'   => ['0', array_keys($idleSecondsByKey)],
                    'OBJECT' => $idleSecondsByKey[$params[1]],
                    'DEL'    => (function () use ($params): int {
                        array_push($this->deletedKeys, ...$params);

                        return count($params);
                    })(),
                    default => null,
                };
            },
        );

        app()->instance(
            CacheServiceInterface::class,
            new CacheService($redisService, $this->createStubPublic(CacheServiceLoggingInterface::class)),
        );
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));
    }
}
