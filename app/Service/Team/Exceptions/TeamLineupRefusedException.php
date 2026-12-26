<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use App\Service\Team\Enums\TeamLineupSlotRefusal;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

class TeamLineupRefusedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct(
        public readonly int                   $position,
        public readonly TeamLineupSlotRefusal $refusal,
    ) {
        parent::__construct(sprintf('Slot %d cannot be part of the lineup: %s', $position, $refusal->value));
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, $this->refusal->getMessage(), $this);
    }
}
