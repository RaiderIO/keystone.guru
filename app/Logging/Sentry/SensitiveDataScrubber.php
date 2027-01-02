<?php

namespace App\Logging\Sentry;

use App\Logging\SensitiveDataRedactor;
use Sentry\Breadcrumb;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\Stacktrace;
use Sentry\Tracing\Span;
use Throwable;

/**
 * Sentry callback for `before_send` and `before_send_transaction` that redacts secrets before an event leaves the
 * application, using the patterns in {@see SensitiveDataRedactor}. Secrets reach events through query strings (the full request URL in the shared log
 * context, a puppeteer command line quoted in a `ProcessTimedOutException` message), through same-named array keys in
 * log context, through a `QueryException`'s interpolated bindings, through stack frame arguments and through the request
 * the SDK attaches. Cookies, credential headers and the client IP are removed whatever `send_default_pii` says; the
 * user id the SDK sets is kept.
 */
class SensitiveDataScrubber
{
    public static function apply(Event $event, ?EventHint $hint): ?Event
    {
        $message = $event->getMessage();
        if ($message !== null) {
            $formatted = $event->getMessageFormatted();
            $event->setMessage(
                SensitiveDataRedactor::scrubString($message),
                SensitiveDataRedactor::scrubArray($event->getMessageParams()),
                $formatted === null ? null : SensitiveDataRedactor::scrubString($formatted),
            );
        }

        $exceptionMessages = self::exceptionMessages($hint?->exception);
        foreach ($event->getExceptions() as $exception) {
            $value = $exception->getValue();
            $exception->setValue($exceptionMessages[$value] ?? SensitiveDataRedactor::scrubString($value));
            self::scrubStacktrace($exception->getStacktrace());
        }

        self::scrubStacktrace($event->getStacktrace());

        $event->setExtra(SensitiveDataRedactor::scrubArray($event->getExtra()));

        foreach ($event->getContexts() as $name => $context) {
            $event->setContext($name, SensitiveDataRedactor::scrubArray($context));
        }

        $event->setRequest(self::scrubRequest($event->getRequest()));

        $user = $event->getUser();
        $user?->setIpAddress(null);
        if ($user?->getEmail() !== null) {
            $user->setEmail(SensitiveDataRedactor::maskEmail($user->getEmail()));
        }

        $event->setBreadcrumb(array_map(
            self::scrubBreadcrumb(...),
            $event->getBreadcrumbs(),
        ));

        foreach ($event->getSpans() as $span) {
            self::scrubSpan($span);
        }

        return $event;
    }

    /**
     * The redacted message of every exception in the chain, keyed by its raw message: the exception values of an event
     * are plain strings, so the Throwable they came from is only reachable through the hint.
     *
     * @return array<string, string>
     */
    private static function exceptionMessages(?Throwable $exception): array
    {
        $messages = [];
        for (; $exception !== null; $exception = $exception->getPrevious()) {
            $messages[$exception->getMessage()] = SensitiveDataRedactor::exceptionMessage($exception);
        }

        return $messages;
    }

    /**
     * Frame variables are the function arguments of each frame, so a database frame holds the query's bindings.
     */
    private static function scrubStacktrace(?Stacktrace $stacktrace): void
    {
        foreach ($stacktrace?->getFrames() ?? [] as $frame) {
            $frame->setVars(SensitiveDataRedactor::scrubArray($frame->getVars()));
        }
    }

    /**
     * @param  array<string, mixed> $request
     * @return array<string, mixed>
     */
    private static function scrubRequest(array $request): array
    {
        unset($request['cookies']);

        $data = $request['data'] ?? null;
        unset($request['data']);

        $request = SensitiveDataRedactor::scrubArray($request);

        if (is_array($data)) {
            $request['data'] = SensitiveDataRedactor::scrubArray($data, true);
        } elseif (is_string($data)) {
            $request['data'] = SensitiveDataRedactor::scrubString($data);
        }

        return $request;
    }

    private static function scrubBreadcrumb(Breadcrumb $breadcrumb): Breadcrumb
    {
        $message = $breadcrumb->getMessage();
        if ($message !== null) {
            $breadcrumb = $breadcrumb->withMessage(SensitiveDataRedactor::scrubString($message));
        }

        foreach (SensitiveDataRedactor::scrubArray($breadcrumb->getMetadata()) as $name => $value) {
            $breadcrumb = $breadcrumb->withMetadata((string)$name, $value);
        }

        return $breadcrumb;
    }

    private static function scrubSpan(Span $span): void
    {
        $description = $span->getDescription();
        if ($description !== null) {
            $span->setDescription(SensitiveDataRedactor::scrubString($description));
        }

        $span->setData(SensitiveDataRedactor::scrubArray($span->getData()));
    }
}
