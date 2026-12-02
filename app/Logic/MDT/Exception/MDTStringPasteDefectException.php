<?php

namespace App\Logic\MDT\Exception;

use App\Logic\MDT\IO\MDTPasteDefect;

/**
 * Thrown when an MDT string failed to decode and looks like a real export that was mangled while pasting
 * it, so the user can be told how to fix the paste instead of getting the generic decode failure.
 */
class MDTStringPasteDefectException extends MDTStringParseException
{
    public function __construct(public readonly MDTPasteDefect $defect)
    {
        parent::__construct(sprintf('MDT string paste defect: %s', $defect->value));
    }
}
