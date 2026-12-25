<?php

namespace App\Service\DungeonRoute\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * @method void createThumbnailStart(string $publicKey, int $floorIndex, int $attempts)
 * @method void createThumbnailEnd()
 * @method void createThumbnailCustomStart(string $publicKey, int $floorIndex, int $attempts, ?int $viewportWidth, ?int $viewportHeight, ?int $imageWidth, ?int $imageHeight, ?float $zoomLevel, ?int $quality)
 * @method void createThumbnailCustomEnd()
 * @method void doCreateThumbnailStart(string $publicKey, int $floorIndex, string $targetFolder, ?int $viewportWidth, ?int $viewportHeight, ?int $imageWidth, ?int $imageHeight, ?float $zoomLevel, ?int $quality)
 * @method void doCreateThumbnailMaintenanceMode()
 * @method void doCreateThumbnailRedirectedRemoteDiskFromLocal(string $disk)
 * @method void doCreateThumbnailFileNotFoundDidPuppeteerDownloadChromium(string $tmpFile)
 * @method void doCreateThumbnailRescale(string $tmpFile, string $target)
 * @method void doCreateThumbnailRemovedOldPngFile()
 * @method void attachThumbnailToDungeonRouteSuccess(string $target, bool $fileExists)
 * @method void doCreateThumbnailException(\Throwable|\Exception $e)
 * @method void doCreateThumbnailRemovedTmpFileSuccess()
 * @method void doCreateThumbnailRemovedTmpFileFailure()
 * @method void queueThumbnailRefreshPaused(string $publicKey)
 * @method void queueThumbnailRefreshMappingVersionNull(string $publicKey)
 * @method void queueThumbnailRefreshDispatchedJob(string $publicKey, int $index, bool $force)
 * @method void queueThumbnailRefreshDispatchException(string $publicKey, int $index, \Throwable $exception)
 * @method void dungeonRoutesDisplayedStampLastAccessedAtException(\Throwable $exception)
 * @method void expireInactiveThumbnailsException(int $dungeonRouteId, \Throwable $exception)
 * @method void expireHeroThumbnailsException(int $thumbnailId, \Throwable $exception)
 * @method void doCreateThumbnailEnd()
 * @method void attachThumbnailToDungeonRouteDeleteExistingThumbnail(int $id, ?int $fileId, ?string $fileDisk, ?string $filePath, ?bool $deleteResult)
 * @method void copyThumbnailsException(string $sourcePublicKey, string $targetPublicKey, int $id, \Exception $exception)
 */
#[LogEvent('createThumbnailStart')]
#[LogEvent('createThumbnailEnd')]
#[LogEvent('createThumbnailCustomStart')]
#[LogEvent('createThumbnailCustomEnd')]
#[LogEvent('doCreateThumbnailStart')]
#[LogEvent('doCreateThumbnailMaintenanceMode', Level::Info)]
#[LogEvent('doCreateThumbnailRedirectedRemoteDiskFromLocal', Level::Info)]
#[LogEvent('doCreateThumbnailFileNotFoundDidPuppeteerDownloadChromium', Level::Warning)]
#[LogEvent('doCreateThumbnailRescale', Level::Debug)]
#[LogEvent('doCreateThumbnailRemovedOldPngFile', Level::Debug)]
#[LogEvent('attachThumbnailToDungeonRouteSuccess', Level::Info)]
#[LogEvent('doCreateThumbnailException', Level::Error)]
#[LogEvent('doCreateThumbnailRemovedTmpFileSuccess', Level::Debug)]
#[LogEvent('doCreateThumbnailRemovedTmpFileFailure', Level::Warning)]
#[LogEvent('queueThumbnailRefreshPaused', Level::Debug)]
#[LogEvent('queueThumbnailRefreshMappingVersionNull', Level::Error)]
#[LogEvent('queueThumbnailRefreshDispatchedJob', Level::Info)]
#[LogEvent('queueThumbnailRefreshDispatchException', Level::Error)]
#[LogEvent('dungeonRoutesDisplayedStampLastAccessedAtException', Level::Warning)]
#[LogEvent('expireInactiveThumbnailsException', Level::Error)]
#[LogEvent('expireHeroThumbnailsException', Level::Error)]
#[LogEvent('doCreateThumbnailEnd')]
#[LogEvent('attachThumbnailToDungeonRouteDeleteExistingThumbnail', Level::Debug)]
#[LogEvent('copyThumbnailsException', Level::Error)]
interface ThumbnailServiceLoggingInterface extends EventStructuredLoggingInterface
{
    public function doCreateThumbnailProcessStart(string $commandLine): void;

    public function doCreateThumbnailBlankImageRejected(string $tmpFile, string $previewUrl, string $variant): void;

    public function doCreateThumbnailError(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void;

    public function doCreateThumbnailErrorWillRetry(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void;

    public function doCreateThumbnailProcessTimedOut(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void;

    public function doCreateThumbnailProcessTimedOutWillRetry(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void;

    public function doCreateThumbnailRecoveredAfterReload(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void;
}
