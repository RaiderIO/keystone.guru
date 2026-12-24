<?php

namespace Tests\Feature\Console\Commands\Localization;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

/**
 * The command saves what it downloads in its own source folder, so a test that could make it save something moves the
 * base path first.
 */
#[Group('Console')]
#[Group('Localization')]
final class DownloadLocalizationsTest extends PublicTestCase
{
    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    #[Test]
    public function handle_givenEmptyResponse_reportsTheLocaleAndContinuesWithTheNext(): void
    {
        // Arrange
        config(['language.all' => [['long' => 'en_US'], ['long' => 'de_DE']]]);
        Http::fake(['https://cdn.datatables.net/*' => Http::response('')]);

        // Act
        $this->artisan('localization:dt-download')
            ->expectsOutputToContain('Failed to download localizations for en_US')
            ->expectsOutputToContain('Failed to download localizations for de_DE')
            ->assertSuccessful()
            ->run();

        // Assert
        $this->assertSame([
            'https://cdn.datatables.net/plug-ins/2.3.5/i18n/en-GB.json',
            'https://cdn.datatables.net/plug-ins/2.3.5/i18n/de-DE.json',
        ], Http::recorded()->map(static fn(array $pair): string => $pair[0]->url())->all());
    }

    #[Test]
    public function handle_givenTimedOutRequest_throwsRuntimeException(): void
    {
        // Arrange
        config(['language.all' => [['long' => 'en_US']]]);
        Http::fake(['https://cdn.datatables.net/*' => Http::failedConnection('cURL error 28: Operation timed out')]);

        // Assert
        $this->expectExceptionObject(new RuntimeException('Unable to fetch https://cdn.datatables.net/plug-ins/2.3.5/i18n/en-GB.json'));

        // Act
        $this->artisan('localization:dt-download')->run();
    }

    #[Test]
    #[DataProvider('handle_errorStatuses_provider')]
    public function handle_givenErrorStatus_failsAndKeepsTheExistingFile(int $status): void
    {
        // Arrange
        config(['language.all' => [['long' => 'en_US']]]);
        Http::fake(['https://cdn.datatables.net/*' => Http::response('<h1>Error</h1>', $status)]);

        $originalBasePath = base_path();
        $basePath         = sprintf('%s/dt-download-%s', sys_get_temp_dir(), Str::random(16));
        $filePath         = sprintf('%s/app/Console/Commands/Localization/Datatables/Lang/en_US.json', $basePath);
        $exception        = null;

        try {
            File::ensureDirectoryExists(dirname($filePath));
            File::put($filePath, '{"existing": true}');
            $this->app->setBasePath($basePath);

            // Act
            try {
                $this->artisan('localization:dt-download')->run();
            } catch (RuntimeException $e) {
                $exception = $e;
            }

            // Assert
            $this->assertSame('{"existing": true}', File::get($filePath));
            $this->assertSame('Unable to fetch https://cdn.datatables.net/plug-ins/2.3.5/i18n/en-GB.json', $exception?->getMessage());
        } finally {
            $this->app->setBasePath($originalBasePath);
            File::deleteDirectory($basePath);
        }
    }

    /**
     * @return array<string, array{int}>
     */
    public static function handle_errorStatuses_provider(): array
    {
        return [
            'not found'    => [404],
            'server error' => [500],
        ];
    }
}
