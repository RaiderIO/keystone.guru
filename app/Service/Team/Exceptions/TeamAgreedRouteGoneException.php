<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The agreed route to change is not there (any more): somebody else changed or removed it first.
 */
class TeamAgreedRouteGoneException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct('The agreed route to replace does not exist (any more)');
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_CONFLICT, __('services.team.agreed_route.gone'), $this);
    }
}
