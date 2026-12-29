<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The lineups to put in order are not the ones the team has: somebody else added or deleted one first.
 */
class TeamLineupOrderOutdatedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct('The lineups to put in order are not the lineups of the team');
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_CONFLICT, __('services.team.lineup.order_outdated'), $this);
    }
}
