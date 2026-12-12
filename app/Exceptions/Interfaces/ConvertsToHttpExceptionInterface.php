<?php

namespace App\Exceptions\Interfaces;

use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A failure only the work itself can detect, which the user caused and can act on. The exception handler renders it
 * as the HTTP error it converts to (bootstrap/app.php), and never reports it, so it propagates out of the controller
 * as-is.
 */
interface ConvertsToHttpExceptionInterface
{
    public function toHttpException(): HttpException;
}
