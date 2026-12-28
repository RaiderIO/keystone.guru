<?php

namespace App\Service\KillZone\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Teapot\StatusCode\Http;

/**
 * A kill zone was saved or deleted by id, but it was deleted in the meantime. Renders a 404 carrying a message the map
 * editor shows for a save. Not a NotFoundHttpException: the exception handler replaces the message of those.
 */
class KillZoneNotFoundException extends HttpException implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct(Http::NOT_FOUND, __('controller.killzone.error.pull_no_longer_exists'));
    }

    /**
     * The exception handler logs a subclass of HttpException as an uncaught exception, and this is an expected outcome.
     */
    public function toHttpException(): HttpException
    {
        return new HttpException($this->getStatusCode(), $this->getMessage(), $this);
    }
}
