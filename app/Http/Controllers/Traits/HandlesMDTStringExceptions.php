<?php

namespace App\Http\Controllers\Traits;

use App\Logic\MDT\IO\MDTStringFormat;
use Exception;

trait HandlesMDTStringExceptions
{
    /**
     * Reports an unexpected import failure, unless the string was not an MDT string at all - that one never imports.
     */
    protected function reportMDTImportException(Exception $exception, string $importString): void
    {
        if (MDTStringFormat::isValid($importString)) {
            report($exception);
        }
    }
}
