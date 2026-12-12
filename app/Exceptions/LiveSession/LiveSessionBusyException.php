<?php

namespace App\Exceptions\LiveSession;

use Exception;
use Illuminate\Http\Response;
use Teapot\StatusCode\Http;
use Throwable;

/**
 * Overpull detection or another viewer's edit held the session's overpulls for longer than the wait. Nothing was
 * changed, so the client may simply try again.
 */
class LiveSessionBusyException extends Exception
{
    public function __construct(?Throwable $previous = null)
    {
        parent::__construct(__('controller.overpulledenemy.error.live_session_busy'), 0, $previous);
    }

    /**
     * An expected outcome under contention, not an error.
     */
    public function report(): void
    {
    }

    public function render(): Response
    {
        return response($this->getMessage(), Http::CONFLICT);
    }
}
