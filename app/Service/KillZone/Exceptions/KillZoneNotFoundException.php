<?php

namespace App\Service\KillZone\Exceptions;

use Symfony\Component\HttpKernel\Exception\HttpException;
use Teapot\StatusCode\Http;

/**
 * A kill zone was saved by id, but it was deleted in the meantime. Renders a 404 carrying a message the map editor
 * shows. Not a NotFoundHttpException: the exception handler replaces the message of those.
 */
class KillZoneNotFoundException extends HttpException
{
    public function __construct()
    {
        parent::__construct(Http::NOT_FOUND, __('controller.killzone.error.pull_no_longer_exists'));
    }
}
