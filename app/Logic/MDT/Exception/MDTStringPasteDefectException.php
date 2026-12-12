<?php

namespace App\Logic\MDT\Exception;

use Override;

/**
 * Thrown when an MDT string failed to decode and looks like a real export that was mangled while pasting
 * it. The message tells the user how to fix the paste instead of the generic decode failure.
 */
abstract class MDTStringPasteDefectException extends MDTStringParseException
{
    #[Override]
    protected function getUserMessage(): string
    {
        return $this->getMessage();
    }
}
