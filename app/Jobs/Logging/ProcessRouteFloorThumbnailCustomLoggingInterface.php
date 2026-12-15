<?php

namespace App\Jobs\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void handleStart(string $publicKey, int $floorIndex, int $id, int $attempts, ?int $viewportWidth, ?int $viewportHeight, ?int $imageWidth, ?int $imageHeight, ?float $zoomLevel, ?int $quality)
 * @method void handleCreateCustomThumbnailError()
 * @method void handleFinishedProcessing()
 * @method void handleMaxAttemptsReached()
 * @method void handleEnd()
 */
#[LogEvent('handleStart')]
#[LogEvent('handleCreateCustomThumbnailError', Level::Error)]
#[LogEvent('handleFinishedProcessing', Level::Debug)]
#[LogEvent('handleMaxAttemptsReached', Level::Warning)]
#[LogEvent('handleEnd')]
interface ProcessRouteFloorThumbnailCustomLoggingInterface extends EventStructuredLoggingInterface
{
}
