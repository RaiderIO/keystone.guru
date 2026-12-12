<?php

namespace App\Logic\MDT\Exception;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Throwable;

/**
 * A route that could not be exported to an MDT string, carrying the status and the message the user sees.
 */
class MDTExportFailedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct(private readonly int $statusCode, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function toHttpException(): HttpException
    {
        return new HttpException($this->statusCode, $this->getMessage(), $this);
    }
}
