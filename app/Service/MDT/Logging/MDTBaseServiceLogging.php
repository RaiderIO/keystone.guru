<?php

namespace App\Service\MDT\Logging;

use App\Logging\EventStructuredLogging;

class MDTBaseServiceLogging extends EventStructuredLogging implements MDTBaseServiceLoggingInterface
{
    /**
     * The string at least plausibly claims to be an MDT export (one of the codecs' appliesTo() matched),
     * and the codec itself rejected its payload (MDT2DecodeException/LegacyMDTDecodeException). The
     * codecs only reach the user's paste, so this is corrupted user input rather than a fault of ours.
     *
     * Logged at warning: visible in the logs, but no Discord/Sentry alert - the controller already turns
     * this into a clean 400 for the user.
     */
    public function decodeFailed(string $string, string $exceptionClass, string $message): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    /**
     * As decodeFailed(), but the string was recognised as a real export that was truncated or pasted twice
     * (MDTPasteDefect), and the user is told how to fix the paste.
     *
     * Logged at warning, like decodeFailed().
     */
    public function decodePasteDefectFailed(string $string, string $exceptionClass, string $message, string $pasteDefect): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }

    /**
     * The string plausibly claims to be an MDT export, but decoding it threw something other than the
     * codecs' own decode exceptions - a genuine bug in our decoding code.
     *
     * Logged at error, which reaches Discord and Sentry.
     *
     * The $exceptionClass and $message parameter names are load-bearing: FingerprintsStructuredErrorsHandler
     * keys on those literal context keys to fingerprint and tag the resulting Sentry issue.
     */
    public function decodeUnexpectedExceptionFailed(string $string, string $exceptionClass, string $message): void
    {
        $this->error(__METHOD__, get_defined_vars());
    }

    /**
     * MDTStringFormat::detect() unconditionally falls back to Legacy for anything that isn't MDT2, even
     * garbage that doesn't look like a legacy MDT export at all - LegacyMDTCodec shells out to
     * cli_weakauras_parser, whose stderr becomes the exception message, so this covers the common case of
     * a user pasting non-MDT-string input (#3906).
     *
     * Logged at warning: visible in the logs, but no Discord/Sentry alert - the controller already turns
     * this into a clean 400 for the user.
     */
    public function decodeInvalidStringFailed(string $string, string $exceptionClass, string $message): void
    {
        $this->warning(__METHOD__, get_defined_vars());
    }
}
