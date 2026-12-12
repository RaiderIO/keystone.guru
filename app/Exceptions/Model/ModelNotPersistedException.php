<?php

namespace App\Exceptions\Model;

use Exception;
use Illuminate\Http\Response;
use Teapot\StatusCode\Http;

/**
 * A save or delete that Eloquent reported as not done, which only happens when a model event listener vetoes it.
 * Renders a 500 carrying the message, which the map editor shows to the user.
 */
class ModelNotPersistedException extends Exception
{
    public function render(): Response
    {
        return response($this->getMessage(), Http::INTERNAL_SERVER_ERROR);
    }
}
