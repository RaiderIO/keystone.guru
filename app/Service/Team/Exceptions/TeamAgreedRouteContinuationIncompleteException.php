<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * The copy for the current season is there, but cannot be published as it is: the dungeon changed in such a way that it
 * misses enemies that have to be killed. The copy stays, for its author to complete.
 */
class TeamAgreedRouteContinuationIncompleteException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct('The continued route misses required enemies');
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, __('services.team.agreed_route.continuation_incomplete'), $this);
    }
}
