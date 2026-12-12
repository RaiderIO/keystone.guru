<?php

namespace App\Service\KillZone\Exceptions;

use Exception;
use Illuminate\Http\Response;
use Teapot\StatusCode\Http;

/**
 * A kill zone delete that a model event listener vetoed. Renders a 500 carrying a message the map editor shows.
 */
class KillZoneDeleteRefusedException extends Exception
{
    public function render(): Response
    {
        return response(__('controller.killzone.error.unable_to_delete_pull'), Http::INTERNAL_SERVER_ERROR);
    }
}
