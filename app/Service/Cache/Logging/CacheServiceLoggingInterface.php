<?php

namespace App\Service\Cache\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getFailedRedisConnection(string $key, \Throwable $e)
 * @method void rememberFailedToSetCache(string $key, \Throwable $e)
 * @method void rememberFailedToAcquireLock(string $key, \Throwable $e)
 * @method void deleteKeysByPatternStart(?string $connection, ?int $seconds)
 * @method void deleteKeysByPatternScanFailed(int $nextKey)
 * @method void deleteKeysByPatternRegexError(string $regex, string $redisKey)
 * @method void deleteKeysByPatternFailedToDeleteAllKeys(int $amount, int $total)
 * @method void deleteKeysByPatternProgress(int $index, int $deletedKeysCount)
 * @method void deleteKeysByPatternEnd(int $deletedKeysCount)
 */
#[LogEvent('getFailedRedisConnection', Level::Error)]
#[LogEvent('rememberFailedToSetCache', Level::Error)]
#[LogEvent('rememberFailedToAcquireLock', Level::Error)]
#[LogEvent('deleteKeysByPatternStart')]
#[LogEvent('deleteKeysByPatternScanFailed', Level::Warning)]
#[LogEvent('deleteKeysByPatternRegexError', Level::Error)]
#[LogEvent('deleteKeysByPatternFailedToDeleteAllKeys', Level::Error)]
#[LogEvent('deleteKeysByPatternProgress', Level::Debug)]
#[LogEvent('deleteKeysByPatternEnd')]
interface CacheServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
