<?php

namespace App\Service\MDT\Logging;

use App\Logging\EventStructuredLoggingInterface;

interface MDTBaseServiceLoggingInterface extends EventStructuredLoggingInterface
{
    public function decodeFailed(string $string, string $exceptionClass, string $message): void;

    public function decodePasteDefectFailed(string $string, string $exceptionClass, string $message, string $pasteDefect): void;

    public function decodeUnexpectedExceptionFailed(string $string, string $exceptionClass, string $message): void;

    public function decodeInvalidStringFailed(string $string, string $exceptionClass, string $message): void;
}
