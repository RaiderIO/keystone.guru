<?php

namespace App\Service\DungeonRoute\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Thrown when a route is asked to continue into a newer season it cannot continue into - its dungeon is in no
 * newer season, or the route was already continued there.
 */
class SeasonContinuationException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function toHttpException(): HttpException
    {
        return new HttpException(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            __('controller.dungeonroute.continue_in_newer_season.no_newer_season'),
            $this,
        );
    }
}
