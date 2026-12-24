<?php

namespace App\Logging\Handlers;

use Illuminate\Support\Facades\Log;
use MarvinLabs\DiscordLogger\Discord\Exceptions\MessageCouldNotBeSent;
use Monolog\Handler\HandlerWrapper;
use Monolog\LogRecord;
use Override;

/**
 * The Discord logger throws when Discord cannot be reached or rejects the message, and a stack passes that on to
 * whoever logged the record. The logger's own `ignore_exceptions` option is not used: it carries on with the record's
 * second message (the stack trace file), which waits for another timeout.
 */
class IgnoresDeliveryFailuresHandler extends HandlerWrapper
{
    /** Written to directly, because the default channel may be a stack that includes Discord. */
    private const string FALLBACK_CHANNEL = 'stderr';

    #[Override]
    public function handle(LogRecord $record): bool
    {
        try {
            return parent::handle($record);
        } catch (MessageCouldNotBeSent $e) {
            Log::channel(self::FALLBACK_CHANNEL)->warning('Discord did not accept a log record', [
                'record'  => RedactsExceptionMessages::redact($record)->message,
                'message' => $e->getMessage(),
            ]);

            // The record still bubbles to the other handlers of a stack
            return false;
        }
    }

    /**
     * @param array<int, LogRecord> $records
     */
    #[Override]
    public function handleBatch(array $records): void
    {
        foreach ($records as $record) {
            $this->handle($record);
        }
    }
}
