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
final class DisableTest extends PublicTestCase
{
    #[Test]
    public function handle_givenSiteReadOnly_returnsWritable(): void
    {
        // Arrange
        $readOnlyModeService = app(ReadOnlyModeServiceInterface::class);
        $wasReadOnly         = $readOnlyModeService->isReadOnly();
        $readOnlyModeService->setReadOnly(true);

        try {
            // Act
            $this->artisan('readonly:disable')
                ->expectsOutput('Site is no longer read-only')
                ->assertExitCode(0);

            // Assert
            $this->assertSame(false, $readOnlyModeService->isReadOnly());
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
            ->with(false)
            ->willReturn(false);
        $this->app->instance(ReadOnlyModeServiceInterface::class, $readOnlyModeService);

        // Act & Assert
        $this->artisan('readonly:disable')
            ->expectsOutput('Unable to disable read-only mode')
            ->doesntExpectOutput('Site is no longer read-only')
            ->assertExitCode(1);
    }
}
