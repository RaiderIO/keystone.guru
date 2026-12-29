<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use App\Models\Team\TeamLineup;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TeamLineupLimitReachedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct(sprintf('The team has %d lineups already', TeamLineup::MAX_PER_TEAM));
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(
            Response::HTTP_UNPROCESSABLE_ENTITY,
            __('services.team.lineup.limit_reached', ['max' => TeamLineup::MAX_PER_TEAM]),
            $this,
        );
    }
}
