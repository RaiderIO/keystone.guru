<?php

namespace App\Service\Cache;

use App\Logic\Utils\Counter;
use App\Logic\Utils\Stopwatch;
use App\Service\Cache\Logging\CacheServiceLoggingInterface;
use App\Service\Cache\Redis\RedisServiceInterface;
use Closure;
use Override;
use Psr\SimpleCache\InvalidArgumentException;

class DevCacheService extends CacheService
{
    public function __construct(
        RedisServiceInterface        $redisService,
        CacheServiceLoggingInterface $log,
    ) {
        parent::__construct($redisService, $log);

        $this->setBypassCache(true);
    }

    #[Override]
    public function get(string $key): mixed
    {
        $result = parent::get($key);
        Counter::increase(sprintf('cacheservice[%s]:%s', $key, $result === null ? 'miss' : 'hit'));

        return $result;
    }

    /**
     * @template T
     *
     * @param  (Closure(): T)|T $value
     * @return T
     *
     * @throws InvalidArgumentException
     */
    #[Override]
    public function rememberWhen(bool $condition, string $key, mixed $value, mixed $ttl = null): mixed
    {
        $measureKey = sprintf('cacheservice-rememberwhen[%s]:%s', $key, $condition ? 'pass' : 'fail');
        Counter::increase($measureKey);
        Stopwatch::start($measureKey);
        $result = parent::rememberWhen($condition, $key, $value, $ttl);
        Stopwatch::pause($measureKey);

        return $result;
    }

    /**
     * @template T
     *
     * @param  (Closure(): T)|T $value
     * @return T
     */
    #[Override]
    public function remember(string $key, mixed $value, mixed $ttl = null): mixed
    {
        $measureKey = sprintf('cacheservice-remember[%s]', $key);
        Counter::increase($measureKey);
        Stopwatch::start($measureKey);
        $result = parent::remember($key, $value, $ttl);
        Stopwatch::pause($measureKey);

        return $result;
    }
}
