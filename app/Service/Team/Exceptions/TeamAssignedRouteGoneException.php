<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The assigned route to change is not there (any more): somebody else changed or removed it first.
 */
class TeamAssignedRouteGoneException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct('The assigned route to replace does not exist (any more)');
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_CONFLICT, __('services.team.assigned_route.gone'), $this);
    }
}
