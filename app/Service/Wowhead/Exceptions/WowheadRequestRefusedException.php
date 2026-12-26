<?php

namespace App\Service\Wowhead\Exceptions;

use Exception;

/**
 * Wowhead answered with something other than data: a block, a rate limit or a captcha. Every further
 * request makes it worse, so a batch has to stop.
 */
class WowheadRequestRefusedException extends Exception
{
}
