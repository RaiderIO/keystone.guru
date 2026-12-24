<?php

namespace App\Jobs\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * handleParseError's `exceptionClass` and `message` must keep exactly those names: they are the context keys the
 * error tracker fingerprints and tags on, see {@see \App\Logging\Handlers\FingerprintsStructuredErrorsHandler}.
 *
 * @method void handleStart(string $s3Bucket, string $s3FilePath, int $combatLogVersion)
 * @method void handleDownloaded(string $tempPath)
 * @method void handleFileWriteFailed(string $tempPath)
 * @method void handleParseError(int $combatLogVersion, string $message, string $exceptionClass, string $filePath)
 * @method void handleEnd(bool $result)
 */
#[LogEvent('handleStart')]
#[LogEvent('handleDownloaded')]
#[LogEvent('handleFileWriteFailed', Level::Error)]
#[LogEvent('handleParseError', Level::Error)]
#[LogEvent('handleEnd')]
interface ProcessCombatLogPartLoggingInterface extends EventStructuredLoggingInterface
{
}
