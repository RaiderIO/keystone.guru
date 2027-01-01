<?php

namespace App\Http;

use Jenssegers\Agent\Agent;

/**
 * Recognises crawlers, link previewers, monitors and HTTP libraries by the user agent they send. A script that sends a
 * browser's user agent is not recognised.
 */
final class CrawlerUserAgent
{
    /**
     * Every browser sends a user agent, so a request without one is not a person either.
     */
    public static function matches(?string $userAgent): bool
    {
        $userAgent = trim($userAgent ?? '');

        return $userAgent === '' || new Agent()->isRobot($userAgent);
    }
}
