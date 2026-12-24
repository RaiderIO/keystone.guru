<?php

namespace Tests\Feature\Console\Commands\Localization;

use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCases\PublicTestCase;

/**
 * Every fetch fails or is empty: the command saves what it downloads in its own source folder.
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
}
