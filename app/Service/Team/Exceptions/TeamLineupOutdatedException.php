<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The lineup to change is not what the moderator started from: somebody else changed it first.
 */
class TeamLineupOutdatedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct('The lineup has changed since it was read');
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_CONFLICT, __('services.team.lineup.outdated'), $this);
    }
}
