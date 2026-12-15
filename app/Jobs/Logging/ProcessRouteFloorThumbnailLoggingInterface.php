<?php

namespace App\Jobs\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void handleStart(string $publicKey, int $dungeonRouteId, ?int $mappingVersionId, int $floorIndex, int $attempts)
 * @method void handleThumbnailGenerationPaused()
 * @method void handleCreateThumbnailError()
 * @method void handleThumbnailAlreadyUpToDate()
 * @method void handleMaxAttemptsReached()
 * @method void handleEnd(bool $result)
 */
#[LogEvent('handleStart')]
#[LogEvent('handleThumbnailGenerationPaused', Level::Info)]
#[LogEvent('handleCreateThumbnailError', Level::Warning)]
#[LogEvent('handleThumbnailAlreadyUpToDate', Level::Info)]
#[LogEvent('handleMaxAttemptsReached', Level::Warning)]
#[LogEvent('handleEnd')]
interface ProcessRouteFloorThumbnailLoggingInterface extends EventStructuredLoggingInterface
{
}
