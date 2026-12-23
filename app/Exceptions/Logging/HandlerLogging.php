<?php

namespace App\Exceptions\Logging;

use App\Logging\EventStructuredLogging;

class HandlerLogging extends EventStructuredLogging implements HandlerLoggingInterface
{
    /**
     * @param array<string, mixed>|null $body
     * @param bool                      $reportedByErrorTracker Ends up in the log context, where a channel that also
     *                                                          receives the exception natively filters this record
     *                                                          out again - see SkipsExceptionMirrorsHandler.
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
    ): void {
        unset($body['lines']);
        $this->error(__METHOD__, get_defined_vars());
    }
}
