<?php

namespace App\Repositories\Database;

use App\Models\UserCharacter;
use App\Repositories\Interfaces\UserCharacterRepositoryInterface;

class UserCharacterRepository extends DatabaseRepository implements UserCharacterRepositoryInterface
{
    public function __construct()
    {
        parent::__construct(UserCharacter::class);
    }
}
