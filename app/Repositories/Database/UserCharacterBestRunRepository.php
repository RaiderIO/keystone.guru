<?php

namespace App\Repositories\Database;

use App\Models\UserCharacterBestRun;
use App\Repositories\Interfaces\UserCharacterBestRunRepositoryInterface;

class UserCharacterBestRunRepository extends DatabaseRepository implements UserCharacterBestRunRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserCharacterBestRun::class);
    }
}
