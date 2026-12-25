<?php

namespace Tests\Tier;

use Illuminate\Console\Application as Artisan;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel;

/**
 * Boots the application of a full test without its commands and its schedule, which cost a quarter of the CPU of an
 * empty full test. They are collected the first time something asks for them: every way to a command goes through
 * getArtisan(), and the schedule comes from the container.
 */
class OnDemandConsoleKernel extends Kernel
{
    private bool $collecting = false;

    #[\Override]
    public function bootstrap(): void
    {
        if ($this->app->hasBeenBootstrapped()) {
            $this->collectCommandsAndSchedule();

            return;
        }

        $this->app->bootstrapWith($this->bootstrappers());

        // Not on demand: a deferred provider that registers after a test bound its double replaces the double
        $this->app->loadDeferredProviders();

        if ($this->app->resolved(Schedule::class)) {
            $this->collectCommandsAndSchedule();
        } else {
            $this->app->afterResolving(Schedule::class, $this->collectCommandsAndSchedule(...));
        }
    }

    #[\Override]
    protected function getArtisan(): Artisan
    {
        $this->collectCommandsAndSchedule();

        return parent::getArtisan();
    }

    /** The framework only discovers commands for its own class, not for one that extends it. */
    #[\Override]
    protected function shouldDiscoverCommands(): bool
    {
        return true;
    }

    /**
     * A failure is thrown again on the next call instead of leaving a command list with holes in it.
     */
    private function collectCommandsAndSchedule(): void
    {
        // routes/console.php resolves the schedule, which leads back here
        if ($this->collecting) {
            return;
        }

        $this->collecting = true;

        try {
            parent::bootstrap();
        } finally {
            $this->collecting = false;
        }
    }
}
