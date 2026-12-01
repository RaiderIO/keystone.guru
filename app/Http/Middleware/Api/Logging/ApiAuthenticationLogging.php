<?php

namespace App\Http\Middleware\Api\Logging;

use App\Logging\EventStructuredLogging;

class ApiAuthenticationLogging extends EventStructuredLogging implements ApiAuthenticationLoggingInterface
{
}
