<?php

namespace App\Service\Team\Exceptions;

use App\Exceptions\Interfaces\ConvertsToHttpExceptionInterface;
use Exception;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Teapot\StatusCode;

/**
 * Team::removeMember() logs why it failed.
 */
class TeamMemberRemovalFailedException extends Exception implements ConvertsToHttpExceptionInterface
{
    public function __construct()
    {
        parent::__construct('Unable to remove member from team');
    }

    public function toHttpException(): HttpException
    {
        return new HttpException(StatusCode::INTERNAL_SERVER_ERROR, $this->getMessage(), $this);
    }
}
