<?php

namespace App\Service\DungeonRoute\Logging;

use App\Logging\Attributes\StripSecret;
use App\Logging\EventStructuredLogging;

class ThumbnailServiceLogging extends EventStructuredLogging implements ThumbnailServiceLoggingInterface
{
    public function doCreateThumbnailProcessStart(#[StripSecret] string $commandLine): void
    {
        $this->info(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailBlankImageRejected(string $tmpFile, #[StripSecret] string $previewUrl, string $variant): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailError(#[StripSecret] string $errors, #[StripSecret] string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailErrorWillRetry(#[StripSecret] string $errors, #[StripSecret] string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailProcessTimedOut(#[StripSecret] string $errors, #[StripSecret] string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailProcessTimedOutWillRetry(#[StripSecret] string $errors, #[StripSecret] string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailRecoveredAfterReload(#[StripSecret] string $errors, #[StripSecret] string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }
}
