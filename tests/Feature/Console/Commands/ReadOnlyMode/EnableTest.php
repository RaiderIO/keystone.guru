<?php

namespace Tests\Feature\Console\Commands\ReadOnlyMode;

use App\Service\ReadOnlyMode\ReadOnlyModeServiceInterface;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCases\PublicTestCase;
use Tests\Tier\Tier;

#[Group('Console')]
#[Group('ReadOnlyMode')]
#[Group(Tier::FULL)]
final class EnableTest extends PublicTestCase
{
    #[Test]
    public function handle_givenSiteWritable_returnsReadOnly(): void
    {
        // Arrange
        $readOnlyModeService = app(ReadOnlyModeServiceInterface::class);
        $wasReadOnly         = $readOnlyModeService->isReadOnly();
        $readOnlyModeService->setReadOnly(false);

        try {
            // Act
            $this->artisan('readonly:enable')
                ->expectsOutput('Site is now read-only')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(true, $readOnlyModeService->isReadOnly());
        } finally {
            $readOnlyModeService->setReadOnly($wasReadOnly);
        }
    }

    #[Test]
    public function handle_givenCacheWriteFails_returnsErrorAndExitCodeOne(): void
    {
        // Arrange
        $readOnlyModeService = $this->createMockPublic(ReadOnlyModeServiceInterface::class);
        $readOnlyModeService->expects($this->once())
            ->method('setReadOnly')
            ->with(true)
            ->willReturn(false);
        $this->app->instance(ReadOnlyModeServiceInterface::class, $readOnlyModeService);

        // Act & Assert
        $this->artisan('readonly:enable')
            ->expectsOutput('Unable to put site in read-only mode')
            ->doesntExpectOutput('Site is now read-only')
            ->assertExitCode(1);
    }
}
