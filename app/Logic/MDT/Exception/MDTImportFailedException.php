<?php

namespace App\Logic\MDT\Exception;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Teapot\StatusCode;
use Throwable;

/**
 * An MDT string that could not be imported for a reason the parser reported, carrying the message the user sees.
 */
class MDTImportFailedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct(string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(StatusCode::BAD_REQUEST, $this->getMessage(), $this);
    }
}
