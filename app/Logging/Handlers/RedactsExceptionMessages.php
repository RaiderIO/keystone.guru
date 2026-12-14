<?php

namespace App\Logging\Handlers;

use App\Logging\SensitiveDataRedactor;
use Illuminate\Log\Logger;
use Monolog\Handler\ProcessableHandlerInterface;
use Monolog\LogRecord;
use Throwable;

/**
 * Log channel tap that gives the framework's own log record of a reported exception - message `$e->getMessage()`,
 * the Throwable under `exception` - the redacted message from {@see SensitiveDataRedactor::exceptionMessage()}.
 *
 * The processor sits on the channel's handlers rather than on the logger: in a stack the logger's processors run for
 * every channel, and {@see SkipsExceptionMirrorsHandler} on the `sentry` channel recognises that record by its
 * unchanged message.
 */
class RedactsExceptionMessages
{
    private const string EXCEPTION_KEY = 'exception';

    /**
     * Customize the given logger instance.
     */
    public function __invoke(Logger $logger): void
    {
        foreach ($logger->getHandlers() as $handler) {
            if ($handler instanceof ProcessableHandlerInterface) {
                $handler->pushProcessor(self::redact(...));
            }
        }
    }

    public static function redact(LogRecord $record): LogRecord
    {
        $exception = $record->context[self::EXCEPTION_KEY] ?? null;
        if (!$exception instanceof Throwable || $record->message !== $exception->getMessage()) {
            return $record;
        }

        return $record->with(message: SensitiveDataRedactor::exceptionMessage($exception));
    }
}
