<?php

namespace App\Service\DungeonRoute;

use App\Jobs\ProcessRouteFloorThumbnail;
use App\Jobs\ProcessRouteFloorThumbnailCustom;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\DungeonRoute\DungeonRouteThumbnailJob;
use App\Models\DungeonRoute\DungeonRouteThumbnailJobStatus;
use App\Models\DungeonRoute\DungeonRouteThumbnailVariant;
use App\Models\File;
use App\Models\Floor\Floor;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteThumbnailRepositoryInterface;
use App\Service\DungeonRoute\Logging\ThumbnailServiceLoggingInterface;
use Exception;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Imagick;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Random\RandomException;
use RuntimeException;
use Storage;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

class ThumbnailService implements ThumbnailServiceInterface
{
    public const string THUMBNAIL_FOLDER_PATH = 'thumbnails';

    public const string THUMBNAIL_CUSTOM_FOLDER_PATH = 'thumbnails_custom';

    private const int RENDER_PROCESS_TIMEOUT_SECONDS = 90;

    public function __construct(
        private readonly DungeonRouteRepositoryInterface           $dungeonRouteRepository,
        private readonly DungeonRouteThumbnailRepositoryInterface  $dungeonRouteThumbnailRepository,
        private readonly ThumbnailServiceLoggingInterface          $log,
        private readonly ThumbnailGenerationToggleServiceInterface $thumbnailGenerationToggleService,
    ) {
    }

    /**
     * {@inheritDoc}
     */
    public function createThumbnail(
        DungeonRoute                 $dungeonRoute,
        int                          $floorIndex,
        int                          $attempts = 0,
        DungeonRouteThumbnailVariant $variant = DungeonRouteThumbnailVariant::Standard,
        bool                         $isFinalAttempt = true,
    ): ?DungeonRouteThumbnail {
        try {
            $this->log->createThumbnailStart(publicKey: $dungeonRoute->public_key, floorIndex: $floorIndex, attempts: $attempts);

            // Each variant carries its own render dimensions in config, so adding a variant needs no
            // branching here. The hero variant, for instance, is a larger render of the exact same
            // preview page - stored without downscale so the wide discovery hero band doesn't show a
            // stretched/pixelated version of the small thumbnail.
            $settings = config(sprintf('keystoneguru.api.dungeon_route.thumbnail.variants.%s', $variant->value));

            return $this->doCreateThumbnail(
                $dungeonRoute,
                $floorIndex,
                self::THUMBNAIL_FOLDER_PATH,
                $settings['viewport_width'],
                $settings['viewport_height'],
                $settings['image_width'],
                $settings['image_height'],
                $settings['zoom_level'],
                $settings['quality'],
                $variant,
                $isFinalAttempt,
            );
        } finally {
            $this->log->createThumbnailEnd();
        }
    }

    /**
     * {@inheritDoc}
     */
    public function createThumbnailCustom(
        DungeonRoute $dungeonRoute,
        int          $floorIndex,
        int          $attempts,
        ?int         $viewportWidth = null,
        ?int         $viewportHeight = null,
        ?int         $imageWidth = null,
        ?int         $imageHeight = null,
        ?float       $zoomLevel = null,
        ?int         $quality = null,
    ): ?DungeonRouteThumbnail {
        try {
            $this->log->createThumbnailCustomStart(publicKey: $dungeonRoute->public_key, floorIndex: $floorIndex, attempts: $attempts, viewportWidth: $viewportWidth, viewportHeight: $viewportHeight, imageWidth: $imageWidth, imageHeight: $imageHeight, zoomLevel: $zoomLevel, quality: $quality);

            return $this->doCreateThumbnail(
                $dungeonRoute,
                $floorIndex,
                self::THUMBNAIL_CUSTOM_FOLDER_PATH,
                $viewportWidth,
                $viewportHeight,
                $imageWidth,
                $imageHeight,
                $zoomLevel,
                $quality ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.quality'),
                DungeonRouteThumbnailVariant::Custom,
            );
        } finally {
            $this->log->createThumbnailCustomEnd();
        }
    }

    protected function createRenderProcess(
        string $previewUrl,
        string $targetFile,
        int    $viewportWidth,
        int    $viewportHeight,
    ): Process {
        // puppeteer chromium-browser
        $process = new Process([
            'node',
            // Script to execute
            resource_path('assets/puppeteer/route_thumbnail.js'),
            // First argument; where to navigate
            $previewUrl,
            // Second argument; where to save the resulting image
            $targetFile,
            (string)$viewportWidth,
            (string)$viewportHeight,
        ]);

        // Well inside the thumbnail queue worker's own job timeout.
        $process->setTimeout(self::RENDER_PROCESS_TIMEOUT_SECONDS);

        return $process;
    }

    private function doCreateThumbnail(
        DungeonRoute                 $dungeonRoute,
        int                          $floorIndex,
        string                       $targetFolder,
        ?int                         $viewportWidth = null,
        ?int                         $viewportHeight = null,
        ?int                         $imageWidth = null,
        ?int                         $imageHeight = null,
        ?float                       $zoomLevel = null,
        ?int                         $quality = null,
        DungeonRouteThumbnailVariant $variant = DungeonRouteThumbnailVariant::Standard,
        bool                         $isFinalAttempt = true,
    ): ?DungeonRouteThumbnail {
        $result = null;

        try {
            $this->log->doCreateThumbnailStart(
                publicKey: $dungeonRoute->public_key,
                floorIndex: $floorIndex,
                targetFolder: $targetFolder,
                viewportWidth: $viewportWidth,
                viewportHeight: $viewportHeight,
                imageWidth: $imageWidth,
                imageHeight: $imageHeight,
                zoomLevel: $zoomLevel,
                quality: $quality,
            );
            if (app()->isDownForMaintenance()) {
                $this->log->doCreateThumbnailMaintenanceMode();

                return null;
            }

            // Some local dev setups point FILESYSTEM_DISK at the real S3 bucket (so existing
            // thumbnails, restored from a production database backup, display correctly).
            // Generating a new thumbnail there must never write to that remote disk, so redirect
            // the write to the public disk instead of refusing outright - local development can
            // still regenerate thumbnails freely.
            $disk = config('filesystems.default', 'public');
            if ($this->isRemoteDiskUnsafeForLocalGeneration($disk)) {
                $this->log->doCreateThumbnailRedirectedRemoteDiskFromLocal(disk: $disk);
                $disk = 'public';
            }

            $viewportWidth ??= config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.viewport_width');
            $viewportHeight ??= config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.viewport_height');
            $imageWidth ??= config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.image_width');
            $imageHeight ??= config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.image_height');
            $zoomLevel ??= config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.zoom_level');

            // 1. Headless chrome saves file in a temp location
            // 2. File is downsized to a smaller thumbnail (can't make the browser window smaller since that'd mess up the image)
            // 3. Moved to public folder

            $filename = self::getFilename($dungeonRoute, $floorIndex);

            $tmpFile            = sprintf('/tmp/%s_%s', $dungeonRoute->public_key, $filename);
            $tmpFileAfterResize = sprintf('/tmp/%s_resized_%s', $dungeonRoute->public_key, $filename);

            $previewUrl = $this->getPreviewUrl($dungeonRoute, $floorIndex, $zoomLevel, $variant);

            $process = $this->createRenderProcess($previewUrl, $tmpFile, $viewportWidth, $viewportHeight);

            $this->log->doCreateThumbnailProcessStart($process->getCommandLine());

            $hasTimedOut     = false;
            $renderStartedAt = microtime(true);

            try {
                $process->run();
            } catch (ProcessTimedOutException) {
                $hasTimedOut = true;
            }
            $renderDurationMs = (int)round((microtime(true) - $renderStartedAt) * 1000);

            if ($hasTimedOut) {
                $this->logRenderProcessTimedOut(
                    $isFinalAttempt,
                    $process->getErrorOutput(),
                    $previewUrl,
                    $variant,
                    $renderDurationMs,
                );

                return null;
            }

            if (!$this->logRenderProcessOutcome(
                $process->isSuccessful(),
                $isFinalAttempt,
                $process->getErrorOutput(),
                $previewUrl,
                $variant,
                $renderDurationMs,
            )) {
                return null;
            }

            if (!file_exists($tmpFile)) {
                $this->log->doCreateThumbnailFileNotFoundDidPuppeteerDownloadChromium(tmpFile: $tmpFile);
            } else {
                try {
                    if ($this->isBlankImage($tmpFile)) {
                        // A uniform single-colour render is never a legitimate thumbnail - treat it as a
                        // failed attempt (thumbnail_updated_at is not touched below) so the existing
                        // retry/max_attempts path in ProcessRouteFloorThumbnail applies instead of the
                        // route silently looking up to date forever. See #4103.
                        $this->log->doCreateThumbnailBlankImageRejected($tmpFile, $previewUrl, $variant->value);
                    } else {
                        // Rescale it
                        $this->log->doCreateThumbnailRescale(tmpFile: $tmpFile, target: $tmpFileAfterResize);
                        $this->rescaleImage(
                            $tmpFile,
                            $tmpFileAfterResize,
                            $imageWidth,
                            $imageHeight,
                            $quality ?? config('keystoneguru.api.dungeon_route.thumbnail.variants.standard.quality'),
                        );

                        $target = self::getTargetFilePath($dungeonRoute, $floorIndex, $targetFolder);

                        // Remove any old .png file that may be there
                        $oldPngFilePath = str_replace('.jpg', '.png', $target);
                        if (file_exists($oldPngFilePath) && unlink($oldPngFilePath)) {
                            $this->log->doCreateThumbnailRemovedOldPngFile();
                        }

                        // Image now exists in target location; compress it and move it to the target location
                        // Log::channel('scheduler')->info('Compressing image..');
                        // $this->compressPng($tmpScaledFile, $target);

                        $thumbnailData = file_get_contents($tmpFileAfterResize);
                        if ($thumbnailData === false) {
                            throw new RuntimeException(sprintf('Unable to read %s', $tmpFileAfterResize));
                        }

                        $result = $this->attachThumbnailToDungeonRoute(
                            $dungeonRoute,
                            $floorIndex,
                            $target,
                            $thumbnailData,
                            $disk,
                            $variant,
                        );

                        // We've updated the thumbnail; make sure the route is updated, so it doesn't get
                        // updated anymore. Stamped only now that the render has passed the blank-image
                        // check and been rescaled/attached - an exception above leaves
                        // thumbnail_updated_at untouched so the route stays eligible for retry. See #4103.
                        $dungeonRoute->thumbnail_updated_at = Carbon::now();
                        // Do not update the timestamps of the route! Otherwise, we'll just keep on updating the timestamp
                        $dungeonRoute->timestamps = false;
                        $dungeonRoute->save();
                    }
                } catch (Throwable $e) {
                    $this->log->doCreateThumbnailException(e: $e);
                } finally {
                    // Cleanup
                    $removedTmpFile = $removedTmpFileAfterResize = null;
                    if (file_exists($tmpFile)) {
                        $removedTmpFile = unlink($tmpFile);
                    }
                    if (file_exists($tmpFileAfterResize)) {
                        $removedTmpFileAfterResize = unlink($tmpFileAfterResize);
                    }

                    if ($removedTmpFile || $removedTmpFileAfterResize) {
                        $this->log->doCreateThumbnailRemovedTmpFileSuccess();
                    } elseif ($removedTmpFile === false || $removedTmpFileAfterResize === false) {
                        $this->log->doCreateThumbnailRemovedTmpFileFailure();
                    }
                }
            }
        } finally {
            $this->log->doCreateThumbnailEnd();
        }

        return $result;
    }

    /**
     * route_thumbnail.js reports the render's outcome through its exit code; its stderr only carries the diagnostics
     * of any page load that failed. A render that recovered after a reload, or failed while the caller will still
     * retry it, is logged as a warning - only a failure on the final attempt is an error.
     *
     * @return bool True when the render produced a screenshot that should be processed.
     */
    private function logRenderProcessOutcome(
        bool                         $isSuccessful,
        bool                         $isFinalAttempt,
        string                       $errors,
        string                       $previewUrl,
        DungeonRouteThumbnailVariant $variant,
        int                          $renderDurationMs,
    ): bool {
        if (!$isSuccessful) {
            if ($isFinalAttempt) {
                $this->log->doCreateThumbnailError($errors, $previewUrl, $variant->value, $renderDurationMs);
            } else {
                $this->log->doCreateThumbnailErrorWillRetry($errors, $previewUrl, $variant->value, $renderDurationMs);
            }

            return false;
        }

        if (!empty($errors)) {
            $this->log->doCreateThumbnailRecoveredAfterReload($errors, $previewUrl, $variant->value, $renderDurationMs);
        }

        return true;
    }

    /**
     * A render that had to be killed is a failed attempt, so the caller's retries apply. $errors is whatever the script
     * wrote to stderr before that.
     */
    private function logRenderProcessTimedOut(
        bool                         $isFinalAttempt,
        string                       $errors,
        string                       $previewUrl,
        DungeonRouteThumbnailVariant $variant,
        int                          $renderDurationMs,
    ): void {
        if ($isFinalAttempt) {
            $this->log->doCreateThumbnailProcessTimedOut($errors, $previewUrl, $variant->value, $renderDurationMs);
        } else {
            $this->log->doCreateThumbnailProcessTimedOutWillRetry($errors, $previewUrl, $variant->value, $renderDurationMs);
        }
    }

    /**
     * A uniform single-colour image (every pixel the same RGB value) is never a legitimate map
     * render - the map background alone has enough variation to rule that out. Checked per-channel
     * because Imagick::CHANNEL_ALL's range spans the different channel values of a single flat
     * colour (e.g. solid red has R=max, G=B=0), which would never look "flat" as a combined range.
     */
    private function isBlankImage(string $filePath): bool
    {
        $image = new Imagick($filePath);

        try {
            // ImageMagick 7.1.2 decodes a single-colour PNG as GRAY, whose missing green/blue channels report a
            // range of DBL_MAX..-DBL_MAX and would never look flat.
            $image->transformImageColorspace(Imagick::COLORSPACE_SRGB);

            foreach ([Imagick::CHANNEL_RED, Imagick::CHANNEL_GREEN, Imagick::CHANNEL_BLUE] as $channel) {
                $range = $image->getImageChannelRange($channel);
                if ($range['minima'] !== $range['maxima']) {
                    return false;
                }
            }

            return true;
        } finally {
            $image->clear();
            $image->destroy();
        }
    }

    /**
     * Resizes the raw screenshot to the variant's thumbnail size and encodes it in the format the target extension
     * names (always .jpg for thumbnails), at the given quality.
     */
    private function rescaleImage(
        string $sourceFilePath,
        string $targetFilePath,
        int    $width,
        int    $height,
        int    $quality,
    ): void {
        new ImageManager(new ImagickDriver())
            ->decodePath($sourceFilePath)
            ->resize($width, $height)
            ->save($targetFilePath, quality: $quality);
    }

    /**
     * {@inheritDoc}
     */
    public function queueThumbnailRefresh(
        DungeonRoute                 $dungeonRoute,
        bool                         $force = false,
        DungeonRouteThumbnailVariant $variant = DungeonRouteThumbnailVariant::Standard,
    ): bool {
        if ($this->thumbnailGenerationToggleService->isPaused()) {
            // Deliberately before thumbnail_refresh_queued_at is stamped: stamping it would make every route
            // displayed during the pause ineligible for a refresh for refresh_requeue_hours after resuming.
            $this->log->queueThumbnailRefreshPaused(publicKey: $dungeonRoute->public_key);

            return false;
        }

        $result     = false;
        $isStandard = $variant === DungeonRouteThumbnailVariant::Standard;

        // A regular (standard) refresh honours $force and records thumbnail_refresh_queued_at so the route
        // isn't retried in a tight loop. The larger hero variant is expensive and only needed for the handful
        // of routes shown in the discovery hero band, so it isn't produced here - the hourly EnsureHeroThumbnails
        // command requests it explicitly. Non-standard variants therefore skip routes that are already fresh and
        // always force the render, and are gated by variant freshness rather than the queued-at timestamp.
        if (!$isStandard && !$force && $this->dungeonRouteThumbnailRepository->hasFreshThumbnailForVariant($dungeonRoute, $variant)) {
            return false;
        }

        if ($dungeonRoute->mappingVersion === null) {
            // Non-standard variants have nothing to fall back on, so bail.
            if (!$isStandard) {
                return false;
            }
            $this->log->queueThumbnailRefreshMappingVersionNull(publicKey: $dungeonRoute->public_key);
            // Do not return - we just assume the thumbnail is generated. Otherwise this will keep spamming
            // the logs with this error when it really isn't that important.
        } else {
            $forceDispatch = $isStandard ? $force : true;
            /** @var Floor $floor */
            foreach ($dungeonRoute->dungeon->floorsForMapFacade($dungeonRoute->mappingVersion, true)->active()->get() as $floor) {
                try {
                    // Queueing this job is fire-and-forget from every caller's perspective - a render
                    // failure must never break whatever request/command triggered the refresh. On a real
                    // (async) queue connection dispatch() never throws; the worker processes the job
                    // separately, and ProcessRouteFloorThumbnail's own $tries/backoff()/failed() handle
                    // retries and giving up. Only the `sync` connection (tests, and any environment that
                    // sets QUEUE_CONNECTION=sync) runs the job inline and lets a failed render's exception
                    // propagate straight out of dispatch() - the job already logs the failure itself
                    // before throwing, so there is nothing left to do here but stop it from escaping. See
                    // #3920.
                    ProcessRouteFloorThumbnail::dispatch($dungeonRoute, $floor->index, $forceDispatch, $variant);

                    $this->log->queueThumbnailRefreshDispatchedJob(
                        publicKey: $dungeonRoute->public_key,
                        index: $floor->index,
                        force: $forceDispatch,
                    );
                } catch (Throwable $e) {
                    $this->log->queueThumbnailRefreshDispatchException(publicKey: $dungeonRoute->public_key, index: $floor->index, exception: $e);
                }

                $result = true;
            }
        }

        // Only the standard refresh records the queue timestamp; hero/custom passes are gated by freshness.
        if ($isStandard) {
            // Temporarily disable timestamps since we don't want this action to update the updated_at
            $dungeonRoute->timestamps = false;
            $dungeonRoute->update([
                'thumbnail_refresh_queued_at' => Carbon::now()->toDateTimeString(),
            ]);
            // Re-enable them
            $dungeonRoute->timestamps = true;
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function dungeonRoutesDisplayed(Collection $dungeonRoutes): bool
    {
        if ($dungeonRoutes->isEmpty()) {
            return false;
        }

        // Best-effort: a lock wait or deadlock while stamping must not fail the page that displays the routes
        try {
            $this->dungeonRouteRepository->stampLastAccessedAt(
                $dungeonRoutes->reject(static fn(DungeonRoute $dungeonRoute): bool => $dungeonRoute->isAccessedToday())->pluck('id'),
            );
        } catch (QueryException $exception) {
            $this->log->dungeonRoutesDisplayedStampLastAccessedAtException(exception: $exception);
        }

        $result = false;
        foreach ($this->dungeonRouteRepository->getDungeonRoutesWithExpiredThumbnails($dungeonRoutes) as $dungeonRoute) {
            /** @var DungeonRoute $dungeonRoute */
            // The render job skips routes whose thumbnail_updated_at looks fresh, which a hero or custom render
            // also sets - force it when the standard thumbnail does not exist at all
            if ($this->queueThumbnailRefresh($dungeonRoute, $dungeonRoute->getAttribute('has_standard_thumbnail') === false)) {
                $result = true;
            }
        }

        return $result;
    }

    /**
     * {@inheritDoc}
     */
    public function expireInactiveThumbnails(?int $limit = null, bool $dryRun = false): int
    {
        $dungeonRouteIds = $this->dungeonRouteRepository->getDungeonRouteIdsWithInactiveThumbnails(
            now()->subDays(config('keystoneguru.thumbnail.expire_inactive_days')),
            $limit ?? config('keystoneguru.thumbnail.expire_inactive_count'),
        );

        if ($dryRun) {
            return $dungeonRouteIds->count();
        }

        $expired = 0;
        foreach ($dungeonRouteIds as $dungeonRouteId) {
            try {
                // Reset first: a deletion that fails halfway must not leave a route with missing floors that
                // still reads as fresh, since a display would then never queue the render that repairs it
                $this->dungeonRouteRepository->resetThumbnailTimestamps(collect([$dungeonRouteId]));

                // Through the model, so the File and the stored object go with the row
                $this->dungeonRouteThumbnailRepository
                    ->inactiveVariantThumbnailsQuery(collect([$dungeonRouteId]))
                    ->get()
                    ->each(static fn(DungeonRouteThumbnail $thumbnail) => $thumbnail->delete());

                $expired++;
            } catch (Throwable $exception) {
                // One route that cannot be cleaned up must not keep the routes behind it from expiring
                $this->log->expireInactiveThumbnailsException(dungeonRouteId: $dungeonRouteId, exception: $exception);
            }
        }

        return $expired;
    }

    /**
     * {@inheritDoc}
     */
    public function markHeroRoutes(Collection $heroRoutes): void
    {
        $this->dungeonRouteRepository->stampLastHeroAt($heroRoutes->pluck('id'));
    }

    /**
     * {@inheritDoc}
     */
    public function expireHeroThumbnailsOutsideHeroSet(): int
    {
        $expired = 0;
        $this->dungeonRouteThumbnailRepository
            ->heroThumbnailsOutsideHeroSetQuery(now()->subDays(config('keystoneguru.thumbnail.hero_expire_days')))
            ->lazyById()
            ->each(function (DungeonRouteThumbnail $thumbnail) use (&$expired) {
                try {
                    $thumbnail->delete();
                    $expired++;
                } catch (Throwable $exception) {
                    $this->log->expireHeroThumbnailsException(thumbnailId: $thumbnail->id, exception: $exception);
                }
            });

        return $expired;
    }

    /**
     * {@inheritDoc}
     */
    public function queueThumbnailRefreshForApi(
        DungeonRoute $dungeonRoute,
        ?int         $viewportWidth = null,
        ?int         $viewportHeight = null,
        ?int         $imageWidth = null,
        ?int         $imageHeight = null,
        ?float       $zoomLevel = null,
        ?int         $quality = null,
    ): Collection {
        $result = collect();

        // Generate thumbnails for _all_ floors
        foreach ($dungeonRoute->dungeon->floors()->active()->get() as $floor) {
            /** @var Floor $floor */
            $dungeonRouteThumbnailJob = DungeonRouteThumbnailJob::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $floor->id,
                'status'           => DungeonRouteThumbnailJobStatus::Queued,
                'viewport_width'   => $viewportWidth,
                'viewport_height'  => $viewportHeight,
                'image_width'      => $imageWidth,
                'image_height'     => $imageHeight,
                'zoom_level'       => $zoomLevel,
                'quality'          => $quality,
            ]);

            $dungeonRouteThumbnailJob->setRelation('dungeonRoute', $dungeonRoute);
            $dungeonRouteThumbnailJob->setRelation('floor', $floor);

            // Set it for processing in a queue
            ProcessRouteFloorThumbnailCustom::dispatch(
                $dungeonRouteThumbnailJob,
                $dungeonRoute,
                $floor->index,
            );

            $result->push($dungeonRouteThumbnailJob);
        }

        return $result;
    }

    public static function getFileName(DungeonRoute $dungeonRoute, int $floorIndex): string
    {
        // Random hash
        try {
            return sprintf(
                '%s_%s_%s.jpg',
                $dungeonRoute->public_key,
                $floorIndex,
                bin2hex(random_bytes(4)),
            );
        } catch (RandomException) {
            return sprintf(
                '%s_%s_%d.jpg',
                $dungeonRoute->public_key,
                $floorIndex,
                time(),
            );
        }
    }

    public static function getTargetFilePath(DungeonRoute $dungeonRoute, int $floorIndex, string $targetFolder): string
    {
        return sprintf('%s/%s/%s', $targetFolder, $dungeonRoute->public_key, self::getFilename($dungeonRoute, $floorIndex));
    }

    /**
     * {@inheritDoc}
     *
     * @return Collection<int, DungeonRouteThumbnail>|null
     */
    public function copyThumbnails(DungeonRoute $sourceDungeonRoute, DungeonRoute $targetDungeonRoute): ?Collection
    {
        // If the dungeons don't match then this doesn't make sense
        if (!$sourceDungeonRoute->has_thumbnail || $sourceDungeonRoute->dungeon_id !== $targetDungeonRoute->dungeon_id) {
            return null;
        }

        $result = collect();

        // Same local+S3 write hazard as doCreateThumbnail() - resolve once and redirect to public
        // instead of writing every copy onto a real remote disk from a local environment.
        $disk = config('filesystems.default', 'public');
        if ($this->isRemoteDiskUnsafeForLocalGeneration($disk)) {
            $disk = 'public';
        }

        // Copy over all thumbnails
        foreach ($sourceDungeonRoute->dungeonRouteThumbnails as $thumbnail) {
            /** @var DungeonRouteThumbnail $thumbnail */
            if ($thumbnail->variant === DungeonRouteThumbnailVariant::Custom) {
                // Custom thumbnails are not copied
                continue;
            }

            // Fetch the file from the disk
            try {
                $file          = $thumbnail->file ?? throw new RuntimeException(sprintf('Thumbnail %d has no file', $thumbnail->id));
                $thumbnailData = Storage::disk($file->disk)->get($file->path);

                if ($thumbnailData === null) {
                    // File was linked but contained no data?
                    continue;
                }

                $copiedThumbnail = $this->attachThumbnailToDungeonRoute(
                    $targetDungeonRoute,
                    $thumbnail->floor->index,
                    self::getTargetFilePath($targetDungeonRoute, $thumbnail->floor->index, self::THUMBNAIL_FOLDER_PATH),
                    $thumbnailData,
                    $disk,
                    $thumbnail->variant,
                );

                if ($copiedThumbnail === null) { // @phpstan-ignore identical.alwaysFalse
                    // If we failed to copy the thumbnail, then we don't want to continue
                    continue;
                }

                $result->push($copiedThumbnail);
            } catch (Exception $exception) {
                // Could be thrown if the file does not exist, or if the disk is not available
                $this->log->copyThumbnailsException(
                    sourcePublicKey: $sourceDungeonRoute->public_key,
                    targetPublicKey: $targetDungeonRoute->public_key,
                    id: $thumbnail->id,
                    exception: $exception,
                );
            }
        }

        return $result;
    }

    public function hasThumbnailsGenerated(DungeonRoute $dungeonRoute): bool
    {
        return $dungeonRoute->dungeonRouteThumbnails()->where('variant', '!=', DungeonRouteThumbnailVariant::Custom)->count() > 0;
    }

    private function attachThumbnailToDungeonRoute(
        DungeonRoute                 $dungeonRoute,
        int                          $floorIndex,
        string                       $target,
        string                       $thumbnailData,
        string                       $disk,
        DungeonRouteThumbnailVariant $variant = DungeonRouteThumbnailVariant::Standard,
    ): DungeonRouteThumbnail {
        // Custom-ness is derived from the variant - it's not an independent flag. The legacy `custom`
        // boolean column is still dual-written here (kept in sync with the variant) until a follow-up
        // release, merged only once this one has deployed, drops it; see the expand/contract note on
        // the model.
        $isCustom = $variant === DungeonRouteThumbnailVariant::Custom;

        return DB::transaction(function () use (
            $dungeonRoute,
            $floorIndex,
            $isCustom,
            $variant,
            $target,
            $thumbnailData,
            $disk,
        ) {
            /** @var Floor $floor */
            $floor = $dungeonRoute->dungeon->floors->where('index', $floorIndex)->firstOrFail();

            /** @var Collection<int, DungeonRouteThumbnail> $existingThumbnailsToDelete */
            $existingThumbnailsToDelete = $isCustom ? collect() : DungeonRouteThumbnail::where('dungeon_route_id', $dungeonRoute->id)
                // Only replace thumbnails of the same variant so the standard and hero renders don't delete each other
                ->where('variant', $variant)
                // When the target floor is NOT a facade, we want to keep just this floor's thumbnail
                // Routes with a facade will have a thumbnail for the facade, and nothing else, so this query will
                // in that case delete all thumbnails for the route before attaching the new one
                ->when(!$floor->facade, function (Builder $query) use ($floor) {
                    $query->where('floor_id', $floor->id);
                })
                ->get();

            $dungeonRouteThumbnail = DungeonRouteThumbnail::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $floor->id,
                'custom'           => $isCustom,
                'variant'          => $variant,
            ]);

            $file = File::create([
                'model_id'    => $dungeonRouteThumbnail->id,
                'model_class' => DungeonRouteThumbnail::class,
                'disk'        => $disk,
                'path'        => $target,
            ]);
            $dungeonRouteThumbnail->update(['file_id' => $file->id]);

            // Before we create the new thumbnail (which will overwrite the old one), we need to delete the existing thumbnails
            // If we do this after creating we end up deleting the thumbnail we just created
            // There will be a split second where the thumbnail is not available, but that is okay
            foreach ($existingThumbnailsToDelete as $existingThumbnail) {
                // Delete like this so that the file is removed, and then in turn removed from the disk
                $deleteResult = $existingThumbnail->delete();
                $this->log->attachThumbnailToDungeonRouteDeleteExistingThumbnail(
                    id: $existingThumbnail->id,
                    fileId: $existingThumbnail->file?->id,
                    fileDisk: $existingThumbnail->file?->disk,
                    filePath: $existingThumbnail->file?->path,
                    deleteResult: $deleteResult,
                );
            }

            Storage::disk($disk)->put($target, $thumbnailData);

            // The cached cards point at the file that was just deleted
            DungeonRoute::dropCaches($dungeonRoute->id);

            $this->log->attachThumbnailToDungeonRouteSuccess(target: $target, fileExists: Storage::disk($disk)->exists($target));

            return $dungeonRouteThumbnail;
        });
    }

    /**
     * Whether generating a thumbnail is unsafe: a local environment writing to a remote (S3) disk
     * would create/delete real files on that remote disk.
     */
    private function isRemoteDiskUnsafeForLocalGeneration(string $disk): bool
    {
        return File::isRemoteDiskProtectedFromLocalMutation($disk);
    }

    /**
     * The URL puppeteer navigates to in order to render the thumbnail. When
     * `keystoneguru.thumbnail.preview_base_url` is configured, the relative preview route is
     * prefixed with it instead of the app's absolute URL, so puppeteer (running inside the app
     * container) can reach a nginx/webserver hostname unreachable via the public APP_URL.
     */
    private function getPreviewUrl(
        DungeonRoute                 $dungeonRoute,
        int                          $floorIndex,
        ?float                       $zoomLevel,
        DungeonRouteThumbnailVariant $variant = DungeonRouteThumbnailVariant::Standard,
    ): string {
        $params = [
            'dungeon'      => $dungeonRoute->dungeon,
            'dungeonroute' => $dungeonRoute->public_key,
            'title'        => $dungeonRoute->getTitleSlug(),
            'floorIndex'   => $floorIndex,
            'secret'       => config('keystoneguru.thumbnail.preview_secret'),
            'z'            => $zoomLevel,
        ];

        // Multiply the killzone-path (pull-connection) line weight so a small render still reads as a route
        // shape. The large hero render keeps normal-width lines (null); only pass the param when there's an
        // actual multiplier so the preview page can fall back to its own default.
        $killZonePathWeightMultiplier = config(sprintf(
            'keystoneguru.api.dungeon_route.thumbnail.variants.%s.kill_zone_path_weight_multiplier',
            $variant->value,
        ));
        if ($killZonePathWeightMultiplier !== null) {
            $params['killzonepathweight'] = $killZonePathWeightMultiplier;
        }

        $previewBaseUrl = config('keystoneguru.thumbnail.preview_base_url');
        if ($previewBaseUrl === null) {
            return route('dungeonroute.preview', $params);
        }

        return sprintf('%s%s', $previewBaseUrl, route('dungeonroute.preview', $params, false));
    }
}
