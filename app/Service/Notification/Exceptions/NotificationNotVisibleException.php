<?php

namespace App\Service\Notification\Exceptions;

use Exception;

/**
 * The notification does not exist, has expired, or was never addressed to the user.
 */
class NotificationNotVisibleException extends Exception
{
}
