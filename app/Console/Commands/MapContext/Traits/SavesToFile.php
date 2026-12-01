<?php

namespace App\Console\Commands\MapContext\Traits;

use RuntimeException;

trait SavesToFile
{
    private ?string $version = null;

    protected function saveFileToMapContext(
        string $basePath,
        string $path,
        string $fileName,
        string $content,
    ): bool {
        $targetDir = sprintf(
            '%s/%s/mapcontext/%s',
            $basePath,
            $this->version ??= $this->readVersion(),
            $path,
        );

        if (!is_dir($targetDir)) {
            mkdir($targetDir, 0777, true);
        }

        return (bool)file_put_contents(
            sprintf('%s/%s', $targetDir, $fileName),
            $content,
        );
    }

    private function readVersion(): string
    {
        $versionPath = base_path('version');
        $version     = file_get_contents($versionPath);
        if ($version === false) {
            throw new RuntimeException(sprintf('Unable to read %s', $versionPath));
        }

        return $version;
    }
}
