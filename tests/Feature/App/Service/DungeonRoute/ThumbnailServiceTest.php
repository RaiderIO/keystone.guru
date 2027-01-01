<?php

namespace Tests\Feature\App\Service\DungeonRoute;

use App\Jobs\ProcessRouteFloorThumbnail;
use App\Models\DungeonRoute\DungeonRoute;
use App\Models\DungeonRoute\DungeonRouteThumbnail;
use App\Models\DungeonRoute\DungeonRouteThumbnailVariant;
use App\Models\File;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteRepositoryInterface;
use App\Repositories\Interfaces\DungeonRoute\DungeonRouteThumbnailRepositoryInterface;
use App\Service\DungeonRoute\Logging\ThumbnailServiceLoggingInterface;
use App\Service\DungeonRoute\ThumbnailGenerationToggleServiceInterface;
use App\Service\DungeonRoute\ThumbnailService;
use App\Service\DungeonRoute\ThumbnailServiceInterface;
use Exception;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Imagick;
use ImagickDraw;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Tests\Feature\Traits\ProvidesDungeon;
use Tests\Fixtures\LoggingFixtures;
use Tests\Fixtures\Traits\RendersCachedRouteCards;
use Tests\TestCases\PublicTestCase;
use Tests\Unit\App\Service\DungeonRoute\Logging\TestableThumbnailServiceLogging;
use Throwable;

#[Group('ThumbnailService')]
final class ThumbnailServiceTest extends PublicTestCase
{
    use ProvidesDungeon;
    use RendersCachedRouteCards;

    private function buildService(ThumbnailServiceLoggingInterface $log, bool $paused = false): ThumbnailService
    {
        return new ThumbnailService(
            $this->createStubPublic(DungeonRouteRepositoryInterface::class),
            // Real (not mocked) - the freshness tests exercise its actual DB query against seeded thumbnails
            app()->make(DungeonRouteThumbnailRepositoryInterface::class),
            $log,
            $this->buildThumbnailGenerationToggleService($paused),
        );
    }

    private function buildServiceWithRealRepositories(bool $paused = false): ThumbnailService
    {
        return new ThumbnailService(
            app()->make(DungeonRouteRepositoryInterface::class),
            app()->make(DungeonRouteThumbnailRepositoryInterface::class),
            $this->createStubPublic(ThumbnailServiceLoggingInterface::class),
            $this->buildThumbnailGenerationToggleService($paused),
        );
    }

    private function buildThumbnailGenerationToggleService(bool $paused): ThumbnailGenerationToggleServiceInterface
    {
        $toggleService = $this->createStubPublic(ThumbnailGenerationToggleServiceInterface::class);
        $toggleService->method('isPaused')->willReturn($paused);

        return $toggleService;
    }

    /**
     * A non-sandbox route last edited two days ago and rendered a day ago, without any thumbnail rows.
     */
    private function createRouteWithFreshThumbnailTimestamps(): DungeonRoute
    {
        $dungeon      = $this->getDungeonWithNonFacadeFloor();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
            'author_id'          => 1,
            'expires_at'         => null,
        ]);

        // Written through the query builder so Eloquent does not overwrite updated_at
        DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update([
            'updated_at'                  => now()->subDays(2)->toDateTimeString(),
            'thumbnail_updated_at'        => now()->subDay()->toDateTimeString(),
            'thumbnail_refresh_queued_at' => '1970-01-01 00:00:00',
            'last_accessed_at'            => null,
        ]);

        return $dungeonRoute->refresh();
    }

    /**
     * @return array{0: mixed, 1: mixed} [originalEnv, originalDefaultDisk] to restore afterwards
     */
    private function setEnvAndDefaultDisk(string $env, string $disk): array
    {
        $original = [$this->app['env'], config('filesystems.default')];

        $this->app['env'] = $env;
        config(['filesystems.default' => $disk]);

        return $original;
    }

    /**
     * @param array{0: mixed, 1: mixed} $original
     */
    private function restoreEnvAndDefaultDisk(array $original): void
    {
        [$env, $disk] = $original;

        $this->app['env'] = $env;
        config(['filesystems.default' => $disk]);
    }

    #[Test]
    public function createThumbnail_givenLocalEnvironmentAndRemoteDisk_logsRedirectToPublicDisk(): void
    {
        // Arrange
        $original = $this->setEnvAndDefaultDisk('local', 's3_user_uploads');

        $log    = $this->createStubPublic(ThumbnailServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        $service      = $this->buildService($log);
        $dungeonRoute = new DungeonRoute(['public_key' => 'TEST1234']);

        try {
            // Act
            // Falls through past the disk-safety guard onto the public disk instead of returning
            // null; fails further down since there's no real dungeon/floor/puppeteer setup here,
            // which is fine - this test only asserts that the redirect decision was made and
            // logged. The actual write landing on the public disk (not S3) is covered separately
            // by attachThumbnailToDungeonRoute_givenLocalEnvironmentAndOldThumbnailOnRemoteDisk_leavesTheRemoteFileUntouched.
            $service->createThumbnail($dungeonRoute, 0);
        } catch (Throwable) {
            // Expected: the route has no dungeon/mapping relations to continue with.
        } finally {
            $this->restoreEnvAndDefaultDisk($original);
        }

        // Assert
        $this->assertSame(1, $events->count('doCreateThumbnailRedirectedRemoteDiskFromLocal'));
        $this->assertSame(['disk' => 's3_user_uploads'], $events->context('doCreateThumbnailRedirectedRemoteDiskFromLocal'));
    }

    #[Test]
    public function createThumbnail_givenLocalEnvironmentAndLocalDisk_doesNotSkipDueToDiskGuard(): void
    {
        // Arrange
        $original = $this->setEnvAndDefaultDisk('local', 'public');

        $log    = $this->createStubPublic(ThumbnailServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        $service      = $this->buildService($log);
        $dungeonRoute = new DungeonRoute(['public_key' => 'TEST1234']);

        try {
            // Act
            // Falls through past the disk-safety guard; fails further down since there's no
            // real dungeon/floor/puppeteer setup here, which is fine — this test only asserts
            // the guard itself isn't triggered.
            $service->createThumbnail($dungeonRoute, 0);
        } catch (Throwable) {
            // Expected: the route has no dungeon/mapping relations to continue with.
        } finally {
            $this->restoreEnvAndDefaultDisk($original);
        }

        // Assert
        $this->assertSame(1, $events->count('createThumbnailStart'));
        $this->assertSame(0, $events->count('doCreateThumbnailRedirectedRemoteDiskFromLocal'));
    }

    #[Test]
    public function isRemoteDiskUnsafeForLocalGeneration_givenLocalEnvironmentAndS3Disk_returnsTrue(): void
    {
        // Arrange
        $originalEnv      = $this->app['env'];
        $this->app['env'] = 'local';

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'isRemoteDiskUnsafeForLocalGeneration');

        try {
            // Act
            $result = $method->invoke($service, 's3_user_uploads');

            // Assert
            $this->assertTrue($result);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    #[Test]
    public function isRemoteDiskUnsafeForLocalGeneration_givenLocalEnvironmentAndPublicDisk_returnsFalse(): void
    {
        // Arrange
        $originalEnv      = $this->app['env'];
        $this->app['env'] = 'local';

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'isRemoteDiskUnsafeForLocalGeneration');

        try {
            // Act
            $result = $method->invoke($service, 'public');

            // Assert
            $this->assertFalse($result);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    #[Test]
    public function isRemoteDiskUnsafeForLocalGeneration_givenProductionEnvironmentAndS3Disk_returnsFalse(): void
    {
        // Arrange
        $originalEnv      = $this->app['env'];
        $this->app['env'] = 'production';

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'isRemoteDiskUnsafeForLocalGeneration');

        try {
            // Act
            $result = $method->invoke($service, 's3_user_uploads');

            // Assert
            $this->assertFalse($result);
        } finally {
            $this->app['env'] = $originalEnv;
        }
    }

    #[Test]
    public function isBlankImage_givenUniformColourImage_returnsTrue(): void
    {
        // Arrange - a solid-colour render is exactly what #4103's blank thumbnails looked like
        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'isBlankImage');

        $tmpFile = sprintf('%s/%s.png', sys_get_temp_dir(), uniqid('blank_', true));
        $image   = new Imagick();
        $image->newImage(10, 10, 'white');
        $image->setImageFormat('png');
        $image->writeImage($tmpFile);
        $image->clear();
        $image->destroy();

        try {
            // Act
            $result = $method->invoke($service, $tmpFile);

            // Assert
            $this->assertTrue($result);
        } finally {
            unlink($tmpFile);
        }
    }

    #[Test]
    public function isBlankImage_givenImageWithColourVariation_returnsFalse(): void
    {
        // Arrange - a legitimate map render always has colour variation somewhere
        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'isBlankImage');

        $tmpFile = sprintf('%s/%s.png', sys_get_temp_dir(), uniqid('notblank_', true));
        $image   = new Imagick();
        $image->newImage(10, 10, 'white');
        $draw = new ImagickDraw();
        $draw->setFillColor('blue');
        $draw->rectangle(0, 0, 4, 4);
        $image->drawImage($draw);
        $image->setImageFormat('png');
        $image->writeImage($tmpFile);
        $image->clear();
        $image->destroy();

        try {
            // Act
            $result = $method->invoke($service, $tmpFile);

            // Assert
            $this->assertFalse($result);
        } finally {
            unlink($tmpFile);
        }
    }

    #[Test]
    public function isBlankImage_givenCorruptZeroByteFile_throwsImagickException(): void
    {
        // Arrange - pins the behaviour doCreateThumbnail()'s try/catch around isBlankImage() depends
        // on: a truncated/zero-byte puppeteer output (as plausible a failure mode as a blank render)
        // must surface as a thrown exception here rather than a false negative, since the caller
        // relies on catching it and logging it as a failed attempt.
        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'isBlankImage');

        $tmpFile = sprintf('%s/%s.png', sys_get_temp_dir(), uniqid('corrupt_', true));
        file_put_contents($tmpFile, '');

        try {
            // Act & Assert
            $this->expectException(\ImagickException::class);
            $method->invoke($service, $tmpFile);
        } finally {
            unlink($tmpFile);
        }
    }

    #[Test]
    public function rescaleImage_givenPngScreenshot_writesJpegAtRequestedSize(): void
    {
        // Arrange
        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'rescaleImage');

        $sourceFile = $this->createPlasmaPng(200, 100);
        $targetFile = sprintf('%s/%s.jpg', sys_get_temp_dir(), uniqid('rescaled_', true));

        try {
            // Act
            $method->invoke($service, $sourceFile, $targetFile, 80, 30, 90);

            // Assert
            $this->assertFileExists($targetFile);
            $result = new Imagick($targetFile);

            try {
                $this->assertSame('JPEG', $result->getImageFormat());
                $this->assertSame(80, $result->getImageWidth());
                $this->assertSame(30, $result->getImageHeight());
            } finally {
                $result->clear();
                $result->destroy();
            }
        } finally {
            unlink($sourceFile);
            if (file_exists($targetFile)) {
                unlink($targetFile);
            }
        }
    }

    #[Test]
    public function rescaleImage_givenLowerQuality_writesSmallerFile(): void
    {
        // Arrange
        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'rescaleImage');

        $sourceFile      = $this->createPlasmaPng(200, 100);
        $lowQualityFile  = sprintf('%s/%s.jpg', sys_get_temp_dir(), uniqid('rescaled_low_', true));
        $highQualityFile = sprintf('%s/%s.jpg', sys_get_temp_dir(), uniqid('rescaled_high_', true));

        try {
            // Act
            $method->invoke($service, $sourceFile, $lowQualityFile, 100, 50, 10);
            $method->invoke($service, $sourceFile, $highQualityFile, 100, 50, 95);

            // Assert
            $this->assertLessThan(filesize($highQualityFile), filesize($lowQualityFile));
        } finally {
            foreach ([$sourceFile, $lowQualityFile, $highQualityFile] as $file) {
                if (file_exists($file)) {
                    unlink($file);
                }
            }
        }
    }

    /**
     * A plasma fractal has colour variation everywhere, so JPEG quality visibly changes the encoded size.
     */
    private function createPlasmaPng(int $width, int $height): string
    {
        $filePath = sprintf('%s/%s.png', sys_get_temp_dir(), uniqid('plasma_', true));
        $image    = new Imagick();
        $image->newPseudoImage($width, $height, 'plasma:fractal');
        $image->setImageFormat('png');
        $image->writeImage($filePath);
        $image->clear();
        $image->destroy();

        return $filePath;
    }

    #[Test]
    #[DataProvider('logRenderProcessOutcome_givenProcessResult_logsAtMatchingLevel_dataProvider')]
    public function logRenderProcessOutcome_givenProcessResult_logsAtMatchingLevel(
        bool    $isSuccessful,
        bool    $isFinalAttempt,
        string  $errors,
        ?string $expectedLogMethod,
        bool    $expectedResult,
    ): void {
        // Arrange
        $loggedMethods = ['doCreateThumbnailError', 'doCreateThumbnailErrorWillRetry', 'doCreateThumbnailRecoveredAfterReload'];

        $log = $this->createMockPublic(ThumbnailServiceLoggingInterface::class);
        foreach ($loggedMethods as $loggedMethod) {
            $log->expects($loggedMethod === $expectedLogMethod ? $this->once() : $this->never())
                ->method($loggedMethod)
                ->with($errors, 'http://nginx/preview/4', DungeonRouteThumbnailVariant::Standard->value, 1234);
        }

        $service = $this->buildService($log);
        $method  = new ReflectionMethod($service, 'logRenderProcessOutcome');

        // Act
        $result = $method->invoke(
            $service,
            $isSuccessful,
            $isFinalAttempt,
            $errors,
            'http://nginx/preview/4',
            DungeonRouteThumbnailVariant::Standard,
            1234,
        );

        // Assert
        $this->assertSame($expectedResult, $result);
    }

    /**
     * @return array<string, array{bool, bool, string, string|null, bool}>
     */
    public static function logRenderProcessOutcome_givenProcessResult_logsAtMatchingLevel_dataProvider(): array
    {
        return [
            'failed on the final attempt'      => [false, true, 'Page load 3 of 3 failed', 'doCreateThumbnailError', false],
            'failed with attempts remaining'   => [false, false, 'Page load 3 of 3 failed', 'doCreateThumbnailErrorWillRetry', false],
            'succeeded after a reload'         => [true, true, 'Page load 1 of 3 failed', 'doCreateThumbnailRecoveredAfterReload', true],
            'succeeded on the first page load' => [true, false, '', null, true],
        ];
    }

    #[Test]
    #[DataProvider('createThumbnail_givenRenderProcessTimesOut_returnsNullAndLogsPartialErrorOutput_dataProvider')]
    public function createThumbnail_givenRenderProcessTimesOut_returnsNullAndLogsPartialErrorOutput(
        bool   $isFinalAttempt,
        string $expectedEvent,
        string $expectedLevel,
    ): void {
        // Arrange
        $secret         = 'not-the-real-preview-secret';
        $originalSecret = config('keystoneguru.thumbnail.preview_secret');
        config([
            'keystoneguru.thumbnail.preview_secret' => $secret,
            'app.log_level'                         => 'debug',
        ]);

        $logged     = [];
        $logManager = LoggingFixtures::createLogManager($this);
        $logManager->expects($this->atLeastOnce())
            ->method('log')
            ->willReturnCallback(function (string $level, string $message, array $context = []) use (&$logged): void {
                $logged[] = ['level' => $level, 'message' => $message, 'context' => $context];
            });

        $service = new class(
            $this->createStubPublic(DungeonRouteRepositoryInterface::class),
            app()->make(DungeonRouteThumbnailRepositoryInterface::class),
            new TestableThumbnailServiceLogging($logManager),
            $this->buildThumbnailGenerationToggleService(false),
        ) extends ThumbnailService {
            #[\Override]
            protected function createRenderProcess(
                string $previewUrl,
                string $targetFile,
                int    $viewportWidth,
                int    $viewportHeight,
            ): Process {
                // $0 is the preview URL
                return new Process(
                    ['sh', '-c', 'echo "Page load 1 of 3 failed for $0: Navigation timeout" >&2; exec sleep 30', $previewUrl],
                    timeout: 1,
                );
            }
        };

        $dungeon      = $this->getDungeonWithNonFacadeFloor();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
        ]);

        try {
            // Act
            $result = $service->createThumbnail($dungeonRoute, 1, isFinalAttempt: $isFinalAttempt);

            // Assert
            $this->assertNull($result);

            $problems = array_values(array_filter(
                $logged,
                static fn(array $line): bool => in_array($line['level'], ['WARNING', 'ERROR'], true),
            ));
            $this->assertCount(1, $problems);
            $this->assertStringEndsWith(sprintf('::%s', $expectedEvent), $problems[0]['message']);
            $this->assertSame($expectedLevel, $problems[0]['level']);
            $this->assertStringContainsString('Page load 1 of 3 failed for http', $problems[0]['context']['errors']);
            $this->assertStringContainsString(': Navigation timeout', $problems[0]['context']['errors']);
            $this->assertStringContainsString('/preview/1', $problems[0]['context']['previewUrl']);
            $this->assertGreaterThanOrEqual(1000, $problems[0]['context']['renderDurationMs']);
            $this->assertStringNotContainsString($secret, (string)json_encode($logged));
        } catch (ProcessTimedOutException) {
            $this->fail('A timed-out render must be a failed attempt, not an exception');
        } finally {
            config(['keystoneguru.thumbnail.preview_secret' => $originalSecret]);
            $dungeonRoute->delete();
        }
    }

    /**
     * @return array<string, array{bool, string, string}>
     */
    public static function createThumbnail_givenRenderProcessTimesOut_returnsNullAndLogsPartialErrorOutput_dataProvider(): array
    {
        return [
            'final attempt'              => [true, 'doCreateThumbnailProcessTimedOut', 'ERROR'],
            'failed, attempts remaining' => [false, 'doCreateThumbnailProcessTimedOutWillRetry', 'WARNING'],
        ];
    }

    #[Test]
    public function getTargetFilePath_givenFolder_returnsPathWithoutLeadingSlash(): void
    {
        // Arrange
        $dungeonRoute = new DungeonRoute(['public_key' => 'TEST1234']);

        // Act
        $path = ThumbnailService::getTargetFilePath($dungeonRoute, 0, ThumbnailService::THUMBNAIL_FOLDER_PATH);

        // Assert
        $this->assertStringStartsNotWith('/', $path);
        $this->assertStringStartsWith('thumbnails/TEST1234/', $path);
    }

    #[Test]
    public function getPreviewUrl_givenNoPreviewBaseUrlConfigured_returnsAbsoluteRouteUrl(): void
    {
        // Arrange
        $originalBaseUrl = config('keystoneguru.thumbnail.preview_base_url');
        config(['keystoneguru.thumbnail.preview_base_url' => null]);

        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'getPreviewUrl');

        try {
            // Act
            $url = $method->invoke($service, $dungeonRoute, 0, 1.0);

            // Assert
            $this->assertSame(route('dungeonroute.preview', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute->public_key,
                'title'        => $dungeonRoute->getTitleSlug(),
                'floorIndex'   => 0,
                'secret'       => config('keystoneguru.thumbnail.preview_secret'),
                'z'            => 1.0,
                // The default (standard) variant thickens the killzone-path lines by its config multiplier
                'killzonepathweight' => 3,
            ]), $url);
        } finally {
            config(['keystoneguru.thumbnail.preview_base_url' => $originalBaseUrl]);
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function getPreviewUrl_givenPreviewBaseUrlConfigured_returnsUrlPrefixedWithBase(): void
    {
        // Arrange
        $originalBaseUrl = config('keystoneguru.thumbnail.preview_base_url');
        config(['keystoneguru.thumbnail.preview_base_url' => 'http://nginx']);

        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'getPreviewUrl');

        try {
            // Act
            $url = $method->invoke($service, $dungeonRoute, 0, 1.0);

            // Assert
            $expectedRelativeUrl = route('dungeonroute.preview', [
                'dungeon'      => $dungeonRoute->dungeon,
                'dungeonroute' => $dungeonRoute->public_key,
                'title'        => $dungeonRoute->getTitleSlug(),
                'floorIndex'   => 0,
                'secret'       => config('keystoneguru.thumbnail.preview_secret'),
                'z'            => 1.0,
                // The default (standard) variant thickens the killzone-path lines by its config multiplier
                'killzonepathweight' => 3,
            ], false);
            $this->assertSame(sprintf('http://nginx%s', $expectedRelativeUrl), $url);
        } finally {
            config(['keystoneguru.thumbnail.preview_base_url' => $originalBaseUrl]);
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function getPreviewUrl_givenHeroVariant_omitsKillZonePathWeightParam(): void
    {
        // Arrange - the hero variant keeps normal-width lines (config multiplier is null), so no param is added
        $originalBaseUrl = config('keystoneguru.thumbnail.preview_base_url');
        config(['keystoneguru.thumbnail.preview_base_url' => null]);

        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'getPreviewUrl');

        try {
            // Act
            $url = $method->invoke($service, $dungeonRoute, 0, 1.0, DungeonRouteThumbnailVariant::Hero);

            // Assert - the hero render carries no killzonepathweight override
            $this->assertStringNotContainsString('killzonepathweight', $url);
        } finally {
            config(['keystoneguru.thumbnail.preview_base_url' => $originalBaseUrl]);
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function attachThumbnailToDungeonRoute_givenExistingThumbnailForNonFacadeFloor_deletesOldThumbnailBeforeAttachingNew(): void
    {
        // Arrange
        // The old thumbnail's file lives on s3_user_uploads; the new one is written to the
        // disk passed in (mirroring what doCreateThumbnail resolves via
        // config('filesystems.default')), so fake both to keep the test off any real disk.
        Storage::fake('s3_user_uploads');
        Storage::fake(config('filesystems.default'));

        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $floor = $dungeon->floors()->where('facade', false)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $oldThumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
        ]);
        $oldFile = File::create([
            'model_id'    => $oldThumbnail->id,
            'model_class' => DungeonRouteThumbnail::class,
            'disk'        => 's3_user_uploads',
            'path'        => 'thumbnails/old.jpg',
        ]);
        $oldThumbnail->update(['file_id' => $oldFile->id]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'attachThumbnailToDungeonRoute');

        try {
            // Act
            $newThumbnail = $method->invoke(
                $service,
                $dungeonRoute,
                $floor->index,
                'thumbnails/new.jpg',
                'fake-image-bytes',
                config('filesystems.default'),
            );

            // Assert
            $this->assertDatabaseMissing('dungeon_route_thumbnails', ['id' => $oldThumbnail->id]);
            $this->assertDatabaseMissing('files', ['id' => $oldFile->id]);
            $this->assertSame(
                1,
                DungeonRouteThumbnail::query()
                    ->where('dungeon_route_id', $dungeonRoute->id)
                    ->where('floor_id', $floor->id)
                    ->where('variant', DungeonRouteThumbnailVariant::Standard)
                    ->count(),
            );
        } finally {
            DungeonRouteThumbnail::where('dungeon_route_id', $dungeonRoute->id)->get()->each->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function attachThumbnailToDungeonRoute_givenACachedCard_showsTheNewThumbnail(): void
    {
        // Arrange
        $disk = config('filesystems.default');
        Storage::fake($disk);
        $this->enableCardCache();

        $dungeonRoute = DungeonRoute::factory()->create();
        $floor        = $dungeonRoute->dungeon->floors()->firstOrFail();
        $service      = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method       = new ReflectionMethod($service, 'attachThumbnailToDungeonRoute');

        try {
            $method->invoke($service, $dungeonRoute, $floor->index, 'thumbnails/old.jpg', 'fake-image-bytes', $disk);
            $before = $this->renderCachedCard($dungeonRoute);

            // Act
            $method->invoke($service, $dungeonRoute, $floor->index, 'thumbnails/new.jpg', 'fake-image-bytes', $disk);

            // Assert
            $this->assertStringContainsString('thumbnails/old.jpg', $before);
            $this->assertStringContainsString('thumbnails/new.jpg', $this->renderCachedCard($dungeonRoute));
        } finally {
            DungeonRoute::dropCaches($dungeonRoute->id);
            DungeonRouteThumbnail::where('dungeon_route_id', $dungeonRoute->id)->get()->each->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function attachThumbnailToDungeonRoute_givenExistingStandardThumbnail_keepsItWhenAttachingHeroVariant(): void
    {
        // Arrange
        Storage::fake('s3_user_uploads');
        Storage::fake(config('filesystems.default'));

        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $floor = $dungeon->floors()->where('facade', false)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $standardThumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'variant'          => DungeonRouteThumbnailVariant::Standard,
        ]);
        $standardFile = File::create([
            'model_id'    => $standardThumbnail->id,
            'model_class' => DungeonRouteThumbnail::class,
            'disk'        => 's3_user_uploads',
            'path'        => '/thumbnails/standard.jpg',
        ]);
        $standardThumbnail->update(['file_id' => $standardFile->id]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'attachThumbnailToDungeonRoute');

        try {
            // Act - attach a hero variant; the standard thumbnail must be left untouched
            $method->invoke($service, $dungeonRoute, $floor->index, '/thumbnails/hero.jpg', 'fake-image-bytes', config('filesystems.default'), DungeonRouteThumbnailVariant::Hero);

            // Assert - both variants now coexist
            $this->assertDatabaseHas('dungeon_route_thumbnails', ['id' => $standardThumbnail->id]);
            $this->assertSame(
                1,
                DungeonRouteThumbnail::query()
                    ->where('dungeon_route_id', $dungeonRoute->id)
                    ->where('variant', DungeonRouteThumbnailVariant::Standard)
                    ->count(),
            );
            $this->assertSame(
                1,
                DungeonRouteThumbnail::query()
                    ->where('dungeon_route_id', $dungeonRoute->id)
                    ->where('variant', DungeonRouteThumbnailVariant::Hero)
                    ->count(),
            );
        } finally {
            DungeonRouteThumbnail::where('dungeon_route_id', $dungeonRoute->id)->get()->each->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function attachThumbnailToDungeonRoute_givenLocalEnvironmentAndOldThumbnailOnRemoteDisk_leavesTheRemoteFileUntouched(): void
    {
        // Arrange - regression guard: a local environment restoring a production database backup
        // can have thumbnail File rows that still point at the real s3_user_uploads disk.
        // Attaching a new thumbnail DB-deletes the superseded old one, but must never physically
        // delete that S3 object - it's a read-only backup, not something local writes may mutate.
        $originalEnv      = $this->app['env'];
        $this->app['env'] = 'local';
        Storage::fake('s3_user_uploads');
        Storage::fake('public');

        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $floor = $dungeon->floors()->where('facade', false)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $oldThumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
        ]);
        Storage::disk('s3_user_uploads')->put('thumbnails/old.jpg', 'prod-backup-bytes');
        $oldFile = File::create([
            'model_id'    => $oldThumbnail->id,
            'model_class' => DungeonRouteThumbnail::class,
            'disk'        => 's3_user_uploads',
            'path'        => 'thumbnails/old.jpg',
        ]);
        $oldThumbnail->update(['file_id' => $oldFile->id]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'attachThumbnailToDungeonRoute');

        try {
            // Act
            $method->invoke($service, $dungeonRoute, $floor->index, 'thumbnails/new.jpg', 'fake-image-bytes', 'public');

            // Assert - the old DB rows are gone...
            $this->assertDatabaseMissing('dungeon_route_thumbnails', ['id' => $oldThumbnail->id]);
            $this->assertDatabaseMissing('files', ['id' => $oldFile->id]);
            // ...but the real S3 object it pointed at was never touched
            Storage::disk('s3_user_uploads')->assertExists('thumbnails/old.jpg');
        } finally {
            $this->app['env'] = $originalEnv;
            DungeonRouteThumbnail::where('dungeon_route_id', $dungeonRoute->id)->get()->each->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function attachThumbnailToDungeonRoute_givenCustomVariant_dualWritesCustomFlagAndKeepsOtherVariants(): void
    {
        // Arrange
        Storage::fake('s3_user_uploads');
        Storage::fake(config('filesystems.default'));

        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $floor = $dungeon->floors()->where('facade', false)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // A pre-existing standard thumbnail must survive a custom render (custom renders never delete others).
        $standardThumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'variant'          => DungeonRouteThumbnailVariant::Standard,
        ]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'attachThumbnailToDungeonRoute');

        try {
            // Act - attach a custom variant
            $customThumbnail = $method->invoke($service, $dungeonRoute, $floor->index, '/thumbnails_custom/custom.jpg', 'fake-image-bytes', config('filesystems.default'), DungeonRouteThumbnailVariant::Custom);

            // Assert - variant is 'custom' and the legacy custom boolean is dual-written to true
            $this->assertSame(DungeonRouteThumbnailVariant::Custom, $customThumbnail->variant);
            $this->assertTrue((bool)$customThumbnail->custom);
            // The pre-existing standard thumbnail is untouched
            $this->assertDatabaseHas('dungeon_route_thumbnails', ['id' => $standardThumbnail->id]);
        } finally {
            DungeonRouteThumbnail::where('dungeon_route_id', $dungeonRoute->id)->get()->each->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function queueThumbnailRefresh_givenGenerationPaused_returnsFalseAndDispatchesNothing(): void
    {
        // Arrange
        Queue::fake();
        $dungeonRoute = $this->createRouteWithFreshThumbnailTimestamps();

        $log    = $this->createStubPublic(ThumbnailServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        $service = $this->buildService($log, true);

        try {
            // Act
            $result = $service->queueThumbnailRefresh($dungeonRoute, true);

            // Assert - the queued-at stamp stays untouched, so the route is refreshed again right after resuming
            $this->assertFalse($result);
            Queue::assertNotPushed(ProcessRouteFloorThumbnail::class);
            $this->assertSame('1970-01-01 00:00:00', $dungeonRoute->refresh()->thumbnail_refresh_queued_at->toDateTimeString());
            $this->assertSame(1, $events->count('queueThumbnailRefreshPaused'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function queueThumbnailRefresh_givenHeroVariantAndGenerationPaused_returnsFalseAndDispatchesNothing(): void
    {
        // Arrange
        Queue::fake();
        $dungeon      = $this->getDungeonWithNonFacadeFloor();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $dungeon->getCurrentMappingVersionOrFail()->id,
        ]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class), true);

        try {
            // Act
            $result = $service->queueThumbnailRefresh($dungeonRoute, false, DungeonRouteThumbnailVariant::Hero);

            // Assert
            $this->assertFalse($result);
            Queue::assertNotPushed(ProcessRouteFloorThumbnail::class);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function dungeonRoutesDisplayed_givenGenerationPaused_stampsAccessButQueuesNothing(): void
    {
        // Arrange
        Queue::fake();
        $dungeonRoute = null;

        try {
            $dungeonRoute = $this->createRouteWithFreshThumbnailTimestamps();
            $service      = $this->buildServiceWithRealRepositories(true);

            // Act
            $service->dungeonRoutesDisplayed(collect([$dungeonRoute]));

            // Assert
            Queue::assertNotPushed(ProcessRouteFloorThumbnail::class);
            $dungeonRoute->refresh();
            $this->assertNotNull($dungeonRoute->last_accessed_at);
            $this->assertSame('1970-01-01 00:00:00', $dungeonRoute->thumbnail_refresh_queued_at->toDateTimeString());
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function queueThumbnailRefresh_givenHeroVariantAndNoHeroThumbnail_queuesAHeroJob(): void
    {
        // Arrange
        Queue::fake();
        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));

        try {
            // Act
            $result = $service->queueThumbnailRefresh($dungeonRoute, false, DungeonRouteThumbnailVariant::Hero);

            // Assert
            $this->assertTrue($result);
            Queue::assertPushed(ProcessRouteFloorThumbnail::class);
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function queueThumbnailRefresh_givenHeroVariantAndFreshHeroThumbnail_doesNotQueue(): void
    {
        // Arrange - a dungeon with exactly one non-facade floor, so the freshness check's expected-floor-
        // count (one thumbnail == one floor) doesn't flake on dungeons with several floors.
        Queue::fake();
        $dungeon        = $this->getDungeonWithExactlyOneNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $floor        = $dungeon->floors()->where('facade', false)->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // A hero thumbnail rendered after the route's last content change is fresh. Timestamps are on, so
        // pin updated_at via a query-builder update (the freshness check reads it straight from the DB).
        $heroThumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'variant'          => DungeonRouteThumbnailVariant::Hero,
        ]);
        DungeonRouteThumbnail::where('id', $heroThumbnail->id)
            ->update(['updated_at' => $dungeonRoute->updated_at->copy()->addMinute()]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));

        try {
            // Act
            $result = $service->queueThumbnailRefresh($dungeonRoute, false, DungeonRouteThumbnailVariant::Hero);

            // Assert
            $this->assertFalse($result);
            Queue::assertNothingPushed();
        } finally {
            $heroThumbnail->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function queueThumbnailRefresh_givenHeroVariantAndStaleHeroThumbnail_queuesAHeroJob(): void
    {
        // Arrange
        Queue::fake();
        $dungeon        = $this->getDungeonWithExactlyOneNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $floor        = $dungeon->floors()->where('facade', false)->firstOrFail();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // A hero rendered before the route's last content change is stale and must be regenerated. Pin the
        // timestamp via a query-builder update since model timestamps would otherwise force it to now().
        $heroThumbnail = DungeonRouteThumbnail::create([
            'dungeon_route_id' => $dungeonRoute->id,
            'floor_id'         => $floor->id,
            'variant'          => DungeonRouteThumbnailVariant::Hero,
        ]);
        DungeonRouteThumbnail::where('id', $heroThumbnail->id)
            ->update(['updated_at' => $dungeonRoute->updated_at->copy()->subDay()]);

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));

        try {
            // Act
            $result = $service->queueThumbnailRefresh($dungeonRoute, false, DungeonRouteThumbnailVariant::Hero);

            // Assert
            $this->assertTrue($result);
            Queue::assertPushed(ProcessRouteFloorThumbnail::class);
        } finally {
            $heroThumbnail->delete();
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function queueThumbnailRefresh_givenHeroVariantAndOneOfMultipleFloorsMissingThumbnail_queuesAHeroJob(): void
    {
        // Arrange - a multi-floor route where every floor except one already has a fresh hero thumbnail.
        // The wholly-missing floor has no row at all (not just a stale one), so it must still trigger a
        // requeue rather than being masked by the other fresh floors.
        Queue::fake();
        $dungeon        = $this->getDungeonWithMultipleNonFacadeFloors();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $floors       = $dungeon->floors()->where('facade', false)->where('active', true)->get();
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        $heroThumbnails = $floors->slice(0, -1)->map(function ($floor) use ($dungeonRoute) {
            $thumbnail = DungeonRouteThumbnail::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $floor->id,
                'variant'          => DungeonRouteThumbnailVariant::Hero,
            ]);
            DungeonRouteThumbnail::where('id', $thumbnail->id)
                ->update(['updated_at' => $dungeonRoute->updated_at->copy()->addMinute()]);

            return $thumbnail;
        });

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));

        try {
            // Act
            $result = $service->queueThumbnailRefresh($dungeonRoute, false, DungeonRouteThumbnailVariant::Hero);

            // Assert
            $this->assertTrue($result);
            Queue::assertPushed(ProcessRouteFloorThumbnail::class, $floors->count());
        } finally {
            $heroThumbnails->each->delete();
            $dungeonRoute->delete();
        }
    }

    /**
     * Regression guard for #3920: the queue worker's own retry mechanism relies on
     * ProcessRouteFloorThumbnail::handle() throwing on a failed render (see ProcessRouteFloorThumbnailTest),
     * but on the `sync` queue connection (used by this whole test suite, and any environment that sets
     * QUEUE_CONNECTION=sync) the job runs inline and that exception propagates straight out of dispatch() -
     * which broke 29 unrelated controller tests that merely triggered a thumbnail refresh as a side effect.
     * queueThumbnailRefresh() must swallow it: the dispatch is fire-and-forget from every caller's
     * perspective, and on a real (async) queue connection dispatch() never throws in the first place.
     *
     * @throws \PHPUnit\Framework\MockObject\Exception
     */
    #[Test]
    public function queueThumbnailRefresh_givenSyncQueueAndFailedRender_doesNotPropagateAndStillReportsQueued(): void
    {
        // Arrange
        $dungeon        = $this->getDungeonWithNonFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // ProcessRouteFloorThumbnail::handle() resolves this fresh from the container - not the mock
        // built below via buildService() - so binding it here is what makes the dispatched job fail.
        $failingThumbnailService = $this->createStubPublic(ThumbnailServiceInterface::class);
        $failingThumbnailService->method('createThumbnail')->willReturn(null);
        app()->instance(ThumbnailServiceInterface::class, $failingThumbnailService);

        // Asserts the swallow path was actually taken, not just that nothing threw - a test that only
        // checked "no exception" would also pass if the try/catch were removed entirely and the render
        // just silently happened to succeed for an unrelated reason.
        $log    = $this->createStubPublic(ThumbnailServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        $service = $this->buildService($log);

        try {
            // Act
            $result = $service->queueThumbnailRefresh($dungeonRoute, true);

            // Assert - a job was queued (and immediately failed inline) without throwing out of here
            $this->assertTrue($result);
            $this->assertGreaterThanOrEqual(1, $events->count('queueThumbnailRefreshDispatchException'));
            $this->assertSame(0, $events->count('queueThumbnailRefreshDispatchedJob'));
        } finally {
            $dungeonRoute->delete();
        }
    }

    #[Test]
    public function dungeonRoutesDisplayed_givenRouteWithoutThumbnail_stampsAccessAndQueuesRender(): void
    {
        // Arrange
        Queue::fake();
        $dungeonRoute = null;

        try {
            $dungeonRoute = $this->createRouteWithFreshThumbnailTimestamps();
            $updatedAt    = $dungeonRoute->updated_at->toDateTimeString();
            $this->assertNotNull($dungeonRoute->mappingVersion);
            $floorCount = $dungeonRoute->dungeon->floorsForMapFacade($dungeonRoute->mappingVersion, true)->active()->count();

            $service = $this->buildServiceWithRealRepositories();

            // Act
            $result = $service->dungeonRoutesDisplayed(collect([$dungeonRoute]));

            // Assert
            $dungeonRoute->refresh();
            $this->assertTrue($result);
            Queue::assertPushed(ProcessRouteFloorThumbnail::class, $floorCount);
            // Its thumbnail_updated_at looks fresh, so only a forced job gets past the job's own freshness gate
            Queue::assertPushed(ProcessRouteFloorThumbnail::class, static fn(ProcessRouteFloorThumbnail $job): bool => (fn(): bool => $this->force)->call($job));
            $this->assertNotNull($dungeonRoute->last_accessed_at);
            $this->assertTrue($dungeonRoute->last_accessed_at->isToday());
            $this->assertSame($updatedAt, $dungeonRoute->updated_at->toDateTimeString());
        } finally {
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function dungeonRoutesDisplayed_givenStaleRouteWithStandardThumbnail_queuesUnforcedRender(): void
    {
        // Arrange
        Queue::fake();
        $dungeonRoute = null;
        $thumbnail    = null;

        try {
            $dungeonRoute = $this->createRouteWithFreshThumbnailTimestamps();
            DungeonRoute::query()->whereKey($dungeonRoute->id)->toBase()->update([
                'thumbnail_updated_at' => now()->subDays(3)->toDateTimeString(),
            ]);
            $thumbnail = DungeonRouteThumbnail::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $dungeonRoute->dungeon->floors()->firstOrFail()->id,
                'variant'          => DungeonRouteThumbnailVariant::Standard,
            ]);

            $service = $this->buildServiceWithRealRepositories();

            // Act
            $result = $service->dungeonRoutesDisplayed(collect([$dungeonRoute->refresh()]));

            // Assert
            $this->assertTrue($result);
            Queue::assertNotPushed(ProcessRouteFloorThumbnail::class, static fn(ProcessRouteFloorThumbnail $job): bool => (fn(): bool => $this->force)->call($job));
        } finally {
            $thumbnail?->delete();
            $dungeonRoute?->delete();
        }
    }

    #[Test]
    public function dungeonRoutesDisplayed_givenStampingFails_logsAndStillQueuesRenders(): void
    {
        // Arrange
        Queue::fake();
        $dungeonRouteRepository = $this->createMockPublic(DungeonRouteRepositoryInterface::class);
        $dungeonRouteRepository->method('stampLastAccessedAt')
            ->willThrowException(new QueryException('mysql', 'update dungeon_routes', [], new Exception('Lock wait timeout exceeded')));
        $dungeonRouteRepository->expects($this->once())
            ->method('getDungeonRoutesWithExpiredThumbnails')
            ->willReturn(collect());

        $log    = $this->createStubPublic(ThumbnailServiceLoggingInterface::class);
        $events = LoggingFixtures::recordEvents($log);

        $service = new ThumbnailService(
            $dungeonRouteRepository,
            app()->make(DungeonRouteThumbnailRepositoryInterface::class),
            $log,
            $this->buildThumbnailGenerationToggleService(false),
        );

        // Act
        $result = $service->dungeonRoutesDisplayed(collect([new DungeonRoute(['id' => 1])]));

        // Assert
        $this->assertFalse($result);
        $this->assertSame(1, $events->count('dungeonRoutesDisplayedStampLastAccessedAtException'));
    }

    #[Test]
    public function dungeonRoutesDisplayed_givenRouteAlreadyStampedToday_stampsOnlyTheOtherRoutes(): void
    {
        // Arrange
        $stampedToday     = new DungeonRoute()->forceFill(['id' => 1, 'last_accessed_at' => now()]);
        $stampedYesterday = new DungeonRoute()->forceFill(['id' => 2, 'last_accessed_at' => now()->subDay()]);
        $neverStamped     = new DungeonRoute()->forceFill(['id' => 3]);

        $dungeonRouteRepository = $this->createMockPublic(DungeonRouteRepositoryInterface::class);
        $dungeonRouteRepository->expects($this->once())
            ->method('stampLastAccessedAt')
            ->with($this->callback(static fn(Collection $ids): bool => $ids->values()->all() === [2, 3]))
            ->willReturn(2);
        $dungeonRouteRepository->method('getDungeonRoutesWithExpiredThumbnails')->willReturn(collect());

        $service = new ThumbnailService(
            $dungeonRouteRepository,
            app()->make(DungeonRouteThumbnailRepositoryInterface::class),
            $this->createStubPublic(ThumbnailServiceLoggingInterface::class),
            $this->buildThumbnailGenerationToggleService(false),
        );

        // Act
        $service->dungeonRoutesDisplayed(collect([$stampedToday, $stampedYesterday, $neverStamped]));
    }

    #[Test]
    public function dungeonRoutesDisplayed_givenStaleRouteThatIsNotDisplayed_leavesItAlone(): void
    {
        // Arrange
        Queue::fake();
        $displayedRoute = null;
        $staleRoute     = null;

        try {
            $displayedRoute = $this->createRouteWithFreshThumbnailTimestamps();
            $staleRoute     = $this->createRouteWithFreshThumbnailTimestamps();
            // Edited after its last render, so the thumbnail is stale
            DungeonRoute::query()->whereKey($staleRoute->id)->toBase()->update([
                'thumbnail_updated_at' => now()->subDays(3)->toDateTimeString(),
            ]);

            $service = $this->buildServiceWithRealRepositories();

            // Act
            $service->dungeonRoutesDisplayed(collect([$displayedRoute]));

            // Assert
            $staleRoute->refresh();
            $this->assertNull($staleRoute->last_accessed_at);
            $this->assertSame('1970-01-01 00:00:00', $staleRoute->thumbnail_refresh_queued_at->toDateTimeString());
            $this->assertTrue($displayedRoute->refresh()->thumbnail_refresh_queued_at->isToday());
        } finally {
            $displayedRoute?->delete();
            $staleRoute?->delete();
        }
    }

    #[Test]
    public function dungeonRoutesDisplayed_givenNoRoutes_returnsFalse(): void
    {
        // Arrange
        Queue::fake();
        $service = $this->buildServiceWithRealRepositories();

        // Act
        $result = $service->dungeonRoutesDisplayed(collect());

        // Assert
        $this->assertFalse($result);
        Queue::assertNothingPushed();
    }

    #[Test]
    public function attachThumbnailToDungeonRoute_givenFacadeFloorWithExistingThumbnailsOnMultipleFloors_yieldsSingleFileBackedFacadeThumbnail(): void
    {
        // Arrange
        // Regression guard for #3580: a facade regeneration deletes every existing thumbnail of the
        // route and must always leave behind exactly one thumbnail that is backed by a File row
        // (a fileless thumbnail 403s because has_thumbnail stays true but nothing is on disk).
        Storage::fake('s3_user_uploads');
        Storage::fake(config('filesystems.default'));

        $dungeon        = $this->getDungeonWithFacadeFloor();
        $mappingVersion = $dungeon->getCurrentMappingVersion(null, null);
        $this->assertNotNull($mappingVersion);
        $facadeFloor = $dungeon->floors()->where('facade', true)->firstOrFail();

        $dungeonRoute = DungeonRoute::factory()->create([
            'dungeon_id'         => $dungeon->id,
            'mapping_version_id' => $mappingVersion->id,
        ]);

        // Seed pre-existing thumbnails on every active floor (this is the state a route ends up in
        // when thumbnails were generated per-floor before a facade regeneration runs).
        $existingThumbnails = collect();
        foreach ($dungeon->floors()->active()->get() as $index => $floor) {
            $thumbnail = DungeonRouteThumbnail::create([
                'dungeon_route_id' => $dungeonRoute->id,
                'floor_id'         => $floor->id,
            ]);
            $file = File::create([
                'model_id'    => $thumbnail->id,
                'model_class' => DungeonRouteThumbnail::class,
                'disk'        => 's3_user_uploads',
                'path'        => sprintf('thumbnails/existing_%d.jpg', $index),
            ]);
            $thumbnail->update(['file_id' => $file->id]);
            $existingThumbnails->push($thumbnail);
        }

        $service = $this->buildService($this->createStubPublic(ThumbnailServiceLoggingInterface::class));
        $method  = new ReflectionMethod($service, 'attachThumbnailToDungeonRoute');

        try {
            // Act
            $newThumbnail = $method->invoke(
                $service,
                $dungeonRoute,
                $facadeFloor->index,
                'thumbnails/facade_new.jpg',
                'fake-image-bytes',
                config('filesystems.default'),
            );

            // Assert - the new thumbnail is file-backed
            $this->assertNotNull($newThumbnail->file_id);
            $this->assertNotNull($newThumbnail->file);
            Storage::disk(config('filesystems.default'))->assertExists('thumbnails/facade_new.jpg');

            // Assert - every pre-existing thumbnail (and its File) was removed
            foreach ($existingThumbnails as $existingThumbnail) {
                $this->assertDatabaseMissing('dungeon_route_thumbnails', ['id' => $existingThumbnail->id]);
                $this->assertDatabaseMissing('files', ['id' => $existingThumbnail->file_id]);
            }

            // Assert - the route is left with exactly one thumbnail, and it is file-backed
            $remaining = DungeonRouteThumbnail::query()
                ->where('dungeon_route_id', $dungeonRoute->id)
                ->get();
            $this->assertCount(1, $remaining);
            $this->assertNotNull($remaining->firstOrFail()->file);
            $this->assertTrue(self::freshModel($dungeonRoute)->has_thumbnail);
        } finally {
            DungeonRouteThumbnail::where('dungeon_route_id', $dungeonRoute->id)->get()->each->delete();
            $dungeonRoute->delete();
        }
    }
}
