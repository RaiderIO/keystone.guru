<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use App\Service\Team\Enums\TeamAssignedRouteRefusal;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TeamAssignedRouteRefusedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct(
        public readonly TeamAssignedRouteRefusal $refusal,
    ) {
        parent::__construct(sprintf('The team cannot assign this route: %s', $refusal->value));
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, $this->refusal->getMessage(), $this);
    }
}
