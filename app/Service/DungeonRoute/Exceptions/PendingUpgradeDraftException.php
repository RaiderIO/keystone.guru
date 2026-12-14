<?php

namespace App\Service\DungeonRoute\Exceptions;

use Override;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Teapot\StatusCode;

/**
 * Thrown when a new draft is requested for a route that already has one, and discarding that draft was not
 * confirmed.
 */
class PendingUpgradeDraftException extends UpgradeDraftException
{
    #[Override]
    public function toHttpException(): HttpException
    {
        return new HttpException(StatusCode::CONFLICT, $this->getMessage(), $this);
    }
}
