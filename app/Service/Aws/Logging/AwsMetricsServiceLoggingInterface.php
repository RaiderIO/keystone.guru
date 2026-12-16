<?php

namespace App\Service\Aws\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getEcsServiceTaskCountsNotConfigured()
 * @method void getEcsServiceTaskCountsStart(string $cluster, int $serviceCount)
 * @method void getEcsServiceTaskCountsServiceFailed(string $arn, string $reason)
 * @method void getEcsServiceTaskCountsFailed(string $errorCode, string $exception)
 * @method void getEcsServiceTaskCountsEnd()
 * @method void getUserUploadsStorageNotConfigured()
 * @method void getUserUploadsStorageStart(string $bucketName)
 * @method void getUserUploadsStorageNoDataPoints()
 * @method void getUserUploadsStorageFailed(string $errorCode, string $exception)
 * @method void getUserUploadsStorageEnd()
 */
#[LogEvent('getEcsServiceTaskCountsNotConfigured', Level::Info)]
#[LogEvent('getEcsServiceTaskCountsStart')]
#[LogEvent('getEcsServiceTaskCountsServiceFailed', Level::Warning)]
#[LogEvent('getEcsServiceTaskCountsFailed', Level::Warning)]
#[LogEvent('getEcsServiceTaskCountsEnd')]
#[LogEvent('getUserUploadsStorageNotConfigured', Level::Info)]
#[LogEvent('getUserUploadsStorageStart')]
#[LogEvent('getUserUploadsStorageNoDataPoints', Level::Warning)]
#[LogEvent('getUserUploadsStorageFailed', Level::Warning)]
#[LogEvent('getUserUploadsStorageEnd')]
interface AwsMetricsServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
