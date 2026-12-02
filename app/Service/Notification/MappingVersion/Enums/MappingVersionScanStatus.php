<?php

namespace App\Service\Notification\MappingVersion\Enums;

enum MappingVersionScanStatus: string
{
    /** The scan had no watermark yet and adopted the current newest mapping version without announcing anything. */
    case Initialised = 'initialised';

    /** No mapping version arrived since the last processed one. */
    case NothingNew = 'nothing_new';

    /** New mapping versions arrived, but not long enough ago for the insert that brought them to be finished. */
    case Settling = 'settling';

    /** New mapping versions were announced and the watermark moved past them. */
    case Processed = 'processed';
}
