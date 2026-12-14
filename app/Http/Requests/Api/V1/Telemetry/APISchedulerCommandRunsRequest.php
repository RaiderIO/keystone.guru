<?php

namespace App\Http\Requests\Api\V1\Telemetry;

use App\Http\Requests\Api\V1\APIDayRangeRequest;

/**
 * A day range over the recorded scheduled command runs; `to` is included.
 */
class APISchedulerCommandRunsRequest extends APIDayRangeRequest
{
}
