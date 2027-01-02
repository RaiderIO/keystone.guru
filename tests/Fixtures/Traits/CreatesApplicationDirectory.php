<?php

namespace Tests\Fixtures\Traits;

use Illuminate\Support\Facades\File;

/**
 * Makes an application directory outside the checkout, so that nothing written to its bootstrap/cache can be read by
 * a later test process.
 */
trait CreatesApplicationDirectory
{
    /**
     * @param  array<int, string> $relativeAppFilePaths
     * @param  string|null        $loggingManifest      The contents of the logging manifest, null for no manifest
     * @return string             The base path of an application whose app directory holds the given empty files
     */
    private function createBasePath(array $relativeAppFilePaths, ?string $loggingManifest = null): string
    {
        $basePath = sprintf('%s/create-base-path-%s', sys_get_temp_dir(), uniqid());

        File::ensureDirectoryExists(sprintf('%s/bootstrap/cache', $basePath));

        foreach ($relativeAppFilePaths as $relativeAppFilePath) {
            $filePath = sprintf('%s/app/%s', $basePath, $relativeAppFilePath);

            File::ensureDirectoryExists(dirname($filePath));
            touch($filePath);
        }

        if ($loggingManifest !== null) {
            file_put_contents(sprintf('%s/bootstrap/cache/logging.php', $basePath), $loggingManifest);
        }

        return $basePath;
    }
}
