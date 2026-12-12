<?php

namespace App\Service\Notification\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The notification does not exist, has expired, or was never addressed to the user.
 */
class NotificationNotVisibleException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function toHttpException(): HttpException
    {
        return new NotFoundHttpException($this->getMessage(), $this);
    }
}
