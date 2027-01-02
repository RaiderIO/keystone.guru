<?php

namespace App\Console\Commands\Logging;

use App\Providers\LoggingServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

class Cache extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'logging:cache';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Discover and cache the logging interfaces, part of the optimize command';

    public function handle(Filesystem $filesystem): int
    {
        $loggingInterfaces = LoggingServiceProvider::discoverLoggingInterfaces();

        // Written to a temporary file and renamed, so no process ever reads half a manifest
        $filesystem->replace(
            LoggingServiceProvider::getManifestPath(),
            sprintf('<?php return %s;', var_export($loggingInterfaces, true)),
        );

        $this->info(sprintf('Cached %d logging interfaces', count($loggingInterfaces)));

        return self::SUCCESS;
    }
}
