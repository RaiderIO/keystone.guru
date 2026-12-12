<?php

namespace App\Service\DungeonRoute\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Thrown when test routes are requested in an environment that does not allow them, for a dungeon without
 * usable mapping, or in a quantity outside the allowed range.
 */
class TestDungeonRouteGeneratorException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function toHttpException(): HttpException
    {
        return new HttpException(Response::HTTP_UNPROCESSABLE_ENTITY, $this->getMessage(), $this);
    }
}
