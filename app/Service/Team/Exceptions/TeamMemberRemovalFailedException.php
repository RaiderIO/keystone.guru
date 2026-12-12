<?php

namespace App\Service\Team\Exceptions;

use Exception;

class TeamMemberRemovalFailedException extends Exception
{
    public function __construct()
    {
        parent::__construct('Unable to remove member from team');
    }
}
