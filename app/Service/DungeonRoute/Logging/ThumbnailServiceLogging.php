<?php

namespace App\Service\DungeonRoute\Logging;

use App\Logging\EventStructuredLogging;

class ThumbnailServiceLogging extends EventStructuredLogging implements ThumbnailServiceLoggingInterface
{
    public function doCreateThumbnailProcessStart(string $commandLine): void
    {
        $commandLine = self::stripSecret($commandLine);

        $this->info(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailBlankImageRejected(string $tmpFile, string $previewUrl, string $variant): void
    {
        $previewUrl = self::stripSecret($previewUrl);

        $this->error(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailError(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $errors     = self::stripSecret($errors);
        $previewUrl = self::stripSecret($previewUrl);

        $this->error(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailErrorWillRetry(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $errors     = self::stripSecret($errors);
        $previewUrl = self::stripSecret($previewUrl);

        $this->warning(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailProcessTimedOut(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $errors     = self::stripSecret($errors);
        $previewUrl = self::stripSecret($previewUrl);

        $this->error(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailProcessTimedOutWillRetry(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $errors     = self::stripSecret($errors);
        $previewUrl = self::stripSecret($previewUrl);

        $this->warning(__METHOD__, get_defined_vars());
    }

    public function doCreateThumbnailRecoveredAfterReload(string $errors, string $previewUrl, string $variant, int $renderDurationMs): void
    {
        $errors     = self::stripSecret($errors);
        $previewUrl = self::stripSecret($previewUrl);

        $this->warning(__METHOD__, get_defined_vars());
    }

    /**
     * Removes every `secret` query parameter from a URL, command line or block of text, leaving the rest of the
     * query string intact. Masking only the value is not enough: Sentry's server-side scrubber replaces any logged
     * value that still contains `secret=` with "[Filtered]", which discards the whole field.
     */
    private static function stripSecret(string $value): string
    {
        return preg_replace_callback(
            '/([?&])secret=[^&\s\'"]*(&?)/',
            static fn(array $matches): string => $matches[1] === '?' && $matches[2] === '&' ? '?' : $matches[2],
            $value,
        ) ?? $value;
    }
}
