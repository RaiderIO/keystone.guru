<?php

namespace App\Logic\MDT\Exception;

class MDTStringTruncatedException extends MDTStringPasteDefectException
{
    public function __construct()
    {
        parent::__construct(__('exceptions.mdt.mdt_string_truncated'));
    }
}
