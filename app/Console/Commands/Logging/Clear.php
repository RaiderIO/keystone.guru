<?php

namespace App\Console\Commands\Logging;

use App\Providers\LoggingServiceProvider;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;

class Clear extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'logging:clear';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Remove the cached logging interfaces, they are discovered on every boot again';

    public function handle(Filesystem $filesystem): int
    {
        $filesystem->delete(LoggingServiceProvider::getManifestPath());

        $this->info('Cleared the cached logging interfaces');

        return self::SUCCESS;
    }
}
