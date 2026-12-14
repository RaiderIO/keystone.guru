<?php

namespace App\Http\Requests\Api\V1\Queue;

use App\Http\Requests\Api\V1\APIDayRangeRequest;

/**
 * A day range over the failed queue jobs; `to` is included.
 */
class APIFailedJobsRequest extends APIDayRangeRequest
{
}
