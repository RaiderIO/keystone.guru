<?php

namespace Tests\Feature\Console\Commands\Scheduler\AdProvider;

use App\Service\AdProvider\AdProviderServiceInterface;
use App\Service\Telemetry\TelemetryServiceInterface;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;

#[Group('Console')]
#[Group('Scheduler')]
final class SyncAdsTxtTest extends PublicTestCase
{
    private string $publicPath;

    #[Test]
    public function handle_givenPlaywireParams_returnsSuccessAfterWritingAdsTxt(): void
    {
        // Arrange
        $adsTxt = "playwire.com, 1234, DIRECT\nexample.com, 5678, RESELLER";
        config(['keystoneguru.playwire.param_1' => '1234', 'keystoneguru.playwire.param_2' => '5678']);

        $adProviderService = $this->createMockPublic(AdProviderServiceInterface::class);
        $adProviderService->expects($this->once())
            ->method('getPlaywireAdsTxt')
            ->with(1234, 5678)
            ->willReturn($adsTxt);
        $this->app->instance(AdProviderServiceInterface::class, $adProviderService);

        try {
            // Act
            $this->artisan('adprovider:syncadstxt')
                ->expectsOutput(sprintf('Playwire: %d', strlen($adsTxt)))
                ->expectsOutput(sprintf('Writing %s successful', public_path('ads.txt')))
                ->assertExitCode(0);

            // Assert
            $this->assertFileExists(sprintf('%s/ads.txt', $this->publicPath));
            $this->assertSame($adsTxt, file_get_contents(sprintf('%s/ads.txt', $this->publicPath)));
        } finally {
            File::deleteDirectory($this->publicPath);
        }
    }

    #[Test]
    public function handle_givenMissingPlaywireParams_returnsSuccessWithoutFetchingOrWriting(): void
    {
        // Arrange
        config(['keystoneguru.playwire.param_1' => null, 'keystoneguru.playwire.param_2' => '5678']);

        $adProviderService = $this->createMockPublic(AdProviderServiceInterface::class);
        $adProviderService->expects($this->never())->method('getPlaywireAdsTxt');
        $this->app->instance(AdProviderServiceInterface::class, $adProviderService);

        try {
            // Act
            $this->artisan('adprovider:syncadstxt')
                ->expectsOutput('Playwire params not set, not syncing ads.txt')
                ->assertExitCode(0);

            // Assert
            $this->assertFileDoesNotExist(sprintf('%s/ads.txt', $this->publicPath));
        } finally {
            File::deleteDirectory($this->publicPath);
        }
    }

    #[Test]
    public function handle_givenEmptyAdsTxtFromProvider_returnsSuccessWithoutWriting(): void
    {
        // Arrange
        config(['keystoneguru.playwire.param_1' => '1234', 'keystoneguru.playwire.param_2' => '5678']);

        $adProviderService = $this->createStubPublic(AdProviderServiceInterface::class);
        $adProviderService->method('getPlaywireAdsTxt')->willReturn('');
        $this->app->instance(AdProviderServiceInterface::class, $adProviderService);

        try {
            // Act
            $this->artisan('adprovider:syncadstxt')
                ->expectsOutput('Not writing ads.txt, the source returned no data')
                ->assertExitCode(0);

            // Assert
            $this->assertFileDoesNotExist(sprintf('%s/ads.txt', $this->publicPath));
        } finally {
            File::deleteDirectory($this->publicPath);
        }
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->publicPath = sprintf('%s/sync-ads-txt-test-%s', sys_get_temp_dir(), uniqid());
        File::ensureDirectoryExists($this->publicPath);
        $this->app->usePublicPath($this->publicPath);

        // SchedulerCommand::trackTime() records a telemetry row per run; keep it out of the persistent test database
        $this->app->instance(TelemetryServiceInterface::class, $this->createStubPublic(TelemetryServiceInterface::class));
    }
}
