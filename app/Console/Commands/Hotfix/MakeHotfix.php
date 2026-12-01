<?php

namespace App\Console\Commands\Hotfix;
use Exception;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

class MakeHotfix extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'make:hotfix {version=latest : The version to create a hotfix for}
                                        {--file= : Optionally create a hotfix for a single file instead of all changed files}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Creates a hotfix by collecting changed files and uploading them to S3';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $version = $this->argument('version');

        // Without an explicit version, fall back to the deployed release tag baked into the version file (#3320)
        if ($version === 'latest') {
            $version = trim(File::get(base_path('version')));
        }

        if (!str_starts_with($version, 'v')) {
            $this->error(sprintf('Invalid release version %s - expected a release tag such as v1.2.3!', $version));

            return self::FAILURE;
        }

        $this->info("Creating hotfix for release: {$version}");

        try {
            $file = $this->option('file');

            if ($file !== null) {
                $changedFiles = $this->getSingleFile($file);
            } else {
                // Get changed files from Git
                $changedFiles = $this->getChangedFiles();
            }

            if (empty($changedFiles)) {
                $this->warn('No changed files found!');

                return self::SUCCESS;
            }

            $this->info('Found ' . count($changedFiles) . ' changed file(s):');
            foreach ($changedFiles as $file) {
                $this->line("  - {$file}");
            }

            // Upload files to S3
            $this->uploadFilesToS3($changedFiles, $version);

            $this->info("Hotfix created successfully for version {$version}!");

            return self::SUCCESS;
        } catch (Exception $e) {
            $this->error('Error creating hotfix: ' . $e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Get a single file to create a hotfix for, validating that it exists.
     *
     * @return array<int, string>
     * @throws Exception
     */
    private function getSingleFile(string $file): array
    {
        if (!file_exists(base_path($file))) {
            throw new Exception("File not found: {$file}");
        }

        return [$file];
    }

    /**
     * Get the list of changed files from Git
     *
     * @return array<int, string>
     * @throws Exception
     */
    private function getChangedFiles(): array
    {
        // Get both staged and unstaged changes
        $result = Process::run('git diff --name-only HEAD');

        if ($result->failed()) {
            throw new Exception('Failed to get changed files from Git: ' . $result->errorOutput());
        }

        $files = array_filter(explode("\n", trim($result->output())));

        // Filter out only existing files
        return array_filter($files, fn($file) => file_exists(base_path($file)));
    }

    /**
     * Upload files to S3
     *
     * @param  array<int, string> $files
     * @throws Exception
     */
    private function uploadFilesToS3(array $files, string $version): void
    {
        $disk = Storage::disk('s3_hotfixes');

        $this->info('Uploading files to S3...');

        $progressBar = $this->output->createProgressBar(count($files));
        $progressBar->start();

        foreach ($files as $file) {
            $localPath = base_path($file);
            $s3Path    = "$version/$file";

            $contents = file_get_contents($localPath);

            if ($contents === false) {
                $progressBar->finish();
                $this->newLine();

                throw new Exception("Failed to read file: {$localPath}");
            }

            $disk->put($s3Path, $contents);

            $progressBar->advance();
        }

        $progressBar->finish();
        $this->newLine();
    }
}
