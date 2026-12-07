<?php

namespace App\Http\Controllers\Traits;

use App\Logic\MDT\Exception\InvalidMDTStringException;
use App\Logic\MDT\Exception\MDTStringParseException;
use App\Logic\MDT\Exception\MDTStringPasteDefectException;
use App\Logic\MDT\IO\MDTStringFormat;
use Exception;
use Teapot\StatusCode;

trait HandlesMDTStringExceptions
{
    /**
     * Answers the exceptions MDTImportStringServiceInterface throws for a string it cannot read with a 400 that tells
     * the user what is wrong with it. Returns for any other exception, which is the caller's to handle.
     */
    protected function abortOnMDTStringException(Exception $exception): void
    {
        if ($exception instanceof MDTStringPasteDefectException) {
            abort(StatusCode::BAD_REQUEST, $exception->getMessage());
        } elseif ($exception instanceof MDTStringParseException) {
            abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.mdt_string_parsing_failed'));
        } elseif ($exception instanceof InvalidMDTStringException) {
            abort(StatusCode::BAD_REQUEST, __('controller.mdtimport.error.mdt_string_format_not_recognized'));
        }
    }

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
