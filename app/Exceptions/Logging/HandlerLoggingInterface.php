<?php

namespace App\Exceptions\Logging;

use App\Logging\Attributes\LogEvent;
use App\Logging\EventStructuredLoggingInterface;
use Monolog\Level;

/**
 * invalidSignature is a warning, not an error: the error-level Sentry and Discord channels would otherwise alert on
 * every scraper the signed-url gate turns away. Its $hasSignature is false for a url that carries no signature at all:
 * a scraper, or a tab still running front-end code from before the signed-url gate. Its $signatureExpired marks a
 * signature that was valid once - typically a page left open past its expiry.
 *
 * @method void tooManyRequests(string $ip, ?string $url, ?int $userId, ?string $username, \Throwable $throwable)
 * @method void invalidSignature(string $ip, ?string $url, ?int $userId, ?string $username, bool $hasSignature, bool $signatureExpired)
 */
#[LogEvent('tooManyRequests', Level::Error)]
#[LogEvent('invalidSignature', Level::Warning)]
interface HandlerLoggingInterface extends EventStructuredLoggingInterface
{
    /**
     * @param array<string, mixed>|null $body
     * @param bool                      $reportedByErrorTracker Whether the exception handler also reports this
     *                                                          exception to the error tracker itself, with a full
     *                                                          stack trace. A sink receiving both would show the
     *                                                          same failure twice, the second time strictly worse.
     */
    public function uncaughtException(
        ?string $ip,
        ?string $url,
        ?int    $userId,
        ?string $username,
        ?array  $body,
        string  $exceptionClass,
        string  $message,
        bool    $reportedByErrorTracker,
    ): void;
}
