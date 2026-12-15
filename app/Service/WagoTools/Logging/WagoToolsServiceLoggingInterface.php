<?php

namespace App\Service\WagoTools\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void getLatestBuildRequestFailed(string $product)
 * @method void getLatestBuildUnknownProduct(string $product)
 * @method void getLatestBuildInvalidResponse(string $product)
 * @method void getBuildReleasedAtRequestFailed(string $product, string $build)
 * @method void getBuildReleasedAtNotFound(string $product, string $build)
 * @method void getBuildReleasedAtInvalidResponse(string $product, string $build)
 * @method void getTableCsvPathCacheHit(string $table, string $build)
 * @method void downloadTableStart(string $table, string $build)
 * @method void downloadTableEnd()
 * @method void downloadTableFailed(string $url, int $httpCode, string $curlError)
 * @method void getIconFileNamesByFileDataIdsStart(int $fileDataIdCount)
 * @method void getIconFileNamesByFileDataIdsNotFound(int $fileDataId)
 * @method void getIconFileNamesByFileDataIdsEnd()
 */
#[LogEvent('getLatestBuildRequestFailed', Level::Error)]
#[LogEvent('getLatestBuildUnknownProduct', Level::Error)]
#[LogEvent('getLatestBuildInvalidResponse', Level::Error)]
#[LogEvent('getBuildReleasedAtRequestFailed', Level::Error)]
#[LogEvent('getBuildReleasedAtNotFound', Level::Warning)]
#[LogEvent('getBuildReleasedAtInvalidResponse', Level::Error)]
#[LogEvent('getTableCsvPathCacheHit', Level::Debug)]
#[LogEvent('downloadTableStart')]
#[LogEvent('downloadTableEnd')]
#[LogEvent('downloadTableFailed', Level::Error)]
#[LogEvent('getIconFileNamesByFileDataIdsStart')]
#[LogEvent('getIconFileNamesByFileDataIdsNotFound', Level::Warning)]
#[LogEvent('getIconFileNamesByFileDataIdsEnd')]
interface WagoToolsServiceLoggingInterface extends EventStructuredLoggingInterface
{
}
