<?php

namespace App\Logic\MDT\Exception;

class MDTStringPastedTwiceException extends MDTStringPasteDefectException
{
    public function __construct()
    {
        parent::__construct(__('exceptions.mdt.mdt_string_pasted_twice'));
    }
}
